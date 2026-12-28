// Run with Node.js, playwright-core and CHROMIUM_PATH. All requests stay in the fixture.
const {test} = require('node:test');
const assert = require('node:assert/strict');
const path = require('node:path');
const {chromium} = require('playwright-core');

const scripts = '<script src="/jquery.js"></script><script src="/modernV2.js"></script>' +
    '<script>$.fn.smartresize = function () {}; function setMaxWidth() {} function setCookie() {} v2Init();</script>';
const home = `<!doctype html><div id="main-container">
    <header id="framecontentTop"><button class="v2-panel-toggle">Aida</button></header>
    <main class="v2-main"><div class="aiPortal"><a href="/single/12ab">Chat</a></div>
        <a href="/next">Next</a></main>
    <aside class="v2-side-panel">
        <div class="v2-aida-title"><span>Aida</span><button hidden></button></div>
        <button class="v2-aida-new"></button><button class="v2-aida-expand">Expand</button>
        <button class="v2-panel-close">Close</button>
        <iframe class="v2-aida-frame" data-session="test" data-single="/single/" data-src="/ask"></iframe>
    </aside></div>${scripts}`;
const chat = `<!doctype html><html class="v2-embed"><body>
    <div id="aiChatTurns"><div class="aiChat-turns" data-subject="Topic">
        <a href="/next" target="_parent">File.pdf</a><a href="/next">Document</a>
    </div></div>
    <form><textarea name="question"></textarea><input type="hidden" name="answerTo" value="4"></form>
    <div id="aiChatEnd"></div>${scripts}</body></html>`;

test('Modern V2 restores the conversation on Back without taking over other pages', async () => {
    const browser = await chromium.launch({executablePath: process.env.CHROMIUM_PATH});
    try {
        for (const width of [390, 1100, 1500]) {
            const page = await browser.newPage({viewport: {width, height: 820}});
            page.setDefaultTimeout(5000);
            const errors = [];
            page.on('pageerror', e => errors.push(e.message));
            await page.route('**/*', route => {
                const url = new URL(route.request().url());
                if (url.pathname === '/jquery.js') return route.fulfill({path: path.join(__dirname, '../../jquery/3.7.1/jquery.min.js')});
                if (url.pathname === '/modernV2.js') return route.fulfill({path: path.join(__dirname, '../modernV2.js')});
                if (!['/home', '/next', '/single/12ab'].includes(url.pathname)) return route.abort();
                const body = url.pathname === '/single/12ab' ? chat : home;
                return route.fulfill({contentType: 'text/html', body});
            });
            await page.goto('http://localhost/home');
            const frame = page.frameLocator('iframe');
            const input = frame.locator('textarea');
            const open = () => page.locator('.v2-panel-toggle').getAttribute('aria-expanded');
            await page.getByText('Chat', {exact: true}).click();
            await input.fill('Unsent question');
            if (width === 1500) await page.locator('.v2-aida-expand').click();
            const length = await page.evaluate(() => {
                history.replaceState({other: 1}, '');
                return history.length;
            });
            await frame.getByText(width === 1100 ? 'Document' : 'File.pdf').click();
            await page.waitForURL('**/next');
            assert.equal(await open(), String(width >= 1300));
            await page.goBack();
            assert.equal(await open(), 'true');
            assert.equal(await page.locator('html.v2-aida-expanded').count(), Number(width !== 1100));
            assert.equal(await input.inputValue(), 'Unsent question');
            assert.equal(await frame.locator('textarea:focus').count(), 0);
            assert.equal(await page.evaluate(() => history.state.other), 1);
            assert.equal(await page.evaluate(() => JSON.stringify(history.state).includes('Unsent question')), false);
            assert.equal(await page.evaluate(() => history.length), length + 1);
            await page.goForward();
            await page.waitForURL('**/next');
            // A submitted question must not reappear from browser history.
            if (width === 1100) await page.evaluate(() => sessionStorage.setItem('v2Aida:test', '{"dialog":"12ab"}'));
            await page.goBack();
            assert.equal(await open(), 'true');
            assert.equal(await input.inputValue(), width === 1100 ? '' : 'Unsent question');
            await page.locator('.v2-panel-close').click();
            await page.getByText('Next', {exact: true}).click();
            await page.waitForURL('**/next');
            // The browser may load the old iframe even though the panel was explicitly closed.
            const newer = {dialog: '34cd', draft: 'Newer draft', answerTo: '5'};
            await page.evaluate(data => sessionStorage.setItem('v2Aida:test', JSON.stringify(data)), newer);
            await page.goBack();
            assert.equal(await open(), 'false');
            assert.deepEqual(await page.evaluate(() => JSON.parse(sessionStorage.getItem('v2Aida:test'))), newer);
            assert.deepEqual(errors, []);
            await page.close();
        }
    } finally {
        await browser.close();
    }
});
