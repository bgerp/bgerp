/* Read the embedded CIP3 rasters as data. No PostScript interpreter is needed. */
const filemanPpf = (() => {
    function check(condition) {
        if (!condition) throw new Error('Invalid or unsupported CIP3 preview');
    }

    function unpackRuns(bytes, start, end, output) {
        let pos = start, written = 0;
        while (pos < end) {
            const code = bytes[pos++];
            if (code === 128) {
                check(written === output.length);
                return pos;
            }
            const literal = code < 128;
            const count = literal ? code + 1 : 257 - code;
            check(pos + (literal ? count : 1) <= end && written + count <= output.length);
            if (literal) {
                output.set(bytes.subarray(pos, pos + count), written);
                pos += count;
            } else {
                output.fill(bytes[pos++], written, written + count);
            }
            written += count;
        }
        check(false);
    }

    function asciiBytes(text, encoding) {
        const hex = encoding === 'ASCIIHexDecode';
        const data = text.trim().replace(hex ? />$/ : /~>$/, '').replace(/[\x00\t\n\f\r ]+/g, '');
        if (hex) {
            check(!/[^a-fA-F0-9]/.test(data));
            const result = new Uint8Array(Math.ceil(data.length / 2));
            for (let i = 0; i < result.length; i++) {
                result[i] = parseInt((data.slice(2 * i, 2 * i + 2) + '0').slice(0, 2), 16);
            }
            return result;
        }

        // 'z' represents four zero bytes; bound expansion before allocating.
        let length = 0, digits = 0;
        for (const char of data) {
            if (char === 'z') {
                check(!digits);
                length += 4;
            } else {
                check(char >= '!' && char <= 'u');
                if (++digits === 5) { length += 4; digits = 0; }
            }
        }
        check(digits !== 1 && length + digits <= 48 * 1024 * 1024);
        const result = new Uint8Array(length + Math.max(0, digits - 1));
        let at = 0, value = 0;
        digits = 0;
        for (let i = 0; i < data.length; i++) {
            if (data[i] === 'z') { at += 4; continue; }
            value = value * 85 + data.charCodeAt(i) - 33;
            digits++;
            if (digits === 5 || i === data.length - 1) {
                for (let j = digits; j < 5; j++) value = value * 85 + 84;
                check(value <= 0xffffffff);
                for (let j = 0; j < digits - 1; j++) result[at++] = value >>> (24 - 8 * j);
                value = digits = 0;
            }
        }
        return result;
    }

    function readImage(fields, bytes, text, start, budget) {
        const width = +fields.Width, height = +fields.Height;
        const bits = +fields.BitsPerComp, channels = +fields.Components;
        const matrix = (fields.Matrix || '').slice(1, -1).trim().split(/\s+/).map(Number);
        check(width > 0 && height > 0 && Number.isInteger(width) && Number.isInteger(height) &&
            width <= 16384 && height <= 16384 && width * height <= 16000000);
        check(matrix.length === 6 && matrix.every(Number.isFinite));
        const [a, b, c, d] = matrix;
        check((a && d && !b && !c) || (!a && !d && b && c));
        check((bits === 1 || bits === 8) && (channels === 1 || channels === 4));
        const cols = a ? width : height, rows = a ? height : width;
        const align = +(fields.ByteAlign || 1);
        check([1, 2, 4].includes(align));
        const stride = Math.ceil(cols * channels * bits / (8 * align)) * align;
        const expected = stride * rows;
        check(expected <= budget);

        const encoding = (fields.Encoding || '').slice(1), compression = (fields.Compression || '').slice(1);
        let end;
        if (fields.DataSize !== undefined) {
            end = start + Number(fields.DataSize);
            check(Number.isInteger(end) && end > start && end <= bytes.length);
        } else if (encoding === 'ASCIIHexDecode' || encoding === 'ASCII85Decode') {
            const marker = encoding === 'ASCIIHexDecode' ? '>' : '~>';
            const stop = text.indexOf(marker, start);
            check(stop >= 0);
            end = stop + marker.length;
        } else if (encoding === 'Binary' && compression === 'None') {
            end = start + expected;
            check(end <= bytes.length);
        }

        const image = {width, height, bits, channels, stride, a, b, c, d};
        let data = bytes, pos = start, limit = end === undefined ? bytes.length : end;
        if (encoding !== 'Binary') {
            check(encoding === 'ASCIIHexDecode' || encoding === 'ASCII85Decode');
            data = asciiBytes(text.slice(start, end), encoding);
            pos = 0; limit = data.length;
        }
        if (compression === 'RunLengthDecode') {
            image.data = new Uint8Array(expected);
            const consumed = unpackRuns(data, pos, limit, image.data);
            if (end === undefined) end = consumed;
        } else if (compression === 'None') {
            check(limit - pos === expected);
            image.data = data.subarray(pos, limit);
        } else {
            // Only skip a foreign codec when the next structural token can be located reliably.
            check(end !== undefined);
        }
        return {image, end, expected};
    }

    function parse(bytes) {
        const text = new TextDecoder('latin1').decode(bytes);
        check(/%%CIP3-File\b/i.test(text.slice(0, 2048)));
        const token = /%[^\r\n]*|\((?:\\[\s\S]|[^\\()])*\)|\/CIP3(AdmSeparationNames|PreviewImage\w+)\s+(\[[^\]]{0,8192}\]|\/?\w+)\s+def\b|\bCIP3(BeginSheet|EndSheet|BeginFront|BeginBack|EndFront|EndBack|BeginPreviewImage|EndPreviewImage|BeginSeparation|EndSeparation|PreviewImage)\b/g;
        const groups = [], stack = [];
        let fields = {}, sheet = 0, side = 'front', group = null, budget = 64 * 1024 * 1024;
        let match;
        while ((match = token.exec(text))) {
            if (match[1]) {
                if (match[1] === 'AdmSeparationNames') {
                    fields.names = Array.from(match[2].matchAll(/\(((?:\\[\s\S]|[^()\\])*)\)/g), m =>
                        m[1].replace(/\\([0-7]{1,3}|[()\\])/g, (_, x) =>
                            /^[0-7]/.test(x) ? String.fromCharCode(parseInt(x, 8)) : x));
                } else {
                    fields[match[1].slice('PreviewImage'.length)] = match[2];
                }
                continue;
            }
            const op = match[3];
            if (!op) continue;
            if (op.startsWith('Begin')) {
                check(stack.length < 16);
                stack.push(fields);
                fields = Object.assign({}, fields);
                if (op === 'BeginSheet') { sheet++; side = 'front'; }
                if (op === 'BeginFront' || op === 'BeginBack') side = op === 'BeginFront' ? 'front' : 'back';
                if (op === 'BeginPreviewImage') {
                    check(groups.length < 128);
                    group = {sheet: sheet || 1, side, plates: []};
                    groups.push(group);
                }
            } else if (op.startsWith('End')) {
                if (op === 'EndPreviewImage') group = null;
                fields = stack.pop() || {};
            } else if (op === 'PreviewImage' && group) {
                const offset = token.lastIndex;
                check(/\s/.test(text.charAt(offset)) && group.plates.length < 32);
                const start = offset + (text.slice(offset, offset + 2) === '\r\n' ? 2 : 1);
                const result = readImage(fields, bytes, text, start, budget);
                budget -= result.expected;
                result.image.name = (fields.names || [])[group.plates.length] || '';
                group.plates.push(result.image);
                token.lastIndex = result.end;
            }
        }
        return groups.filter(item => item.plates.length);
    }

    const processInks = new Map([['cyan', '00ffff'], ['magenta', 'ff00ff'], ['yellow', 'ffff00'], ['black', '000000']]);

    function views(group, labels, palette) {
        const plates = group.plates;
        for (const p of plates) {
            const hex = processInks.get(p.name.toLowerCase()) || palette[p.name];
            if (typeof hex === 'string' && /^[0-9a-f]{6}$/i.test(hex)) {
                p.rgb = hex.match(/../g).map(pair => parseInt(pair, 16));
            }
        }
        const known = plates.filter(p => p.data && p.channels === 1 && p.rgb);
        const result = [];
        if (known.length && (plates.length > 1 || known[0].name.toLowerCase() !== 'black') &&
            known.every(p => p.width === known[0].width && p.height === known[0].height)) {
            result.push({label: labels.composite, composite: true, plates: known,
                omitted: plates.filter(p => !known.includes(p)).map(p => p.name)});
        }
        plates.forEach((plate, index) => {
            const label = plate.channels === 4 ? 'CMYK' : plate.name || labels.plate + ' ' + (index + 1);
            result.push({label, plates: [plate]});
        });
        return result;
    }

    function raster(view, maxSize) {
        const plates = view.plates;
        check(plates.every(p => p.data));
        const first = plates[0];
        const scale = Math.min(1, maxSize / Math.max(first.width, first.height));
        const width = Math.max(1, Math.round(first.width * scale));
        const height = Math.max(1, Math.round(first.height * scale));
        const data = new Uint8ClampedArray(width * height * 4);
        data.fill(255);
        for (const p of plates) {
            for (let y = 0, i = 0; y < height; y++) {
                const py = Math.floor((y + 0.5) * p.height / height);
                for (let x = 0; x < width; x++, i += 4) {
                    const px = Math.floor((x + 0.5) * p.width / width);
                    const column = p.a ? (p.a > 0 ? px : p.width - 1 - px) : (p.c < 0 ? py : p.height - 1 - py);
                    const row = p.a ? (p.d < 0 ? py : p.height - 1 - py) : (p.b > 0 ? px : p.width - 1 - px);
                    const base = row * p.stride;
                    if (p.channels === 4) {
                        const values = [];
                        for (let k = 0; k < 4; k++) {
                            const j = column * 4 + k;
                            values[k] = p.bits === 8 ? p.data[base + j] : 255 * ((p.data[base + (j >> 3)] >> (7 - j % 8)) & 1);
                        }
                        for (let k = 0; k < 3; k++) data[i + k] = (255 - values[k]) * (255 - values[3]) / 255;
                    } else {
                        const gray = p.bits === 8 ? p.data[base + column] : 255 * ((p.data[base + (column >> 3)] >> (7 - column % 8)) & 1);
                        for (let k = 0; k < 3; k++) data[i + k] = view.composite ?
                            data[i + k] * (gray + (255 - gray) * p.rgb[k] / 255) / 255 : gray;
                    }
                }
            }
        }
        return {width, height, data};
    }

    function paint(canvas, view) {
        const {width, height, data} = raster(view, 1400);
        canvas.width = width;
        canvas.height = height;
        canvas.getContext('2d').putImageData(new ImageData(data, width, height), 0, 0);
    }

    return {parse, views, raster, paint};
})();

