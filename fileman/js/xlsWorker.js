// Read BIFF8 cell records in a worker. Formula tokens, macros and external links are never evaluated.
function readXls(bytes) {
    if (![208,207,17,224,161,177,26,225].every((v, i) => bytes[i] === v)) throw Error('Not OLE');
    const book = CFB.find(CFB.read(bytes, {type: 'array'}), 'Workbook');
    if (!book || !book.content) throw Error('Not BIFF8');
    const buffer = Uint8Array.from(book.content);
    const view = new DataView(buffer.buffer);
    const u16 = at => view.getUint16(at, true);
    const u32 = at => view.getUint32(at, true);
    const text = new TextDecoder('utf-16le');
    const decode = (at, count, wide) => {
        if (wide) return text.decode(buffer.subarray(at, at + count * 2));
        let s = '';
        for (let i = 0; i < count; i++) s += String.fromCharCode(buffer[at + i]);
        return s;
    };
    if (u16(0) !== 0x809 || u16(4) !== 0x600) throw Error('Not BIFF8');

    function* records(at) {
        while (at + 4 <= buffer.length) {
            const id = u16(at), end = at + 4 + u16(at + 2);
            if (end > buffer.length || id === 0x2f) throw Error('Invalid or encrypted XLS');
            if (id === 0x0a) return;
            yield [id, at + 4, end];
            at = end;
        }
    }

    // Shared strings may span CONTINUE records and switch encoding in mid-string.
    function strings(at, end, count) {
        if (count > 300000) throw Error('Large string table');
        const result = [];
        function next() {
            if (u16(end) !== 0x3c) throw Error('Missing continuation');
            at = end + 4;
            end = at + u16(end + 2);
            if (end <= at || end > buffer.length) throw Error('Invalid continuation');
        }
        while (result.length < count) {
            if (at === end) next();
            let remaining = u16(at), flags = buffer[at + 2], wide = flags & 1;
            at += 3;
            let skip = 0, value = '';
            if (flags & 8) { skip = u16(at) * 4; at += 2; }
            if (flags & 4) { skip += u32(at); at += 4; }
            if (at > end) throw Error('Invalid string header');
            while (remaining) {
                if (at === end) { next(); wide = buffer[at++] & 1; }
                const n = Math.min(remaining, Math.floor((end - at) / (wide + 1)));
                if (!n) throw Error('Invalid string length');
                value += decode(at, n, wide);
                at += n * (wide + 1);
                remaining -= n;
            }
            while (skip) {
                if (at === end) next();
                const n = Math.min(skip, end - at);
                at += n;
                skip -= n;
            }
            result.push(value);
        }
        return result;
    }

    const names = [], offsets = [], styles = [], formats = {};
    let shared = [], date1904 = false;
    for (const [id, p, end] of records(0)) {
        if (id === 0x85 && buffer[p + 4] === 0 && buffer[p + 5] === 0) {
            offsets.push(u32(p));
            names.push(decode(p + 8, buffer[p + 6], buffer[p + 7] & 1));
        }
        if (id === 0xfc) shared = strings(p + 8, end, u32(p + 4));
        if (id === 0xe0) styles.push(u16(p + 2));
        if (id === 0x41e) formats[u16(p)] = strings(p + 2, end, 1)[0];
        if (id === 0x22) date1904 = !!u16(p);
    }

    const scratch = new DataView(new ArrayBuffer(8));
    function rk(at) {
        const bits = u32(at);
        scratch.setUint32(4, bits & ~3, true);
        return (bits & 2 ? bits >> 2 : scratch.getFloat64(0, true)) / (bits & 1 ? 100 : 1);
    }
    const error = n => ({0:'#NULL!',7:'#DIV/0!',15:'#VALUE!',23:'#REF!',29:'#NAME?',36:'#NUM!',42:'#N/A'})[n] || '#ERROR!';

    return function sheet(index) {
        if (offsets[index] === undefined) throw Error('Missing worksheet');
        const rows = {};
        let cells = 0, length = 0, pending;
        function put(r, c, value, xf) {
            if (value === undefined || c > 255) throw Error('Invalid cell');
            length += String(value).length;
            if (++cells > 300000 || length > 12 * 1024 * 1024) throw RangeError('Large worksheet');
            const fmt = formats[styles[xf]] || styles[xf];
            if (!rows[r]) rows[r] = {};
            rows[r][c] = typeof value === 'number' && fmt ? [value, fmt] : value;
        }
        for (const [id, p, end] of records(offsets[index])) {
            if (id === 0x207 && pending) {
                put(pending[0], pending[1], strings(p, end, 1)[0]);
                pending = null;
                continue;
            }
            if (end - p < 6) continue;
            const r = u16(p), c = u16(p + 2), xf = u16(p + 4);
            switch (id) {
                case 0xfd: put(r, c, shared[u32(p + 6)]); break;
                case 0x204: put(r, c, strings(p + 6, end, 1)[0]); break;
                case 0x203: put(r, c, view.getFloat64(p + 6, true), xf); break;
                case 0x27e: put(r, c, rk(p + 6), xf); break;
                case 0xbd:
                    for (let q = p + 4, col = c; q + 6 <= end - 2; q += 6) put(r, col++, rk(q + 2), u16(q));
                    break;
                case 0x205: put(r, c, buffer[p + 7] ? error(buffer[p + 6]) : !!buffer[p + 6]); break;
                case 0x06:
                    if (u16(p + 12) !== 0xffff) put(r, c, view.getFloat64(p + 6, true), xf);
                    else if (buffer[p + 6] === 0) pending = [r, c];
                    else if (buffer[p + 6] === 1) put(r, c, !!buffer[p + 8]);
                    else if (buffer[p + 6] === 2) put(r, c, error(buffer[p + 8]));
                    break;
            }
        }
        return {names, rows, date1904};
    };
}

let workbook;
self.onmessage = async ({data}) => {
    try {
        if (!workbook) {
            importScripts(data.cfb);
            const response = await fetch(data.url, {credentials: 'same-origin', redirect: 'error'});
            if (!response.ok) throw Error('No workbook');
            if ((response.headers.get('content-type') || '').includes('application/json')) {
                self.postMessage({index:data.index, sheet:await response.json()});
                return;
            }
            workbook = readXls(new Uint8Array(await response.arrayBuffer()));
        }
        self.postMessage({index:data.index, sheet:workbook(data.index)});
    } catch (e) {
        self.postMessage({index:data.index, sheet:{error:e.message === 'Large worksheet' ? 'size' : 'format'}});
    }
};
