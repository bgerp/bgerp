(() => {
    'use strict';
    const el = id => document.getElementById(id);
    const bg = document.documentElement.lang === 'bg';
    const t = (a, b) => bg ? a : b;
    const urls = document.body.dataset;
    const preview = el('preview');
    const pages = el('page'), views = el('view'), msg = el('message'), loading = el('loading');
    const pageNumber = el('page-number'), previousPage = el('prev-page'), nextPage = el('next-page');
    const stage = el('stage'), present = el('present'), stopPresentation = el('stop-presentation'), curtain = el('curtain');
    const fit = el('fit'), background = el('background');
    const thinLines = el('thin-lines');
    const filename = el('filename');
    const left = el('rotate-left'), right = el('rotate-right'), more = el('more');
    const fileSummary = filename.querySelector('summary');

    // Fileman already rendered the permitted links, from the file out to the folder.
    // Only the internal preview frame may use that context.
    if (urls.prepare && window.frameElement?.matches('iframe.proofview-frame')) {
        if (window.frameElement.closest('.modern-v2')) document.documentElement.classList.add('modern-v2');
        // The clean partner page shows the name in its own bar.
        filename.hidden = !!window.frameElement.closest('.fileClean');
        const path = window.frameElement.closest('.filesContainer')?.querySelector(':scope > .filePath');
        const tree = el('file-path');
        function addParent(label, source) {
            if (!label) return;
            const link = source?.matches('a[href]') ? source : source?.querySelector('a[href]');
            const row = document.createElement(link ? 'a' : 'span');
            row.textContent = label;
            if (link) {
                row.href = link.href;
                row.target = '_parent';
                row.title = link.title;
            }
            const icon = (link || source)?.style.backgroundImage;
            if (icon) row.style.backgroundImage = icon;
            const list = document.createElement('ol'), item = document.createElement('li');
            item.append(row, tree.firstElementChild);
            list.append(item);
            tree.append(list);
        }
        for (let node = path?.firstElementChild?.nextSibling; node; node = node.nextSibling) {
            if (node.nodeType === Node.ELEMENT_NODE) {
                addParent(node.textContent.trim(), node);
            } else if (node.nodeType === Node.TEXT_NODE) {
                // Archive directories are a single text node between two separators.
                const text = node.textContent.trim();
                const part = text.replace(/^«\s*|\s*«$/g, '');
                if (text.endsWith('«')) part.split(/[\\/]+/).reverse().forEach(dir => addParent(dir));
                else addParent(part);
            }
        }
    }

    const textDocument = urls.mode === 'text';
    let widthMode = textDocument;
    function updateFitLabel() {
        const label = textDocument && !widthMode ? t('По ширина', 'Fit width') : t('Цял лист', 'Fit page');
        fit.querySelector('span').textContent = fit.title = label;
    }
    updateFitLabel();
    for (const [control, label] of [[fileSummary,t('Име и път на файла','File name and location') + ' · ' + fileSummary.textContent],
        [pages,t('Страница','Page')], [views,t('Изглед','View')],
        [el('page-nav'),t('Страници','Pages')], [pageNumber,t('Номер на страница','Page number')],
        [previousPage,t('Предишна страница','Previous page')], [nextPage,t('Следваща страница','Next page')],
        [present,t('Презентирай от тази страница (Shift+F5)','Present from this page (Shift+F5)')],
        [stopPresentation,t('Край на презентацията (Esc)','End slide show (Esc)')],
        [el('minus'),t('Намали','Zoom out')], [el('plus'),t('Увеличи','Zoom in')],
        [left,t('Завърти наляво с 90°','Rotate left 90°')], [right,t('Завърти надясно с 90°','Rotate right 90°')],
        [more,t('Още инструменти','More tools')],
        [thinLines,t('Помощни контури','Inspection outlines')]]) {
        control.setAttribute('aria-label', label);
        control.title = label;
        const caption = control.querySelector('.tool-label');
        if (caption) caption.textContent = label;
    }
    more.onclick = () => more.setAttribute('aria-expanded', String(more.getAttribute('aria-expanded') !== 'true'));
    function closeTools(focusButton) {
        if (more.getAttribute('aria-expanded') !== 'true') return;
        more.setAttribute('aria-expanded', 'false');
        if (focusButton && more.offsetWidth) more.focus();
    }
    el('tool-panel').addEventListener('click', event => { if (event.target.closest('button')) closeTools(true); });
    let pathTimer, dismissedMenu = false;
    function closePath() {
        clearTimeout(pathTimer);
        filename.open = false;
    }
    window.addEventListener('blur', closePath);
    for (const event of ['pointerdown', 'focusin']) {
        document.addEventListener(event, e => {
            if (event === 'pointerdown') {
                clearTimeout(pathTimer);
                dismissedMenu = filename.open || more.getAttribute('aria-expanded') === 'true';
            }
            if (!more.parentNode.contains(e.target)) closeTools(false);
            if (e.target === filename || !filename.contains(e.target)) filename.open = false;
        }, true);
    }
    document.addEventListener('keydown', e => {
        if (e.key !== 'Escape') return;
        closeTools(true);
        if (filename.open && filename.contains(document.activeElement)) fileSummary.focus();
        closePath();
    });
    let data, viewer, page, fitMode, saved, poll, expiresTimer, busy = false;
    let previewAttempts = 0, previewBusy = false, rotation = 0, pageIndex = 0, enterAtBottom = false;
    // A page or layer switch waits less than a gesture: it ends at once, but Page Down may repeat.
    const tileIdleDelay = 300, switchDelay = 120, detailIdleDelay = 1500, lifetime = new AbortController();
    const pending = new Set(), pendingDetails = new Set(), pendingPreloads = new Set();
    let active = 0, nextStart = 0, proxyUntil = 0, lastMovement = 0, quietUntil = 0, pumpTimer, idleTimer;
    let viewRequests, tileRequests, overviewUrl, overviewImage;
    let detailItem, detailKey, detailTimer, detailRequest, detailImage;
    const proxyMessage = t('Изчакване след ограничение на заявките…', 'Waiting for the request limit to clear…');
    const loadingLabel = t('Зареждане…', 'Loading…');
    const maxTileRetries = 2, tileRetries = new Set();
    let preparation = loadingLabel, tileLoads = 0;

    function updateLoading() {
        const waiting = preparation || tileLoads || (detailRequest && !detailImage);
        loading.hidden = !waiting || lifetime.signal.aborted;
        if (loading.hidden) return;
        let attempt = 0;
        for (const retry of tileRetries) {
            if (!retry.signal.aborted) attempt = Math.max(attempt, retry.attempt);
        }
        let label = preparation || loadingLabel;
        if (attempt) label = t(`Повторен опит ${attempt} от ${maxTileRetries}`, `Retry ${attempt} of ${maxTileRetries}`);
        if (Date.now() < proxyUntil) label = attempt ? label + '. ' + proxyMessage : proxyMessage;
        if (loading.textContent !== label) loading.textContent = label;
    }

    function setPreparation(label) {
        preparation = label;
        updateLoading();
    }

    function addRetryButton(action) {
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = t('Опитай отново', 'Retry');
        button.onclick = action;
        msg.append(' ', button);
    }

    async function trackTiles(load) {
        tileLoads++;
        updateLoading();
        try {
            return await load;
        } finally {
            tileLoads--;
            updateLoading();
        }
    }

    // Pace starts as well as concurrent response bodies. A 429 pauses every endpoint in this viewer.
    function pump() {
        clearTimeout(pumpTimer);
        const queue = pendingDetails.size ? pendingDetails : pending.size ? pending : pendingPreloads;
        if (!queue.size || active >= 2 || document.hidden) return;
        const delay = Math.max(nextStart, proxyUntil, quietUntil) - Date.now();
        if (delay > 0) {
            pumpTimer = setTimeout(pump, Math.min(delay, 2147483647));
            return;
        }
        const task = queue.values().next().value;
        queue.delete(task);
        updateLoading();
        active++;
        nextStart = Date.now() + 100;
        task().finally(() => { active--; pump(); });
        pump();
    }

    function retryAfter(response) {
        const header = (response.headers.get('Retry-After') || '').trim();
        return /^\d+$/.test(header) ? Date.now() + Number(header) * 1000 : Date.parse(header);
    }

    // signal cancels the request at any time. queueSignal only withdraws it while it waits for its turn.
    function readProof(url, options = {}, type = 'blob', timeout = 0) {
        const {queueSignal, ...init} = options;
        const signal = init.signal || lifetime.signal;
        const queue = init.priority === 'high' ? pendingDetails : init.priority === 'low' ? pendingPreloads : pending;
        return new Promise((resolve, reject) => {
            function abort() {
                queue.delete(run);
                signal.removeEventListener('abort', abort);
                if (queueSignal) queueSignal.removeEventListener('abort', abort);
                reject(new DOMException('Aborted', 'AbortError'));
            }
            function wait() {
                if (queueSignal && queueSignal.aborted) { abort(); return; }
                if (queueSignal) queueSignal.addEventListener('abort', abort, {once: true});
                queue.add(run);
            }
            async function run() {
                if (queueSignal) queueSignal.removeEventListener('abort', abort);
                const transport = new AbortController();
                const cancel = () => transport.abort();
                signal.addEventListener('abort', cancel, {once: true});
                const timer = timeout && setTimeout(cancel, timeout);
                try {
                    const response = await fetch(url, {cache: 'no-store', ...init, signal: transport.signal});
                    if (response.status === 429) {
                        proxyUntil = Math.max(proxyUntil, Date.now() + 1000, retryAfter(response) || Date.now() + 30000);
                        updateLoading();
                        if (response.body) await response.body.cancel();
                        if (!signal.aborted) wait();
                        return;
                    }
                    if (!response.ok && response.body) await response.body.cancel();
                    const value = response.ok && response.status !== 204 ? await response[type]() : null;
                    resolve({response, value});
                } catch (error) {
                    if (transport.signal.aborted && !signal.aborted) error = new DOMException('Request timed out', 'TimeoutError');
                    reject(error);
                } finally {
                    clearTimeout(timer);
                    signal.removeEventListener('abort', cancel);
                    if (!queue.has(run)) signal.removeEventListener('abort', abort);
                }
            }
            if (signal.aborted) { abort(); return; }
            signal.addEventListener('abort', abort, {once: true});
            wait();
            // Let the viewport finish this frame before admitting its new requests.
            clearTimeout(pumpTimer);
            pumpTimer = setTimeout(pump, 0);
        });
    }

    // Keep compressed rasters across page/layer switches within this authorized viewer.
    const rasterCache = new Map(), maxRasterBytes = 32 * 1024 * 1024;
    // Keep recent decoded tiles for an immediate first frame, separately bounded from compressed bytes.
    const decodedTiles = new Map(), maxDecodedPixels = 16 * 1024 * 1024;
    let decodedPixels = 0;
    function forgetImage(key) {
        const image = decodedTiles.get(key);
        if (!image) return;
        decodedPixels -= image.naturalWidth * image.naturalHeight;
        decodedTiles.delete(key);
    }
    let rasterBytes = 0;
    function cachedRaster(key) {
        const cached = rasterCache.get(key);
        if (cached) {
            rasterCache.delete(key);
            rasterCache.set(key, cached);
        }
        return cached;
    }
    function forgetRaster(key) {
        forgetImage(key);
        const cached = rasterCache.get(key);
        rasterBytes -= cached.value ? cached.value.size : 0;
        rasterCache.delete(key);
    }
    function remember(key, result) {
        const size = result.value ? result.value.size : 0;
        if (rasterCache.has(key) || size > maxRasterBytes) return;
        rasterCache.set(key, result);
        rasterBytes += size;
        while (rasterCache.size > 256 || rasterBytes > maxRasterBytes) {
            forgetRaster(rasterCache.keys().next().value);
        }
    }
    async function readRaster(url, options) {
        const key = String(url), cached = cachedRaster(key);
        if (cached) return cached;
        const {response, value} = await readProof(url, options);
        const result = {status: response.status, value};
        if (!options.signal.aborted &&
            (result.status === 204 || (result.status === 200 && ['image/png', 'image/webp'].includes(value.type)))) {
            remember(key, result);
        }
        return result;
    }

    const tileErrorCode = /^(?:(?:Type|Network|Abort|Encoding|NotSupported|InvalidState|NotReadable|Security)Error|NS_(?:ERROR|BINDING)_[A-Z0-9_]{1,48})$/;
    function tileBrowserError(reason, error) {
        const code = [error.message, error.name].find(value => tileErrorCode.test(value));
        return Error(code ? reason + ': ' + code : reason);
    }

    async function readTile(url, options, type, timeout) {
        const {response, value} = await readProof(url, options, type, timeout).catch(error => {
            if (options.signal.aborted || options.queueSignal?.aborted) throw error;
            if (error.name === 'TimeoutError') throw Error('Tile request timed out');
            throw tileBrowserError('Tile network error', error);
        });
        if (response.ok && (value?.size || value?.byteLength)) return value;
        const error = Error(response.ok ? 'Empty tile response' : 'Tile HTTP ' + response.status);
        error.permanent = response.status >= 400 && response.status < 500 && response.status !== 408;
        error.retryAt = retryAfter(response);
        throw error;
    }

    async function retryTiles(signal, load) {
        const retry = {signal, attempt: 0};
        try {
            while (!signal.aborted) {
                try {
                    return await load(retry.attempt ? 'reload' : 'default');
                } catch (error) {
                    if (signal.aborted || error.permanent || retry.attempt === maxTileRetries) throw error;
                    retry.attempt++;
                    tileRetries.add(retry);
                    updateLoading();
                    const delay = Math.max(1000 * retry.attempt, (error.retryAt || 0) - Date.now());
                    await new Promise(resolve => {
                        function done() {
                            clearTimeout(timer);
                            signal.removeEventListener('abort', done);
                            resolve();
                        }
                        const timer = setTimeout(done, Math.min(delay, 2147483647));
                        signal.addEventListener('abort', done, {once: true});
                    });
                }
            }
            throw new DOMException('Aborted', 'AbortError');
        } finally {
            tileRetries.delete(retry); // trackTiles refreshes the indicator when the load finishes.
        }
    }

    // Only keep raster bytes that the browser has actually decoded.
    async function decodeTile(src, blob, signal) {
        const ready = decodedTiles.get(src);
        if (ready && rasterCache.get(src)?.value === blob) {
            decodedTiles.delete(src);
            decodedTiles.set(src, ready);
            return ready;
        }
        const image = new Image();
        image.decoding = 'async';
        try {
            await decodeImage(image, blob);
        } catch (error) {
            if (rasterCache.get(src)?.value === blob) forgetRaster(src);
            throw tileBrowserError('Unreadable tile image', error);
        }
        if (!signal.aborted) {
            remember(src, {status: 200, value: blob});
            if (data.pages.length > 1 && rasterCache.get(src)?.value === blob) {
                forgetImage(src);
                decodedTiles.set(src, image);
                decodedPixels += image.naturalWidth * image.naturalHeight;
                while (decodedPixels > maxDecodedPixels) forgetImage(decodedTiles.keys().next().value);
            }
        }
        return image;
    }

    function singleTile(src, signal) {
        return trackTiles(retryTiles(signal, async cache => {
            const cached = cache === 'default' && cachedRaster(src);
            const blob = cached ? cached.value : await readTile(src, {signal, cache}, 'blob', OpenSeadragon.DEFAULT_SETTINGS.timeout);
            return decodeTile(src, blob, signal);
        }));
    }

    // OpenSeadragon asks for each tile separately. One request carries the tiles that a settled view still lacks.
    const tileBatchSize = 48, waitingTiles = [], coarserTiles = new Set();
    let tileBatchTimer = 0;
    function queueTile(job) {
        waitingTiles.push(job);
        if (!tileBatchTimer) tileBatchTimer = setTimeout(sendTiles, 0);
    }
    function dropTiles() {
        clearTimeout(tileBatchTimer);
        tileBatchTimer = 0;
        for (const job of waitingTiles.splice(0)) job.abort();
        for (const job of coarserTiles) job.abort();
        coarserTiles.clear();
    }
    // Decode the whole set before handing it over, so the view sharpens in one frame instead of tile by tile.
    async function finishTiles(tiles, signal) {
        const images = await Promise.all(tiles.map(tile => {
            if (!tile.blob?.size || signal.aborted) {
                tile.failure = tile.blob ? 'Missing tile' : 'Incomplete tiles';
                return null;
            }
            return decodeTile(tile.job.src, tile.blob, signal).catch(error => {
                tile.failure = error.message;
                return null;
            });
        }));
        const missing = [];
        tiles.forEach((tile, i) => {
            const job = tile.job;
            if (signal.aborted) job.abort();
            else if (images[i]) job.callback(images[i], null, null, 'image', 1);
            else {
                tile.blob = null;
                missing.push(tile);
            }
        });
        return missing;
    }
    function sendTiles() {
        tileBatchTimer = 0;
        if (!waitingTiles.length) return;
        // A started request outlives later movement: the server has done the work, and its tiles stay cached.
        const jobs = waitingTiles.splice(0), signal = viewRequests.signal, queueSignal = tileRequests.signal;
        const groups = new Map(), cached = [];
        // Coarser levels would only add intermediate blur. The overview covers the view until the sharpest level arrives.
        const level = Math.max(...jobs.map(job => job.tile.level));
        for (const job of jobs) {
            const known = cachedRaster(job.src);
            if (known && known.value) {
                cached.push({job, blob: known.value});
                continue;
            }
            if (job.tile.level < level) {
                coarserTiles.add(job);
                continue;
            }
            const q = new URL(job.src).searchParams;
            const key = q.get('p') + '/' + q.get('v') + '/' + q.get('z');
            if (!groups.has(key)) groups.set(key, []);
            groups.get(key).push({job, x: Number(q.get('x')), y: Number(q.get('y'))});
        }
        if (cached.length) {
            trackTiles(finishTiles(cached, signal)).then(missing => {
                for (const {job} of missing) {
                    if (queueSignal.aborted) job.abort();
                    else queueTile(job);
                }
            });
        }
        for (const tiles of groups.values()) {
            tiles.sort((a, b) => a.y - b.y || a.x - b.x);
            for (let i = 0; i < tiles.length; i += tileBatchSize) {
                trackTiles(loadTiles(tiles.slice(i, i + tileBatchSize), signal, queueSignal));
            }
        }
    }
    async function readBatch(tiles, options) {
        const url = new URL(urls.tiles, location.href), first = new URL(tiles[0].job.src).searchParams;
        for (const key of ['p', 'v', 'z']) url.searchParams.set(key, first.get(key));
        const type = data.tileFormat === 'webp' ? 'image/webp' : 'image/png';
        url.searchParams.set('t', tiles.map(tile => tile.x + '.' + tile.y).join(','));
        const value = await readTile(url, options, 'arrayBuffer', 60000);
        const view = new DataView(value);
        let offset = 0;
        for (const tile of tiles) {
            if (offset + 4 > value.byteLength) break;
            const size = view.getUint32(offset);
            offset += 4;
            if (size > value.byteLength - offset) break;
            tile.blob = new Blob([new Uint8Array(value, offset, size)], {type});
            offset += size;
        }
    }
    async function loadTiles(tiles, signal, queueSignal) {
        try {
            await retryTiles(queueSignal, async cache => {
                await readBatch(tiles, {signal, queueSignal, cache});
                tiles = await finishTiles(tiles, signal);
                if (tiles.length) throw Error('Incomplete tiles');
            });
        } catch (error) {
            for (const {job, failure} of tiles) {
                if (signal.aborted || queueSignal.aborted) job.abort();
                else job.callback(null, error.message === 'Incomplete tiles' ? failure : error.message, null, null, 1);
            }
        }
    }

    function tileFailureText(message) {
        const [reason, name] = String(message).split(': ', 2);
        const http = /^Tile HTTP (\d{3})$/.exec(reason);
        if (http) return t(`Сървърът върна HTTP ${http[1]} при зареждане на плочката.`, `The server returned HTTP ${http[1]} for the tile.`);
        const detail = tileErrorCode.test(name) ? ` (${name})` : '';
        switch (reason) {
            case 'Tile network error': return t('Мрежова грешка при изтегляне на плочката', 'Network error while downloading the tile') + detail + '.';
            case 'Tile request timed out': return t('Времето за изтегляне на плочката изтече.', 'The tile download timed out.');
            case 'Unreadable tile image': return t('Браузърът не успя да разчете изображението на плочката', 'The browser could not decode the tile image') + detail + '.';
            case 'Missing tile': return t('Плочката липсва в отговора на сървъра.', 'The tile is missing from the server response.');
            case 'Incomplete tiles': return t('Отговорът с плочките е непълен или невалиден.', 'The tile response is incomplete or invalid.');
            case 'Empty tile response': return t('Сървърът върна празен отговор за плочката.', 'The server returned an empty tile response.');
            default: return t('Изображението не се зареди изцяло. Няма повече подробности.', 'The image could not be fully loaded. No further details are available.');
        }
    }

    async function decodeImage(img, blob) {
        const url = URL.createObjectURL(blob);
        try {
            img.src = url;
            await img.decode();
        } finally {
            URL.revokeObjectURL(url);
        }
    }

    function postponeImages(delay = tileIdleDelay) {
        if (!viewRequests || lifetime.signal.aborted) return;
        clearTimeout(preloadTimer);
        firstFrame.hidden = true;
        readyLevel = 0;
        if (!idleTimer) {
            tileRequests.abort();
            tileRequests = new AbortController();
            dropTiles();
            clearDetail();
        }
        lastMovement = Date.now();
        quietUntil = lastMovement + delay;
        clearTimeout(idleTimer);
        idleTimer = setTimeout(() => {
            idleTimer = null;
            scheduleDetail();
            if (item()) { item().update(true); item().redraw(); }
            prepareNextPage();
            pump();
        }, delay);
    }
    const controls = [el('minus'), el('plus'), fit, left, right];
    controls.forEach(b => b.disabled = true);

    let presenting = false, frameStyle;
    const fullscreen = el('fullscreen');
    const canFullscreen = OpenSeadragon.supportsFullScreen && document.fullscreenEnabled !== false && document.webkitFullscreenEnabled !== false;
    if (canFullscreen) {
        const updateFullscreen = () => {
            const active = OpenSeadragon.isFullScreen();
            if (!active && presenting) endPresentation();
            fullscreen.setAttribute('aria-pressed', String(active));
            fullscreen.title = active ? t('Изход от цял екран', 'Exit full screen') : t('Отвори на цял екран', 'Open full screen');
            fullscreen.setAttribute('aria-label', fullscreen.title);
        };
        fullscreen.onclick = () => {
            if (OpenSeadragon.isFullScreen()) OpenSeadragon.exitFullScreen();
            else OpenSeadragon.requestFullScreen(document.documentElement);
        };
        document.addEventListener(OpenSeadragon.fullScreenEventName, updateFullscreen);
        document.addEventListener(OpenSeadragon.fullScreenErrorEventName, fillWindow);
        updateFullscreen();
        fullscreen.hidden = false;
    }

    // Some embedded browsers deny native fullscreen even in a same-origin, fullscreen-enabled frame.
    function fillWindow() {
        const frame = window.frameElement;
        if (!presenting || !frame || frameStyle !== undefined) return;
        frameStyle = frame.style.cssText;
        frame.style.cssText += ';position:fixed!important;inset:0!important;z-index:2147483647!important;' +
            'width:100%!important;height:100%!important;max-width:none!important;max-height:none!important;margin:0!important;border:0!important';
    }

    let slideDigits = '', cursorTimer, preloadTimer, lastWheel = 0, wheelDirection = 0;
    function showPointer() {
        if (!presenting) return;
        document.body.classList.remove('idle');
        clearTimeout(cursorTimer);
        cursorTimer = setTimeout(() => document.body.classList.add('idle'), 1800);
    }

    function startPresentation(index) {
        if (presenting || lifetime.signal.aborted) return;
        presenting = true;
        if (!canFullscreen) fillWindow();
        else if (!OpenSeadragon.isFullScreen()) OpenSeadragon.requestFullScreen(document.documentElement);
        document.body.classList.add('presenting');
        stopPresentation.hidden = false;
        closeTools(false);
        closePath();
        viewer.setMouseNavEnabled(false);
        viewer.setKeyboardNavEnabled(false);
        stage.focus();
        showPointer();
        // A slide always starts upright, in its composite view, even after inspecting a single ink.
        rotation = 0;
        if (item()) viewer.viewport.setRotation(0, true);
        if (pageIndex !== index) goToPage(index);
        else if (Number(views.value) !== page.views[0].id) openPage();
        else {
            saved = null;
            clearDetail();
            home();
            prepareNextPage();
        }
    }

    function endPresentation() {
        if (!presenting) return;
        presenting = false;
        clearTimeout(cursorTimer);
        clearTimeout(preloadTimer);
        if (frameStyle !== undefined && window.frameElement) window.frameElement.style.cssText = frameStyle;
        frameStyle = undefined;
        document.body.classList.remove('presenting', 'idle');
        curtain.hidden = stopPresentation.hidden = true;
        slideDigits = '';
        wheelDirection = 0;
        if (canFullscreen && OpenSeadragon.isFullScreen()) OpenSeadragon.exitFullScreen();
        if (lifetime.signal.aborted) return;
        viewer.setMouseNavEnabled(true);
        viewer.setKeyboardNavEnabled(true);
        home();
        scheduleDetail();
        prepareNextPage();
        present.focus();
    }

    function stepSlide(direction) {
        slideDigits = '';
        if (!curtain.hidden) {
            curtain.hidden = true;
            if (curtain.textContent && direction > 0) endPresentation();
        } else if (direction > 0 && pageIndex === data.pages.length - 1) {
            curtain.className = '';
            curtain.textContent = t('Край на презентацията. Щракнете за изход.', 'End of slide show. Click to exit.');
            curtain.hidden = false;
        } else goToPage(pageIndex + direction);
    }

    function slideKey(event) {
        // Keep the letter shortcuts usable with a Cyrillic keyboard layout.
        const key = /^Key[BNPW]$/.test(event.code) ? event.code.slice(3).toLowerCase() : event.key.toLowerCase();
        if (key === 'escape') endPresentation();
        else if (key === 'home' || key === 'end' || (key === 'enter' && slideDigits)) {
            curtain.hidden = true;
            goToPage(key === 'home' ? 0 : key === 'end' ? data.pages.length - 1 : Number(slideDigits) - 1);
        } else if (/^[0-9]$/.test(key)) {
            if (slideDigits.length < String(data.pages.length).length + 1) slideDigits += key;
            return;
        } else if (['b', '.', 'w', ','].includes(key)) {
            const white = key === 'w' || key === ',';
            curtain.hidden = !curtain.hidden && !curtain.textContent && white === curtain.classList.contains('white');
            curtain.textContent = '';
            curtain.classList.toggle('white', white);
        } else if (['arrowright', 'arrowdown', 'pagedown', 'enter', ' ', 'n'].includes(key)) stepSlide(1);
        else if (['arrowleft', 'arrowup', 'pageup', 'backspace', 'p'].includes(key)) stepSlide(-1);
        slideDigits = '';
    }

    present.onclick = () => startPresentation(pageIndex);
    stopPresentation.onclick = endPresentation;
    window.addEventListener('pagehide', endPresentation);

    // Let OpenSeadragon pan enlarged pages and handle all two-finger gestures.
    function canSwipe() {
        if (!data || lifetime.signal.aborted) return false;
        if (presenting) return true;
        if (data.pages.length < 2 || (textDocument && !fitMode)) return false;
        const vp = viewer.viewport;
        return item() && Math.max(vp.getZoom(true), vp.getZoom()) <= vp.getHomeZoom() * 1.001;
    }

    // Measure the visible paper in screen pixels, including after a quarter turn.
    function scrollRoom() {
        const bounds = viewer.viewport.viewportToViewerElementRectangle(viewer.world.getHomeBounds()).getBoundingBox();
        return {up: Math.max(0, -bounds.y), down: Math.max(0, bounds.y + bounds.height - stage.clientHeight)};
    }
    function scrollPage(delta) {
        const room = scrollRoom();
        // A trackpad can move less than one pixel while there is still plenty of page left.
        if (!delta || (delta < 0 ? room.up : room.down) < 0.5) return false;
        const pixels = Math.max(-room.up, Math.min(delta, room.down));
        const vp = viewer.viewport;
        vp.panBy(vp.deltaPointsFromPixels(new OpenSeadragon.Point(0, pixels)), true);
        return true;
    }
    function turnPage(direction) {
        goToPage(pageIndex + direction, direction < 0);
    }

    const turnDistance = 48;
    let swipe, dragged = false;
    stage.addEventListener('pointerdown', event => {
        showPointer();
        swipe = null;
        dragged = !event.isPrimary;
        if (dragged || event.button !== 0 || event.target.closest('button')) return;
        const room = event.pointerType === 'touch' && reading() && item() ? scrollRoom() : null;
        if (!room && !canSwipe()) return;
        swipe = {id: event.pointerId, x: event.clientX, y: event.clientY, lastY: event.clientY, room, page, presenting};
        if (presenting && event.pointerType === 'mouse') stage.setPointerCapture(event.pointerId);
    }, true);
    stage.addEventListener('pointermove', event => {
        showPointer();
        if (!swipe || swipe.id !== event.pointerId) return;
        if (Math.hypot(event.clientX - swipe.x, event.clientY - swipe.y) > 10) dragged = true;
        if (swipe.room && reading() && swipe.page === page && item()) {
            scrollPage(swipe.lastY - event.clientY);
            swipe.lastY = event.clientY;
        }
    }, true);
    stage.addEventListener('pointercancel', () => {
        swipe = null;
        dragged = true;
    }, true);
    stage.addEventListener('pointerup', event => {
        if (!swipe || swipe.id !== event.pointerId) return;
        const start = swipe;
        swipe = null;
        const dx = event.clientX - start.x, dy = event.clientY - start.y;
        if (Math.hypot(dx, dy) > 10) dragged = true;
        if (page !== start.page || presenting !== start.presenting || lifetime.signal.aborted) return;
        if (presenting && event.pointerType === 'touch' && !dragged) {
            // Some browsers omit click after a touch on the canvas. Ignore it if it does follow.
            dragged = true;
            stepSlide(1);
            return;
        }
        if (!presenting && event.pointerType === 'touch' && Math.abs(dy) > 1.5 * Math.abs(dx)) {
            // Only deliberate travel past the edge turns a page, at most once per touch.
            if (start.room && reading()) {
                if (-dy >= start.room.down + turnDistance) turnPage(1);
                else if (dy >= start.room.up + turnDistance) turnPage(-1);
            } else if (canSwipe() && Math.abs(dy) >= turnDistance) goToPage(pageIndex + (dy < 0 ? 1 : -1));
            return;
        }
        if (!canSwipe() || Math.abs(dx) < turnDistance || Math.abs(dx) < 1.5 * Math.abs(dy)) return;
        const direction = dx < 0 ? 1 : -1;
        if (presenting) stepSlide(direction);
        else goToPage(pageIndex + direction);
    }, true);
    stage.addEventListener('click', event => {
        // A drag can also produce a synthetic click on release.
        if (presenting && !dragged && !event.target.closest('button')) stepSlide(1);
    });
    stage.addEventListener('contextmenu', event => {
        if (!presenting) return;
        event.preventDefault();
        stepSlide(-1);
    });
    let edgeTravel = 0, lastScroll = 0, turnedDirection = 0, lastTurn = 0;
    stage.addEventListener('wheel', event => {
        if (reading() && !event.ctrlKey) {
            event.preventDefault();
            event.stopPropagation();
            if (!event.deltaY || !item() || lifetime.signal.aborted) return;
            if (!document.hasFocus() && window.frameElement?.matches('iframe.proofview-frame')) {
                stage.focus({preventScroll: true}); // Let Page Up/Down continue inside Fileman's preview.
            }
            const direction = Math.sign(event.deltaY);
            if (event.timeStamp - lastScroll > 180) edgeTravel = turnedDirection = 0;
            lastScroll = event.timeStamp;
            if (turnedDirection === direction && lastScroll - lastTurn < 400) return;
            turnedDirection = 0;
            const unit = event.deltaMode === 1 ? 16 : event.deltaMode === 2 ? stage.clientHeight : 1;
            const delta = event.deltaY * unit;
            // Stop on the last line first. Accumulate small trackpad events only at the edge.
            if (scrollPage(delta)) edgeTravel = 0;
            else {
                if (Math.sign(edgeTravel) !== direction) edgeTravel = 0;
                edgeTravel += delta;
                if (Math.abs(edgeTravel) >= turnDistance) {
                    edgeTravel = 0;
                    turnedDirection = direction;
                    lastTurn = lastScroll;
                    turnPage(direction);
                }
            }
            return;
        }
        if (!presenting) return;
        event.preventDefault();
        const delta = Math.abs(event.deltaX) > Math.abs(event.deltaY) ? event.deltaX : event.deltaY;
        if (!delta || event.ctrlKey) return;
        // Treat inertial trackpad events as one gesture.
        const direction = Math.sign(delta);
        if (direction !== wheelDirection || event.timeStamp - lastWheel > 180) stepSlide(direction);
        lastWheel = event.timeStamp;
        wheelDirection = direction;
    }, {passive: false, capture: true});

    function options(select, values) {
        select.replaceChildren(...values.map(([value, label]) => new Option(label, value)));
        select.hidden = values.length < 2;
    }

    function item() { return viewer && viewer.world.getItemAt(0); }
    function zoomOf(percent) {
        return item().imageToViewportZoom(percent / 100 * page.cssWidth / page.width);
    }
    function percentNow() {
        return 100 * item().viewportToImageZoom(viewer.viewport.getZoom(true)) * page.width / page.cssWidth;
    }
    function reading() {
        return !presenting && widthMode && fitMode;
    }
    function updateViewport(fromTop = true) {
        if (!item()) return;
        const vp = viewer.viewport;
        const paper = viewer.world.getHomeBounds().rotate(vp.getRotation()).getBoundingBox();
        vp.maxZoomLevel = presenting ? vp.getHomeZoom() : Math.max(zoomOf(400), reading() ? 1 / paper.width : vp.getHomeZoom());
        vp.minZoomLevel = Math.min(vp.getHomeZoom(), zoomOf(25));
        if (reading()) {
            vp.zoomTo(1 / paper.width, null, true);
            // Align the top edge of a tall page and keep horizontal movement locked.
            if (fromTop || paper.height <= paper.width / vp.getAspectRatio()) {
                const offset = Math.min(0, paper.width / vp.getAspectRatio() - paper.height) / 2;
                vp.panTo(paper.getCenter().plus(new OpenSeadragon.Point(0, offset).rotate(-vp.getRotation())), true);
            }
        } else if (fitMode) vp.goHome(true);
        vp.applyConstraints(true);
        el('percent').textContent = Math.round(percentNow()) + '%';
    }
    function home() {
        fitMode = true;
        updateViewport();
    }
    function rotate(degrees) {
        if (!item()) return;
        const vp = viewer.viewport;
        vp.setRotation((vp.getRotation() + degrees + 360) % 360, true);
        updateViewport();
    }
    function manual() {
        closePath();
        fitMode = false;
    }
    function doubleClick(event) {
        if (!item() || presenting) return;
        // OpenSeadragon exposes the device only on the original double-click event.
        const touch = event.originalEvent.pointerType === 'touch' || event.originalEvent.changedTouches;
        if (fitMode || (!textDocument && !touch) || event.shift) {
            manual();
            return; // OpenSeadragon zooms around the pointer.
        }
        event.preventDefaultAction = true;
        closePath();
        const vp = viewer.viewport;
        const point = vp.pointFromPixel(event.position, true);
        widthMode = textDocument;
        updateFitLabel();
        home();
        // Keep the tapped line under the finger when returning to the reading width.
        if (reading()) scrollPage(vp.pixelFromPoint(point, true).y - event.position.y);
    }
    function zoomBy(factor) {
        if (!item()) return;
        const vp = viewer.viewport;
        const zoom = Math.max(vp.minZoomLevel, Math.min(vp.maxZoomLevel, vp.getZoom() * factor));
        if (zoom === vp.getZoom()) return;
        manual();
        vp.zoomTo(zoom);
        vp.applyConstraints();
    }

    // Sample one small tile from the selected view, including its original alpha channel.
    function inspectColors(img) {
        const canvas = document.createElement('canvas');
        const width = img.naturalWidth || img.width, height = img.naturalHeight || img.height;
        const scale = Math.min(1, 512 / Math.max(width, height));
        const w = canvas.width = Math.max(1, Math.round(width * scale));
        const h = canvas.height = Math.max(1, Math.round(height * scale));
        const ctx = canvas.getContext('2d');
        ctx.drawImage(img, 0, 0, w, h);
        let px;
        try {
            px = ctx.getImageData(0, 0, w, h).data;
        } catch {
            return {whiteSheet: false, lightEdge: false};
        }
        let whiteSheet = true, lightEdge = false;
        for (let i = 0; i < px.length; i += 4) {
            const light = Math.min(px[i], px[i + 1], px[i + 2]);
            const x = (i / 4) % w;
            // Fractional PDF page dimensions can leave a partly transparent last row or column.
            const samplePaper = (w < 3 || x < w - 1) && (h < 3 || i < (h - 1) * w * 4);
            if ((samplePaper && px[i + 3] < 250) || (px[i + 3] >= 24 && light < 248)) whiteSheet = false;
            if (lightEdge || px[i + 3] < 24 || light < 235) continue;
            lightEdge = (x > 0 && px[i - 1] < 24) || (x + 1 < w && px[i + 7] < 24) ||
                (i >= 4*w && px[i - 4*w + 3] < 24) || (i + 4*w < px.length && px[i + 4*w + 3] < 24);
        }
        return {whiteSheet, lightEdge: !whiteSheet && lightEdge};
    }

    // The white box of a logo must not turn a text document into a proof.
    const defaultBackground = colors => !textDocument && colors.lightEdge ? 'checker' : 'white';

    const viewStyles = new Map();
    const backgroundPrefix = 'proofview.background.';
    const backgroundLifetime = 7 * 24 * 60 * 60 * 1000;
    const backgrounds = {
        white: {label: t('Бял фон', 'White background'), next: 'checker'},
        checker: {label: t('Шахматен фон', 'Checkerboard background'), next: 'black'},
        black: {label: t('Черен фон', 'Black background'), next: 'white'}
    };
    function savedBackground(storage, key) {
        const entry = storage.getItem(key);
        if (!entry) return;
        const [mode, until] = entry.split('|');
        const expiry = Number(until);
        if (Object.hasOwn(backgrounds, mode) && Number.isFinite(expiry) && expiry > Date.now()) return mode;
        storage.removeItem(key);
    }

    function viewStyle(key) {
        if (!viewStyles.has(key)) {
            const settings = {storageKey: backgroundPrefix + urls.backgroundKey + '.' + key};
            try {
                if (urls.backgroundKey) settings.background = savedBackground(localStorage, settings.storageKey);
            } catch { /* Storage can be disabled in an embedded viewer. */ }
            viewStyles.set(key, settings);
        }
        return viewStyles.get(key);
    }

    // The quick preview shows the same artwork as the first page's default view.
    let style = viewStyle('0/0');
    if (style.background) document.body.dataset.background = style.background;
    function showBackground(mode) {
        document.body.dataset.background = mode;
        const {label, next} = backgrounds[mode];
        background.title = label + ' → ' + backgrounds[next].label;
        background.setAttribute('aria-label', background.title);
        background.querySelector('.tool-label').textContent = background.title;
        background.hidden = false;
    }
    background.onclick = () => {
        const next = backgrounds[document.body.dataset.background].next;
        style.background = next;
        if (urls.backgroundKey) {
            try {
                const storage = localStorage;
                for (const key of Object.keys(storage)) {
                    if (key.startsWith(backgroundPrefix)) savedBackground(storage, key);
                }
                storage.setItem(style.storageKey, next + '|' + (Date.now() + backgroundLifetime));
            } catch { /* The in-memory choice still applies if storage is unavailable or full. */ }
        }
        showBackground(next);
    };
    function applyStyle() {
        showBackground(style.background || 'white');
        thinLines.setAttribute('aria-pressed', String(!!style.outline));
        const note = el('inspection-note');
        note.hidden = !style.outline;
        note.textContent = t('Помощни контури · Изключете режима за оригиналния изглед.', 'Inspection outlines · Turn off for the original view.');
    }

    let overviewDrawn = false;
    const heldTiles = new Set();
    function releaseTiles() {
        detailRequest = null;
        updateLoading();
        for (const job of heldTiles) job.abort();
        heldTiles.clear();
    }
    function clearDetail() {
        clearTimeout(detailTimer);
        if (detailRequest) detailRequest.abort();
        if (detailImage) viewer.removeOverlay(detailImage);
        detailKey = detailImage = null;
        releaseTiles();
    }

    function scheduleDetail() {
        if (!urls.detail || !detailItem || document.hidden || detailItem !== item()) {
            thinLines.hidden = true;
            clearDetail();
            return;
        }
        const view = page.views.find(v => v.id === Number(views.value));
        thinLines.hidden = !view || view.detail === false;
        const highZoom = Math.round(percentNow()) >= 380;
        if (presenting || idleTimer || thinLines.hidden || (!style.outline && !highZoom)) { clearDetail(); return; }
        const bounds = detailItem.viewportToImageRectangle(viewer.viewport.getBounds(true).getBoundingBox());
        const x = Math.max(0, Math.floor(bounds.x)), y = Math.max(0, Math.floor(bounds.y));
        const right = Math.min(page.width, Math.ceil(bounds.x + bounds.width));
        const bottom = Math.min(page.height, Math.ceil(bounds.y + bounds.height));
        if (right <= x || bottom <= y) { clearDetail(); return; }
        const params = {p: page.id, v: view.id, x, y, right, bottom};
        if (style.outline) {
            params.thin = params.outline = 1;
            params.screenWidth = Math.max(1, Math.min(8192, Math.round((right - x) *
                detailItem.viewportToImageZoom(viewer.viewport.getZoom(true)))));
        }
        const key = JSON.stringify(params) + viewer.viewport.getRotation();
        if (key === detailKey) return;
        clearDetail();
        detailKey = key;
        const locationOnPage = detailItem.imageToViewportRectangle(x, y, right - x, bottom - y);
        const url = new URL(urls.detail, location.href);
        for (const [k,v] of Object.entries(params)) url.searchParams.set(k, v);
        // The outlines replace the tiles. At high zoom the tiles show the area until the vector detail arrives.
        if (params.outline) {
            tileRequests.abort();
            tileRequests = new AbortController();
            dropTiles();
        }
        const request = detailRequest = new AbortController();
        updateLoading();
        function useTileFallback() {
            releaseTiles();
            detailItem.update(true);
            detailItem.redraw();
        }
        async function loadDetail(attempt) {
            let objectUrl;
            try {
                const {status, value} = await readRaster(url, {signal: request.signal, priority: 'high'});
                if (request.signal.aborted) return;
                if (status === 503 && attempt < 2) {
                    detailTimer = setTimeout(() => loadDetail(attempt + 1), 2000);
                    return;
                }
                if (status === 204) {
                    if (params.outline) el('inspection-note').textContent = t('В този участък няма видими векторни контури.', 'No visible vector edges in this area.');
                    useTileFallback();
                    return;
                }
                if (status !== 200) throw Error();
                const img = new Image();
                img.className = 'proof-detail';
                img.alt = '';
                objectUrl = URL.createObjectURL(value);
                img.src = objectUrl;
                await img.decode();
                if (request.signal.aborted) return;
                detailImage = img;
                viewer.addOverlay({element: img, location: locationOnPage, checkResize: false,
                    rotationMode: OpenSeadragon.OverlayRotationMode.EXACT});
                preview.hidden = true;
                firstFrame.hidden = true;
                msg.textContent = '';
                updateLoading();
                if (params.outline) applyStyle();
            } catch {
                if (request.signal.aborted) return;
                useTileFallback();
                if (params.outline) {
                    el('inspection-note').textContent = t('Помощните контури не се заредиха. Показан е оригиналният изглед.', 'Inspection outlines are unavailable. Showing the original view.');
                }
            } finally {
                if (objectUrl) URL.revokeObjectURL(objectUrl);
            }
        }
        const delay = highZoom ? detailIdleDelay : tileIdleDelay;
        const deadline = (lastMovement || Date.now()) + delay;
        detailTimer = setTimeout(() => loadDetail(0), Math.max(0, deadline - Date.now()));
    }

    function tileSource(page, selectedView) {
        const {id: pageId, width, height, maxLevel} = page;
        const view = selectedView.id, empty = selectedView.empty || {};
        return {width, height, tileSize: data.tileSize, tileOverlap: 0,
            minLevel: Math.min(maxLevel, Math.floor(Math.log2(data.tileSize))), maxLevel,
            // Tile URLs have no image extension for OpenSeadragon to infer transparency from.
            hasTransparency() { return true; },
            getTileUrl(level, x, y) {
                const columns = Math.ceil(width / (data.tileSize * 2 ** (maxLevel - level)));
                if (empty[level] && empty[level].includes(y * columns + x)) {
                    return 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';
                }
                const url = new URL(urls.tile, location.href);
                for (const [k,v] of Object.entries({p: pageId, v: view, z: level, x, y})) url.searchParams.set(k, v);
                return url.href;
            }};
    }

    // Match the initial zoom and visible rows, including high-density displays.
    function fittedPage(source, fromBottom = false) {
        const {width, height, maxLevel, minLevel, tileSize} = source;
        const visibleHeight = widthMode && !presenting
            ? Math.min(height, width * Math.max(1, stage.clientHeight) / Math.max(1, stage.clientWidth)) : height;
        const scale = Math.min(stage.clientWidth / width, stage.clientHeight / visibleHeight) * OpenSeadragon.pixelDensityRatio;
        let level = maxLevel;
        while (level > minLevel && scale * 2 ** (maxLevel - level) < viewer.minPixelRatio) level--;
        const divisor = 2 ** (maxLevel - level);
        const w = Math.ceil(width / divisor), h = Math.ceil(visibleHeight / divisor);
        const top = fromBottom ? Math.ceil(height / divisor) - h : 0;
        const tiles = [];
        for (let y = Math.floor(top / tileSize); y * tileSize < top + h; y++) {
            for (let x = 0; x * tileSize < w; x++) {
                const src = source.getTileUrl(level, x, y);
                if (!src.startsWith('data:')) tiles.push({x, y, job: {src}});
            }
        }
        return {level, w, h, top, tiles};
    }

    // Bridge viewer.open() and the first complete draw without flashing a blank or low-resolution page.
    const firstFrame = document.createElement('canvas');
    firstFrame.id = 'first-frame';
    firstFrame.hidden = true;
    preview.before(firstFrame);
    let readyLevel = 0;
    function showCachedPage(source) {
        if (data.pages.length < 2 || rotation) return;
        const {level, w, h, top, tiles} = fittedPage(source, enterAtBottom);
        if (!tiles.length || !tiles.every(({job}) => rasterCache.has(job.src))) return;
        readyLevel = level;
        if (w * h > maxDecodedPixels || !tiles.every(({job}) => decodedTiles.has(job.src))) return;
        firstFrame.width = w;
        firstFrame.height = h;
        const ctx = firstFrame.getContext('2d');
        for (const {x, y, job} of tiles) {
            ctx.drawImage(decodedTiles.get(job.src), x * source.tileSize, y * source.tileSize - top);
        }
        preview.hidden = true;
        firstFrame.hidden = false;
    }

    let preload;
    function cancelPreload() {
        clearTimeout(preloadTimer);
        if (preload) preload.controller.abort();
        preload = null;
    }
    function prepareNextPage() {
        clearTimeout(preloadTimer);
        const next = data.pages[pageIndex + 1];
        if (!next || !urls.tiles || document.hidden || lifetime.signal.aborted) return;
        preloadTimer = setTimeout(async () => {
            if (!fitMode || !detailItem || viewer.viewport.getRotation() || document.hidden ||
                Number(views.value) !== page.views[0].id || msg.textContent || style.outline && !presenting) return;
            if (idleTimer || tileLoads || !detailItem.getFullyLoaded() || !detailItem.lastDrawn.length) {
                prepareNextPage();
                return;
            }
            const source = tileSource(next, next.views[0]);
            const {tiles, level} = fittedPage(source);
            const missing = tiles.filter(({job}) => !rasterCache.has(job.src));
            if (!missing.length || preload?.target === next && preload.level === level) return;
            cancelPreload();
            const request = preload = {target: next, level, controller: new AbortController()};
            const signal = request.controller.signal;
            try {
                for (let i = 0; i < missing.length && !signal.aborted; i += tileBatchSize) {
                    const batch = missing.slice(i, i + tileBatchSize);
                    await readBatch(batch, {signal, cache: 'default', priority: 'low'});
                    if (signal.aborted) break;
                    await Promise.all(batch.map(({job, blob}) => blob?.size && decodeTile(job.src, blob, signal)));
                }
            } catch { /* The foreground loader retries any missing tiles. */ }
            finally { if (preload === request) preload = null; }
        }, 500);
    }

    function openView(keepPosition) {
        cancelPreload();
        if (viewRequests) {
            postponeImages(presenting ? 0 : switchDelay);
            viewRequests.abort();
            tileRequests.abort();
            dropTiles();
        }
        viewRequests = new AbortController();
        tileRequests = new AbortController();
        overviewDrawn = false;
        detailItem = null;
        thinLines.hidden = true;
        clearDetail();
        if (item()) rotation = viewer.viewport.getRotation();
        if (keepPosition && item()) {
            saved = {center: viewer.viewport.getCenter(true), zoom: viewer.viewport.getZoom(true), fitMode};
        } else if (!keepPosition) saved = null;
        const view = Number(views.value);
        const selectedView = page.views.find(v => v.id === view);
        if (pageIndex !== 0 || view !== page.views[0].id) preview.hidden = true;
        msg.textContent = '';
        const source = tileSource(page, selectedView);
        const key = page.id + '/' + view;
        if (!keepPosition) showCachedPage(source);
        overviewUrl = source.getTileUrl(source.minLevel, 0, 0);
        overviewImage = overviewUrl.startsWith('data:') || readyLevel > source.minLevel ? null : singleTile(overviewUrl, viewRequests.signal);
        const signal = viewRequests.signal;
        const settings = viewStyle(key);
        const sampleImage = firstFrame.hidden ? overviewImage : Promise.resolve(firstFrame);
        if (sampleImage) {
            sampleImage.then(sample => {
                if (signal.aborted || (settings.background !== undefined && settings.outline !== undefined)) return;
                const colors = inspectColors(sample);
                if (settings.background === undefined) settings.background = defaultBackground(colors);
                if (settings.outline === undefined) settings.outline = !!(!textDocument && urls.detail && selectedView.detail && colors.whiteSheet);
                if (settings === style) { applyStyle(); scheduleDetail(); }
            }).catch(() => {});
        }
        style = settings;
        applyStyle();
        viewer.open(source);
        prepareNextPage();
    }
    function openPage() {
        page = data.pages[pageIndex];
        stage.style.setProperty('--slide-ratio', page.width / page.height);
        pageNumber.value = pageIndex + 1;
        if (!pages.hidden) pages.value = pageIndex;
        previousPage.disabled = pageIndex === 0;
        nextPage.disabled = pageIndex === data.pages.length - 1;
        options(views, page.views.map(v => [v.id, v.name || t('Общ изглед','Composite')]));
        if (page.sheet && page.views.length === 1 && page.views[0].name) {
            views.hidden = false;
        }
        const note = el('note');
        note.hidden = !page.note;
        note.textContent = page.note === 'mixed' ? t('Страницата съдържа и графика извън слоевете.', 'This page also contains artwork outside its layers.') :
            t('Някои слоеве са достъпни само в общия изглед.', 'Some layers are available only in the composite.');
        openView(false);
        if (page.note === 'platesOnly') {
            note.textContent = t('Няма общ изглед за този лист. Показана е отделна пластина.', 'No composite is available for this sheet. Showing an individual plate.');
        } else if (page.note === 'partialInks') {
            note.textContent = t('Някои мастила са извън общия изглед.', 'Some inks are excluded from the composite.');
        } else if (page.omittedInks && page.omittedInks.length) {
            note.hidden = false;
            note.textContent = t('Извън общия изглед: ', 'Excluded from composite: ') + page.omittedInks.join(', ');
        }
    }
    function goToPage(index, fromBottom = false) {
        if (index < 0 || index >= data.pages.length || index === pageIndex) return;
        closePath();
        enterAtBottom = fromBottom;
        pageIndex = index;
        openPage();
    }

    function commitPageNumber() {
        const value = pageNumber.value.trim();
        if (/^\d+$/.test(value)) goToPage(Math.max(0, Math.min(data.pages.length, Number(value)) - 1));
        pageNumber.value = pageIndex + 1;
    }

    function start(manifest) {
        data = manifest;
        present.hidden = data.pages.length < 2 && urls.mode !== 'slides';
        if (data.pages.length > 1) {
            el('page-nav').hidden = false;
            if (data.pages.some(p => p.sheet)) {
                el('page-position').hidden = true;
                options(pages, data.pages.map((p, i) => [i, p.sheet ?
                    t('Лист ', 'Sheet ') + p.sheet + ' · ' + (p.side === 'back' ? t('Гръб', 'Back') : t('Лице', 'Front')) :
                    t('Страница ', 'Page ') + (i + 1)]));
            } else {
                el('page-total').textContent = '/ ' + data.pages.length;
                pageNumber.style.width = Math.max(2, String(data.pages.length).length) + 'ch';
            }
        }
        viewer = OpenSeadragon({id: 'canvas', showNavigationControl: false, showNavigator: false, blendTime: 0,
            drawerOptions: {webgl: {unpackWithPremultipliedAlpha: true}},
            // Prefer at least 1.5 source pixels per display pixel for small type, where available.
            minPixelRatio: textDocument ? 1 / 3 : OpenSeadragon.DEFAULT_SETTINGS.minPixelRatio,
            animationTime: 0.18, visibilityRatio: textDocument ? 1 : 0.2, crossOriginPolicy: false, maxZoomPixelRatio: 8, imageLoaderLimit: 2,
            // Every missing tile of a view arrives in the same frame and travels in one batch.
            maxTilesPerFrame: 256,
            gestureSettingsMouse: {clickToZoom: false, dblClickToZoom: true, scrollToZoom: true},
            gestureSettingsTouch: {pinchToZoom: true, clickToZoom: false, dblClickDragToZoom: false, flickEnabled: true}});
        viewer.drawer.canvas.classList.add('proof-tiles');
        // Keep the native loader for local transparent tiles. Network tiles share the proof request queue.
        const nativeAdd = viewer.imageLoader.addJob.bind(viewer.imageLoader);
        viewer.imageLoader.addJob = job => {
            if (job.src.startsWith('data:')) return nativeAdd(job);
            if (job.tile.level < readyLevel) {
                coarserTiles.add(job);
                return true;
            }
            const overview = job.src === overviewUrl;
            // A new view may still need its base image while waiting for the outline crop.
            if (detailRequest && style.outline && !overview) {
                heldTiles.add(job);
                return false;
            }
            if (!overview && urls.tiles) {
                queueTile(job);
                return true;
            }
            const signal = overview ? viewRequests.signal : tileRequests.signal;
            const image = overview ? (overviewImage ??= singleTile(job.src, signal)) : singleTile(job.src, signal);
            image.then(value => {
                if (signal.aborted) job.abort();
                else job.callback(value, null, null, 'image', 1);
            }, error => {
                if (signal.aborted) job.abort();
                else job.callback(null, error.message, null, null, 1);
            });
            return true;
        };
        let lastBounds;
        const boundsNow = () => viewer.viewport.getBounds(true);
        viewer.addHandler('open', () => {
            viewer.viewport.setRotation(rotation, true);
            left.hidden = right.hidden = !viewer.drawer.canRotate();
            if (saved && !saved.fitMode) {
                manual();
                viewer.viewport.zoomTo(saved.zoom, null, true);
                viewer.viewport.panTo(saved.center, true);
                updateViewport();
            } else home();
            if (enterAtBottom && reading()) scrollPage(Infinity);
            enterAtBottom = false;
            saved = null;
            controls.forEach(b => b.disabled = false);
            detailItem = item();
            const getLoadArea = detailItem.getLoadArea.bind(detailItem);
            // OpenSeadragon can still draw cached tiles while the network load area is empty.
            detailItem.getLoadArea = () => idleTimer || (detailRequest && style.outline && overviewDrawn) ? null : getLoadArea();
            lastBounds = boundsNow();
            scheduleDetail();
        });
        viewer.addHandler('update-viewport', () => {
            // While a gesture suspends loading, OpenSeadragon can report fully loaded with no tiles drawn.
            if ((!preview.hidden || !firstFrame.hidden) && !idleTimer && !msg.textContent && detailItem &&
                detailItem.getFullyLoaded() && detailItem.lastDrawn.length) {
                preview.hidden = firstFrame.hidden = true;
                firstFrame.width = firstFrame.height = 0;
            }
        });
        viewer.addHandler('viewport-change', () => {
            if (!detailItem) return;
            const bounds = boundsNow();
            if (!bounds.equals(lastBounds)) postponeImages(reading() ? switchDelay : tileIdleDelay);
            lastBounds = bounds;
        });
        for (const event of ['canvas-drag', 'canvas-drag-end']) {
            viewer.addHandler(event, e => {
                if (swipe || canSwipe() || (reading() && e.pointerType === 'touch')) e.preventDefaultAction = true;
                else if (event === 'canvas-drag' && detailItem) postponeImages();
            });
        }
        for (const event of ['canvas-pinch', 'canvas-scroll', 'rotate']) {
            viewer.addHandler(event, () => { if (detailItem) postponeImages(); });
        }
        document.addEventListener('visibilitychange', scheduleDetail);
        document.addEventListener('visibilitychange', () => document.hidden ? cancelPreload() : prepareNextPage());
        window.addEventListener('pagehide', cancelPreload);
        window.addEventListener('pagehide', clearDetail);
        window.addEventListener('pageshow', scheduleDetail);
        viewer.addHandler('canvas-click', event => {
            if (!event.quick || presenting || dragged || dismissedMenu) return;
            // A double-click near the top left must zoom without hitting a newly opened link.
            pathTimer = setTimeout(() => { filename.open = true; }, viewer.dblClickTimeThreshold);
        });
        for (const event of ['canvas-scroll','canvas-pinch']) viewer.addHandler(event, manual);
        viewer.addHandler('canvas-double-click', doubleClick);
        viewer.addHandler('animation', () => { if (item()) el('percent').textContent = Math.round(percentNow()) + '%'; });
        // OpenSeadragon adjusts zoom again after dispatching its resize events.
        let keepTop = true;
        viewer.addHandler('resize', () => {
            keepTop = !lastBounds || viewer.viewport.getRotation() !== 0 || lastBounds.y <= 0.001;
        });
        viewer.addHandler('after-resize', () => requestAnimationFrame(() => updateViewport(keepTop)));
        viewer.addHandler('tile-load-failed', event => {
            if (event.tiledImage !== detailItem || msg.hasChildNodes()) return;
            msg.textContent = tileFailureText(event.message);
            addRetryButton(() => openView(true));
        });
        viewer.addHandler('tile-loaded', event => {
            if (event.tiledImage === detailItem && event.tile.getUrl() === overviewUrl) overviewDrawn = true;
        });
        pages.onchange = () => goToPage(Number(pages.value));
        previousPage.onclick = () => goToPage(pageIndex - 1);
        nextPage.onclick = () => goToPage(pageIndex + 1);
        pageNumber.onfocus = () => pageNumber.select();
        pageNumber.onblur = commitPageNumber;
        pageNumber.onkeydown = event => {
            if (event.key === 'Escape') pageNumber.value = pageIndex + 1;
            else if (event.key !== 'Enter') return;
            event.preventDefault();
            el('stage').focus();
        };
        document.addEventListener('keydown', event => {
            if (present.hidden || !style || event.altKey || event.ctrlKey || event.metaKey) return;
            if (presenting) {
                if (event.key === 'Tab' || (event.target.closest?.('button') && ['Enter', ' '].includes(event.key))) return;
                event.preventDefault();
                event.stopPropagation();
                if (!event.repeat) slideKey(event);
                return;
            }
            if (event.target.closest?.('input, select, textarea, [contenteditable]')) return;
            if (event.key === 'F5') {
                event.preventDefault();
                startPresentation(event.shiftKey ? pageIndex : 0);
                return;
            }
            if (event.shiftKey || data.pages.length < 2) return;
            if (event.key !== 'PageUp' && event.key !== 'PageDown') return;
            event.preventDefault();
            event.stopPropagation();
            goToPage(pageIndex + (event.key === 'PageDown' ? 1 : -1));
        }, true);
        views.onchange = () => openView(true);
        thinLines.onclick = () => {
            style.outline = !style.outline;
            applyStyle();
            postponeImages();
        };
        fit.onclick = () => {
            widthMode = textDocument && !widthMode;
            updateFitLabel();
            home();
        };
        left.onclick = () => rotate(-90);
        right.onclick = () => rotate(90);
        el('minus').onclick = () => zoomBy(1/1.4);
        el('plus').onclick = () => zoomBy(1.4);
        stage.addEventListener('keydown', event => {
            if (presenting || !item()) return;
            const k = event.key, vp = viewer.viewport;
            const delta = {ArrowLeft: [-70,0], ArrowRight: [70,0], ArrowUp: [0,-70], ArrowDown: [0,70]}[k];
            if (delta) vp.panBy(vp.deltaPointsFromPixels(new OpenSeadragon.Point(...delta)));
            else if (k === '+' || k === '=') zoomBy(1.4);
            else if (k === '-') zoomBy(1/1.4);
            else if (k === 'Home') home();
            else return;
            event.preventDefault();
            event.stopPropagation();
            vp.applyConstraints();
        }, true);
        openPage();
    }

    function expireAt(deadline) {
        clearTimeout(expiresTimer);
        const remaining = deadline - Date.now();
        if (remaining > 0) {
            expiresTimer = setTimeout(() => expireAt(deadline), Math.min(remaining, 2147483647));
            return;
        }
        clearTimeout(poll);
        clearTimeout(idleTimer);
        lifetime.abort();
        cancelPreload();
        if (presenting) endPresentation();
        else if (OpenSeadragon.isFullScreen()) OpenSeadragon.exitFullScreen();
        rasterCache.clear();
        decodedTiles.clear();
        decodedPixels = 0;
        firstFrame.hidden = true;
        firstFrame.width = firstFrame.height = 0;
        rasterBytes = 0;
        if (viewRequests) viewRequests.abort();
        if (tileRequests) tileRequests.abort();
        dropTiles();
        preview.onload = null;
        preview.onerror = null;
        preview.hidden = true;
        preview.removeAttribute('src');
        detailItem = null;
        clearDetail();
        if (viewer) viewer.destroy();
        document.querySelector('header').hidden = true;
        el('note').hidden = true;
        el('inspection-note').hidden = true;
        style = null;
        msg.textContent = t('Срокът на линка изтече.', 'This viewing link has expired.');
    }

    function prepare(retry) {
        if (busy || !urls.prepare) return;
        busy = true;
        const url = new URL(urls.prepare, location.href);
        if (retry) url.searchParams.set('retry', '1');
        readProof(url, {method:'POST', headers:{'X-Requested-With':'XMLHttpRequest'}}, 'text').catch(() => {}).finally(() => {busy = false;});
    }
    async function check(initial) {
        try {
            let manifest;
            try {
                if (initial && urls.manifestData) manifest = JSON.parse(urls.manifestData);
            } catch { /* The manifest request below replaces unreadable embedded data. */ }
            if (!manifest) {
                const {response, value} = await readProof(urls.manifest, {}, 'json');
                if (!response.ok) throw Error();
                manifest = value;
            }
            if (Number.isFinite(manifest.expiresIn)) {
                expireAt(Date.now() + 1000 * manifest.expiresIn);
                if (manifest.expiresIn <= 0) return;
            }
            if (manifest.status === 'ready') {
                start(manifest);
                setPreparation('');
                return;
            }
            if (!preview.hasAttribute('src') && !previewBusy && previewAttempts < 2) {
                previewAttempts++;
                previewBusy = true;
                readProof(urls.preview, {signal: lifetime.signal}, 'blob', OpenSeadragon.DEFAULT_SETTINGS.timeout).then(async ({value}) => {
                    if (!value || viewer || lifetime.signal.aborted) return;
                    await decodeImage(preview, value);
                    if (!viewer && !lifetime.signal.aborted) {
                        showBackground(style.background || defaultBackground(inspectColors(preview)));
                        preview.hidden = false;
                    }
                }).catch(() => { preview.removeAttribute('src'); }).finally(() => { previewBusy = false; });
            }
            if (manifest.status === 'error') {
                setPreparation('');
                msg.textContent = manifest.error || t('Изгледът не може да бъде подготвен.', 'The preview could not be prepared.');
                if (urls.prepare) {
                    addRetryButton(() => {
                        msg.textContent = '';
                        setPreparation(t('Подготовка…','Preparing…'));
                        prepare(true);
                        poll = setTimeout(() => check(false), 1500);
                    });
                }
                return;
            }
            setPreparation(t('Подготвят се слоевете и увеличението…','Preparing layers and zoom…'));
            if (initial || manifest.waitingForConversion) prepare(false);
            poll = setTimeout(() => check(false), manifest.waitingForConversion ? 5000 : 2000);
        } catch {
            setPreparation('');
            if (!lifetime.signal.aborted) msg.textContent = t('Изгледът е недостъпен. Проверете връзката или валидността на линка.', 'Preview unavailable. Check the connection or link validity.');
        }
    }
    document.addEventListener('visibilitychange', pump);
    window.addEventListener('pagehide', () => clearTimeout(poll));
    updateLoading();
    check(true);
})();
