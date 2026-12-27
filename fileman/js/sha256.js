// @copyright 2006 - 2026 Experta EOOD
// ==== SHA-256 на целия файл и по избор на частите при същия прочит ====
async function sha256File(file, cancelled, parts){
    if (cancelled?.()) return null;
    // crypto.subtle липсва извън защитен контекст (http, който не е localhost).
    // Той иска целия файл в паметта - по-големите се хешират на части (PWA на телефон).
    const narrow = cancelled && typeof matchMedia === 'function' && matchMedia('(max-width: 768px)').matches;
    if (self.crypto && self.crypto.subtle && file.size <= (narrow ? 16777216 : 268435456)) {
        let bytes;
        try {
            bytes = new Uint8Array(await readBlobBuffer(file));
        } catch (error) {
            // Голям файл може да не се побере в паметта. Четем го на порции по-долу.
        }
        if (bytes) {
            if (cancelled?.()) return null;
            const digest = await sha256Native(bytes);
            if (digest && !parts) return digest;
            return sha256Blob(file, cancelled, parts, bytes, digest);
        }
    }

    return sha256Blob(file, cancelled, parts);
}


async function sha256Native(bytes){
    try {
        const digest = await self.crypto.subtle.digest('SHA-256', bytes);
        return [...new Uint8Array(digest)].map(b => b.toString(16).padStart(2, '0')).join('');
    } catch (error) {
        // При отказ на Web Crypto ползваме същите байтове с локалната реализация.
        return null;
    }
}


// Blob.arrayBuffer() липсва в по-старите браузъри
function readBlobBuffer(blob){
    if (typeof blob.arrayBuffer === 'function') return blob.arrayBuffer();

    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => resolve(reader.result);
        reader.onerror = () => reject(reader.error);
        reader.readAsArrayBuffer(blob);
    });
}


// Само липсващите части участват в сравнението при възстановяване.
// При наличен буфер ползваме изгледи към него. Иначе четем до 1 MiB наведнъж.
async function sha256Blob(blob, cancelled, parts, buffer, digest){
    const blockSize = 1048576;
    const step = parts ? parts.chunkSize : blockSize;
    const whole = digest ? null : sha256State();
    const missing = parts?.missing;
    let range = 0, scratch, sinceYield = 0;
    let useNative = !!self.crypto?.subtle && (!buffer || !!digest);
    for (let start = 0, index = 0; start < blob.size; start += step, index++) {
        if (cancelled?.()) return null;
        const end = Math.min(start + step, blob.size);
        const length = end - start;
        while (missing?.[range] && index > missing[range][1]) range++;
        const needed = parts && (!missing || (missing[range] && index >= missing[range][0]));
        if (!whole && !needed) continue;

        // Когато вече държим целия файл, не копираме байтовете за частите.
        if (buffer && useNative) {
            const hash = await sha256Native(buffer.subarray(start, end));
            if (hash) {
                parts.hashes[index] = hash;
                continue;
            }
            useNative = false;
        }

        // Web Crypto иска цялата част наведнъж. При поточно четене ограничаваме
        // допълнителния буфер до 2 MiB и го преизползваме за следващите части.
        const native = needed && useNative && length <= 2 * blockSize;
        let part = needed && !native ? sha256State() : null;
        let view;
        if (native && length > blockSize) {
            if (!scratch) scratch = new Uint8Array(length);
            view = scratch.subarray(0, length);
        }
        for (let offset = start; offset < end; offset += blockSize) {
            const next = Math.min(offset + blockSize, end);
            const bytes = buffer ? buffer.subarray(offset, next)
                : new Uint8Array(await readBlobBuffer(blob.slice(offset, next)));
            if (bytes.length !== next - offset) throw new Error('Unexpected file read size');
            if (cancelled?.()) return null;
            whole?.update(bytes);
            part?.update(bytes);
            if (native) {
                if (view) view.set(bytes, offset - start);
                else view = bytes;
            }
            // След отказ на digest няма асинхронно четене, което да върне управлението.
            if (buffer) sinceYield += bytes.length;
            if (sinceYield >= blockSize && typeof setTimeout === 'function') {
                await new Promise(resolve => setTimeout(resolve, 0));
                sinceYield = 0;
            }
        }
        if (native) {
            const hash = await sha256Native(view);
            if (hash) parts.hashes[index] = hash;
            else {
                useNative = false;
                part = sha256State();
                part.update(view);
            }
        }
        if (part) parts.hashes[index] = part.finish();
    }

    return digest || whole.finish();
}


