// Run with Node.js, playwright-core and CHROMIUM_PATH. No ERP credentials or network needed.
const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {chromium} = require('playwright-core');

const root = path.join(__dirname, '..');
const bundle = path.join(root, '../codemirror/js/editor.min.js');

test('CodeMirror fields, file editing and delayed replies in a phone viewport', async () => {
    const browser = await chromium.launch({executablePath: process.env.CHROMIUM_PATH});
    try {
        const page = await browser.newPage({viewport: {width: 390, height: 844}, hasTouch: true});
        page.setDefaultTimeout(5000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.setContent('<form><textarea id="code" name="code">original</textarea></form>');
        await page.addScriptTag({path: bundle});
        await page.evaluate(() => {
            // The test presses Enter immediately after the menu appears.
            bgCodeMirror.registerLanguage('sample', ({autocompletion, completeFromList}) =>
                autocompletion({interactionDelay: 0, override: [completeFromList(['Width', 'Height'])]}));
            bgCodeMirror.attach('code', {language: 'sample'});
        });
        const content = page.locator('.cm-content');
        await content.click();
        await page.keyboard.press('Control+End');
        await page.keyboard.insertText(' W');
        await page.locator('.cm-tooltip-autocomplete').waitFor();
        await page.keyboard.press('Enter');
        assert.equal(await page.locator('#code').inputValue(), 'original Width');
        await page.evaluate(() => document.forms[0].reset());
        await page.waitForFunction(() => document.querySelector('.cm-content').innerText === 'original');

        const mixed = 'aa\r\nbb\ncc\rdd\n';
        await page.evaluate(text => {
            const parent = document.body.appendChild(document.createElement('div'));
            window.mixedEditor = bgCodeMirror.create(parent, {text, mixedEol: '\n'});
            mixedEditor.view.focus();
        }, mixed);
        const getMixed = () => page.evaluate(() => mixedEditor.getText());
        assert.equal(await getMixed(), mixed);
        await page.evaluate(() => mixedEditor.view.dispatch({changes: [
            {from: 0, insert: 'new\n'}, {from: 2, to: 3}, {from: 5, insert: '\n'}
        ]}));
        const edited = 'new\naabb\n\ncc\rdd\n';
        assert.equal(await getMixed(), edited);
        await page.keyboard.press('Control+z');
        assert.equal(await getMixed(), mixed);
        await page.keyboard.press('Control+y');
        assert.equal(await getMixed(), edited);
        await page.evaluate(() => mixedEditor.view.destroy());

        const template = fs.readFileSync(path.join(root, 'tpl/Editor.shtml'), 'utf8');
        await page.setContent(template.replace('[#CONFIG#]', '{}'));
        await page.addStyleTag({path: path.join(root, 'css/editor.css')});
        await page.addScriptTag({path: path.join(root, 'js/editor.js')});
        await page.evaluate(() => {
            document.querySelector('#textedit').dataset.config = JSON.stringify({language: 'text', heartbeat: 60000});
            window.saves = [];
            window.fetch = async (url, options) => {
                const data = JSON.parse(options.body);
                if (data.action === 'open') return Response.json({status: 'active', token: 'tab', text: 'Тест'});
                window.saves.push(data);
                return new Promise(resolve => {
                    window.reply = status => resolve(Response.json({status}));
                });
            };
            navigator.sendBeacon = () => true;
            texteditInit();
        });
        await content.click();
        await page.keyboard.press('Control+End');
        await page.keyboard.insertText(' 1');
        await page.keyboard.press('Control+s');
        await page.waitForFunction(() => saves.length === 1);
        await page.keyboard.insertText(' 2');
        await page.keyboard.press('Control+s');
        assert.equal(await page.evaluate(() => saves.length), 1);
        await page.evaluate(() => reply('saved'));
        await page.waitForFunction(() => saves.length === 2);
        assert.deepEqual(await page.evaluate(() => saves.map(s => [s.seq, s.text])), [[1, 'Тест 1'], [2, 'Тест 1 2']]);
        await page.evaluate(() => reply('changed'));
        await page.locator('.cm-content[contenteditable=false]').waitFor();
        assert.equal(await content.innerText(), 'Тест 1 2');
        assert.equal(await page.locator('.textedit-save').isVisible(), false);
        assert.equal(await page.evaluate(() => document.querySelector('#textedit').scrollWidth <= innerWidth), true);

        await page.setContent(template.replace('[#CONFIG#]', '{}'));
        await page.addStyleTag({path: path.join(root, 'css/editor.css')});
        await page.evaluate(() => {
            window.fetch = async (url, options) => {
                const {action} = JSON.parse(options.body);
                if (action === 'open') return Response.json({status: 'locked', editor: 'Тест <име>', text: '1'});
                if (action === 'check') return Response.json({status: 'available'});
                throw new Error('Unexpected lock request');
            };
            texteditInit();
        });
        await page.locator('.cm-content[contenteditable=false]').waitFor();
        const reload = page.locator('.textedit-reload');
        assert.match(await page.locator('.textedit-status').textContent(), /Тест <име>/);
        assert.equal(await reload.isVisible(), false);
        await page.evaluate(() => window.dispatchEvent(new Event('focus')));
        await reload.waitFor();
        assert.equal(await content.getAttribute('contenteditable'), 'false');
        assert.equal(await page.evaluate(() => document.querySelector('#textedit').scrollWidth <= innerWidth), true);
        assert.deepEqual(errors, []);
    } finally {
        await browser.close();
    }
});
