// Browser integration only. The signed configuration is produced by eurooffice_Sessions.
const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright-core');

test('EuroOffice scales the desktop frame without changing phone or print layout', async () => {
    const template = fs.readFileSync(path.join(__dirname, '../tpl/Editor.shtml'), 'utf8');
    const browser = await chromium.launch({executablePath: process.env.CHROMIUM_PATH});
    try {
        const page = await browser.newPage();
        const holder = page.locator('#eurooffice-holder');
        const zoom = () => holder.evaluate(el => Number(getComputedStyle(el).zoom));
        for (const scale of [100, 125, 150, 175, 200]) {
            await page.setContent(template.replace('[#EDITOR_SCALE#]', scale));
            assert.equal(await zoom(), scale / 100);
            assert.deepEqual(await holder.boundingBox(), {x: 0, y: 0, ...page.viewportSize()});
        }
        await page.emulateMedia({media: 'print'});
        assert.equal(await zoom(), 1);
        await page.emulateMedia({media: 'screen'});
        for (const size of [{width: 390, height: 844}, {width: 844, height: 390}]) {
            await page.setViewportSize(size);
            assert.equal(await zoom(), 1);
        }
    } finally {
        await browser.close();
    }
});

test('EuroOffice selects the matching theme and token, and reflects editor events in the tab', async () => {
    const root = path.join(__dirname, '..');
    const browser = await chromium.launch({executablePath: process.env.CHROMIUM_PATH});
    try {
        const page = await browser.newPage({viewport: {width: 390, height: 844}});
        const template = fs.readFileSync(path.join(root, 'tpl/Editor.shtml'), 'utf8');
        const icon = 'data:image/png;base64,' + fs.readFileSync(path.join(root, '../fileman/icons/32/docx.png')).toString('base64');
        const currentIcon = () => page.locator('#fileman-editor-icon').getAttribute('href');
        await page.route('http://editor.test/**', route => route.fulfill({contentType: 'text/html', body: template}));
        for (const [v2, dark, mode] of [[false, true, 'edit'], [true, false, 'view'], [true, true, 'edit']]) {
            await page.goto('http://editor.test/');
            await page.evaluate(({icon, v2, dark, mode}) => {
                localStorage.setItem('v2DarkMode', dark ? '1' : '0');
                const link = document.createElement('link');
                Object.assign(link, {id: 'fileman-editor-icon', rel: 'icon', href: icon});
                link.dataset.v2 = v2 ? '1' : '0';
                document.head.appendChild(link);
                const holder = document.getElementById('eurooffice-holder');
                holder.dataset.config = JSON.stringify({token: 'light', document: {key: 'test'},
                    editorConfig: {mode, customization: {uiTheme: 'theme-light'}}});
                holder.dataset.darkToken = 'dark';
                window.DocsAPI = {DocEditor: function (id, config) { window.config = config; }};
            }, {icon, v2, dark, mode});
            await page.addScriptTag({path: path.join(root, '../fileman/js/editorPage.js')});
            await page.addScriptTag({path: path.join(root, 'js/editor.js')});
            const theme = v2 && dark ? 'dark' : 'light';
            assert.deepEqual(await page.evaluate(() => {
                euroofficeInit();
                return [config.token, config.editorConfig.customization.uiTheme];
            }), [theme, 'theme-' + theme]);
            await page.waitForFunction(icon => {
                const viewing = config.editorConfig.mode === 'view';
                return (document.getElementById('fileman-editor-icon').href !== icon) === viewing;
            }, icon);
            if (mode === 'view') continue;
            await page.evaluate(() => config.events.onDocumentStateChange({data: true}));
            await page.waitForFunction(icon => document.getElementById('fileman-editor-icon').href !== icon, icon);
            const dirty = await currentIcon();
            await page.evaluate(() => config.events.onDocumentStateChange({data: false}));
            assert.equal(await currentIcon(), icon);
            await page.evaluate(() => config.events.onInfo({data: {mode: 'view'}}));
            assert.ok(![icon, dirty].includes(await currentIcon()));
        }
    } finally {
        await browser.close();
    }
});