// SHA-256 на JS. Файлът и текущата част имат независими състояния.
function sha256State(){
    const K = new Uint32Array([
        0x428a2f98,0x71374491,0xb5c0fbcf,0xe9b5dba5,0x3956c25b,0x59f111f1,0x923f82a4,0xab1c5ed5,
        0xd807aa98,0x12835b01,0x243185be,0x550c7dc3,0x72be5d74,0x80deb1fe,0x9bdc06a7,0xc19bf174,
        0xe49b69c1,0xefbe4786,0x0fc19dc6,0x240ca1cc,0x2de92c6f,0x4a7484aa,0x5cb0a9dc,0x76f988da,
        0x983e5152,0xa831c66d,0xb00327c8,0xbf597fc7,0xc6e00bf3,0xd5a79147,0x06ca6351,0x14292967,
        0x27b70a85,0x2e1b2138,0x4d2c6dfc,0x53380d13,0x650a7354,0x766a0abb,0x81c2c92e,0x92722c85,
        0xa2bfe8a1,0xa81a664b,0xc24b8b70,0xc76c51a3,0xd192e819,0xd6990624,0xf40e3585,0x106aa070,
        0x19a4c116,0x1e376c08,0x2748774c,0x34b0bcb5,0x391c0cb3,0x4ed8aa4a,0x5b9cca4f,0x682e6ff3,
        0x748f82ee,0x78a5636f,0x84c87814,0x8cc70208,0x90befffa,0xa4506ceb,0xbef9a3f7,0xc67178f2
    ]);
    const H = new Uint32Array([0x6a09e667,0xbb67ae85,0x3c6ef372,0xa54ff53a,0x510e527f,0x9b05688c,0x1f83d9ab,0x5be0cd19]);
    const W = new Uint32Array(64);
    const ror = (x, n) => (x >>> n) | (x << (32 - n));

    const block = (b, o) => {
        for (let i = 0; i < 16; i++, o += 4) W[i] = (b[o] << 24) | (b[o + 1] << 16) | (b[o + 2] << 8) | b[o + 3];
        for (let i = 16; i < 64; i++) {
            const w15 = W[i - 15], w2 = W[i - 2];
            W[i] = W[i - 16] + (ror(w15, 7) ^ ror(w15, 18) ^ (w15 >>> 3)) + W[i - 7] + (ror(w2, 17) ^ ror(w2, 19) ^ (w2 >>> 10));
        }
        let a = H[0], c1 = H[1], c2 = H[2], d = H[3], e = H[4], f = H[5], g = H[6], h = H[7];
        for (let i = 0; i < 64; i++) {
            const t1 = (h + (ror(e, 6) ^ ror(e, 11) ^ ror(e, 25)) + ((e & f) ^ (~e & g)) + K[i] + W[i]) | 0;
            const t2 = ((ror(a, 2) ^ ror(a, 13) ^ ror(a, 22)) + ((a & c1) ^ (a & c2) ^ (c1 & c2))) | 0;
            h = g; g = f; f = e; e = (d + t1) | 0; d = c2; c2 = c1; c1 = a; a = (t1 + t2) | 0;
        }
        H[0] += a; H[1] += c1; H[2] += c2; H[3] += d; H[4] += e; H[5] += f; H[6] += g; H[7] += h;
    };

    // Границите на частите на сървъра не е задължително да са кратни на 64.
    const rest = new Uint8Array(64);
    let len = 0, used = 0;
    function update(bytes) {
        len += bytes.length;
        let offset = 0;
        if (used) {
            offset = Math.min(64 - used, bytes.length);
            rest.set(bytes.subarray(0, offset), used);
            used += offset;
            if (used < 64) return;
            block(rest, 0);
        }
        for (; offset + 64 <= bytes.length; offset += 64) block(bytes, offset);
        used = bytes.length - offset;
        if (used) rest.set(bytes.subarray(offset));
    }

    function finish() {
        const tail = new Uint8Array(used < 56 ? 64 : 128);
        tail.set(rest.subarray(0, used));
        tail[used] = 0x80;
        const dv = new DataView(tail.buffer);
        dv.setUint32(tail.length - 8, Math.floor(len / 0x20000000));
        dv.setUint32(tail.length - 4, (len % 0x20000000) * 8);
        for (let o = 0; o < tail.length; o += 64) block(tail, o);

        return [...H].map(x => x.toString(16).padStart(8, '0')).join('');
    }

    return {update, finish};
}
