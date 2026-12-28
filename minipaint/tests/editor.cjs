// Local integration test. Runs against an installed package with a Bulgarian test session.
// The test creates PNG, JPEG and WebP files in Notes. It does not submit the note.
const {chromium} = require('playwright-core');
const assert = require('node:assert/strict');

async function addShape(frame, color) {
    await frame.evaluate(async color => {
        await window.Layers.insert({
            name: 'Фигура', type: 'rectangle', is_vector: true, render_function: ['rectangle', 'render'],
            x: 10, y: 10, width: 90, height: 50,
            params: {border: false, border_size: 0, border_color: '#000000', fill: true, fill_color: color, radius: 0}
        });
    }, color);
}

async function save(page, action) {
    const response = page.waitForResponse(r => r.url().toLowerCase().includes('/minipaint_editor/store'));
    await action();
    const result = await (await response).json();
    await page.locator('#mp-save:enabled').waitFor();
    return result;
}

async function run(context) {
    const page = await context.newPage();
    const name = 'miniPaint-test-' + Date.now();
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    await page.goto('/minipaint_Editor/new/');
    const icon = page.locator('#fileman-editor-icon');
    const palette = await icon.getAttribute('href');
    assert.match(palette, /\/palette[^/]*\.png$/);
    await page.fill('input[name=filename]', name);
    await page.fill('input[name=width]', '320');
    await page.fill('input[name=height]', '210');
    await page.selectOption('[name=background]', 'transparent');
    await page.click('[type=submit]');
    await page.locator('#mp-save:enabled').waitFor();
    const editor = page.frames().at(-1);
    const dark = await page.evaluate(() => filemanEditor.dark);
    assert.equal(await editor.evaluate(() => document.body.classList.contains('theme-dark')), dark);
    assert.match(await icon.getAttribute('href'), /^data:image\/png/);
    assert.equal(await editor.getByText('Слоеве', {exact:true}).first().isVisible(), true);
    assert.equal(await editor.evaluate(() => window.origin), 'null');
    await addShape(editor, '#00ff00');
    await editor.evaluate(() => window.focus());
    const first = await save(page, () => page.keyboard.press('Control+s'));
    assert.equal(first.name, name + '.png');
    assert.equal(await icon.getAttribute('href'), palette);
    assert.equal(await page.title(), first.name + ' • miniPaint');
    await page.waitForURL(new URL(first.edit, page.url()).href);
    const other = await context.newPage();
    await other.goto(first.edit);
    await other.locator('#mp-save:enabled').waitFor();
    const otherIcon = other.locator('#fileman-editor-icon');
    assert.equal(await otherIcon.getAttribute('href'), palette);
    const restored = other.frames().at(-1);
    const info = await restored.evaluate(async () => {
        const bitmap = await createImageBitmap(await miniPaint.export());
        const canvas = document.createElement('canvas');
        const ctx = canvas.getContext('2d');
        ctx.drawImage(bitmap, 0, 0);
        const pixel = x => [...ctx.getImageData(x, 20, 1, 1).data];
        return [AppConfig.WIDTH, AppConfig.HEIGHT, AppConfig.layers.map(l => l.type), pixel(20), pixel(150)];
    });
    assert.deepEqual(info, [320, 210, ['image','rectangle'], [0,255,0,255], [0,0,0,0]]);

    // Same visible pixels, different editable layers. A stale tab must not overwrite either.
    await addShape(editor, '#00ff00');
    const changed = await save(page, () => page.click('#mp-save'));
    assert.equal(changed.fh, first.fh);
    assert.notEqual(changed.revision, first.revision);
    await addShape(restored, '#ff0000');
    const stale = await save(other, () => other.click('#mp-save'));
    assert.match(stale.error, /променени/);
    assert.match(await otherIcon.getAttribute('href'), /^data:image\/png/);
    await addShape(editor, '#0000ff');
    assert.equal((await save(page, () => page.click('#mp-save'))).fh, first.fh);
    await other.click('#mp-copy');
    await other.fill('input[name=filename]', name + '-copy');
    await other.selectOption('[name=format]', 'jpg');
    const copy = await save(other, () => other.click('[type=submit]'));
    assert.ok(copy.fh && copy.fh !== first.fh);
    assert.equal(copy.name, name + '-copy.jpg');
    assert.equal(await otherIcon.getAttribute('href'), palette);
    assert.equal(await other.title(), copy.name + ' • miniPaint');
    const notice = restored.locator('.ajs-message.ajs-success').last();
    assert.equal(await notice.textContent(), 'Записано: ' + copy.name);
    assert.equal(await restored.title(), copy.name + ' - miniPaint');
    assert.deepEqual(await restored.evaluate(() => [DocumentFile.file.type, DocumentFile.has_unsaved_changes()]), ['JPG', false]);

    // Cancel should leave no history step. Inserting a layered file should only add its raster.
    const media = restored.locator('#media');
    assert.equal(await media.getAttribute('title'), 'Вмъкване от моите файлове');
    await media.click();
    const files = other.frameLocator('iframe.ef-dialog-frame');
    const image = files.locator('a.file-log-link[data-file-handle="' + first.fh + '"]').last();
    await image.waitFor();
    assert.equal(await files.locator('[name=fileType]').inputValue(), 'png,jpg,jpeg,webp');
    assert.equal(await files.getByText('Ново изображение', {exact:true}).count(), 0);
    await other.locator('.ef-frame-dialog-bar button').click();
    await other.locator('.ef-frame-dialog').waitFor({state:'detached'});
    assert.equal(await restored.evaluate(() => DocumentFile.has_unsaved_changes()), false);
    await media.click();
    await image.click();
    await restored.waitForFunction(() => AppConfig.layers.length === 4);
    await other.locator('#mp-save:enabled').waitFor();
    assert.equal(await restored.evaluate(() => DocumentFile.has_unsaved_changes()), true);
    await other.keyboard.press('Control+z');
    await restored.waitForFunction(() => AppConfig.layers.length === 3 && !DocumentFile.has_unsaved_changes());
    await other.keyboard.press('Control+y');
    await restored.waitForFunction(() => AppConfig.layers.length === 4);
    const next = await save(other, () => other.keyboard.press('Control+s'));
    assert.equal(next.fh, copy.fh);
    assert.equal(next.name, copy.name);
    await other.goto(next.edit);
    await other.locator('#mp-save:enabled').waitFor();
    assert.deepEqual(await other.frames().at(-1).evaluate(() => [
        AppConfig.WIDTH, AppConfig.HEIGHT, AppConfig.layers.map(l => l.type), AppConfig.layers.at(-1).name
    ]), [320, 210, ['image', 'rectangle', 'rectangle', 'image'], first.name]);
    await other.close();

    await page.setViewportSize({width:390, height:844});
    await editor.locator('.menu_bar li').last().click();
    assert.ok(await editor.getByText('За програмата', {exact:true}).isVisible());
    await page.setViewportSize({width:1280, height:850});
    await page.goto('/doc_Notes/add/', {waitUntil:'domcontentloaded'});
    await page.locator('[data-file-picker]').first().evaluate(button => button.click());
    const picker = page.frameLocator('iframe.ef-dialog-frame').first();
    await picker.getByText('Ново изображение', {exact:true}).click();
    const source = picker.frameLocator('iframe[src*="minipaint_Editor"]');
    await source.locator('[name=filename]').fill(name);
    await source.locator('[name=format]').selectOption('webp');
    await source.locator('[type=submit]').click();
    await source.locator('#mp-save:enabled').waitFor();
    const canvas = source.frameLocator('iframe[sandbox]');
    await canvas.locator('.menu_bar li').first().click();
    await canvas.getByText('Вмъкване от моите файлове').click();
    await source.frameLocator('iframe.ef-dialog-frame').locator('a.file-log-link[data-file-handle="' + copy.fh + '"]').last().click();
    await source.locator('.ef-frame-dialog').waitFor({state:'detached'});
    await source.locator('#mp-save:enabled').waitFor();
    assert.equal(await canvas.locator('body').evaluate(() => AppConfig.layers.at(-1).name), copy.name);
    const saved = page.waitForResponse(r => r.url().toLowerCase().includes('/minipaint_editor/store'));
    await source.locator('#mp-save').click();
    const webp = await (await saved).json();
    assert.match(webp.name, /\.webp$/);
    await page.waitForFunction(fh => [...document.querySelectorAll('textarea')].some(el => el.value.includes(fh)), webp.fh);
    assert.deepEqual(errors, []);
    console.log('PASS', first.fh, copy.fh, webp.fh);
}

(async () => {
    const browser = await chromium.launch({channel:'chrome'});
    try {
        const context = await browser.newContext({
            baseURL: 'http://bgerp.localhost', storageState: process.env.BGERP_LOCAL_SESSION
        });
        context.setDefaultTimeout(15000);
        await run(context);
    } finally {
        await browser.close();
    }
})().catch(error => {console.error(error); process.exitCode = 1;});
