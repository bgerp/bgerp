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
                let timedOut = false;
                if (pasteToken) {
                    xhr.setRequestHeader('X-Richtext-Paste', pasteToken);
                    if (options.sharedGroup) xhr.setRequestHeader('X-Richtext-Shared', String(options.sharedGroup));
                    // При прекъснала връзка освобождаваме формата и запазваме въведения текст.
                    xhr.timeout = 120000;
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
                if (timedOut) return {ok: false, error: options.timeoutText || errorText, interrupted: true};
                if (stopped || ![0, 429, 500, 502, 503, 504].includes(xhr.status)) break;
                if (attempt === 4 && pasteToken) return {ok: false, error: errorText, interrupted: true};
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

    async function send(file, server, onProgress, cancelled) {
        const size = Number(server.chunkSize);
        if (!Number.isSafeInteger(size) || size <= 0 || !server.uploadId) return {ok: false, error: errorText};
        const count = Math.max(1, Math.ceil(file.size / size));
        const first = server.nextChunkIndex == null ? 0 : server.nextChunkIndex;
        if (!Number.isSafeInteger(first) || first < 0 || first >= count) return {ok: false, error: errorText};
        let result;
        for (let index = first; index < count; index++) {
            if (cancelled && cancelled()) return null;
            const start = index * size;
            result = await request({
                'Content-Type': 'application/octet-stream',
                'X-Upload-Id': server.uploadId,
                'X-Chunk-Index': String(index)
            }, file.slice(start, start + size), onProgress && (loaded => {
                // Последният процент изчаква потвърждението за запис от сървъра.
                onProgress(Math.min(99, file.size ? (start + loaded) * 100 / file.size : 99));
            }));
            if (!result.ok) {
                // При изгубен последен отговор същото качване връща вече записания резултат.
                if (result.interrupted) result.resume = {...server, nextChunkIndex: index};
                break;
            }
        }

        return result;
    }

    return {init, send, cancel};
}
