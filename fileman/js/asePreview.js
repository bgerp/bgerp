function readAse(buffer) {
    const v = new DataView(buffer);
    const bytes = new Uint8Array(buffer);
    const rows = [], groups = [];
    const ascii = (pos, n) => String.fromCharCode(...bytes.subarray(pos, pos + n));
    if (ascii(0, 4) !== 'ASEF' || v.getUint16(4) !== 1) throw new Error('Invalid ASE');
    let pos = 12;
    for (let i = 0; i < v.getUint32(8); i++) {
        const type = v.getUint16(pos);
        const end = pos + 6 + v.getUint32(pos + 2);
        pos += 6;
        if (end > bytes.length) throw new Error('Truncated ASE block');
        if (type === 0xc002) groups.pop();
        if (type === 0x0001 || type === 0xc001) {
            const length = v.getUint16(pos) * 2;
            if (length < 2 || pos + 2 + length > end) throw new Error('Invalid ASE name');
            const name = new TextDecoder('utf-16be').decode(bytes.subarray(pos + 2, pos + length));
            pos += 2 + length;
            if (type === 0xc001) {
                groups.push(name);
            } else {
                const model = ascii(pos, 4).trim().toUpperCase();
                const n = {CMYK:4, RGB:3, LAB:3, GRAY:1}[model];
                if (n) {
                    if (pos + 4 + 4 * n + 2 > end) throw new Error('Invalid ASE color');
                    const channels = Array.from({length:n}, (_, j) => v.getFloat32(pos + 4 + 4 * j));
                    if (!channels.every(Number.isFinite)) throw new Error('Invalid color channels');
                    rows.push({name, group:groups.join(' / '), model, channels});
                }
            }
        }
        pos = end;
    }
    return rows;
}

function aseRgb(model, values) {
    if (model === 'RGB') return values;
    if (model === 'GRAY') return [values[0], values[0], values[0]];
    if (model === 'CMYK') return values.slice(0, 3).map(c => (1 - c) * (1 - values[3]));
    // Adobe Lab uses D50. Convert D50 XYZ to linear sRGB, then apply the transfer curve.
    const y = (100 * values[0] + 16) / 116;
    const toXyz = t => t > 6 / 29 ? t ** 3 : 3 * (6 / 29) ** 2 * (t - 4 / 29);
    const X = 0.96422 * toXyz(y + values[1] / 500), Y = toXyz(y), Z = 0.82521 * toXyz(y - values[2] / 200);
    return [3.13386 * X - 1.61687 * Y - 0.49061 * Z, -0.97877 * X + 1.91614 * Y + 0.03345 * Z,
        0.07195 * X - 0.22899 * Y + 1.40524 * Z].map(c => c <= 0.0031308 ? 12.92 * c : 1.055 * Math.max(c, 0) ** (1 / 2.4) - 0.055);
}

async function renderFileFormat(response, frame) {
    const rows = readAse(await response.arrayBuffer());
    const content = frame.querySelector('.content');
    let group, table;
    for (const row of rows) {
        if (row.group !== group) {
            group = row.group;
            if (group) previewElement(content, 'h3', group);
            table = previewElement(content, 'table');
        }
        const tr = previewElement(table, 'tr');
        const swatch = previewElement(tr, 'td');
        const rgb = aseRgb(row.model, row.channels).map(v => Math.round(255 * Math.min(1, Math.max(0, v))));
        swatch.style.cssText = 'width:3em;min-width:3em;border:1px solid #ccc;background:rgb(' + rgb.join(',') + ')';
        previewElement(tr, 'td', row.name).style.padding = '.25em .75em';
        const values = row.channels.map((c,i) => {
            if (row.model === 'RGB') return Math.round(c * 255);
            if (row.model === 'LAB') return +(c * (i === 0 ? 100 : 1)).toFixed(2);
            return +(100 * c).toFixed(2) + '%';
        });
        previewElement(tr, 'td', row.model + ' ' + values.join(' / '));
    }
    if (!rows.length) frame.querySelector('.emptyPalette').hidden = false;
}
