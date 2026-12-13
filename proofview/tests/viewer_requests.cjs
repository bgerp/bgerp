// Run with Node.js, Playwright and its Chromium browser, or set CHROMIUM_PATH.
const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium, devices} = require('playwright');

// The batched tile response: a 4-byte big-endian length before each image.
function tileBatch(url, image) {
    const size = Buffer.alloc(4);
    size.writeUInt32BE(image.length);
    return Buffer.concat(url.searchParams.get('t').split(',').flatMap(() => [size, image]));
}

test('a settled view loads its sharpest tiles in one request and shares one rate limit', async () => {
    const root = path.join(__dirname, '..');
    const template = fs.readFileSync(path.join(root, 'tpl/Viewer.shtml'), 'utf8');
    const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIHWP4z8DwHwAFgAI/ScLbtAAAAABJRU5ErkJggg==', 'base64');
    const webp = Buffer.from('UklGRhwAAABXRUJQVlA4TA8AAAAvAAAAEAcQ/Y9uBiKi/wEA', 'base64');
    const browser = await chromium.launch({executablePath: process.env.CHROMIUM_PATH});
    try {
        const page = await browser.newPage(devices['Pixel 7']);
        const errors = [];
        const unpacedImages = [];
        page.on('pageerror', error => errors.push(error.message));
        const touch = await page.context().newCDPSession(page);
        const paper = {width: 8000, height: 6000, cssWidth: 2000, maxLevel: 13, views: [{id: 0, detail: true}]};
        let limitDetail = false;
        await page.addInitScript(() => {
            const fetch = window.fetch;
            window.requests = [];
            window.fetch = async (...args) => {
                const entry = {url: new URL(args[0], location.href).href, start: performance.now()};
                window.requests.push(entry);
                try {
                    const response = await fetch(...args);
                    entry.status = response.status;
                    return response;
                } finally {
                    entry.end = performance.now();
                }
            };
        });
        await page.route('http://proof.test/**', async route => {
            const url = new URL(route.request().url());
            const name = url.pathname.slice(1);
            if (name === 'proof') {
                const slots = {LANG: 'en', NAME: 'Proof', CSS: 'css/viewer.css', JS: 'js/viewer.js',
                    OSD: 'js/openseadragon-6.1.1.min.js', MANIFEST: 'manifest', TILE: 'tile', TILES: 'tiles', DETAIL: 'detail'};
                return route.fulfill({contentType: 'text/html', body: template.replace(/\[#(\w+)#\]/g, (_, key) => slots[key] || '')});
            }
            if (name.startsWith('css/') || name.startsWith('js/')) return route.fulfill({path: path.join(root, name)});
            if (name === 'manifest') return route.fulfill({json: {status: 'ready', tileSize: 512,
                pages: [0, 1, 2].map(id => ({...paper, id, views: [{id: 0, detail: id !== 1}]}))}});
            if (route.request().resourceType() === 'image') unpacedImages.push(name);
            if (limitDetail && name === 'detail') {
                limitDetail = false;
                return route.fulfill({status: 429, headers: {'Retry-After': '2'}});
            }
            await new Promise(resolve => setTimeout(resolve, 320));
            if (name === 'detail' && url.searchParams.get('p') === '2') {
                return route.fulfill({status: 204});
            }
            const image = url.searchParams.get('p') === '1' ? png : webp;
            if (name === 'tiles') return route.fulfill({contentType: 'application/octet-stream', body: tileBatch(url, image)});
            return route.fulfill({contentType: image === png ? 'image/png' : 'image/webp', body: image});
        });
        const isBatch = r => r.url.includes('/tiles?');
        const isTile = r => r.url.includes('/tile?') || isBatch(r);
        await page.goto('http://proof.test/proof');
        await page.waitForFunction(() => requests.some(r => r.url.includes('/tiles?') && r.status === 200));
        const initial = await page.evaluate(() => requests.slice());
        assert(initial[1].start - initial[0].end < 1500, 'Initial overview should load immediately');
        assert.equal(initial.filter(isBatch).length, 1, 'The first view needs one tile batch');
        assert(!initial.some(r => r.url.includes('/tile?') && !r.url.includes('z=9&')), 'Only the overview travels alone');

        const send = (type, points) => touch.send('Input.dispatchTouchEvent', {
            type, touchPoints: points.map(([x, y], i) => ({x, y, id: i + 1}))
        });
        const start = await page.evaluate(() => {
            const viewer = OpenSeadragon.getViewer(document.getElementById('canvas'));
            let bounds = viewer.viewport.getBounds(true);
            viewer.addHandler('viewport-change', () => {
                const next = viewer.viewport.getBounds(true);
                if (!bounds.equals(next)) window.lastMove = performance.now();
                bounds = next;
            });
            for (const event of ['canvas-drag', 'canvas-pinch']) {
                viewer.addHandler(event, () => { window.lastMove = performance.now(); });
            }
            return performance.now();
        });
        for (let pinch = 0; pinch < 3; pinch++) {
            await send('touchStart', [[170, 400], [220, 400]]);
            for (let d = 10; d <= 70; d += 10) {
                await send('touchMove', [[170 - d, 400], [220 + d, 400]]);
                await page.waitForTimeout(25);
            }
            await send('touchEnd', []);
        }
        await send('touchStart', [[260, 440]]);
        for (let d = 20; d <= 140; d += 20) {
            await send('touchMove', [[260 - d, 440 - d]]);
            await page.waitForTimeout(30);
        }
        await send('touchEnd', []);
        limitDetail = true;
        await page.waitForFunction(() => requests.some(r => r.status === 429));
        await page.locator('#loading', {hasText: 'Waiting for the request limit to clear'}).waitFor();
        await page.locator('img.proof-detail').waitFor();
        await page.locator('#loading').waitFor({state: 'hidden'});
        await page.waitForFunction(() => requests.some(r => r.status === 429 && requests.some(s => s.start > r.end && s.status === 200)));
        const {requests, lastMove} = await page.evaluate(() => ({requests: window.requests, lastMove: window.lastMove}));
        const gesture = requests.filter(r => r.start >= start);
        const limited = requests.find(r => r.status === 429);
        assert(isBatch(gesture[0]), 'The sharpest tiles should come before the vector detail');
        const tileDelay = gesture[0].start - lastMove;
        assert(tileDelay >= 280 && tileDelay < 800, 'Tiles should load 0.3 seconds after the gesture, measured ' + tileDelay + ' ms');
        assert.equal(gesture.filter(r => isTile(r) && r.start < limited.start).length, 1, 'One batch per settled view');
        assert.equal(new Set(gesture.filter(isBatch).map(r => new URL(r.url).searchParams.get('z'))).size, 1, 'No intermediate levels');
        const detailDelay = limited.start - lastMove;
        assert(detailDelay >= 1480 && detailDelay < 1950,
            'Detail should get the next available slot after 1.5 seconds of idle, measured ' + detailDelay + ' ms');
        assert(requests.find(r => r.start > limited.end).start - limited.end >= 1980, 'Honor Retry-After');
        for (const [i, request] of requests.entries()) {
            assert(requests.slice(i).filter(r => r.start - request.start < 1000).length <= 4);
            assert(requests.filter(r => r.start <= request.start && (!r.end || r.end > request.start)).length <= 2);
        }
        const firstCropCount = requests.filter(r => r.url.includes('/detail?')).length;
        const pose = await page.evaluate(() => {
            const vp = OpenSeadragon.getViewer(document.getElementById('canvas')).viewport;
            const center = vp.getCenter(true);
            return {zoom: vp.getZoom(true), x: center.x, y: center.y};
        });
        await page.locator('#minus').click();
        await page.waitForFunction(() => parseInt(document.querySelector('#percent').textContent) < 380 && !document.querySelector('.proof-detail'));
        await page.evaluate(({zoom, x, y}) => {
            const vp = OpenSeadragon.getViewer(document.getElementById('canvas')).viewport;
            vp.zoomTo(zoom, null, true);
            vp.panTo(new OpenSeadragon.Point(x, y), true);
        }, pose);
        await page.locator('img.proof-detail').waitFor();
        assert.equal(await page.evaluate(() => window.requests.filter(r => r.url.includes('/detail?')).length),
            firstCropCount, 'An identical detail crop should be restored from memory');
        const switchTime = await page.evaluate(() => {
            const time = performance.now();
            document.querySelector('#next-page').click();
            document.querySelector('#next-page').click();
            return time;
        });
        await page.waitForFunction(() => requests.some(r => r.url.includes('/tiles?p=2&') && r.status === 200));
        const switched = await page.evaluate(t => window.requests.filter(r => r.start >= t), switchTime);
        const switchDelay = switched[0].start - switchTime;
        assert(switchDelay >= 100 && switchDelay < 700, 'A page switch should start loading quickly, measured ' + switchDelay + ' ms');
        assert(switched.every(r => r.url.includes('p=2&')), 'A skipped page should not load');
        assert.deepEqual(switched.slice(0, 2).map(r => isBatch(r) ? 'batch' : 'overview'), ['overview', 'batch']);

        const zoomTo400 = () => page.evaluate(() => {
            const viewer = OpenSeadragon.getViewer(document.getElementById('canvas'));
            viewer.viewport.zoomTo(viewer.world.getItemAt(0).imageToViewportZoom(1));
            return performance.now();
        });
        const mixedZoom = await zoomTo400();
        await page.waitForFunction(time => window.requests.some(r => r.start >= time && r.status === 204), mixedZoom);
        await page.waitForTimeout(800);
        const mixed = await page.evaluate(time => window.requests.filter(r => r.start >= time), mixedZoom);
        const empty = mixed.find(r => r.status === 204);
        assert(isBatch(mixed[0]) && mixed[0].status === 200, 'Tiles of a photo-only crop should not wait for the detail result');
        assert(!mixed.some(r => isTile(r) && r.start >= empty.end), 'An empty detail reuses the loaded tiles');

        await page.locator('#prev-page').click();
        await page.waitForFunction(() => window.requests.some(r => r.url.includes('p=1&') && r.status === 200));
        const rasterZoom = await zoomTo400();
        await page.waitForFunction(time => window.requests.some(r => r.start >= time && r.url.includes('/tiles?') && r.status === 200), rasterZoom);
        const raster = await page.evaluate(time => ({first: window.requests.find(r => r.start >= time), last: window.lastMove}), rasterZoom);
        assert(isBatch(raster.first) && raster.first.start - raster.last >= 280 && raster.first.start - raster.last < 1000,
            'A known raster page should load its tiles after 0.3 seconds even at high zoom');

        await page.waitForFunction(() => OpenSeadragon.getViewer(document.getElementById('canvas')).world.getItemAt(0).getFullyLoaded());
        const checkVisibleTiles = async since => {
            const result = await page.evaluate(time => {
                const viewer = OpenSeadragon.getViewer(document.getElementById('canvas'));
                const item = viewer.world.getItemAt(0);
                const box = item.viewportToImageRectangle(viewer.viewport.getBounds(true)).getBoundingBox();
                const tiles = window.requests.filter(r => r.start >= time && r.url.includes('/tiles?')).flatMap(r => {
                    const q = new URL(r.url).searchParams;
                    return q.get('t').split(',').map(pair => [Number(q.get('z')), ...pair.split('.').map(Number), r.url]);
                });
                const outside = tiles.filter(([z, tx, ty]) => {
                    const span = 512 * 2 ** (item.source.maxLevel - z);
                    const x = tx * span, y = ty * span;
                    return x >= box.x + box.width || y >= box.y + box.height || x + span <= box.x || y + span <= box.y;
                });
                return {count: tiles.length, outside: outside.map(tile => tile.join(' '))};
            }, since);
            assert(result.count > 0, 'Expected newly visible tiles');
            assert.deepEqual(result.outside, [], 'Offscreen tiles should not be prefetched');
        };
        await checkVisibleTiles(rasterZoom);
        const panStart = await page.evaluate(() => {
            const viewer = OpenSeadragon.getViewer(document.getElementById('canvas'));
            viewer.viewport.panTo(new OpenSeadragon.Point(0.8, 0.18));
            return performance.now();
        });
        await page.waitForFunction(time => window.requests.some(r => r.start >= time && r.url.includes('/tiles?') && r.status === 200), panStart);
        await page.waitForFunction(() => OpenSeadragon.getViewer(document.getElementById('canvas')).world.getItemAt(0).getFullyLoaded());
        await checkVisibleTiles(panStart);

        const pan = (x, y) => page.evaluate(([x, y]) => {
            OpenSeadragon.getViewer(document.getElementById('canvas')).viewport.panTo(new OpenSeadragon.Point(x, y));
            return performance.now();
        }, [x, y]);
        const batchSince = time => page.evaluate(t => window.requests.find(r => r.start >= t && r.url.includes('/tiles?')), time);
        const sent = await pan(0.3, 0.18);
        await page.waitForFunction(t => window.requests.some(r => r.start >= t && r.url.includes('/tiles?')), sent);
        await pan(0.36, 0.18);
        await page.waitForFunction(t => window.requests.some(r => r.start >= t && r.url.includes('/tiles?') && r.end), sent);
        const survivor = await batchSince(sent);
        assert.equal(survivor.status, 200, 'A batch already sent should survive the next movement');
        await page.waitForTimeout(800);
        const back = await pan(0.3, 0.18);
        await page.waitForTimeout(800);
        const repeated = await page.evaluate(([t, list]) => window.requests.filter(r => r.start >= t && r.url.includes('/tiles?') &&
            new URL(r.url).searchParams.get('t').split(',').some(tile => list.includes(tile))).length,
            [back, new URL(survivor.url).searchParams.get('t').split(',')]);
        assert.equal(repeated, 0, 'Tiles of a batch that arrived after movement should not be requested again');

        await page.locator('#prev-page').click();
        await page.waitForFunction(() => {
            const item = OpenSeadragon.getViewer(document.getElementById('canvas')).world.getItemAt(0);
            return item && item.source.getTileUrl(9, 0, 0).includes('p=0&') && item.getFullyLoaded() && !document.querySelector('#message').textContent;
        });
        const overviewRequests = await page.evaluate(() => window.requests.filter(r => r.url.includes('p=0&v=0&z=9&')).length);
        assert.equal(overviewRequests, 1, 'Revisiting a page should reuse its overview without any HTTP request');
        assert.deepEqual(unpacedImages, []);
        assert.deepEqual(errors, []);
    } finally {
        await browser.close();
    }
});
