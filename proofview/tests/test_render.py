"""Regressions for isolated layer visibility, registration and TIFF page selection."""
import base64
import gzip
import importlib.util
import io
import hashlib
import json
import shutil
import struct
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import patch
import zipfile
import zlib
from pathlib import Path

from PIL import Image, ImageCms


spec = importlib.util.spec_from_file_location('proofview_render', Path(__file__).resolve().parents[1] / 'worker/render.py')
render = importlib.util.module_from_spec(spec)
spec.loader.exec_module(render)


class RenderTest(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root = Path(tmp.name)
        self.out = render.Output(self.root)
        self.extension = render.raster_format()

    def pixel(self, view, xy, page=0):
        level = self.out.pages[page]['maxLevel']
        x, y = xy
        with Image.open(self.root / f'{page}/{view}/{level}/{x // 512}_{y // 512}.{self.extension}') as tile:
            return tile.convert('RGBA').getpixel((x % 512, y % 512))

    @unittest.skipUnless(shutil.which('node'), 'PPF requires Node.js')
    def test_ppf_sheet_sides_and_inks(self):
        src = self.root/'source.ppf'
        side = (
            'CIP3BeginPreviewImage\n/CIP3AdmSeparationNames [(Black)(PMS 123 C)(Custom)] def\n'
            '/CIP3PreviewImageWidth 2 def\n/CIP3PreviewImageHeight 1 def\n'
            '/CIP3PreviewImageBitsPerComp 8 def\n/CIP3PreviewImageComponents 1 def\n'
            '/CIP3PreviewImageMatrix [2 0 0 -1 0 1] def\n/CIP3PreviewImageEncoding /ASCIIHexDecode def\n'
            '/CIP3PreviewImageCompression /None def\n'
        ) + ''.join('CIP3BeginSeparation\nCIP3PreviewImage\n' + data + '>\nCIP3EndSeparation\n'
                    for data in ['ff00', '00ff', '8080']) + 'CIP3EndPreviewImage\n'
        src.write_text('%%CIP3-File\nCIP3BeginSheet\nCIP3BeginFront\n' + side +
                       'CIP3EndFront\nCIP3BeginBack\n' + side + 'CIP3EndBack\nCIP3EndSheet\n')
        job = self.root/'input.json'
        job.write_text(json.dumps(dict(ext='ppf', paths=[str(src)], node=shutil.which('node'),
                                       palette={'PMS 123 C': '123456'})))
        subprocess.run([sys.executable, '-I', render.__file__, str(job)], check=True)
        self.out.pages = json.loads((self.root/'manifest.json').read_text())['pages']
        self.assertEqual([(p['sheet'], p['side']) for p in self.out.pages], [(1, 'front'), (1, 'back')])
        self.assertEqual(self.out.pages[0]['omittedInks'], ['Custom'])
        self.assertEqual([(v['name'], v['public']) for v in self.out.pages[0]['views']],
                         [('', True), ('Black', False), ('PMS 123 C', False), ('Custom', False)])
        self.assertEqual(self.pixel(0, (0, 0)), (18, 52, 86, 255))
        self.assertEqual(self.pixel(0, (1, 0)), (0, 0, 0, 255))
        self.assertEqual(self.pixel(3, (1, 0), 1), (128, 128, 128, 255))

    def test_cad_keeps_thin_lines_at_full_resolution(self):
        drawing = self.root/'qcad.png'
        image = Image.new('RGB', (800, 800), 'white')
        for x in range(90, 720):
            image.putpixel((x, 330), (0, 0, 0))
        image.save(drawing, dpi=(300, 300))
        render.render_images([drawing], self.out, cad=True)
        p = self.out.pages[0]
        self.assertEqual((p['width'], p['height'], p['cssWidth']), (662, 33, 662))
        self.assertEqual(self.pixel(0, (16, 16)), (0, 0, 0, 255))
        self.assertEqual(self.pixel(0, (645, 16)), (0, 0, 0, 255))

    def test_pdf_preview_routing(self):
        import pymupdf as fitz
        logo = self.root / 'logo.png'
        Image.new('RGB', (180, 100), 'navy').save(logo)
        for case, standard in [('text', True), ('letterhead', True), ('scan', False), ('ocr', False),
                               ('vector', False), ('photo', False), ('layers', False), ('mixed', False),
                               ('outlines', False), ('tiled scan', False), ('die line', False),
                               ('short label', False), ('ocr producer', False)]:
            with self.subTest(case=case), fitz.open() as pdf:
                page = pdf.new_page(width=400, height=600)
                if case not in ('scan', 'outlines', 'tiled scan', 'short label'):
                    page.insert_textbox((30, 80, 370, 500), 'Terms of the contract and delivery schedule.\n' * 12,
                                        render_mode=3 if case == 'ocr' else 0)
                if case == 'letterhead':
                    page.draw_rect(page.rect, color=None, fill=(1, 1, 1), overlay=False)
                    page.insert_image((20, 20, 90, 55), filename=logo)
                    for i in range(18):
                        page.draw_line((25, 240 + i * 12), (370, 240 + i * 12))
                    for x in range(92, 120):
                        page.draw_circle((x, 530), 10)
                    page.set_rotation(90)
                    pdf.new_page()
                elif case == 'scan':
                    page.insert_image(page.rect, filename=logo, keep_proportion=False)
                elif case == 'tiled scan':
                    for y in range(0, 600, 60):
                        page.insert_image((0, y, 400, y + 60), filename=logo, keep_proportion=False)
                elif case in ('vector', 'outlines'):
                    page.draw_circle((200, 300), 150)
                elif case == 'die line':
                    page.draw_polyline([(30, 50), (230, 50), (230, 90), (345, 90), (345, 510), (30, 510)])
                elif case == 'short label':
                    page.insert_text((60, 150), '250 mm')
                    page.draw_rect((30, 50, 320, 500))
                elif case == 'ocr producer':
                    pdf.set_metadata({'producer': 'ABBYY FineReader'})
                elif case in ('mixed', 'photo'):
                    if case == 'mixed':
                        for _ in range(8):
                            page = pdf.new_page(width=400, height=600)
                    page.insert_image((20, 30, 370, 430), filename=logo)
                elif case == 'layers':
                    pdf.add_ocg('Cut', on=False)
                path = self.root / (case + '.pdf')
                pdf.save(path)
                self.assertEqual(render.is_text_document(path), standard)

    def test_text_document_and_slide_layouts(self):
        import pymupdf as fitz
        for width, height, count, creator, standard in [
                (960, 540, 2, '', False), (720, 540, 2, '', False), (720, 450, 2, '', False),
                (595, 842, 2, 'Microsoft PowerPoint', False), (842, 595, 2, '', True),
                (960, 540, 1, 'Microsoft PowerPoint', False), (595, 842, 1, 'Microsoft Word', True),
                (595, 842, render.MAX_PAGES + 1, 'Writer', None), (960, 540, 1, '', True)]:
            with self.subTest(width=width, height=height, creator=creator, count=count), fitz.open() as pdf:
                pdf.set_metadata({'creator': creator})
                for i in range(count):
                    pdf.new_page(width=width, height=height).insert_text((20, 30), f'Title {i}')
                path = self.root/'slides.pdf'
                pdf.save(path)
                self.assertEqual(render.is_text_document(path), standard)

    def test_powerpoint_slides(self):
        import pymupdf as fitz
        office = shutil.which('soffice') or shutil.which('C:/Program Files/LibreOffice/program/soffice.exe')
        if not office:
            self.skipTest('Needs LibreOffice Impress')
        # Produce both PowerPoint formats from the same tiny, editable presentation.
        original = self.root/'deck.fodp'
        slides = ''.join(f'<draw:page draw:name="{title}"><draw:frame svg:x="2cm" svg:y="2cm" '
                         f'svg:width="10cm" svg:height="3cm"><draw:text-box><text:p>{title}</text:p>'
                         '</draw:text-box></draw:frame></draw:page>' for title in ('First', 'Second'))
        original.write_text('<?xml version="1.0" encoding="UTF-8"?>\n'
                            '<office:document xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0" '
                            'xmlns:draw="urn:oasis:names:tc:opendocument:xmlns:drawing:1.0" '
                            'xmlns:svg="urn:oasis:names:tc:opendocument:xmlns:svg-compatible:1.0" '
                            'xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0" '
                            'office:version="1.2" office:mimetype="application/vnd.oasis.opendocument.presentation">'
                            '<office:body><office:presentation>' + slides +
                            '</office:presentation></office:body></office:document>', encoding='utf-8')
        for ext in ('ppt', 'pptx'):
            with self.subTest(ext=ext), patch.object(render, 'tile_scale', return_value=0.5):
                root = self.root/ext
                root.mkdir()
                render.convert_command([office, '-env:UserInstallation=' + (self.root/'profile').as_uri(),
                                        '--headless', '--convert-to', ext, '--outdir', str(root), str(original)],
                                       root/('deck.' + ext), 60)
                path = (root/('deck.' + ext)).rename(root/'source')
                render.render_file([path], ext, render.Output(root), programs={'soffice': office})
                manifest = json.loads((root/'manifest.json').read_text())
                self.assertEqual(len(manifest['pages']), 2)
                self.assertEqual(manifest['vectorSource'], 'converted')
                with fitz.open(root/'vector-source.pdf') as doc:
                    self.assertEqual([page.get_text().strip() for page in doc], ['First', 'Second'])

    def test_pdf_hidden_and_visible_groups(self):
        import pymupdf
        path = self.root / 'sample.pdf'
        with pymupdf.open() as pdf:
            visible = pdf.add_ocg('Ink', on=True)
            hidden = pdf.add_ocg('Internal', on=False)
            page = pdf.new_page(width=150, height=20)
            page.draw_rect((0, 0, 120, 20), color=None, fill=(0, 1, 0), oc=visible)
            page.draw_rect((130, 0, 150, 20), color=None, fill=(1, 0, 0), oc=hidden)
            pdf.save(path)
        render.render_pdf(path, self.out)
        views = self.out.pages[0]['views']
        self.assertEqual([(v['name'], v['public']) for v in views], [('', True), ('Ink', True), ('Internal', False)])
        for x in (511, 512):
            self.assertEqual(self.pixel(1, (x, 20)), (0, 255, 0, 255))
        self.assertEqual(self.pixel(0, (735, 20))[3], 0)
        self.assertEqual(self.pixel(2, (735, 20)), (255, 0, 0, 255))

    def test_pdf_group_left_out_of_order_is_not_presented(self):
        import pikepdf
        import pymupdf
        path = self.root / 'unlisted.pdf'
        with pymupdf.open() as pdf:
            paper = pdf.add_ocg('Paper', on=True)
            ink = pdf.add_ocg('Print', on=True)
            page = pdf.new_page(width=150, height=20)
            page.draw_rect(page.rect, color=None, fill=(1, 1, 0), oc=paper)
            page.draw_rect((0, 0, 120, 20), color=None, fill=(0, 1, 0), oc=ink)
            pdf.save(path)
        with pikepdf.open(path, allow_overwriting_input=True) as meta:
            props = meta.Root.OCProperties
            props.D.Order = pikepdf.Array([group for group in props.OCGs if str(group.Name) == 'Print'])
            meta.save(path)
        render.render_pdf(path, self.out)
        self.assertEqual([v['name'] for v in self.out.pages[0]['views']], ['', 'Print'])
        # The paper still shows in the composite view.
        self.assertEqual(self.pixel(0, (735, 20)), (255, 255, 0, 255))
        with self.assertRaisesRegex(ValueError, 'Unknown layer'):
            render.render_pdf_detail(path, dict(page=0, layer='Paper', occurrence=0, shared=False, size=[150, 20], box=[0, 0, 10, 10]), self.root)

    def test_jpeg_gain_map_and_independent_mpo_frame(self):
        photo = Image.new('RGB', (32, 24), 'white')
        profile = ImageCms.ImageCmsProfile(ImageCms.createProfile('sRGB')).tobytes()
        gain = Image.new('L', (16, 12), 64)
        xmp = (b'http://ns.adobe.com/xap/1.0/\0'
               b'<apdi:AuxiliaryImageType xmlns:apdi="http://ns.apple.com/pixeldatainfo/1.0/">'
               b'urn:com:apple:photo:2020:aux:hdrgainmap</apdi:AuxiliaryImageType>')
        gain.encoderinfo = {'extra': b'\xff\xe1' + (len(xmp) + 2).to_bytes(2, 'big') + xmp, 'icc_profile': None}
        other = Image.new('L', (32, 24), 128)
        other.encoderinfo = {'icc_profile': None}
        hdr = self.root / 'hdr.jpeg'
        pair = self.root / 'pair.jpeg'
        photo.save(hdr, 'MPO', save_all=True, append_images=[gain], icc_profile=profile)
        photo.save(pair, 'MPO', save_all=True, append_images=[other], icc_profile=profile)

        render.render_images([hdr], self.out)
        self.assertEqual(len(self.out.pages), 1)
        self.assertEqual(self.pixel(0, (0, 0)), (255, 255, 255, 255))
        render.render_images([pair], self.out)
        self.assertEqual(len(self.out.pages), 3)
        self.assertEqual(self.pixel(0, (0, 0), page=2), (128, 128, 128, 255))

    def test_tiff_pages(self):
        path = self.root / 'pages.tiff'
        cyan = Image.new('CMYK', (18, 9), (255, 0, 0, 0))
        yellow = Image.new('CMYK', (18, 9), (0, 0, 255, 0))
        cyan.save(path, save_all=True, append_images=[yellow], dpi=(300, 300))
        render.render_images([path], self.out)
        self.assertEqual(len(self.out.pages), 2)
        self.assertAlmostEqual(self.out.pages[0]['cssWidth'], 18 * 96 / 300)
        self.assertEqual(self.pixel(0, (5, 3)), (0, 255, 255, 255))
        self.assertEqual(self.pixel(0, (5, 3), page=1), (255, 255, 0, 255))

    def test_pdf_with_common_background(self):
        import pymupdf
        path = self.root / 'background.pdf'
        with pymupdf.open() as pdf:
            group = pdf.add_ocg('Artwork')
            page = pdf.new_page(width=20, height=20)
            page.draw_rect(page.rect, color=None, fill=(1, 1, 1))
            page.draw_rect((0, 0, 5, 5), color=None, fill=(1, 0, 0), oc=group)
            pdf.save(path)
        render.render_pdf(path, self.out)
        self.assertEqual(self.pixel(0, (60, 60)), (255, 255, 255, 255))
        self.assertEqual(self.pixel(1, (60, 60))[3], 0)
        self.assertEqual(self.pixel(1, (10, 10)), (255, 0, 0, 255))

    def test_text_preview_fits_reading_width_and_caps_long_pages(self):
        import pymupdf as fitz
        for height, expected in [(842, (1600, 2265)), (3000, (476, 2400))]:
            with self.subTest(height=height), fitz.open() as pdf:
                path = self.root / f'letter-{height}.pdf'
                pdf.new_page(width=595, height=height).insert_text((40, 50), 'Letter to the customer')
                pdf.save(path)
                render.render_pdf(path, render.Output(self.root, preview_only=True, text_preview=True))
                with Image.open(self.root / 'preview.png') as img:
                    self.assertEqual(img.size, expected)
                    self.assertIsNotNone(img.getbbox())
        self.assertFalse((self.root / '0').exists())

    def test_pdf_preview_uses_first_page_and_default_visibility(self):
        import pymupdf
        path = self.root / 'preview-source.pdf'
        with pymupdf.open() as pdf:
            hidden = pdf.add_ocg('Internal', on=False)
            first = pdf.new_page(width=1600, height=800)
            first.draw_rect(first.rect, color=None, fill=(1, 0, 0))
            first.draw_rect(first.rect, color=None, fill=(0, 1, 0), oc=hidden)
            pdf.new_page(width=60, height=60)
            pdf.save(path)
        render.render_pdf(path, render.Output(self.root, preview_only=True))
        with Image.open(self.root / 'preview.png') as img:
            self.assertEqual(img.size, (900, 450))
            self.assertEqual(img.convert('RGB').getpixel((450, 225)), (255, 0, 0))
        self.assertFalse((self.root / '0').exists())

    def test_detail_matches_rotated_crop_and_isolates_duplicate_layer_names(self):
        import pymupdf as fitz
        path = self.root / 'detail.pdf'
        with fitz.open() as pdf:
            ink = pdf.add_ocg('Ink', on=True)
            private = pdf.add_ocg('Ink', on=False)
            page = pdf.new_page(width=100, height=60)
            page.draw_rect(page.rect, color=None, fill=(1, 1, 1))
            page.draw_rect((12, 12, 20, 20), color=None, fill=(0, 1, 0), oc=ink)
            page.draw_rect((14, 14, 18, 18), color=None, fill=(1, 0, 0), oc=private)
            page.set_rotation(90)
            pdf.save(path)
        # Whole pixels at 1200 dpi, so the reference pixmap needs no rounding.
        req = dict(page=0, layer=None, occurrence=0, shared=True, size=[60, 100], box=[36, 9, 51, 24])
        self.assertTrue(render.render_pdf_detail(path, req, self.root))
        with Image.open(self.root/f'detail.{self.extension}') as crop:
            with fitz.open(path) as pdf:
                ref = pdf[0].get_pixmap(matrix=fitz.Matrix(1200/72, 1200/72), clip=fitz.Rect(req['box']), alpha=True)
                self.assertEqual(crop.convert('RGBA').tobytes(), ref.samples)
        req['layer'] = 'Ink'
        self.assertTrue(render.render_pdf_detail(path, req, self.root))
        with Image.open(self.root/f'detail.{self.extension}') as crop:
            self.assertEqual(crop.getpixel((1, 1))[3], 0)
            self.assertEqual(crop.getpixel((130, 130)), (0, 255, 0, 255))
        req['occurrence'] = 1
        with self.assertRaisesRegex(ValueError, 'private'):
            render.render_pdf_detail(path, req, self.root)
        req['thin'] = True
        with self.assertRaisesRegex(ValueError, 'private'):
            render.render_pdf_detail(path, req, self.root)
        req['shared'] = False
        self.assertTrue(render.render_pdf_detail(path, req, self.root))
        with Image.open(self.root/f'detail.{self.extension}') as crop:
            self.assertEqual(crop.getpixel((130, 130)), (255, 0, 0, 255))
            self.assertEqual(crop.getpixel((80, 80))[3], 0)
            self.assertEqual(crop.getpixel((1, 1))[3], 0)

    def test_detail_lands_on_the_tile_pixels(self):
        import pymupdf as fitz
        path = self.root / 'edges.pdf'
        # The pyramid rounds 534.1 x 320.1 tile pixels up to 535 x 321.
        width, height = 534.1 * 72 / 384, 320.1 * 72 / 384
        with fitz.open() as pdf:
            page = pdf.new_page(width=width, height=height)
            page.draw_rect((90, 30, width, height), color=None, fill=(0, 0, 0))
            pdf.save(path)
        render.render_pdf(path, self.out)
        info = self.out.pages[0]
        self.assertEqual((info['width'], info['height']), (535, 321))
        self.assertEqual(self.pixel(0, (479, 200)), (0, 0, 0, 0))
        self.assertEqual(self.pixel(0, (480, 200)), (0, 0, 0, 255))
        self.assertEqual(self.pixel(0, (500, 159)), (0, 0, 0, 0))
        self.assertEqual(self.pixel(0, (500, 160)), (0, 0, 0, 255))
        for outline in (False, True):
            with self.subTest(outline=outline):
                req = dict(page=0, layer=None, shared=True, size=[535, 321], box=[470, 150, 500, 170],
                           outline=outline, screenWidth=30)
                self.assertTrue(render.render_pdf_detail(path, req, self.root))
                # The outlines draw a 72% gray inside edge over the black fill, without antialiasing.
                full, delta = (0.72, 0.6) if outline else (1, 0.3)
                with Image.open(self.root/f'detail.{self.extension}') as crop:
                    crop = crop.convert('RGBA')
                    values = [min(1, a * (255 - r) / 255 ** 2 / full) for r, g, b, a in crop.getdata()]
                ink = [values[i::crop.width] for i in range(crop.width)]
                # The edges sit at tile pixels 480 and 160 of the box 470..500 x 150..170.
                self.assertAlmostEqual(sum(ink[-1]), crop.height / 2, delta=delta)
                self.assertAlmostEqual(sum(column[-1] for column in ink), crop.width * 2 / 3, delta=delta)

    def test_thin_lines_keep_geometry_and_scale_shared_pens_once(self):
        import pikepdf as p
        import pymupdf as fitz
        path = self.root / 'pens.pdf'
        with p.Pdf.new() as pdf:
            page = pdf.add_blank_page(page_size=(40, 40))
            pens = pdf.make_indirect(p.Dictionary(Pen=p.Dictionary(LW=5)))
            form = pdf.make_stream(b'/Pen gs 0 16 m 30 16 l S')
            form.Type, form.Subtype = p.Name.XObject, p.Name.Form
            form.BBox = [0, 0, 40, 40]
            form.Resources = p.Dictionary(ExtGState=pens)
            page.Resources = p.Dictionary(ExtGState=pens, XObject=p.Dictionary(Fm=form))
            page.Contents = pdf.make_stream(b'0 4 m 30 4 l S 3 w 0 8 m 30 8 l S '
                                            b'/Pen gs 0 12 m 30 12 l S /Fm Do 0 0 3 3 re f')
            pdf.save(path)
        before = path.read_bytes()
        with fitz.open(path) as original, render.thin_line_pdf(path, 0) as thin:
            paths = original[0].get_cdrawings()
            adjusted = thin[0].get_cdrawings()
            self.assertEqual([mark['items'] for mark in adjusted], [mark['items'] for mark in paths])
            self.assertEqual([mark['width'] for mark in paths if mark['type'] == 's'], [1, 3, 5, 5])
            for a, b in zip(adjusted, paths):
                if b['type'] == 's':
                    self.assertAlmostEqual(a['width'], b['width']/5)
                else:
                    self.assertEqual(a['fill'], b['fill'])
        self.assertEqual(path.read_bytes(), before)

    def test_white_logo_on_white_sheet_and_hidden_paint(self):
        import pymupdf as fitz
        path = self.root/'white.pdf'
        with fitz.open() as pdf:
            private = pdf.add_ocg('Internal', on=False)
            page = pdf.new_page(width=200, height=100)
            white = (1, 1, 1)
            page.draw_rect(page.rect, color=None, fill=white)
            page.draw_circle((40, 35), 15, color=None, fill=white)
            page.insert_text((75, 43), 'Logo', fontsize=24, color=white)
            page.insert_text((15, 80), 'OCR', fontsize=22, render_mode=3)
            page.draw_rect((85, 65, 110, 82), color=None, fill=white, oc=private)
            page.draw_rect((135, 65, 155, 82), color=None, fill=white, fill_opacity=0)
            pdf.save(path)
        request = dict(page=0, layer=None, shared=True, size=[800, 400], box=[0, 0, 800, 400],
                       outline=True, thin=True, screenWidth=200)
        with fitz.open(path) as pdf:
            self.assertEqual(set(pdf[0].get_pixmap().samples), {255})
        self.assertTrue(render.render_pdf_detail(path, request, self.root))
        with Image.open(self.root/f'detail.{self.extension}') as image:
            scale = image.width/200
            def darkest(box):
                return image.convert('L').crop(tuple(round(v*scale) for v in box)).getextrema()[0]
            self.assertLess(darkest((20, 15, 60, 55)), 160)
            self.assertLess(darkest((70, 10, 145, 50)), 160)
            self.assertEqual(darkest((12, 57, 160, 88)), 255)
        request.update(layer='Internal', occurrence=0)
        with self.assertRaisesRegex(ValueError, 'private|cannot be isolated'):
            render.render_pdf_detail(path, request, self.root)

    def test_white_spot_ink_with_soft_mask(self):
        import pikepdf as p
        import pymupdf as fitz
        path = self.root/'white-ink.pdf'
        with p.Pdf.new() as pdf:
            page = pdf.add_blank_page(page_size=(120, 80))
            mask = pdf.make_stream(b'0 g 0 0 120 80 re f 1 g 22 17 58 45 re f')
            mask.update(p.Dictionary(Type=p.Name.XObject, Subtype=p.Name.Form, BBox=[0, 0, 120, 80],
                                     Group=p.Dictionary(S=p.Name.Transparency, CS=p.Name.DeviceGray),
                                     Resources=p.Dictionary()))
            tint = p.Dictionary(FunctionType=2, Domain=[0, 1], C0=[0, 0, 0, 0], C1=[0, 0, 0, 0], N=1)
            page.Resources = p.Dictionary(
                ColorSpace=p.Dictionary(Ink=[p.Name.Separation, p.Name('/White'), p.Name.DeviceCMYK, tint]),
                ExtGState=p.Dictionary(G=p.Dictionary(SMask=p.Dictionary(S=p.Name.Luminosity, G=mask))))
            page.Contents = pdf.make_stream(b'1 g 0 0 120 80 re f q /G gs /Ink cs 1 scn 10 26 98 24 re f Q')
            pdf.save(path)
        with fitz.open(path) as pdf:
            pm = render.outlined_pixmap(pdf[0], pdf[0].rect, fitz.Matrix(2, 2), 2)
            self.assertLess(pm.pixel(100, 61)[0], 160)
            # The masked half of the spot shape and the mask's own boundary get no outline.
            self.assertEqual(pm.pixel(30, 61), (255, 255, 255, 255))
            self.assertEqual(pm.pixel(45, 80), (255, 255, 255, 255))

    def test_outlines_respect_clip_holes_occlusion_and_existing_strokes(self):
        import pikepdf as p
        import pymupdf as fitz
        path = self.root/'clipped.pdf'
        with p.Pdf.new() as pdf:
            page = pdf.add_blank_page(page_size=(120, 100))
            page.Contents = pdf.make_stream(b'q 10 10 50 80 re W n 1 g 20 20 80 60 re 30 30 20 40 re f* Q '
                b'1 g 0 0 1 RG 0.1 w 80 20 25 25 re B 0 g 14 67 38 20 re f')
            pdf.save(path)
        with fitz.open(path) as doc:
            page = doc[0]
            original = page.get_pixmap(matrix=fitz.Matrix(2, 2), alpha=True)
            result = render.outlined_pixmap(page, page.rect, fitz.Matrix(2, 2), 2)
            def region(pm, box):
                return Image.frombytes('RGBA', (pm.width, pm.height), pm.samples).crop(box).tobytes()
            for box in [(130, 15, 150, 195), (65, 75, 90, 130), (45, 37, 98, 56), (150, 95, 220, 170)]:
                self.assertEqual(region(original, box), region(result, box))
            self.assertNotEqual(region(original, (37, 92, 48, 108)), region(result, (37, 92, 48, 108)))

    def test_detail_skips_scan_ocr_and_raster_only_part_of_mixed_page(self):
        import pymupdf as fitz
        path = self.root / 'scan.pdf'
        with fitz.open() as pdf:
            page = pdf.new_page(width=160, height=90)
            page.draw_rect(page.rect, color=None, fill=(1, 1, 1))
            photo = fitz.Pixmap(fitz.csRGB, fitz.IRect(0, 0, 50, 50), False)
            photo.clear_with(70)
            page.insert_image((0, 0, 80, 80), pixmap=photo)
            page.insert_text((4, 20), 'OCR', render_mode=3)
            self.assertFalse(render.has_vector_detail(page))
            page.insert_text((100, 25), 'Vector')
            pdf.save(path)
        req = dict(page=0, layer=None, size=[160, 90], box=[1, 1, 70, 70])
        self.assertFalse(render.render_pdf_detail(path, req, self.root))
        self.assertFalse((self.root/f'detail.{self.extension}').exists())
        req['box'] = [90, 1, 150, 40]
        self.assertTrue(render.render_pdf_detail(path, req, self.root))

    @unittest.skipUnless(shutil.which('rsvg-convert') or render.converter('inkscape', {}), 'Needs an SVG converter')
    def test_svg_visibility_and_thin_detail_share_the_same_geometry(self):
        drawing = b'''<svg xmlns="http://www.w3.org/2000/svg" width="100" height="50">
            <style>.private { display:none }</style>
            <path d="M5 25 H95" stroke="blue" stroke-width="8"/>
            <g class="private"><rect width="100" height="50" fill="red"/></g></svg>'''
        for ext, data in [('svg', drawing), ('svgz', gzip.compress(drawing))]:
            with self.subTest(ext=ext):
                root = self.root/ext
                root.mkdir()
                path = root/'source'
                path.write_bytes(data)
                render.render_file([path], ext, render.Output(root, True))
                with Image.open(root/'preview.png') as preview:
                    self.assertEqual(preview.getpixel((450, 225)), (0, 0, 255, 255))
                    self.assertEqual(preview.getpixel((450, 10))[3], 0)
                self.assertFalse((root/'vector-source.pdf').exists())
                out = render.Output(root)
                render.render_file([path], ext, out)
                manifest = json.loads((root/'manifest.json').read_text())
                self.assertEqual(manifest['vectorSource'], 'converted')
                page = manifest['pages'][0]
                w, h = page['width'], page['height']
                request = dict(page=0, layer=None, size=[w, h], box=[w//4, h//4, 3*w//4, 3*h//4], shared=True)
                ink = []
                for thin in (False, True):
                    request['thin'] = thin
                    self.assertTrue(render.render_pdf_detail(root/'vector-source.pdf', request, root))
                    with Image.open(root/f'detail.{self.extension}') as crop:
                        self.assertEqual(crop.getpixel((crop.width//2, crop.height//2)), (0, 0, 255, 255))
                        ink.append(sum(crop.getpixel((crop.width//2, y))[3] > 127 for y in range(crop.height)))
                self.assertAlmostEqual(ink[0]/ink[1], 5, delta=0.5)

    def test_svg_checks_embedded_resources_and_skips_bitmap_detail(self):
        buf = io.BytesIO()
        Image.new('RGB', (8, 8), 'red').save(buf, format='PNG')
        path = self.root/'svg-source'
        template = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="80" height="80"><image width="80" height="80" xlink:href="{}"/></svg>'
        path.write_text(template.format('file:///external.png'))
        with self.assertRaisesRegex(ValueError, 'external resources'):
            render.render_file([path], 'svg', self.out)
        if shutil.which('rsvg-convert') or render.converter('inkscape', {}):
            path.write_text(template.format('data:image/png;base64,' + base64.b64encode(buf.getvalue()).decode()))
            render.render_file([path], 'svg', self.out)
            self.assertIsNone(json.loads((self.root/'manifest.json').read_text())['vectorSource'])
            self.assertFalse((self.root/'vector-source.pdf').exists())

    def test_svg_line_art_over_pillow_limit(self):
        # Line art of a working sheet at 1200 dpi: verify() reads no pixels, only the viewer's own limit applies
        def chunk(kind, data):
            return struct.pack('>I', len(data)) + kind + data + struct.pack('>I', zlib.crc32(kind + data))

        row = b'\0' * (1 + 16000 // 8)
        png = (b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', 16000, 12000, 1, 0, 0, 0, 0))
               + chunk(b'IDAT', zlib.compress(row * 12000, 1)) + chunk(b'IEND', b''))
        path = self.root/'line-art.svg'
        path.write_text('<svg xmlns="http://www.w3.org/2000/svg" width="80" height="60"><image width="80" height="60" '
                        'href="data:image/png;base64,' + base64.b64encode(png).decode() + '"/></svg>')
        render.svg_document(path, 'svg')
        with patch.object(render, 'MAX_OUTPUT_PIXELS', 100_000_000), self.assertRaises(Image.DecompressionBombWarning):
            render.svg_document(path, 'svg')

    @unittest.skipUnless(render.converter('gs', {}), 'Needs Ghostscript')
    def test_eps_and_legacy_ai_use_print_bounds_for_detail(self):
        import pymupdf as fitz
        path = self.root/'source'
        path.write_bytes(b'%!PS-Adobe-3.0 EPSF-3.0\n%%BoundingBox: 20 30 100 70\n'
                         b'/Helvetica findfont 8 scalefont setfont 30 40 moveto (Proof) show\n'
                         b'2 setlinewidth 25 50 moveto 95 50 lineto stroke showpage\n%%EOF\n')
        for ext in ('ai', 'eps', 'ps'):
            with self.subTest(ext=ext):
                root = self.root/ext
                root.mkdir()
                render.render_file([path], ext, render.Output(root))
                with fitz.open(root/'vector-source.pdf') as doc:
                    self.assertEqual(doc[0].rect, fitz.Rect(0, 0, 80, 40))
                    self.assertIn('Proof', doc[0].get_text())
                self.assertTrue(render.render_pdf_detail(root/'vector-source.pdf',
                    dict(page=0, layer=None, size=[80, 40], box=[5, 10, 70, 30], shared=True), root))

    def test_xps_variants(self):
        for ext, ns in [('xps', 'http://schemas.microsoft.com/xps/2005/06'),
                        ('oxps', 'http://schemas.openxps.org/oxps/v1.0')]:
            with self.subTest(ext=ext):
                root = self.root/ext
                root.mkdir()
                path = root/'source'
                with zipfile.ZipFile(path, 'w') as archive:
                    archive.writestr('_rels/.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                        f'<Relationship Id="R1" Type="{ns}/fixedrepresentation" Target="/seq.fdseq"/></Relationships>')
                    archive.writestr('seq.fdseq', f'<FixedDocumentSequence xmlns="{ns}">'
                        '<DocumentReference Source="/doc.fdoc"/></FixedDocumentSequence>')
                    archive.writestr('doc.fdoc', f'<FixedDocument xmlns="{ns}"><PageContent Source="/drawing.fpage"/></FixedDocument>')
                    archive.writestr('drawing.fpage', f'<FixedPage xmlns="{ns}" Width="160" Height="80" xml:lang="en">'
                        '<Path Stroke="#ff0000" StrokeThickness="4" Data="M 10,40 L 150,40"/></FixedPage>')
                out = render.Output(root)
                render.render_file([path], ext, out)
                self.assertEqual((out.pages[0]['width'], out.pages[0]['height']), (640, 320))
                self.assertTrue(render.render_pdf_detail(root/'vector-source.pdf',
                    dict(page=0, layer=None, size=[640, 320], box=[200, 80, 440, 240], shared=True), root))

    def test_pdf_compatible_ai_keeps_original_layers(self):
        import pymupdf as fitz
        path = self.root/'source'
        with fitz.open() as pdf:
            ink = pdf.add_ocg('Ink', on=True)
            private = pdf.add_ocg('Internal', on=False)
            page = pdf.new_page(width=80, height=40)
            page.draw_line((5, 10), (70, 10), oc=ink)
            page.draw_line((5, 30), (70, 30), oc=private)
            pdf.save(path)
        render.render_file([path], 'ai', self.out)
        manifest = json.loads((self.root/'manifest.json').read_text())
        self.assertEqual(manifest['vectorSource'], 'original')
        self.assertFalse((self.root/'vector-source.pdf').exists())
        self.assertEqual([(v['name'], v['public']) for v in manifest['pages'][0]['views']],
                         [('', True), ('Ink', True), ('Internal', False)])

    def test_sparse_tiles_keep_ink_on_outer_edge(self):
        img = Image.new('RGBA', (1025, 513))
        img.putpixel((1024, 512), (0, 255, 0, 255))
        root = self.root / 'pyramid'
        empty = render.pyramid(root, *img.size, img.crop)
        self.assertIn(0, empty[11])
        self.assertNotIn(5, empty[11])
        self.assertFalse((root/f'11/0_0.{self.extension}').exists())
        with Image.open(root/f'11/2_1.{self.extension}') as tile:
            self.assertEqual(tile.convert('RGBA').getpixel((0, 0)), (0, 255, 0, 255))
        self.assertTrue((root/f'10/1_0.{self.extension}').is_file())

    def test_lossless_tiles_preserve_rgb_and_alpha_with_png_fallback(self):
        image = Image.new('RGBA', (256, 64))
        image.putdata([(x, (x * y) % 256, y, (x + y) % 256)
                       for y in range(image.height) for x in range(image.width)])
        source = self.root / 'ink.png'
        image.save(source)
        for extension in {self.extension, 'png'}:
            with self.subTest(extension=extension), patch.object(render, 'raster_format', return_value=extension):
                root = self.root / extension
                root.mkdir()
                render.render_file([source], 'png', render.Output(root))
                manifest = json.loads((root/'manifest.json').read_text())
                self.assertEqual(manifest['tileFormat'], extension)
                level = manifest['pages'][0]['maxLevel']
                with Image.open(root/f'0/0/{level}/0_0.{extension}') as tile:
                    self.assertEqual(tile.format.lower(), extension)
                    self.assertEqual(tile.convert('RGBA').tobytes(), image.tobytes())
                with Image.open(root/f'empty.{extension}') as empty:
                    self.assertEqual(empty.convert('RGBA').getpixel((0, 0))[3], 0)

    def test_parallel_pdf_and_tiff_match_serial(self):
        import pymupdf

        # Cross two block boundaries, including the clipped lower-right subtree.
        pdf_path = self.root / 'parallel.pdf'
        with pymupdf.open() as doc:
            ink = doc.add_ocg('Ink')
            hidden = doc.add_ocg('Internal', on=False)
            page = doc.new_page(width=798, height=391)
            page.draw_rect(page.rect, color=None, fill=(1, 1, 1))
            page.draw_line((4, 3), (790, 380), color=(0, 1, 0), width=2, oc=ink)
            page.draw_rect((380, 180, 795, 390), color=None, fill=(1, 0, 0), oc=hidden)
            doc.save(pdf_path)
        tiff_path = self.root / 'parallel.tiff'
        image = Image.new('RGBA', (4101, 2055))
        image.paste((125, 24, 16, 80), (2040, 2040, 4098, 2054))
        image.save(tiff_path, compression='tiff_deflate')

        for path in (pdf_path, tiff_path):
            with self.subTest(path=path.name):
                snapshots = []
                for workers in (1, 3):
                    root = self.root / f'{path.suffix}-{workers}'
                    root.mkdir()
                    request = root / 'input.json'
                    request.write_text(json.dumps(dict(ext=path.suffix[1:], paths=[str(path)], workers=workers)))
                    completed = subprocess.run([sys.executable, '-I', render.__file__, str(request)], timeout=90)
                    self.assertEqual(completed.returncode, 0)
                    snapshots.append((json.loads((root/'manifest.json').read_text()),
                                      {p.relative_to(root): hashlib.sha256(p.read_bytes()).digest() for p in root.rglob(f'*.{self.extension}')}))
                self.assertEqual(snapshots[0], snapshots[1])

    def test_photoshop_tiff(self):
        import numpy as np
        import psdtags as ps
        from PIL.TiffImagePlugin import ImageFileDirectory_v2
        layers = []
        for name, flags, channels in [('Cyan', 0, (0, 255, 255, 255, 128)), ('Hidden', 2, (255, 0, 255, 255, 255))]:
            bands = [ps.PsdChannel(ps.PsdChannelId(i), data=np.full((2, 4), value, np.uint8))
                     for i, value in zip((0, 1, 2, 3, -1), channels)]
            layers.append(ps.PsdLayer(name=name, channels=bands, rectangle=ps.PsdRectangle(3, 5, 5, 9),
                                      flags=ps.PsdLayerFlag(flags)))
        tag = ps.TiffImageSourceData(ps.PsdFormat.BE32BIT, ps.PsdLayers(ps.PsdKey.LAYER, layers), ps.PsdUserMask())
        tags = ImageFileDirectory_v2()
        tags[37724] = tag.tobytes()
        path = self.root / 'layers.tif'
        Image.new('CMYK', (15, 10), (0, 0, 0, 0)).save(path, tiffinfo=tags)
        render.render_images([path], self.out)
        self.assertEqual([(v['name'], v['public']) for v in self.out.pages[0]['views']],
                         [('', True), ('Cyan', True), ('Hidden', False)])
        self.assertEqual(self.pixel(1, (5, 3)), (0, 255, 255, 128))
        self.assertEqual(self.pixel(1, (4, 3))[3], 0)


if __name__ == '__main__':
    unittest.main()