if (typeof module !== 'undefined' && module.exports) module.exports = filemanPpf;

async function showPpfPreview() {
    const root = document.getElementById('ppfPreview');
    const [sheet, plate] = root.querySelectorAll('select');
    const [status, error] = root.querySelectorAll('p');
    const controls = root.querySelector('.ppf-controls'), canvas = root.querySelector('canvas');
    const note = root.querySelector('.ppf-unknown');
    try {
        const response = await fetch(root.dataset.source);
        if (!response.ok) throw new Error();
        const groups = filemanPpf.parse(new Uint8Array(await response.arrayBuffer()));
        if (!groups.length) throw new Error();
        const spots = new Set();
        groups.forEach(g => g.plates.forEach(p => {
            if (/^(?:pantone|pms)\s+[\w -]{1,60}$/i.test(p.name)) spots.add(p.name);
        }));
        let palette = {};
        if (spots.size) {
            const names = Array.from(spots);
            try {
                for (let i = 0; i < names.length; i += 32) {
                    const url = new URL(root.dataset.palette, location.href);
                    url.searchParams.set('inks', names.slice(i, i + 32).join('|'));
                    const lookup = await fetch(url);
                    if (lookup.ok) Object.assign(palette, await lookup.json());
                }
            } catch (_) { /* Individual plates remain available without the colour catalog. */ }
        }
        groups.forEach((group, i) => sheet.add(new Option(root.dataset.sheet + ' ' + group.sheet + ' · ' + root.dataset[group.side], i)));
        sheet.hidden = groups.length === 1;
        function selectSheet() {
            const views = filemanPpf.views(groups[sheet.selectedIndex], root.dataset, palette);
            plate.options.length = 0;
            views.forEach((view, i) => plate.add(new Option(view.label, i)));
            plate.onchange = () => {
                const view = views[plate.selectedIndex];
                note.hidden = !view.omitted || !view.omitted.length;
                note.querySelector('span').textContent = (view.omitted || []).join(', ');
                try {
                    filemanPpf.paint(canvas, view);
                    canvas.hidden = false;
                    error.hidden = true;
                } catch (_) {
                    canvas.hidden = true;
                    error.hidden = false;
                }
            };
            plate.onchange();
        }
        sheet.onchange = selectSheet;
        controls.hidden = false;
        selectSheet();
    } catch (_) {
        error.hidden = false;
    }
    status.hidden = true;
}
