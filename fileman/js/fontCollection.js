// TTC table offsets are relative to the collection, not to the individual face.
function readFontCollection(buffer) {
    const source = new DataView(buffer);
    const bytes = new Uint8Array(buffer);
    const u16 = pos => source.getUint16(pos);
    const u32 = pos => source.getUint32(pos);
    if (u32(0) !== 0x74746366) throw new Error('Invalid font collection');
    const count = u32(8);
    if (!count || count > 4096 || 12 + 4 * count > bytes.length) throw new Error('Invalid face count');

    const faces = [];
    for (let index = 0; index < count; index++) {
        const offset = u32(12 + 4 * index);
        const tables = [];
        const tableCount = u16(offset + 4);
        if (!tableCount || tableCount > 4095) throw new Error('Invalid table count');
        let length = 12 + 16 * tableCount;
        let label = '';
        for (let i = 0; i < tableCount; i++) {
            const entry = offset + 12 + i * 16;
            const start = u32(entry + 8), size = u32(entry + 12);
            if (start + size > bytes.length) throw new Error('Invalid font table');
            tables.push({entry, start, size, dest: length});
            length += Math.ceil(size / 4) * 4;
            if (length > bytes.length + 16 * tableCount + 12) throw new Error('Overlapping font tables');
            if (u32(entry) !== 0x6e616d65 || size < 6) continue;
            const strings = start + u16(start + 4);
            for (let j = 0; j < u16(start + 2); j++) {
                const row = start + 6 + j * 12;
                if (row + 12 > start + size) break;
                if (u16(row + 6) !== 4 || ![0, 3].includes(u16(row))) continue;
                const p = strings + u16(row + 10), n = u16(row + 8);
                if (p + n <= start + size) label = new TextDecoder('utf-16be').decode(bytes.subarray(p, p + n));
                if (label && u16(row + 4) === 0x409) break;
            }
        }
        faces.push({name: label || '#' + (index + 1), extract() {
            const data = new Uint8Array(length);
            const out = new DataView(data.buffer);
            data.set(bytes.subarray(offset, offset + 12 + 16 * tableCount));
            let adjustment;
            tables.forEach(({entry, start, size, dest}, i) => {
                out.setUint32(12 + i * 16 + 8, dest);
                data.set(bytes.subarray(start, start + size), dest);
                if (u32(entry) === 0x68656164 && size >= 12) adjustment = dest + 8;
            });
            if (adjustment !== undefined) {
                out.setUint32(adjustment, 0);
                let sum = 0;
                for (let pos = 0; pos < length; pos += 4) sum = (sum + out.getUint32(pos)) >>> 0;
                out.setUint32(adjustment, (0xb1b0afba - sum) >>> 0);
            }
            return data.buffer;
        }});
    }
    return faces;
}
