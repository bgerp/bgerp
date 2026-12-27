/**
 * Качване на файл на части от диалога и от ричтекст поле.
 *
 * @category  bgerp
 * @package   fileman
 * @author    Stefan Arsov <stefan.arsof@gmail.com> with Codex
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
function filemanUploadClient(url, errorText, pasteToken, options = {}) {
    let active, stopped = false;
    function cancel() {
        stopped = true;
        if (active) active.abort();
    }

    // При временен отказ повтаряме същата част със същия номер.
    async function request(headers, body, onProgress) {
        for (let attempt = 0; attempt < 5; attempt++) {
            if (stopped) break;
            try {
                const xhr = active = new XMLHttpRequest();
                xhr.open('POST', url, true);
                let timedOut = false, aborted = false;
                xhr.onabort = () => { aborted = true; };
                if (pasteToken) {
                    xhr.setRequestHeader('X-Richtext-Paste', pasteToken);
                    if (options.target) xhr.setRequestHeader('X-Richtext-Target', options.target);
                    if (options.sharedGroup) xhr.setRequestHeader('X-Richtext-Shared', String(options.sharedGroup));
                }
                if (pasteToken || options.timeout) {
                    // При прекъснала връзка освобождаваме формата и запазваме въведения текст.
                    xhr.timeout = options.timeout || 120000;
                    xhr.ontimeout = () => { timedOut = true; };
                }
                for (const [key, value] of Object.entries(headers)) xhr.setRequestHeader(key, value);
                if (onProgress) {
                    xhr.upload.onprogress = e => {
                        if (e.lengthComputable) onProgress(e.loaded);
                    };
                }
                await new Promise(resolve => {
                    xhr.onloadend = resolve;
                    xhr.send(body);
                });
                if (xhr.status >= 200 && xhr.status < 300) {
                    const result = JSON.parse(xhr.responseText);
                    if (result && typeof result.ok === 'boolean') return result;
                    break;
                }
                if (aborted) return {ok: false, error: errorText, interrupted: true};
                if (timedOut) return {ok: false, error: options.timeoutText || errorText, interrupted: true};
                if (stopped || ![0, 429, 500, 502, 503, 504].includes(xhr.status)) break;
                if (attempt === 4 && (pasteToken || options.timeout)) return {ok: false, error: errorText, interrupted: true};
            } catch (error) {
                break;
            }
            if (attempt < 4) {
                if (options.onRetry) options.onRetry(attempt + 2);
                await new Promise(resolve => setTimeout(resolve, 400 * Math.pow(2, attempt)));
            }
        }

        return {ok: false, error: errorText};
    }

    function init(meta) {
        return request({'Content-Type': 'application/json'}, JSON.stringify({...meta, init: 1}));
    }

    function control(action, uploadId) {
        return request({'Content-Type': 'application/json'}, JSON.stringify({action, uploadId}));
    }

    async function send(file, server, onProgress, cancelled, allowRetry = true) {
        const size = Number(server.chunkSize);
        if (!Number.isSafeInteger(size) || size <= 0 || !server.uploadId) return {ok: false, error: errorText};
        const count = Math.max(1, Math.ceil(file.size / size));
        const first = server.nextChunkIndex == null ? 0 : server.nextChunkIndex;
        if (!Number.isSafeInteger(first) || first < 0 || first >= count) return {ok: false, error: errorText};
        const missing = server.missing || [[first, count - 1]];
        // Сървърът предлага сравнение само за възстановими файлове с повече от една част.
        const limit = Number.isInteger(server.matchParts) && typeof sha256File === 'function'
            ? Math.min(server.matchParts, 32) : 0;
        const cached = limit > 0 && options.getPartHashes?.(file);
        const hashes = cached?.chunkSize === size ? cached.hashes : null;
        let result, range = 0, received = server.received == null ? first * size : server.received;
        let checked = -1, matched = new Set();
        const report = loaded => onProgress?.(Math.min(99, file.size ? (received + loaded) * 100 / file.size : 99));
        async function retryMissing() {
            if (!allowRetry) return {ok:false, error:errorText};
            const status = await control('status', server.uploadId);
            if (!status.ok || status.fh || status.title) return status;
            return send(file, {...status, matchParts:0}, onProgress, cancelled, false);
        }
        for (let index = first; index < count; index++) {
            if (index > missing[range][1]) {
                if (++range === missing.length) break;
                index = missing[range][0];
            }
            if (stopped || cancelled?.()) return null;
            if (limit > 0 && index > checked) {
                const end = Math.min(index + limit, missing[range][1] + 1);
                const parts = [];
                for (let i = index; i < end; i++) {
                    const digest = hashes?.[i] || await sha256File(file.slice(i * size, (i + 1) * size), cancelled);
                    if (stopped || cancelled?.()) return null;
                    parts.push([i, digest]);
                }
                result = await request({'Content-Type': 'application/json'},
                    JSON.stringify({action:'parts', uploadId:server.uploadId, parts}));
                if (stopped || cancelled?.()) return null;
                if (result.retryParts) return retryMissing();
                if (!result.ok || !result.matched) return result;
                checked = end - 1;
                matched = new Set(result.matched);
                received = result.received;
                report(0);
            }
            if (matched.has(index)) continue;
            const start = index * size;
            result = await request({
                'Content-Type': 'application/octet-stream',
                'X-Upload-Id': server.uploadId,
                'X-Chunk-Index': String(index)
            }, file.slice(start, start + size), onProgress && report);
            if (result.retryParts) return retryMissing();
            if (!result.ok) {
                // При изгубен последен отговор същото качване връща вече записания резултат.
                if (result.interrupted) result.resume = {...server, nextChunkIndex: index};
                break;
            }
            if (result.fh || (pasteToken && result.title)) break;
            received = result.received == null ? start + size : result.received;
        }

        return result;
    }

    return {init, send, cancel, control};
}
