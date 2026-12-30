const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright');

// A 4-byte big-endian length precedes each image in a batch.
function packedTile(image) {
    const size = Buffer.alloc(4);
    size.writeUInt32BE(image.length);
    return Buffer.concat([size, image]);
}

async function openBrowser(t, args = [], lang = 'en') {
    const root = path.join(__dirname, '..');
    const template = fs.readFileSync(path.join(root, 'tpl/Viewer.shtml'), 'utf8');
    const browser = await chromium.launch({executablePath: process.env.CHROMIUM_PATH, args});
    t.after(() => browser.close());
    const context = await browser.newContext({viewport: {width: 1024, height: 768}});
    const page = await context.newPage();
    const image = await page.evaluate(() => {
        const canvas = document.createElement('canvas');
        canvas.width = canvas.height = 512;
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = 'rgba(165, 140, 105, 0.2)';
        ctx.fillRect(0, 0, 512, 512);
        ctx.clearRect(0, 0, 8, 8);
        ctx.fillStyle = 'white';
        ctx.fillRect(0, 0, 4, 4);
        return canvas.toDataURL().split(',')[1];
    });
    const png = Buffer.from(image, 'base64');
    // The same translucent artwork, encoded as lossless WebP by the worker's Pillow settings.
    const webp = Buffer.from('UklGRmgAAABXRUJQVlA4TFsAAAAv/8F/EBcgIEn8D23uhkAgyR9kzYUECXv93xUIJEHtr3bAfxVtAiIiVNS2DTSSIzmu58sR/Z8AoED8/UcRkRnV/P3F+/E///M///M///M///vvv//++++//w4AAA==', 'base64');
    const fixture = {page, webp, preparing: false};
    await context.route('http://proof.test/**', route => {
        const url = new URL(route.request().url());
        const name = url.pathname.slice(1);
        if (name === 'proof') {
            const slots = {LANG: lang, MODE: fixture.mode || 'proof', NAME: fixture.filename || 'Proof', CSS: 'css/viewer.css', JS: 'js/viewer.js',
                PREPARE: url.searchParams.has('internal') ? 'prepare' : '',
                OSD: 'js/openseadragon-6.1.1.min.js', MANIFEST: 'manifest', PREVIEW: 'preview',
                TILE: 'tile', TILES: 'tiles', DETAIL: 'detail', BACKGROUND_KEY: url.searchParams.get('file')};
            return route.fulfill({contentType: 'text/html', body: template.replace(/\[#(\w+)#\]/g, (_, key) => slots[key] || '')});
        }
        if (name.startsWith('css/') || name.startsWith('js/')) return route.fulfill({path: path.join(root, name)});
        if (name === 'manifest') return route.fulfill({json: fixture.preparing ? {status: 'running'} : {
            status: 'ready', tileSize: 512, pages: [0, 1].map(id => ({
                id, width: 1024, height: 1024, cssWidth: 1024, maxLevel: 10,
                views: [{id: 0, detail: true}, {id: 1, name: 'Ink', detail: true}]
            }))
        }});
        if (name === 'preview') return route.fulfill({contentType: 'image/png', body: png});
        if (name === 'tiles') {
            const tile = packedTile(webp);
            return route.fulfill({contentType: 'application/octet-stream', body: Buffer.concat(url.searchParams.get('t').split(',').map(() => tile))});
        }
        return route.fulfill({contentType: 'image/webp', body: webp});
    });
    return fixture;
}

const waitForMode = (page, mode) => page.waitForFunction(value => document.body.dataset.background === value, mode);
const ready = page => page.waitForFunction(() => window.OpenSeadragon?.getViewer(document.querySelector('#canvas'))
    ?.world.getItemAt(0)?.getFullyLoaded() && document.querySelector('#preview').hidden);

test('the file button shortens only the visible label to fit the toolbar', async t => {
    const fixture = await openBrowser(t);
    const {page} = fixture;
    fixture.filename = 'Annual_Product_Collection_2026_EN_final_01.pdf';
    await page.goto('http://proof.test/proof');
    await ready(page);
    const label = page.locator('#filename summary span');
    assert.equal(await label.textContent(), fixture.filename);
    for (const width of [320, 900, 1600]) {
        await page.setViewportSize({width, height: 720});
        assert(await label.evaluate(el => el.clientWidth > 0 && getComputedStyle(el).textOverflow === 'ellipsis'));
        assert.equal(await label.evaluate(el => el.scrollWidth > el.clientWidth), width < 1600);
        assert(await page.locator('header').evaluate(el => el.scrollWidth <= el.clientWidth));
    }
    await page.setViewportSize({width: 320, height: 720});
    await label.click();
    assert.equal(await page.locator('#file-path strong').innerText(), fixture.filename);
});

test('only an internal proof shows the fileman path and archive directories', async t => {
    const {page} = await openBrowser(t);
    await page.route('http://proof.test/host*', route => {
        const mode = new URL(route.request().url()).search;
        return route.fulfill({contentType: 'text/html; charset=utf-8', body: `
            <div class="filesContainer"><b class="filePath" hidden><span>Original.pdf</span> « Art/EN\\Final «
            <span class="fileHolder"><a href="/archive">Files.zip</a></span> «
            <a href="/thread">Order &amp; proof</a> « <span>Folder</span></b>
            <iframe class="proofview-frame" width="320" height="600" src="/proof${mode}"></iframe></div>`});
    });
    await page.goto('http://proof.test/host?internal');
    const frame = page.frameLocator('iframe'), path = frame.locator('#file-path');
    const icon = frame.getByLabel('File name and location'), canvas = frame.locator('#canvas');
    await frame.locator('#plus:enabled').waitFor();
    assert(!await path.isVisible());
    await icon.click();
    assert.deepEqual(await path.locator('li > :first-child').allTextContents(),
        ['Folder', 'Order & proof', 'Files.zip', 'Art', 'EN', 'Final', 'Proof']);
    assert.deepEqual(await path.locator('a').evaluateAll(links => links.map(a => [a.pathname, a.target])),
        [['/thread', '_parent'], ['/archive', '_parent']]);
    assert(await path.evaluate(p => p.scrollWidth <= p.clientWidth && p.getBoundingClientRect().right <= innerWidth));
    await page.keyboard.press('Escape');
    assert(!await path.isVisible());
    // The second click would hit the thread link if the popup opened immediately.
    await canvas.dblclick({position: {x: 65, y: 54}});
    await page.waitForFunction(() => {
        const doc = document.querySelector('iframe').contentDocument;
        return parseInt(doc.getElementById('percent').textContent) > 50;
    });
    assert(!await path.isVisible());
    await canvas.click();
    await path.waitFor();
    await canvas.click();
    await path.waitFor({state: 'hidden'});
    await page.goto('http://proof.test/host?share');
    await icon.click();
    assert.deepEqual(await path.locator('li').allTextContents(), ['Proof']);
});

test('only the internal v2 toolbar follows the frame color scheme and keeps the selected background', async t => {
    const {page} = await openBrowser(t);
    await page.emulateMedia({colorScheme: null});
    await page.route('http://proof.test/host', route => route.fulfill({contentType: 'text/html', body:
        '<body class="modern-v2" style="color-scheme: dark"><iframe class="proofview-frame" width="900" height="600" src="/proof?internal"></iframe></body>'}));
    await page.goto('http://proof.test/host');
    const frame = page.frameLocator('iframe');
    const scheme = () => frame.locator('html').evaluate(root => getComputedStyle(root).colorScheme);
    await frame.locator('#background:visible').waitFor();
    assert.equal(await scheme(), 'dark');
    await frame.locator('#background').click();
    const background = await frame.locator('body').getAttribute('data-background');
    await page.evaluate(() => document.body.style.colorScheme = 'light');
    await page.waitForFunction(() => !document.querySelector('iframe').contentWindow.matchMedia('(prefers-color-scheme: dark)').matches);
    assert.notEqual(await scheme(), 'dark');
    assert.equal(await frame.locator('body').getAttribute('data-background'), background);
    await page.evaluate(() => {
        document.body.style.colorScheme = 'dark';
        document.querySelector('iframe').src = '/proof';
    });
    await frame.locator('body[data-prepare=""] #plus:enabled').waitFor();
    assert.notEqual(await scheme(), 'dark');
});

test('presentation fits the composite and routes mouse and keyboard input to slides until exit', async t => {
    const {page} = await openBrowser(t);
    const number = () => page.locator('#page-number').inputValue();
    const stage = page.locator('#stage');
    const present = page.locator('#present');
    await page.goto('http://proof.test/proof');
    await ready(page);
    await page.locator('#view').selectOption('1');
    await ready(page);
    await page.locator('#plus').click();
    await present.click();
    await ready(page);
    assert(!await page.locator('header').isVisible());
    assert.equal(await page.locator('#view').inputValue(), '0');
    assert.deepEqual(await stage.boundingBox(), {x: 0, y: 0, ...page.viewportSize()});
    await stage.click();
    assert.equal(await number(), '2');
    await stage.click({button: 'right'});
    assert.equal(await number(), '1');
    await page.mouse.wheel(0, 120);
    await page.waitForFunction(() => document.getElementById('page-number').value === '2');
    await ready(page);
    assert(await page.evaluate(() => {
        const viewer = OpenSeadragon.getViewer(document.getElementById('canvas'));
        return !viewer.innerTracker.isTracking() && viewer.viewport.getZoom() === viewer.viewport.getHomeZoom();
    }));
    for (const [key, expected] of [['PageUp', '1'], ['ArrowRight', '2'], ['Backspace', '1'], ['Space', '2'],
        ['Home', '1'], ['End', '2'], ['p', '1'], ['n', '2'], ['1', '2'], ['Enter', '1']]) {
        await page.keyboard.press(key);
        assert.equal(await number(), expected, key);
    }
    await page.keyboard.press('b');
    assert(await page.locator('#curtain').isVisible());
    await page.keyboard.press('b');
    assert(!await page.locator('#curtain').isVisible());
    await page.keyboard.press('Escape');
    await present.waitFor();
    assert(await page.evaluate(() => OpenSeadragon.getViewer(document.getElementById('canvas')).innerTracker.isTracking()));
    await page.locator('#next-page').click();
    await page.keyboard.press('Shift+F5');
    assert.equal(await number(), '2');
    await page.keyboard.press('Enter');
    assert.match(await page.locator('#curtain').textContent(), /End of slide show/);
    await stage.click();
    await present.waitFor();
    assert.equal(await number(), '2');
    await page.route('**/manifest', route => route.fulfill({json: {status: 'ready', tileSize: 512,
        pages: [{id: 0, width: 1024, height: 1024, cssWidth: 1024, maxLevel: 10, views: [{id: 0}]}]}}));
    await page.reload();
    await ready(page);
    assert(!await present.isVisible());
});

test('one slide can be presented without page navigation or a public filename extension', async t => {
    const fixture = await openBrowser(t);
    const {page} = fixture;
    fixture.mode = 'slides';
    await page.route('**/manifest', route => route.fulfill({json: {status: 'ready', tileSize: 512,
        pages: [{id: 0, width: 1024, height: 576, cssWidth: 1024, maxLevel: 10, views: [{id: 0}]}]}}));
    await page.goto('http://proof.test/proof');
    await ready(page);
    assert(!await page.locator('#page-nav').isVisible());
    await page.locator('#present').click();
    await page.keyboard.press('Enter');
    assert(await page.locator('#curtain').isVisible());
    await page.keyboard.press('Escape');
    await page.locator('#present').waitFor();
    await page.keyboard.press('Shift+F5');
    await page.locator('#stop-presentation').waitFor();
    await page.keyboard.press('Escape');
    await page.locator('#present').waitFor();
});

async function openDocument(t, width = 1024, height = 1536, maxLevel = 11) {
    const fixture = await openBrowser(t);
    const {page} = fixture;
    fixture.mode = 'text';
    await page.route('**/manifest', route => route.fulfill({json: {status: 'ready', tileSize: 512,
        pages: [0, 1, 2].map(id => ({id, width, height, cssWidth: 768, maxLevel, views: [{id: 0}]}))}}));
    return page;
}

test('a document opens at the top, scrolls vertically and keeps the selected fit across pages', async t => {
    const page = await openDocument(t);
    const atTop = () => page.waitForFunction(() => {
        const vp = OpenSeadragon.getViewer(document.getElementById('canvas')).viewport;
        const bounds = vp.getBounds(true);
        return Math.abs(bounds.y) < 0.001 && Math.abs(bounds.width - 1) < 0.001;
    });
    await page.goto('http://proof.test/proof');
    await ready(page);
    await atTop();
    await page.locator('#canvas').hover();
    await page.locator('#canvas').evaluate(canvas => {
        for (let i = 0; i < 200; i++) {
            canvas.dispatchEvent(new WheelEvent('wheel', {deltaY: 0.25, bubbles: true, cancelable: true}));
        }
    });
    const top = await page.evaluate(() => OpenSeadragon.getViewer(document.getElementById('canvas')).viewport.getBounds(true).y);
    assert(Math.abs(top * 1024 - 50) < 0.1);
    await page.mouse.wheel(0, 160);
    await page.waitForFunction(() => {
        const vp = OpenSeadragon.getViewer(document.getElementById('canvas')).viewport;
        return vp.getBounds(true).y > 0.05 && Math.abs(vp.getZoom(true) - 1) < 0.001;
    });
    const atBottom = () => page.waitForFunction(() => {
        const bounds = OpenSeadragon.getViewer(document.getElementById('canvas')).viewport.getBounds(true);
        return Math.abs(bounds.y + bounds.height - 1.5) < 0.001;
    });
    const onPage = n => page.waitForFunction(n => document.querySelector('#page-number').value === String(n), n);
    await page.mouse.wheel(0, 1200);
    await atBottom();
    assert.equal(await page.locator('#page-number').inputValue(), '1');
    await page.mouse.wheel(0, 120);
    await onPage(2);
    await atTop();
    await page.mouse.wheel(0, -120);
    await onPage(1);
    await atBottom();
    await page.keyboard.press('PageDown');
    await onPage(2);
    await atTop();
    await page.keyboard.press('PageUp');
    await onPage(1);
    await atTop();
    await page.locator('#next-page').click();
    await onPage(2);
    await atTop();
    await page.locator('#present').click();
    await page.keyboard.press('Escape');
    await page.locator('#present').waitFor();
    await atTop();
    await page.locator('#fit').click();
    await page.locator('#prev-page').click();
    await ready(page);
    assert(await page.evaluate(() => {
        const vp = OpenSeadragon.getViewer(document.getElementById('canvas')).viewport;
        return Math.abs(vp.getZoom(true) - vp.getHomeZoom()) < 0.001;
    }));
    await page.getByRole('button', {name: 'Fit width'}).click();
    await atTop();
});

test('a wheel gesture turns one short sheet and Page Down continues in the embedded viewer', async t => {
    const page = await openDocument(t, 1024, 512, 10);
    await page.route('http://proof.test/host', route => route.fulfill({contentType: 'text/html',
        body: '<iframe class="proofview-frame" width="900" height="640" src="/proof?internal"></iframe>'}));
    await page.goto('http://proof.test/host');
    const frame = page.frameLocator('iframe'), number = frame.locator('#page-number');
    await frame.locator('#plus:enabled').waitFor();
    await frame.locator('#canvas').hover();
    await page.mouse.wheel(0, -120);
    await page.mouse.wheel(0, 120);
    await page.mouse.wheel(0, 80);
    await page.mouse.wheel(0, 60);
    await frame.locator('#prev-page:enabled').waitFor();
    assert.equal(await number.inputValue(), '2');
    await page.keyboard.press('PageDown');
    assert.equal(await number.inputValue(), '3');
    await page.keyboard.press('PageDown');
    assert.equal(await number.inputValue(), '3');
    await page.keyboard.press('PageUp');
    assert.equal(await number.inputValue(), '2');
});

test('text loads the denser tiles automatically and double-click restores the line being read', async t => {
    const page = await openDocument(t, 3175, 4491, 13);
    await page.setViewportSize({width: 1400, height: 850});
    await page.goto('http://proof.test/proof');
    await ready(page);
    const levels = await page.evaluate(() => OpenSeadragon.getViewer(document.getElementById('canvas'))
        .world.getItemAt(0).lastDrawn.map(tile => tile.level));
    assert(levels.length && levels.every(level => level === 13));
    const canvas = page.locator('#canvas');
    await canvas.hover();
    await page.mouse.wheel(0, 350);
    const line = () => page.evaluate(() => OpenSeadragon.getViewer(document.getElementById('canvas'))
        .viewport.pointFromPixel(new OpenSeadragon.Point(420, 230), true).y);
    await page.waitForFunction(() => OpenSeadragon.getViewer(document.getElementById('canvas')).viewport.getBounds(true).y > 0.2);
    const y = await line();
    const toggle = () => canvas.dblclick({position: {x: 420, y: 230}});
    await toggle();
    await page.waitForFunction(() => OpenSeadragon.getViewer(document.getElementById('canvas')).viewport.getZoom(true) > 1.99);
    await toggle();
    await page.waitForFunction(() => OpenSeadragon.getViewer(document.getElementById('canvas')).viewport.getZoom(true) === 1);
    assert(Math.abs(await line() - y) < 0.002);
    assert(!await page.locator('#file-path').isVisible());
    await page.keyboard.down('Control');
    await page.mouse.wheel(0, -120);
    await page.keyboard.up('Control');
    await page.waitForFunction(() => OpenSeadragon.getViewer(document.getElementById('canvas')).viewport.getZoom(true) > 1.1);
});

async function touchInput(page) {
    const touch = await page.context().newCDPSession(page);
    await touch.send('Emulation.setTouchEmulationEnabled', {enabled: true, maxTouchPoints: 2});
    return (type, points) => touch.send('Input.dispatchTouchEvent', {
        type, touchPoints: points.map(([x, y], i) => ({x, y, id: i + 1}))
    });
}

async function doubleTap(send) {
    for (let i = 0; i < 2; i++) {
        await send('touchStart', [[180, 300]]);
        await send('touchEnd', []);
    }
}

test('one finger reads and turns pages, two fingers zoom, double tap switches back', async t => {
    const page = await openDocument(t, 1024, 2048);
    const send = await touchInput(page);
    await page.setViewportSize({width: 390, height: 640});
    await page.goto('http://proof.test/proof');
    await ready(page);
    const number = () => page.locator('#page-number').inputValue();
    const drag = async (from, to) => {
        await send('touchStart', [[180, from]]);
        await send('touchMove', [[180, to]]);
        await send('touchEnd', []);
    };
    const atWidth = () => page.waitForFunction(() => OpenSeadragon.getViewer(document.getElementById('canvas')).viewport.getZoom(true) === 1);
    await drag(430, 310);
    await page.waitForFunction(() => OpenSeadragon.getViewer(document.getElementById('canvas')).viewport.getBounds(true).y > 0.25);
    await atWidth();
    assert.equal(await number(), '1');
    await drag(490, 180);
    await ready(page);
    assert.equal(await number(), '2');
    await drag(170, 380);
    await ready(page);
    assert.equal(await number(), '1');
    await page.waitForFunction(() => {
        const b = OpenSeadragon.getViewer(document.getElementById('canvas')).viewport.getBounds(true);
        return Math.abs(b.y + b.height - 2) < 0.001;
    });
    await doubleTap(send);
    await page.waitForFunction(() => OpenSeadragon.getViewer(document.getElementById('canvas')).viewport.getZoom(true) > 1.99);
    await drag(500, 140);
    assert.equal(await number(), '1');
    await page.waitForFunction(() => {
        const bounds = OpenSeadragon.getViewer(document.getElementById('canvas')).viewport.getBounds(true);
        return bounds.y + bounds.height <= 2.001;
    });
    await doubleTap(send);
    await atWidth();
    await send('touchStart', [[140, 320], [240, 320]]);
    for (let d = 10; d <= 70; d += 10) await send('touchMove', [[140 - d, 320 - d], [240 + d, 320 - d]]);
    await send('touchEnd', []);
    await page.waitForFunction(() => OpenSeadragon.getViewer(document.getElementById('canvas')).viewport.getZoom(true) > 1.5);
    assert.equal(await number(), '1');
    await doubleTap(send);
    await atWidth();
    assert(!await page.locator('#file-path').isVisible());
    // On a tall phone there may be no vertical distance to scroll before turning.
    await page.setViewportSize({width: 390, height: 920});
    await page.waitForFunction(() => OpenSeadragon.getViewer(document.getElementById('canvas')).viewport.getBounds(true).height > 2);
    await drag(420, 400);
    assert.equal(await number(), '1');
    await drag(420, 290);
    assert.equal(await number(), '2');
});

test('one-finger swipes turn fitted pages and slides without stealing zoom or taps', async t => {
    const {page} = await openBrowser(t);
    const number = () => page.locator('#page-number').inputValue();
    const send = await touchInput(page);
    const swipe = async (x, dx, dy = 0, cancel = false) => {
        await send('touchStart', [[x, 360]]);
        await send('touchMove', [[x + dx, 360 + dy]]);
        await send(cancel ? 'touchCancel' : 'touchEnd', []);
    };
    await page.goto('http://proof.test/proof');
    await ready(page);
    const path = page.locator('#file-path');
    await send('touchStart', [[400, 360]]);
    await send('touchEnd', []);
    await path.waitFor();
    assert.equal(await path.innerText(), 'Proof');
    await swipe(620, -240);
    assert.equal(await number(), '2');
    await ready(page);
    assert(!await path.isVisible());
    await swipe(380, 240);
    assert.equal(await number(), '1');
    await ready(page);
    await send('touchStart', [[420, 360], [520, 360]]);
    for (let d = 20; d <= 120; d += 20) {
        await send('touchMove', [[420 - d, 360], [520 + d, 360]]);
    }
    await send('touchEnd', []);
    await page.waitForFunction(() => parseInt(document.getElementById('percent').textContent) > 100);
    await swipe(600, -200);
    assert.equal(await number(), '1', 'A drag must pan the enlarged page');
    await doubleTap(send);
    await page.waitForFunction(() => {
        const vp = OpenSeadragon.getViewer(document.getElementById('canvas')).viewport;
        return Math.abs(vp.getZoom(true) - vp.getHomeZoom()) < 0.001;
    });
    await swipe(410, 0, -180);
    assert.equal(await number(), '2');
    await ready(page);
    await swipe(410, 0, 180);
    assert.equal(await number(), '1');
    await ready(page);
    await page.locator('#present').click();
    await swipe(620, -240, 0, true);
    await swipe(620, -30);
    await swipe(620, -60, 180);
    assert.equal(await number(), '1');
    await swipe(620, -240);
    assert.equal(await number(), '2');
    assert(!await page.locator('#curtain').isVisible(), 'A swipe must not also advance by click');
    await swipe(380, 240);
    assert.equal(await number(), '1');
    await send('touchStart', [[400, 360]]);
    await send('touchEnd', []);
    await page.waitForFunction(() => document.getElementById('page-number').value === '2');
});

test('slow tiles keep the quick preview visible through zoom and a partial load failure', async t => {
    const fixture = await openBrowser(t);
    const {page} = fixture;
    const preview = page.locator('#preview'), loading = page.locator('#loading'), message = page.locator('#message');
    let releaseOverview, releaseBatch, offline = true;
    const overview = new Promise(resolve => { releaseOverview = resolve; });
    const batch = new Promise(resolve => { releaseBatch = resolve; });
    await page.route(/\/tile\?/, async route => { await overview; await route.fallback(); });
    await page.route(/\/tiles\?/, async route => {
        await batch;
        if (offline) return route.fulfill({status: 503});
        return route.fallback();
    });
    fixture.preparing = true;
    await page.goto('http://proof.test/proof');
    await preview.waitFor();
    assert.equal(await loading.innerText(), 'Preparing layers and zoom…');
    fixture.preparing = false;
    await page.waitForFunction(() => !document.getElementById('plus').disabled);
    const initialZoom = await page.locator('#percent').textContent();
    await page.locator('#canvas').hover();
    await page.mouse.wheel(0, -320);
    await page.waitForFunction(initial => document.getElementById('percent').textContent !== initial, initialZoom);
    assert(await preview.isVisible());
    assert(await loading.isVisible());
    assert.equal(await loading.innerText(), 'Loading…');
    releaseBatch();
    await page.getByText('Retry 1 of 2', {exact: true}).waitFor();
    assert.equal(await message.textContent(), '');
    await page.getByText('Retry 2 of 2', {exact: true}).waitFor();
    assert.equal(await message.textContent(), '');
    await message.waitFor();
    assert.match(await message.innerText(), /The server returned HTTP 503 for the tile\./);
    releaseOverview();
    await page.waitForFunction(() => OpenSeadragon.getViewer(document.getElementById('canvas')).world.getItemAt(0).lastDrawn.length);
    assert(await preview.isVisible(), 'A later successful tile must not erase the preview or the error');
    await loading.waitFor({state: 'hidden'});
    const zoom = await page.locator('#percent').textContent();
    const newTiles = page.waitForResponse(response => response.url().includes('/tiles?') && response.status() === 200);
    offline = false;
    await message.getByRole('button', {name: 'Retry'}).click();
    await newTiles;
    await ready(page);
    await loading.waitFor({state: 'hidden'});
    assert.equal(await message.textContent(), '');
    assert.equal(await page.locator('#percent').textContent(), zoom);
});

test('only missing, corrupt and truncated tiles are retried, with backoff and Retry-After', async t => {
    const {page, webp} = await openBrowser(t, [], 'bg');
    const batches = [], overviews = [];
    let releaseOverview;
    const overview = new Promise(resolve => { releaseOverview = resolve; });
    await page.route(/\/tile\?/, async route => {
        overviews.push(Date.now());
        if (overviews.length === 1) return route.abort('connectionreset');
        await overview;
        return route.fallback();
    });
    await page.route(/\/tiles\?/, route => {
        const coords = new URL(route.request().url()).searchParams.get('t').split(',');
        batches.push({coords, time: Date.now()});
        if (batches.length === 1) {
            const body = Buffer.concat([packedTile(webp), packedTile(Buffer.from('bad image')), packedTile(Buffer.alloc(0)), Buffer.from([0, 0])]);
            return route.fulfill({contentType: 'application/octet-stream', body});
        }
        if (batches.length === 2) return route.fulfill({status: 503, headers: {'Retry-After': '3'}});
        return route.fallback();
    });
    const recovered = page.waitForResponse(r => r.url().includes('/tiles?') && r.status() === 200 && batches.length === 3);
    await page.goto('http://proof.test/proof');
    const firstRetry = page.getByText('Повторен опит 1 от 2', {exact: true});
    await firstRetry.waitFor();
    await page.getByText('Повторен опит 2 от 2', {exact: true}).waitFor();
    await recovered;
    await firstRetry.waitFor();
    releaseOverview();
    await ready(page);
    await page.locator('#loading').waitFor({state: 'hidden'});
    assert.equal(await page.locator('#message').textContent(), '');
    assert.equal(overviews.length, 2);
    assert.equal(batches.length, 3);
    assert(batches[0].coords.length >= 4);
    assert.deepEqual(batches[1].coords, batches[0].coords.slice(1));
    assert.deepEqual(batches[2].coords, batches[1].coords);
    assert(batches[1].time - batches[0].time >= 950);
    assert(batches[2].time - batches[1].time >= 2950);
});

test('switching pages cancels a pending retry and a denied request stops immediately', async t => {
    const {page} = await openBrowser(t, ['--disable-webgl']);
    const requests = [];
    await page.route(/\/tiles\?/, route => {
        const p = new URL(route.request().url()).searchParams.get('p');
        requests.push(p);
        return route.fulfill({status: p === '0' ? 503 : 403});
    });
    await page.goto('http://proof.test/proof');
    await page.getByText('Retry 1 of 2', {exact: true}).waitFor();
    await page.locator('#next-page').click();
    await page.locator('#message').getByRole('button', {name: 'Retry'}).waitFor();
    await page.waitForTimeout(1250);
    assert.deepEqual(requests, ['0', '1']);
    assert.equal(await page.locator('#loading').isVisible(), false);
    assert.match(await page.locator('#message').innerText(), /HTTP 403/);
});

test('Retry shows the final tile failure and clears it after recovery', async t => {
    const {page} = await openBrowser(t, ['--disable-webgl'], 'bg');
    const message = page.locator('#message'), retry = message.getByRole('button', {name: 'Опитай отново'});
    const binary = body => ({contentType: 'application/octet-stream', body});
    const failures = [
        [null, 'Мрежова грешка при изтегляне на плочката (TypeError).'],
        [binary(packedTile(Buffer.from('bad image'))), 'Браузърът не успя да разчете изображението на плочката (EncodingError).'],
        [binary(packedTile(Buffer.alloc(0))), 'Плочката липсва в отговора на сървъра.'],
        [binary(Buffer.from([0, 0, 0, 30, 1])), 'Отговорът с плочките е непълен или невалиден.'],
        [{status: 204}, 'Сървърът върна празен отговор за плочката.'],
        [{status: 502, body: 'Private response details'}, 'Сървърът върна HTTP 502 при зареждане на плочката.']
    ];
    let response, attempts;
    await page.route(/\/tiles\?/, route => {
        attempts++;
        if (attempts === 1) return route.fulfill(binary(packedTile(Buffer.alloc(0))));
        return response ? route.fulfill(response) : route.abort('connectionreset');
    });
    for (const [next, expected] of failures) {
        response = next;
        attempts = 0;
        if (page.url() === 'about:blank') await page.goto('http://proof.test/proof');
        else await retry.click();
        await retry.waitFor();
        assert.equal(await message.textContent(), expected + ' Опитай отново');
        assert.equal(attempts, 3);
    }
    await page.unroute(/\/tiles\?/);
    await retry.click();
    await ready(page);
    assert.equal(await message.textContent(), '');
});

test('a text document starts on white in the preview and on every page, and keeps a manual choice', async t => {
    const fixture = await openBrowser(t);
    const {page} = fixture;
    const url = 'http://proof.test/proof?file=invoice';
    fixture.mode = 'text';
    fixture.preparing = true;
    await page.goto(url);
    await page.locator('#preview').waitFor();
    await waitForMode(page, 'white');
    fixture.preparing = false;
    await page.reload();
    await ready(page);
    await waitForMode(page, 'white');
    await page.locator('#next-page').click();
    await ready(page);
    await waitForMode(page, 'white');
    await page.locator('#background').click();
    await waitForMode(page, 'checker');
    await page.reload();
    await ready(page);
    await page.locator('#next-page').click();
    await waitForMode(page, 'checker');
    // The same artwork opened as a proof still gets the contrasting background.
    fixture.mode = 'proof';
    await page.goto('http://proof.test/proof?file=proof');
    await ready(page);
    await waitForMode(page, 'checker');
});

test('a manual background survives reopening and expires per file, page and layer', async t => {
    const fixture = await openBrowser(t);
    const {page} = fixture;
    const first = 'http://proof.test/proof?file=first';
    fixture.preparing = true;
    await page.goto(first);
    await page.locator('#preview').waitFor();
    await waitForMode(page, 'checker');
    await page.locator('#background').click();
    await page.reload();
    await page.locator('#preview').waitFor();
    await waitForMode(page, 'black');
    fixture.preparing = false;
    await ready(page);
    await waitForMode(page, 'black');
    await page.locator('#view').selectOption('1');
    await waitForMode(page, 'checker');
    await page.locator('#background').click();
    await page.locator('#background').click();
    await page.locator('#next-page').click();
    await waitForMode(page, 'checker');
    await page.goto('http://proof.test/proof?file=second');
    await waitForMode(page, 'checker');
    await page.addInitScript(() => {
        const days = Number(new URLSearchParams(location.search).get('days'));
        const now = Date.now.bind(Date);
        Date.now = () => now() + days * 24 * 60 * 60 * 1000;
    });
    await page.goto(first + '&share=another-link&days=6');
    await ready(page);
    await waitForMode(page, 'black');
    await page.locator('#view').selectOption('1');
    await ready(page);
    await waitForMode(page, 'white');
    await page.goto(first + '&days=8');
    await waitForMode(page, 'checker');
    await page.addInitScript(() => Object.defineProperty(window, 'localStorage', {
        get() { throw new Error('Storage disabled'); }
    }));
    await page.reload();
    await waitForMode(page, 'checker');
    await page.locator('#background').click();
    await waitForMode(page, 'black');
});

async function screenPixels(page) {
    const area = await page.locator('#canvas').boundingBox();
    const clip = {x: Math.floor(area.x + area.width * 0.57), y: Math.floor(area.y + area.height * 0.61), width: 16, height: 16};
    const png = await page.screenshot({clip});
    return page.evaluate(async data => {
        const img = new Image();
        img.src = 'data:image/png;base64,' + data;
        await img.decode();
        const ctx = document.createElement('canvas').getContext('2d');
        ctx.drawImage(img, 0, 0);
        return Array.from(ctx.getImageData(0, 0, img.width, img.height).data);
    }, png.toString('base64'));
}

for (const disableWebGL of [false, true]) {
    test('translucent artwork retains its color when detail opens, WebGL ' + (disableWebGL ? 'disabled' : 'enabled'), async t => {
        const {page} = await openBrowser(t, disableWebGL ? ['--disable-webgl'] : ['--enable-unsafe-swiftshader']);
        await page.goto('http://proof.test/proof?file=art');
        await ready(page);
        await waitForMode(page, 'checker');
        const checker = await screenPixels(page);
        await page.locator('#background').click();
        const tiles = await screenPixels(page);
        await page.evaluate(() => {
            const viewer = OpenSeadragon.getViewer(document.querySelector('#canvas'));
            viewer.viewport.zoomTo(viewer.viewport.maxZoomLevel, null, true);
        });
        await page.locator('.proof-detail').waitFor();
        const detail = await screenPixels(page);
        for (const [label, pixels] of [['detail', detail], ['tiles', tiles]]) {
            const rgb = pixels.slice(0, 3);
            assert(rgb.every((value, i) => Math.abs(value - [33, 28, 21][i]) <= 2), label + ' RGB on black: ' + rgb);
        }
        await page.locator('#background').click();
        const white = await screenPixels(page);
        assert(white.slice(0, 3).every((value, i) => Math.abs(value - [237, 232, 225][i]) <= 2));
        await page.locator('#background').click();
        const detailedChecker = await screenPixels(page);
        assert(checker.every((value, i) => Math.abs(value - detailedChecker[i]) <= 2), 'Checkerboard must stay aligned');
        await page.locator('#fit').click();
        await page.locator('.proof-detail').waitFor({state: 'detached'});
        await ready(page);
        const restored = await screenPixels(page);
        assert(checker.every((value, i) => Math.abs(value - restored[i]) <= 2), 'Tiles must return when detail closes');
    });
}
