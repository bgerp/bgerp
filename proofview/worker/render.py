"""Build a private raster-only Deep Zoom pyramid for one file revision."""
import base64
import gzip
import io
import json
import math
import multiprocessing
import os
import re
import shutil
import subprocess
import sys
import warnings
import zipfile
from concurrent.futures import ProcessPoolExecutor, ThreadPoolExecutor
from concurrent.futures.process import BrokenProcessPool
from contextlib import ExitStack
from functools import lru_cache, partial
from pathlib import Path
from tempfile import TemporaryDirectory
from threading import Thread

TILE = 512
MAX_PIXELS = 180_000_000
MAX_OUTPUT_PIXELS = 900_000_000
MAX_PAGES = 200
MAX_GROUPS = 100
PREVIEW_SIZE = 900
TEXT_PREVIEW_WIDTH = 1600
TEXT_PREVIEW_HEIGHT = 2400
DETAIL_DPI = 1200
DETAIL_MAX_EDGE = 4608
DETAIL_MAX_PIXELS = 12_000_000
BLOCK = 4 * TILE
PRESENTATIONS = {'ppt', 'pptx'}
VECTOR_FORMATS = {'pdf', 'ai', 'eps', 'ps', 'svg', 'svgz', 'xps', 'oxps', 'emf', 'wmf', 'emz', 'wmz'} | PRESENTATIONS


class Unsupported(Exception):
    pass


def install_pdf_fonts():
    # PHP supplies the installed pdfscan worker directory; a drawing cannot select executable code.
    directory = os.environ.get('BGERP_PDFSCAN_WORKER')
    if directory:
        sys.path.insert(0, directory)
        from render_fonts import install_pdf_fonts as install
        install()


def is_office_rule(path, page_height):
    # Word processors paint table borders, row shading and page backgrounds as PDF paths.
    rect = path['rect']
    previous_end = None
    for item in path['items']:
        if item[0] == 're':
            previous_end = None
            continue
        if item[0] != 'l':
            return False
        start, end = item[1:3]
        if min(abs(start[0] - end[0]), abs(start[1] - end[1])) > 0.1:
            return False
        # A connected contour can be a die line even if every edge is horizontal or vertical.
        if start == previous_end:
            return False
        previous_end = end
    stroke = path.get('color')
    if stroke and path.get('stroke_opacity', 1) > 0 and (path['width'] > 2 or max(stroke) - min(stroke) > 0.12):
        return False
    fill = path.get('fill')
    if not fill or not path.get('fill_opacity', 1) or min(fill) >= 0.98:
        return True
    width, height = rect[2] - rect[0], rect[3] - rect[1]
    return min(width, height) <= 2 or (min(fill) >= 0.85 and height <= page_height * 0.06)


def graphic_coverage(page, marks, bounds):
    # Count occupied cells only once, including logos made of many overlapping paths.
    size = 64
    rows = [0] * size

    def add(box):
        x0, y0, x1, y1 = box
        x0 = max(0, math.floor((x0 - bounds.x0) * size / bounds.width))
        y0 = max(0, math.floor((y0 - bounds.y0) * size / bounds.height))
        x1 = min(size, math.ceil((x1 - bounds.x0) * size / bounds.width))
        y1 = min(size, math.ceil((y1 - bounds.y0) * size / bounds.height))
        if x0 < x1 and y0 < y1:
            mask = ((1 << (x1 - x0)) - 1) << x0
            for row in range(y0, y1):
                rows[row] |= mask

    paths = False
    for kind, box in marks:
        if kind in ('fill-image', 'fill-shade'):
            add(box)
        elif kind in ('fill-path', 'stroke-path'):
            paths = True
    if paths:
        for path in page.get_cdrawings():
            if not is_office_rule(path, bounds.height):
                add(path['rect'])
    return sum(bin(row).count('1') for row in rows) / (size * size)


def is_text_document(path):
    import pymupdf as fitz

    with fitz.open(path) as doc:
        if not doc.is_pdf or doc.needs_pass or not len(doc):
            return False
        if len(doc) > MAX_PAGES:
            return None  # The raster viewer cannot open this many pages.
        if doc.get_ocgs():
            return False
        metadata = doc.metadata or {}
        creator = ' '.join(metadata.get(key) or '' for key in ('creator', 'producer')).lower()
        if any(name in creator for name in ('ocrmypdf', 'tesseract', 'finereader', 'paper capture')):
            return False
        # Text-only slides may lack artwork and even the exporting application's metadata.
        if any(name in creator for name in ('powerpoint', 'impress', 'keynote', 'google slides')):
            return False
        if len(doc) > 1 and all(any(abs(page.rect.width / page.rect.height - ratio) < 0.01
                                    for ratio in (4/3, 16/9, 16/10)) for page in doc):
            return False
        total_chars = 0
        has_art = False
        for page in doc:
            # Drawing and text coordinates refer to the unrotated, cropped page.
            bounds = page.rect * page.derotation_matrix
            marks = page.get_bboxlog()
            if any(kind == 'ignore-text' and bounds.intersects(box) for kind, box in marks):
                return False
            coverage = graphic_coverage(page, marks, bounds)
            if coverage >= 0.12:
                return False
            chars = 0
            for span in page.get_texttrace():
                if span['type'] == 3 or not bounds.intersects(span['bbox']):
                    continue
                if span['opacity'] <= 0:
                    return False
                chars += sum(code > 32 and code != 0xfffd for code, *_ in span['chars'])
            if chars < 40 and coverage >= 0.06:
                return False
            total_chars += chars
            has_art = has_art or coverage > 0 or any(kind == 'stroke-path' for kind, box in marks)
        return total_chars > 0 and (not has_art or total_chars >= 40)


@lru_cache(maxsize=1)
def raster_format():
    from PIL import features
    return 'webp' if features.check('webp') else 'png'


def save_raster(image, path):
    from PIL import Image
    if path.suffix == '.png':
        image.save(path, compress_level=2)
        return
    # Flat artwork benefits from palette coding. Use the fastest lossless method for photographs.
    sample = image.resize((min(32, image.width), min(32, image.height)), Image.Resampling.NEAREST)
    method = 1 if sample.getcolors(128) is not None else 0
    image.save(path, lossless=True, quality=0, method=method, exact=True)


def pyramid(root, width, height, crop, *, start=None, read_level=None):
    from PIL import Image

    extension = raster_format()
    top = (max(width, height) - 1).bit_length()
    sizes = [(math.ceil(width / 2**shift), math.ceil(height / 2**shift)) for shift in range(top, -1, -1)]
    empty = {}
    if start is None:
        for level in range(top + 1):
            (root / str(level)).mkdir(parents=True, exist_ok=True)

    def tile(level, x, y):
        w, h = sizes[level]
        right, bottom = min(w, x + TILE), min(h, y + TILE)
        path = root / str(level) / f'{x//TILE}_{y//TILE}.{extension}'
        if level == read_level:
            if not path.exists():
                return None
            with Image.open(path) as part:
                return part.copy()
        if level == top:
            img = crop((x, y, right, bottom))
        else:
            # Build each parent while its children are still in memory.
            w, h = sizes[level + 1]
            block = None
            for cy in range(2*y, min(h, 2*bottom), TILE):
                for cx in range(2*x, min(w, 2*right), TILE):
                    child = tile(level + 1, cx, cy)
                    if child is not None:
                        if block is None:
                            block = Image.new('RGBA', (min(2*TILE, w-2*x), min(2*TILE, h-2*y)))
                        block.paste(child, (cx-2*x, cy-2*y))
            img = block.resize((right-x, bottom-y), Image.Resampling.BOX) if block is not None else None
        if img is None or (img.mode == 'RGBA' and not img.getbbox()):
            columns = (sizes[level][0] + TILE - 1) // TILE
            empty.setdefault(level, []).append((y // TILE) * columns + x // TILE)
            return None
        save_raster(img, path)
        return img

    tile(*(start or (0, 0, 0)))
    return empty


def pixmap_rgba(pix):
    from PIL import Image
    # MuPDF supplies premultiplied samples; both image encoders expect straight RGBA.
    return Image.frombytes('RGBa', (pix.width, pix.height), pix.samples_mv).convert('RGBA')


def pdf_crop(display, scale):
    import pymupdf as fitz
    matrix = fitz.Matrix(scale, scale)
    origin = image = offset = None

    def crop(box):
        nonlocal origin, image, offset
        x, y = box[0] // BLOCK * BLOCK, box[1] // BLOCK * BLOCK
        if origin != (x, y):
            clip = fitz.Rect(x-1, y-1, x+BLOCK+1, y+BLOCK+1) / matrix
            pix = display.get_pixmap(matrix=matrix, clip=clip, alpha=True)
            image = pixmap_rgba(pix)
            origin, offset = (x, y), (pix.x, pix.y)
        dx, dy = offset
        return image.crop((box[0]-dx, box[1]-dy, box[2]-dx, box[3]-dy))
    return crop


def pdf_variant(path, refs, enabled):
    import pymupdf as fitz
    # Reopening discards display lists built with previous visibility settings.
    with fitz.open(path) as temp:
        temp.set_layer(-1, basestate='OFF', on=enabled, off=[i for i in refs if i not in enabled])
        return fitz.open(stream=temp.tobytes(), filetype='pdf')


@lru_cache(maxsize=1)
def worker_display(path, refs, selected, page, scale):
    import pymupdf as fitz
    with (fitz.open(path) if selected is None else pdf_variant(path, refs, [selected])) as doc:
        return pdf_crop(doc[page].get_displaylist(annots=True), scale)


def render_block(root, width, height, crop, pdf, start):
    if pdf is not None:
        crop = worker_display(*pdf)
    return pyramid(root, width, height, crop, start=start)


def parallel_pyramid(pool, root, width, height, crop, pdf):
    top = (max(width, height) - 1).bit_length()
    for z in range(top + 1):
        (root / str(z)).mkdir(parents=True, exist_ok=True)
    cut = top - 2
    # Each subtree owns one 2048px block and all its descendants on disk.
    blocks = ((cut, x // 4, y // 4) for y in range(0, height, BLOCK) for x in range(0, width, BLOCK))
    work = partial(render_block, root, width, height, None if pdf else crop, pdf)
    empty = {}
    for result in pool.map(work, blocks):
        for z, indices in result.items():
            empty.setdefault(z, []).extend(indices)
    empty.update(pyramid(root, width, height, None, read_level=cut))
    return empty


class Output:
    def __init__(self, root, preview_only=False, text_preview=False):
        self.root = root
        self.preview_only = preview_only
        self.text_preview = text_preview
        self.open_pool = None
        self.pages = []
        self.pixels = 0

    def page(self, size, css_width):
        w, h = size
        if min(w, h) < 1 or w*h > MAX_PIXELS or len(self.pages) >= MAX_PAGES:
            raise ValueError('Page dimensions or number of pages exceed the pilot limit.')
        page = dict(id=len(self.pages), width=w, height=h, cssWidth=css_width,
                    maxLevel=(max(w, h)-1).bit_length(), views=[])
        self.pages.append(page)
        return page

    def view(self, page, name, public, crop, pdf=None):
        self.pixels += page['width'] * page['height']
        if self.pixels > MAX_OUTPUT_PIXELS:
            raise ValueError('The combined raster size exceeds the pilot limit.')
        idx = len(page['views'])
        root = self.root / str(page['id']) / str(idx)
        w, h = page['width'], page['height']
        pool = None
        if self.open_pool and w*h >= 8_000_000:
            try:
                pool = self.open_pool()
            except (OSError, MemoryError, NotImplementedError):
                self.open_pool = None
        if pool is not None:
            try:
                empty = parallel_pyramid(pool, root, w, h, crop, pdf)
            except (BrokenProcessPool, OSError, MemoryError):
                # Retry the unpublished view serially after all partial writers have stopped.
                pool.shutdown(wait=True, cancel_futures=True)
                pool = self.open_pool = None
        if pool is None:
            empty = pyramid(root, w, h, crop)
        empty = {z: sorted(empty[z]) for z in sorted(empty)}
        page['views'].append(dict(id=idx, name=str(name)[:180], public=bool(public), empty=empty, detail=pdf is not None))


def pdf_has_paint(pdf, num):
    import pymupdf as fitz
    page = pdf[num]
    scale = min(1.5, 1400 / max(page.rect.width, page.rect.height))
    pix = page.get_pixmap(matrix=fitz.Matrix(scale, scale), alpha=True, annots=True)
    return any(pix.samples[3::4])


def has_vector_detail(page, region=None):
    import pymupdf as fitz
    bounds = page.rect * page.derotation_matrix
    clip = region * page.derotation_matrix if region is not None else bounds
    # A full-page solid background in a scanned PDF has no interior detail.
    backgrounds = None
    for seq, (kind, box) in enumerate(page.get_bboxlog()):
        if kind not in ('fill-text', 'stroke-text', 'stroke-path', 'fill-path', 'fill-shade'):
            continue
        rect = fitz.Rect(box)
        if not clip.intersects(rect):
            continue
        if kind == 'fill-path' and rect.contains(clip):
            if backgrounds is None:
                backgrounds = {path['seqno'] for path in page.get_cdrawings()
                               if path['type'] == 'f' and len(path['items']) == 1 and path['items'][0][0] == 're'}
            if seq in backgrounds:
                continue
        return True
    return False


def thin_line_pdf(source, num):
    """Reduce vector pen widths in a private rendering copy of the selected page."""
    import pikepdf
    import pymupdf as fitz
    from decimal import Decimal

    factor = Decimal('0.2')
    width_op = pikepdf.Operator('w')
    with pikepdf.open(source) as pdf:
        page = pdf.pages[num]
        seen_streams, seen_states = set(), set()

        def contents(obj):
            ops = pikepdf.parse_content_stream(obj)
            for i, op in enumerate(ops):
                if op.operator == width_op:
                    ops[i] = pikepdf.ContentStreamInstruction([op.operands[0] * factor], op.operator)
            return pikepdf.unparse_content_stream(ops)

        def adjust_resources(resources):
            states = resources.get('/ExtGState', {})
            for name, state in list(states.items()):
                if '/LW' not in state:
                    continue
                if not state.is_indirect:
                    state = pdf.make_indirect(state)
                    states[name] = state
                if state.objgen not in seen_states:
                    seen_states.add(state.objgen)
                    state.LW = state.LW * factor
            for bucket in ('/XObject', '/Pattern'):
                for _, obj in resources.get(bucket, {}).items():
                    if not isinstance(obj, pikepdf.Stream) or obj.objgen in seen_streams:
                        continue
                    if obj.get('/Subtype') != '/Form' and obj.get('/PatternType') != 1:
                        continue
                    seen_streams.add(obj.objgen)
                    obj.write(contents(obj))
                    adjust_resources(obj.get('/Resources', {}))

        # A page starts with a one-unit pen. Forms inherit their caller's pen.
        page.Contents = pdf.make_stream(f'{factor} w\n'.encode('ascii') + contents(page))
        adjust_resources(page.resources)
        buf = io.BytesIO()
        pdf.save(buf)
        return fitz.open(stream=buf.getvalue(), filetype='pdf')


def outlined_pixmap(page, clip, matrix, pen_pixels, thin=False):
    """Replay visible paint in order, adding an inside edge to unstroked fills."""
    import pymupdf as fitz
    from pymupdf import mupdf as mu

    bounds = (clip * matrix).irect
    scissor = mu.FzRect(*bounds)
    display = fitz.DisplayList(scissor)
    target = mu.fz_new_list_device(display.this)
    dst = target.m_internal
    pen = mu.fz_new_stroke_state()
    gray = mu.ll_fz_device_gray()
    tint = mu.new_floats(1)
    mu.floats_setitem(tint, 0, 0.28)

    def address(ptr):
        return int(getattr(ptr, 'this', ptr))

    class Inspector(mu.FzDevice2):
        pending = None
        mask_depth = 0

        def finish_fill(self, stroke=None):
            if self.pending is None:
                return
            kind, shape, even, matrix, opacity, params = self.pending
            self.pending = None
            if stroke == (kind, address(shape.m_internal)):
                return
            ctm = matrix.internal()
            pen.m_internal.linewidth = 2 * pen_pixels / max(0.0001, math.sqrt(abs(ctm.a * ctm.d - ctm.b * ctm.c)))
            args = (dst, shape.m_internal, pen.m_internal, ctm, gray, tint, opacity, params.internal())
            if kind == 'path':
                mu.ll_fz_clip_path(dst, shape.m_internal, even, ctm, scissor.internal())
                mu.ll_fz_stroke_path(*args)
            else:
                mu.ll_fz_clip_text(dst, shape.m_internal, ctm, scissor.internal())
                mu.ll_fz_stroke_text(*args)
            mu.ll_fz_pop_clip(dst)

        def fill_path(self, ctx, path, even, ctm, cs, color, alpha, params):
            self.finish_fill()
            mu.ll_fz_fill_path(dst, path, even, ctm, cs, color, alpha, params)
            if alpha > 0 and not self.mask_depth:
                self.pending = ('path', mu.FzPath(mu.ll_fz_keep_path(path)), even, mu.FzMatrix(ctm), alpha, mu.FzColorParams(params))

        def fill_text(self, ctx, text, ctm, cs, color, alpha, params):
            self.finish_fill()
            # The Python convenience wrapper takes an RGB tuple. The native callback may carry a spot or DeviceN color.
            mu._mupdf.ll_fz_fill_text(dst, text, ctm, cs, color, alpha, params)
            if alpha > 0 and not self.mask_depth:
                self.pending = ('text', mu.FzText(mu.ll_fz_keep_text(text)), None, mu.FzMatrix(ctm), alpha, mu.FzColorParams(params))

    def forward(name):
        paint = getattr(mu, 'll_fz_' + name)

        def callback(self, ctx, *args):
            stroke = (name[7:], address(args[0])) if name in ('stroke_path', 'stroke_text') else None
            self.finish_fill(stroke)
            if stroke and thin and not self.mask_depth:
                reduced = mu.FzStrokeState(mu.ll_fz_clone_stroke_state(args[1]))
                reduced.m_internal.linewidth *= 0.2
                return paint(dst, args[0], reduced.m_internal, *args[2:])
            if name == 'begin_mask':
                self.mask_depth += 1
            elif name == 'end_mask':
                self.mask_depth -= 1
                if args:
                    return mu.ll_fz_end_mask_tr(dst, *args)
            elif name == 'begin_tile':
                # MuPDF added the document ID to the tile callback after 1.24.
                return (mu.ll_fz_begin_tile_tid if len(args) == 7 else mu.ll_fz_begin_tile_id)(dst, *args)
            return paint(dst, *args)
        return callback

    # Keep clipping, masks, compositing, images and subsequent paint in the same display list.
    commands = ('stroke_path', 'stroke_text', 'clip_path', 'clip_stroke_path', 'clip_text', 'clip_stroke_text',
                'fill_image', 'fill_image_mask', 'clip_image_mask', 'fill_shade', 'pop_clip', 'begin_mask',
                'end_mask', 'begin_group', 'end_group', 'begin_tile', 'end_tile', 'render_flags', 'set_default_colorspaces')
    try:
        for name in commands:
            setattr(Inspector, name, forward(name))
        inspect = Inspector()
        for name in (*commands, 'fill_path', 'fill_text'):
            getattr(inspect, 'use_virtual_' + name)()
        cookie = mu.FzCookie()
        # Direct page replay retains the same path/text object for a combined fill and stroke.
        mu.fz_run_page(page.this, inspect, mu.FzMatrix(*matrix), cookie)
        if cookie.errors():
            raise ValueError('Cannot render inspection outlines for this view.')
        inspect.finish_fill()
        mu.fz_close_device(target)
        return display.get_pixmap(matrix=fitz.Matrix(1, 1), alpha=True, clip=fitz.Rect(bounds))
    finally:
        mu.delete_floats(tint)


def tile_scale(doc, group_count):
    """Pixels per point of the PDF tiles. group_count() is called only when layers can lower the scale."""
    areas = [page.rect.width * page.rect.height for page in doc]
    if min(areas) <= 0:
        raise ValueError('Invalid PDF page dimensions.')
    # Keep large press sheets inspectable even when 384 dpi would exceed the raster budget.
    scale = min(384/72, math.sqrt(0.98 * MAX_PIXELS / max(areas)))
    if sum(areas) * (1 + MAX_GROUPS) * scale * scale > 0.98 * MAX_OUTPUT_PIXELS:
        scale = min(scale, math.sqrt(0.98 * MAX_OUTPUT_PIXELS / (sum(areas) * (1 + group_count()))))
    return scale


def render_pdf_detail(path, request, directory):
    import pymupdf as fitz
    with ExitStack() as stack:
        doc = stack.enter_context(fitz.open(path))
        num = request['page']
        if not doc.is_pdf or doc.needs_pass or not 0 <= num < len(doc) <= MAX_PAGES:
            raise ValueError('Invalid PDF page.')

        def group_count():
            import pikepdf
            with pikepdf.open(path) as meta:
                return len(meta.Root.get('/OCProperties', {}).get('/OCGs', []))
        tiles = tile_scale(doc, group_count)
        if request['layer'] is not None:
            import pikepdf
            meta = stack.enter_context(pikepdf.open(path))
            groups = list(meta.Root.get('/OCProperties', {}).get('/OCGs', []))
            if not 0 < len(groups) <= MAX_GROUPS:
                raise ValueError('Invalid PDF layers.')
            # Use the same removal of common artwork and the same visibility rules as the tiles.
            source, ids, clean, layers = prepare_pdf_layers(path, meta, groups, [num], stack, directory)
            if not clean[num]:
                raise ValueError('Layer cannot be isolated.')
            occurrence = request['occurrence']
            matches = [(group, public) for group, (name, public, shown) in zip(ids, layers) if shown and name == request['layer']]
            for selected, public in matches:
                solo = pdf_variant(source, ids, [selected])
                if len(matches) == 1 or pdf_has_paint(solo, num):
                    if occurrence == 0:
                        doc = stack.enter_context(solo)
                        if request['shared'] and not public:
                            raise ValueError('Layer is private.')
                        break
                    occurrence -= 1
                solo.close()
            else:
                raise ValueError('Unknown layer.')
        page = doc[num]
        w, h = request['size']
        x, y, right, bottom = request['box']
        if not (0 <= x < right <= w and 0 <= y < bottom <= h):
            raise ValueError('Invalid detail rectangle.')
        bounds = page.rect
        # The tile size is rounded up to whole pixels, so map the box with the tile scale itself.
        rounded = (bounds * fitz.Matrix(tiles, tiles)).irect
        if (rounded.width, rounded.height) == (w, h):
            sx = sy = 1 / tiles
        else:
            sx, sy = bounds.width / w, bounds.height / h
        clip = fitz.Rect(x * sx, y * sy, right * sx, bottom * sy)
        # Leave room for rounding the crop to whole pixels.
        scale = min(DETAIL_DPI/72, (DETAIL_MAX_EDGE-2)/max(clip.width, clip.height),
                    math.sqrt((DETAIL_MAX_PIXELS-4*DETAIL_MAX_EDGE)/clip.get_area()))
        thin = request.get('thin', False)
        outline = request.get('outline', False)
        if (not thin and not outline and scale <= w/bounds.width) or not has_vector_detail(page, clip):
            return False
        if thin and not outline:
            # Keep the effective layer configuration and stripped common artwork of a solo view.
            source = path if request['layer'] is None else io.BytesIO(doc.tobytes())
            page = stack.enter_context(thin_line_pdf(source, num))[num]
        if outline:
            screen_width = max(1, min(8192, int(request['screenWidth'])))
            scale = min(scale, 3.125 * screen_width / clip.width)
        # The viewer stretches the crop over the box, so its whole pixels must span exactly the box.
        size = max(1, round(clip.width * scale)), max(1, round(clip.height * scale))
        matrix = fitz.Matrix(size[0] / clip.width, size[1] / clip.height).pretranslate(-clip.x0, -clip.y0)
        # Slightly inside, so float error cannot round the pixmap out by one pixel.
        inner = fitz.Rect(0.1, 0.1, size[0] - 0.1, size[1] - 0.1) * ~matrix
        if outline:
            pix = outlined_pixmap(page, inner, matrix, max(1, scale * clip.width / screen_width), thin)
        else:
            pix = page.get_pixmap(matrix=matrix, clip=inner, alpha=True, annots=True)
        if raster_format() == 'webp':
            save_raster(pixmap_rgba(pix), directory/'detail.webp')
        else:
            pix.save(directory/'detail.png')
        return True


def prepare_pdf_layers(path, meta, groups, page_numbers, scratch, directory):
    import pikepdf
    config = meta.Root.OCProperties.D
    off = {g.objgen[0] for g in config.get('/OFF', [])}
    on = {g.objgen[0] for g in config.get('/ON', [])}
    base_on = str(config.get('/BaseState', '/ON')) != '/OFF'
    # As in Acrobat and pdf.js, a group the /Order array leaves out is not presented (e.g. the paper under a working file).
    order = config.get('/Order')
    listed = None
    if isinstance(order, pikepdf.Array):
        listed = set()

        def collect(items, depth=0):
            for item in items:
                if isinstance(item, pikepdf.Array) and depth < 32:
                    collect(item, depth + 1)
                elif isinstance(item, pikepdf.Dictionary) and item.is_indirect:
                    listed.add(item.objgen[0])
        collect(order)
    ids = [g.objgen[0] for g in groups]
    solo_path, solo_ids = path, ids
    # Conditional OFF predicates may expose hidden material when another group is toggled.
    def conditional_in(obj):
        if isinstance(obj, (pikepdf.Dictionary, pikepdf.Stream)):
            if str(obj.get('/Type', '')) == '/OCMD':
                return True
            children = (value for _, value in obj.items())
        elif isinstance(obj, pikepdf.Array):
            children = iter(obj)
        else:
            return False
        return any(conditional_in(value) for value in children if not getattr(value, 'is_indirect', False))

    conditional = any(conditional_in(obj) for obj in meta.objects) or any(
        str(rule.get('/Event', '')) == '/View' and any(str(category) != '/View' for category in rule.get('/Category', []))
        for rule in config.get('/AS', []))
    with pdf_variant(path, ids, []) as blank:
        clean = {i: not pdf_has_paint(blank, i) for i in page_numbers}
    if not all(clean.values()):
        # Preserve operators affecting geometry, clipping and text positioning. Remove
        # ordinary ungrouped paint (e.g. a white page rectangle) from solo views only.
        for i in page_numbers:
            if clean[i]:
                continue
            pg = meta.pages[i]
            marks, stream = [], []
            for ins in pikepdf.parse_content_stream(pg):
                op = str(ins.operator)
                if op in ('BMC', 'BDC'):
                    marks.append(str(ins.operands[0]) == '/OC')
                elif op == 'EMC' and marks:
                    marks.pop()
                elif not any(marks):
                    if op in ('f', 'F', 'f*', 'S', 's', 'B', 'B*', 'b', 'b*'):
                        stream.append(pikepdf.ContentStreamInstruction([], pikepdf.Operator('n')))
                        continue
                    if op in ('sh', 'INLINE IMAGE'):
                        continue
                    if op == 'Do':
                        xobj = pg.resources.get('/XObject', {}).get(str(ins.operands[0]))
                        if xobj is not None and str(xobj.get('/Subtype', '')) == '/Image' and '/OC' not in xobj:
                            continue
                stream.append(ins)
            pg.Contents = meta.make_stream(pikepdf.unparse_content_stream(stream))
        solo_path = Path(scratch.enter_context(TemporaryDirectory(dir=directory))) / 'layers.pdf'
        meta.save(solo_path)
        with pikepdf.open(solo_path) as copy:
            solo_ids = [group.objgen[0] for group in copy.Root.OCProperties.OCGs]
        with pdf_variant(solo_path, solo_ids, []) as blank:
            clean = {i: not pdf_has_paint(blank, i) for i in page_numbers}
    layers = []
    for g in groups:
        xref = g.objgen[0]
        visible = (xref in on or (base_on and xref not in off))
        view_state = str(g.get('/Usage', {}).get('/View', {}).get('/ViewState', ''))
        public = visible and view_state != '/OFF' and not conditional
        layers.append((str(g.get('/Name', 'Layer'))[:180], public, listed is None or xref in listed))
    return solo_path, solo_ids, clean, layers


def render_pdf(path, out):
    import pymupdf as fitz

    if out.preview_only:
        with fitz.open(path) as doc:
            page = doc[0]
            # The reading view spans the window width even while the pyramid is being built.
            if out.text_preview:
                scale = min(TEXT_PREVIEW_WIDTH / page.rect.width, TEXT_PREVIEW_HEIGHT / page.rect.height)
            else:
                scale = PREVIEW_SIZE / max(page.rect.width, page.rect.height)
            page.get_pixmap(matrix=fitz.Matrix(scale, scale), alpha=True, annots=True).save(out.root/'preview.png')
        return

    import pikepdf
    with ExitStack() as scratch, pikepdf.open(path) as meta, fitz.open(path) as doc:
        if doc.needs_pass or not 0 < len(doc) <= MAX_PAGES:
            raise ValueError('The PDF is locked or exceeds the page limit.')
        props = meta.Root.get('/OCProperties')
        groups = list(props.get('/OCGs', [])) if props else []
        if len(groups) > MAX_GROUPS:
            raise ValueError('The number of PDF layers exceeds the pilot limit.')
        scale = tile_scale(doc, lambda: len(groups))
        matrix = fitz.Matrix(scale, scale)
        solo_path = path
        solo_ids = ()

        def add(pdf, num, info, name='', public=True, selected=None):
            crop = pdf_crop(pdf[num].get_displaylist(annots=True), scale)
            source = path if selected is None else solo_path
            out.view(info, name, public, crop, (source, tuple(solo_ids), selected, num, scale))
            # Failure to classify an unusual PDF must not discard an otherwise complete pyramid.
            try:
                info['views'][-1]['detail'] = has_vector_detail(pdf[num])
            except RuntimeError:
                pass

        pages = []
        for i, page in enumerate(doc):
            rect = (page.rect * matrix).irect
            info = out.page((rect.width, rect.height), page.rect.width * 96/72)
            add(doc, i, info)
            pages.append(info)
        if not groups:
            return
        solo_path, solo_ids, clean, layers = prepare_pdf_layers(path, meta, groups, range(len(doc)), scratch, out.root)
        for i in clean:
            if not clean[i]:
                pages[i]['note'] = 'mixed'
        for selected, (name, public, shown) in zip(solo_ids, layers):
            if not shown:
                continue
            with pdf_variant(solo_path, solo_ids, [selected]) as solo:
                for i, info in enumerate(pages):
                    if clean[i] and pdf_has_paint(solo, i):
                        add(solo, i, info, name, public, selected)


def screen_image(image, icc):
    from PIL import ImageCms
    if icc and image.mode in ('CMYK', 'RGB', 'RGBA', 'L', 'LAB'):
        alpha = image.getchannel('A') if image.mode == 'RGBA' else None
        source = image.convert('RGB') if alpha is not None else image
        result = ImageCms.profileToProfile(source, io.BytesIO(icc), ImageCms.createProfile('sRGB'), outputMode='RGB')
        if alpha is not None:
            result.putalpha(alpha)
        return result
    return image.convert('RGBA')


def photoshop_views(tag, original, info, out, icc):
    from PIL import Image, ImageChops
    try:
        from psdtags import TiffImageSourceData
    except ImportError:
        info['note'] = 'photoshop'
        return
    try:
        layers = list(TiffImageSourceData.read(io.BytesIO(tag)).layers)
    except (ValueError, NotImplementedError, ImportError):
        info['note'] = 'photoshop'
        return
    if len(layers) > MAX_GROUPS or original.mode not in ('RGB', 'RGBA', 'L', 'CMYK') or original.tag_v2.get(274, 1) != 1:
        info['note'] = 'photoshop'
        return
    # A parent group's visibility, clipping and effects may influence every nested layer.
    grouped = any(any(t.key.value in (b'lsct', b'lsdk') for t in layer.info) for layer in layers)
    for layer in layers:
        w, h = layer.rectangle.right-layer.rectangle.left, layer.rectangle.bottom-layer.rectangle.top
        if w <= 0 or h <= 0:
            continue
        keys = {t.key.value for t in layer.info}
        if grouped or layer.clipping or layer.blendmode.value != b'norm' or keys & {b'vmsk', b'vsms', b'lfx2', b'lrFX', b'SoCo', b'GdFl', b'PtFl'} or int(layer.flags) & 16:
            info['note'] = 'photoshop'
            continue
        chans = {int(c.channelid): c.data for c in layer.channels if c.data is not None}
        mode = 'RGB' if original.mode == 'RGBA' else original.mode
        n = len(mode)
        if any(i not in chans for i in range(n)) or any(c.dtype.name != 'uint8' for c in chans.values()) or -3 in chans:
            info['note'] = 'photoshop'
            continue
        bands = [Image.fromarray(chans[i]) for i in range(n)]
        if mode == 'CMYK':
            # Photoshop stores subtractive layer channels with reversed polarity.
            bands = [ImageChops.invert(band) for band in bands]
        rgb = screen_image(bands[0] if n == 1 else Image.merge(mode, bands), icc)
        alpha = Image.fromarray(chans[-1]) if -1 in chans else Image.new('L', (w, h), 255)
        mask = layer.mask
        if -2 in chans and not (int(mask.flags) & 2):
            if not mask.rectangle or int(mask.flags) & ~2 or mask.user_mask_feather or mask.user_mask_density not in (None, 255):
                info['note'] = 'photoshop'
                continue
            m = Image.new('L', (w, h), mask.default_color)
            m.paste(Image.fromarray(chans[-2]), (mask.rectangle.left-layer.rectangle.left, mask.rectangle.top-layer.rectangle.top))
            alpha = ImageChops.multiply(alpha, m)
        if layer.opacity != 255:
            alpha = alpha.point(lambda a: a*layer.opacity/255)
        rgb.putalpha(alpha)
        left, top = layer.rectangle.left, layer.rectangle.top
        out.view(info, layer.name, not (int(layer.flags) & 2),
                 lambda b: rgb.crop((b[0]-left, b[1]-top, b[2]-left, b[3]-top)))


def is_heif(path):
    with open(path, 'rb') as file:
        head = file.read(12)
    return head[4:8] == b'ftyp' and head[8:12] in (b'heic', b'heix', b'heim', b'heis', b'hevc', b'hevx', b'mif1', b'msf1')


def render_images(paths, out, *, cad=False):
    from PIL import Image, ImageOps, UnidentifiedImageError
    try:
        from pillow_heif import register_heif_opener
        register_heif_opener()
        heif = True
    except ImportError:
        heif = False
    Image.MAX_IMAGE_PIXELS = MAX_PIXELS
    warnings.simplefilter('error', Image.DecompressionBombWarning)
    Image.init()
    formats = [name for name in Image.OPEN if name not in ('EPS', 'PDF', 'WMF')]
    for path in paths:
        try:
            source = Image.open(path, formats=formats)
        except UnidentifiedImageError as exc:
            if not heif and is_heif(path):
                raise Unsupported('HEIF images require the Python module pillow-heif. Reinstall the proofview package.') from exc
            raise Unsupported('No native raster decoder is available for this format.') from exc
        with source:
            frames = getattr(source, 'n_frames', 1)
            if frames > MAX_PAGES:
                raise ValueError('The image exceeds the frame limit.')
            for i in range(frames):
                secondary_jpeg = i > 0 and source.format == 'MPO'
                if secondary_jpeg:
                    # Pillow reuses info on seek. Each JPEG has its own optional ICC profile.
                    source.info.pop('icc_profile', None)
                source.seek(i)
                if secondary_jpeg and any(marker == 'APP1' and b'urn:com:apple:photo:2020:aux:hdrgainmap' in data
                                          for marker, data in source.applist):
                    # The HDR gain map describes the primary photo and is not a display page.
                    continue
                tags = getattr(source, 'tag_v2', {})
                if int(tags.get(254, 0)) & 5:
                    continue
                color = source.info.get('icc_profile')
                if out.preview_only:
                    source.thumbnail((PREVIEW_SIZE, PREVIEW_SIZE), Image.Resampling.LANCZOS)
                    preview = screen_image(ImageOps.exif_transpose(source), color)
                    preview.info.clear()
                    preview.save(out.root/'preview.png')
                    return
                dpi = source.info.get('dpi') or (0, 0)
                xdpi = float(dpi[1 if tags.get(274, 1) in (5,6,7,8) else 0])
                if tags and tags.get(296, 1) == 1:
                    xdpi = 0
                img = screen_image(ImageOps.exif_transpose(source), color)
                if cad:
                    # QCAD fits model space onto a square white sheet. Preserve a little margin around the drawing.
                    bounds = img.convert('L').point([255] * 255 + [0]).getbbox()
                    if not bounds:
                        raise ValueError('QCAD returned an empty drawing.')
                    x0, y0, x1, y1 = bounds
                    img = img.crop((max(0, x0 - 16), max(0, y0 - 16),
                                    min(img.width, x1 + 16), min(img.height, y1 + 16)))
                info = out.page(img.size, img.width*96/xdpi if xdpi > 1 and not cad else img.width)
                out.view(info, '', True, img.crop)
                if 37724 in tags:
                    photoshop_views(tags[37724], source, info, out, color)


def render_ppf(job_path, node, out):
    from PIL import Image

    script = Path(__file__).with_name('ppf.cjs')
    with subprocess.Popen([node, '--max-old-space-size=384', str(script), 'raster', str(job_path)], stdout=subprocess.PIPE) as proc:
        # V8 reserves virtual address space independently of the Python worker's memory budget.
        limit_address_space()
        page = group = None
        try:
            while line := proc.stdout.readline(65536):
                header = json.loads(line)
                w, h = header['width'], header['height']
                if min(w, h) <= 0 or w*h > 16_000_000:
                    raise ValueError('Invalid CIP3 plate dimensions.')
                pixels = proc.stdout.read(w*h*4)
                if len(pixels) != w*h*4:
                    raise ValueError('Incomplete CIP3 plate.')
                image = Image.frombytes('RGBA', (w, h), pixels)
                del pixels
                if out.preview_only:
                    image.save(out.root/'preview.png')
                    break
                first = group != header['group']
                if first or (page['width'], page['height']) != image.size:
                    group = header['group']
                    page = out.page(image.size, w)
                    page.update(sheet=header['sheet'], side=header['side'])
                    if header['platesOnly']:
                        page['note'] = 'platesOnly'
                if header['omitted']:
                    page['omittedInks'] = [name[:180] for name in header['omitted']]
                # Only the default raster of each sheet side is issued to a public link.
                out.view(page, header['name'], first, image.crop)
            if proc.wait() != 0:
                raise ValueError('Cannot decode the embedded CIP3 preview.')
        finally:
            if proc.poll() is None:
                proc.kill()


def svg_document(path, ext):
    from lxml import etree
    from PIL import Image
    # verify() не чете пикселите: чертите 1200 dpi на работните листове (около 250 Mpx) не са бомба
    Image.MAX_IMAGE_PIXELS = MAX_OUTPUT_PIXELS
    warnings.simplefilter('error', Image.DecompressionBombWarning)
    with (gzip.open(path, 'rb') if ext == 'svgz' else open(path, 'rb')) as stream:
        data = stream.read(32*1024*1024+1)
    if len(data) > 32*1024*1024:
        raise ValueError('SVG exceeds the pilot limit.')
    root = etree.fromstring(data, etree.XMLParser(resolve_entities=False, no_network=True, load_dtd=False))
    if etree.QName(root).localname != 'svg' or etree.QName(root).namespace not in (None, 'http://www.w3.org/2000/svg'):
        raise ValueError('Expected an SVG document.')
    doctype = root.getroottree().docinfo.internalDTD
    if doctype is not None and doctype.entities():
        raise ValueError('SVG with entity declarations is unsupported.')
    for el in root.iter():
        if isinstance(el, (etree._Entity, etree._ProcessingInstruction)):
            raise ValueError('SVG with entity references or processing instructions is unsupported.')
        if not isinstance(el.tag, str):
            continue
        tag = etree.QName(el).localname.lower()
        if tag in ('script', 'foreignobject', 'iframe', 'include', 'audio', 'video', 'object', 'embed'):
            raise ValueError('Interactive SVG is unsupported.')
        el.attrib.pop('{http://sodipodi.sourceforge.net/DTD/sodipodi-0.dtd}absref', None)
        el.attrib.pop('{http://www.inkscape.org/namespaces/inkscape}export-filename', None)
        el.attrib.pop('{http://sodipodi.sourceforge.net/DTD/sodipodi-0.dtd}docname', None)
        for key, val in el.attrib.items():
            if etree.QName(key).localname in ('href', 'src', 'base') and not val.startswith('#'):
                header, _, payload = val.partition(',')
                if tag != 'image' or not re.fullmatch(r'data:image/(png|jpeg|webp|gif);base64', header, re.I):
                    raise ValueError('SVG with external resources is unsupported.')
                with Image.open(io.BytesIO(base64.b64decode(b''.join(payload.encode('ascii').split()), validate=True)),
                                formats=['PNG', 'JPEG', 'WEBP', 'GIF']) as bitmap:
                    bitmap.verify()
        css = ' '.join(list(el.attrib.values()) + (list(el.itertext()) if tag == 'style' else []))
        css = re.sub(r'/\*.*?\*/', '', css, flags=re.S)
        if ('\\' in css or '@import' in css.lower()
                or any(not x.strip(' \t\r\n"\'').startswith('#') for x in re.findall(r'url\s*\((.*?)\)', css, re.I | re.S))):
            raise ValueError('SVG with external resources is unsupported.')
    return root


def converter(name, programs):
    configured = (programs.get(name) or name).strip().strip('"')
    candidates = [configured]
    if os.name == 'nt':
        program_files = Path(os.environ.get('ProgramFiles', 'C:/Program Files'))
        if name == 'inkscape' and configured.lower() in ('inkscape', 'inkscape.exe', 'inkscape.com'):
            candidates.append(str(program_files / 'Inkscape/bin/inkscape.exe'))
        elif name == 'gs' and configured.lower() in ('gs', 'gswin64c', 'gswin64c.exe'):
            # Windows services may not inherit the interactive user's PATH.
            candidates.append('gswin64c')
            versions = (p for p in (program_files/'gs').glob('gs*') if re.fullmatch(r'gs[0-9.]+', p.name))
            for folder in sorted(versions, key=lambda p: tuple(map(int, re.findall(r'\d+', p.name))), reverse=True):
                candidates.append(str(folder/'bin/gswin64c.exe'))
    return next((found for c in candidates if (found := shutil.which(c))), None)


def convert_command(args, output, timeout, data=None):
    try:
        result = subprocess.run(args, cwd=output.parent, input=data, stdin=subprocess.DEVNULL if data is None else None,
                                stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=timeout,
                                creationflags=getattr(subprocess, 'CREATE_NO_WINDOW', 0))
    except (OSError, subprocess.TimeoutExpired) as exc:
        raise Unsupported('Vector converter is unavailable or timed out.') from exc
    if result.returncode or not output.is_file() or not output.stat().st_size:
        raise Unsupported('Vector converter could not export this drawing.')


def metafile_type(head):
    if head.startswith(b'\x01\0\0\0') and head[40:44] == b' EMF':
        return 'emf'
    if head.startswith(b'\xd7\xcd\xc6\x9a') or re.match(rb'^[\x01\x02]\x00\x09\x00\x00[\x01\x03]', head):
        return 'wmf'
    return None


def vector_pdf(path, ext, workdir, programs, preview):
    """Return the original PDF or create a private vector master for all raster views."""
    import pymupdf as fitz
    path = Path(path).resolve()
    if ext == 'pdf':
        return path
    dest = workdir/'vector.pdf'
    timeout = 12 if preview else 60
    with path.open('rb') as stream:
        head = stream.read(1024)
    if ext == 'ai' and head.lstrip().startswith(b'%PDF-'):
        return path
    if ext in PRESENTATIONS:
        if ext == 'pptx':
            with zipfile.ZipFile(path) as archive:
                if 'ppt/presentation.xml' not in archive.namelist():
                    raise ValueError('Invalid PowerPoint presentation.')
        elif not head.startswith(b'\xd0\xcf\x11\xe0\xa1\xb1\x1a\xe1'):
            raise ValueError('Invalid PowerPoint presentation.')
        office = converter('soffice', programs)
        if not office:
            raise ValueError('PowerPoint conversion requires LibreOffice.')
        # Use a private profile per job. Never join a desktop session or use its trusted locations.
        source = workdir / ('vector.' + ext)
        shutil.copyfile(path, source)
        profile = (workdir / 'office').as_uri()
        try:
            convert_command([office, '-env:UserInstallation=' + profile, '--headless', '--norestore',
                             '--convert-to', 'pdf:impress_pdf_Export', '--outdir', str(workdir), str(source)],
                            dest, timeout)
        except Unsupported as exc:
            # Fileman's JPG index may contain only the first few slides.
            raise ValueError('LibreOffice could not export this presentation to PDF.') from exc
    elif ext in ('svg', 'svgz'):
        from lxml import etree
        root = svg_document(path, ext)
        data = etree.tostring(root)
        # Render the visible SVG on screen, including stylesheet selectors and hidden groups.
        rsvg = shutil.which('rsvg-convert')
        ink = converter('inkscape', programs)
        if rsvg or ink:
            args = ([rsvg, '--format=pdf', '--output', str(dest)] if rsvg else
                    [ink, '--pipe', '--export-area-page', '--export-filename=' + str(dest)])
            try:
                convert_command(args, dest, timeout, data)
            except Unsupported as exc:
                # A generic raster fallback may not respect the document's SVG visibility rules.
                raise ValueError('Cannot render the visible SVG artwork.') from exc
        else:
            # MuPDF ignores display and visibility. Only use its fallback for uncomplicated SVGs.
            if any(etree.QName(el).localname not in ('svg', 'g', 'path', 'rect', 'circle', 'ellipse', 'line',
                       'polyline', 'polygon', 'text', 'tspan', 'title', 'desc')
                   or any(key in el.attrib for key in ('style', 'display', 'visibility', 'class', 'mask', 'clip-path', 'filter',
                                                       'requiredFeatures', 'requiredExtensions', 'systemLanguage'))
                   for el in root.iter() if isinstance(el.tag, str)):
                raise ValueError('This SVG requires librsvg or Inkscape.')
            with fitz.open(stream=data, filetype='svg') as svg:
                dest.write_bytes(svg.convert_to_pdf())
    elif ext in ('ai', 'ps', 'eps'):
        if not (head.lstrip().startswith(b'%!') or head.startswith(b'\xc5\xd0\xd3\xc6')):
            raise Unsupported('No PDF or PostScript artwork found.')
        gs = converter('gs', programs)
        if not gs:
            raise Unsupported('PostScript conversion requires Ghostscript.')
        args = [gs, '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE', '-sDEVICE=pdfwrite', '-dAutoRotatePages=/None']
        if ext != 'ps' or b'EPSF' in head.splitlines()[0]:
            args.append('-dEPSCrop')
        convert_command(args + ['-sOutputFile=' + str(dest), '-f', str(path)], dest, timeout)
    elif ext in ('xps', 'oxps'):
        with fitz.open(filename=str(path), filetype='xps') as xps:
            if xps.metadata.get('format') != 'XPS' or not 0 < len(xps) <= MAX_PAGES:
                raise ValueError('Invalid XPS document or page count.')
            dest.write_bytes(xps.convert_to_pdf())
    else:
        ink = converter('inkscape', programs)
        if not ink:
            raise Unsupported('Metafile conversion requires Inkscape.')
        compressed = ext in ('emz', 'wmz')
        with (gzip.open(path, 'rb') if compressed else path.open('rb')) as stream:
            data = stream.read(64 * 1024**2 + 1)
        kind = metafile_type(data[:44])
        if not kind or (not compressed and kind != ext) or len(data) > 64 * 1024**2:
            raise Unsupported('Unsupported Windows metafile.')
        source = workdir/('drawing.' + kind)
        source.write_bytes(data)
        convert_command([ink, str(source), '--export-area-page', '--export-filename=' + str(dest)], dest, timeout)
    return dest


def limit_address_space():
    if os.name == 'posix':
        import resource
        soft, hard = resource.getrlimit(resource.RLIMIT_AS)
        limit = min(x for x in (soft, hard, 3*1024**3) if x >= 0)
        resource.setrlimit(resource.RLIMIT_AS, (limit, hard))


def start_pdf_process():
    # PHP may kill the coordinator on timeout. Its children must stop writing immediately afterwards.
    parent = multiprocessing.parent_process()

    def watch_parent():
        parent.join()
        os._exit(1)

    Thread(target=watch_parent, daemon=True).start()
    limit_address_space()
    install_pdf_fonts()


def worker_count(requested, source_bytes=0):
    cpus = len(os.sched_getaffinity(0)) if hasattr(os, 'sched_getaffinity') else (os.cpu_count() or 1)
    available = None
    if sys.platform.startswith('linux'):
        # Respect container limits even when the host has substantially more resources.
        cgroup = Path('/sys/fs/cgroup')
        try:
            quota, period = (cgroup/'cpu.max').read_text().split()
            if quota != 'max':
                cpus = min(cpus, max(1, int(quota) // int(period)))
        except (OSError, ValueError):
            pass
        try:
            fields = dict(line.split(':', 1) for line in Path('/proc/meminfo').read_text().splitlines())
            available = int(fields['MemAvailable'].split()[0]) * 1024
            if (cgroup/'memory.max').is_file():
                maximum = (cgroup/'memory.max').read_text().strip()
                if maximum != 'max':
                    available = min(available, int(maximum) - int((cgroup/'memory.current').read_text()))
        except (OSError, KeyError, ValueError):
            pass
    elif os.name == 'nt':
        import ctypes

        class MemoryStatus(ctypes.Structure):
            _fields_ = [('length', ctypes.c_uint32), ('load', ctypes.c_uint32),
                        ('total', ctypes.c_uint64), ('available', ctypes.c_uint64), ('rest', ctypes.c_uint64 * 5)]

        status = MemoryStatus()
        status.length = ctypes.sizeof(status)
        if ctypes.windll.kernel32.GlobalMemoryStatusEx(ctypes.byref(status)):
            available = status.available
    count = min(max(1, requested), max(1, cpus - 1))
    if available is not None:
        # Layer variants may briefly hold both the opened PDF and its serialized copy.
        budget = max(768*1024**2, 3*source_bytes + 256*1024**2)
        count = min(count, max(1, (available - 512*1024**2) // budget))
    return count


def reserve_pool(stack, directory, requested, pdf, source_bytes=0):
    # File locks bound additional workers across simultaneous proofs; the OS releases them on exit.
    count = 1
    for index in range(1, worker_count(requested, source_bytes)):
        handle = (directory / f'.proofview-cpu-{index}.lock').open('a+b')
        try:
            if os.name == 'nt':
                import msvcrt
                handle.seek(0)
                msvcrt.locking(handle.fileno(), msvcrt.LK_NBLCK, 1)
            else:
                import fcntl
                fcntl.flock(handle, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except OSError:
            handle.close()
        else:
            stack.callback(handle.close)
            count += 1
    if count == 1:
        return None
    if pdf:
        executor = ProcessPoolExecutor(count, mp_context=multiprocessing.get_context('spawn'), initializer=start_pdf_process)
    else:
        executor = ThreadPoolExecutor(count)
    return stack.enter_context(executor)


def main():
    job = Path(sys.argv[1])
    try:
        request = json.loads(job.read_text(encoding='utf-8'))
        out = Output(job.parent, request.get('previewOnly', False), request.get('textPreview', False))
        paths, ext = request['paths'], request['ext']
        if ext in VECTOR_FORMATS:
            install_pdf_fonts()
        if ext != 'ppf':
            limit_address_space()
        if 'detail' in request:
            return 0 if render_pdf_detail(paths[0], request['detail'], job.parent) else 10
        with ExitStack() as stack:
            if not out.preview_only:
                pdf = ext in VECTOR_FORMATS
                out.open_pool = lru_cache(maxsize=1)(partial(reserve_pool, stack, out.root.parent,
                                                           int(request.get('workers', 8)), pdf,
                                                           os.path.getsize(paths[0]) if pdf else 0))
            render_file(paths, ext, out, job, request.get('node'), request.get('programs', {}))
        return 0
    except Exception as exc:
        (job.parent/'reason.txt').write_text(str(exc)[:220], encoding='utf-8')
        return 65 if isinstance(exc, Unsupported) else 1


def render_file(paths, ext, out, job=None, node=None, programs=None):
    vector_source = None
    if ext in VECTOR_FORMATS:
        original = Path(paths[0]).resolve()
        with TemporaryDirectory(dir=out.root) as scratch:
            pdf = vector_pdf(original, ext, Path(scratch).resolve(), programs or {}, out.preview_only)
            render_pdf(pdf, out)
            if any(view.get('detail', True) for page in out.pages for view in page['views']):
                if pdf == original:
                    vector_source = 'original'
                else:
                    pdf.replace(out.root/'vector-source.pdf')
                    vector_source = 'converted'
    elif ext == 'ppf':
        render_ppf(job, node, out)
    else:
        render_images(paths, out, cad=ext == 'cad-raster')
    if out.preview_only and (out.root/'preview.png').is_file():
        return
    if not out.pages:
        raise ValueError('No displayable pages.')
    from PIL import Image
    extension = raster_format()
    save_raster(Image.new('RGBA', (1, 1)), out.root/f'empty.{extension}')
    manifest = dict(tileSize=TILE, tileFormat=extension, sparse=True, pages=out.pages, vectorSource=vector_source)
    (out.root/'manifest.json').write_text(json.dumps(manifest), encoding='utf-8')


if __name__ == '__main__':
    if sys.argv[1:] in (['--check'], ['--check-all']):
        import pymupdf
        import pikepdf
        from PIL import Image, ImageCms
        from lxml import etree
        if sys.argv[1] == '--check-all':
            # Optional at run time, but the package installer must provide it.
            import pillow_heif
        sys.exit(0)
    if len(sys.argv) == 3 and sys.argv[1] == '--pdf-kind':
        limit_address_space()
        # PHP treats any other exit status (including parse errors) as inconclusive.
        kind = is_text_document(sys.argv[2])
        sys.exit(11 if kind is None else 0 if kind else 10)
    sys.exit(main())
