/**
 * Проверки на поставянето в ричтекст без достъп до системния клипборд и базата.
 *
 * @category  bgerp
 * @package   fileman
 * @author    Stefan Arsov <stefan.arsof@gmail.com> with Codex
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {test} from 'node:test';
import {runInNewContext} from 'node:vm';

const script = name => readFileSync(new URL('../js/' + name + '.js', import.meta.url), 'utf8');

function editor(value = '', start = value.length, end = start) {
    const uploads = [], status = {setAttribute() {}, remove() { this.removed = true; }};
    const options = {
        '[data-paste-file]': {dataset: {pasteFile: '{"url":"files","token":"test-file","maxSize":300}'}},
        '[data-paste-image]': {dataset: {pasteImage: '{"url":"gallery","token":"test-image","maxSize":20,"extensions":["png","jpg","jpe","webp"]}'}}
    };
    const field = Object.assign(new EventTarget(), {
        value, selectionStart: start, selectionEnd: end, isConnected: true, form: new EventTarget(),
        closest: () => ({appendChild() {}, querySelector: key => options[key]}),
        setRangeText(text, from, to) { this.value = this.value.slice(0, from) + text + this.value.slice(to); },
        setSelectionRange(pos) { this.selectionStart = this.selectionEnd = pos; }
    });
    let handler;
    const context = {
        URL, Event, location: new URL('https://example.test/'), document: {activeElement: field, createElement: () => status},
        $: () => ({off() { return this; }, on(event, selector, fn) { handler = fn; }}),
        sha256File: async () => 'hash',
        filemanUploadClient: (url, error, token) => ({
            init: async ({name}) => {
                assert.equal(token, url.endsWith('/gallery') ? 'test-image' : 'test-file');
                uploads.push([url.split('/').pop(), name]);
                return {ok: true};
            },
            send: async file => url.endsWith('/gallery') ? {ok: true, title: 'photo'} : {ok: true, fh: 'handle', fileName: file.name}
        })
    };
    runInNewContext(script('richtextPaste'), context);
    context.bindRichtextPaste({tooLarge: 'size', notAllowed: 'access'});
    function paste(text, files = [], html = '') {
        const clipboardData = {files, getData: type => ({'text/plain': text, 'text/html': html})[type] || ''};
        let prevented = false;
        handler.call(field, {originalEvent: {clipboardData}, isDefaultPrevented: () => false, preventDefault() { prevented = true; }});
        return prevented;
    }

    return {field, paste, uploads, status, options, context};
}

test('Обикновен текст, една клетка, неравни редове и готови маркери остават за браузъра', () => {
    const {paste, uploads} = editor();
    for (const text of ['a\nb', 'таблица.xlsx', 'Виж https://example.com', 'а\tб\nв', '[link=https://example.com][/link]']) {
        assert.equal(paste(text), false);
    }
    assert.equal(paste('123\r\n', [{name:'image.png'}], '<table><tr><td>123</td></tr></table>'), false);
    assert.equal(paste('един\nдва', [], '<table><tr><td>един<br>два</td></tr></table>'), false);
    assert.equal(paste('\tпърви\n\tвтори'), false);
    assert.equal(editor('[link=][/link]', 6).paste('https://example.com'), false);
    assert.deepEqual(uploads, []);
});

test('Excel със снимка, кавички, нов ред в клетка и празни крайни колони', () => {
    const {field, paste, uploads} = editor('преди\n\nслед', 6);
    assert.ok(paste('А\tБ\tВ\r\n\t"два\nреда ""тук"""\t\r\n', [{name:'image.png'}], '<table>'));
    assert.equal(field.value, 'преди\n\n|А|Б|В|\n| |два реда "тук"| |\n\nслед');
    assert.deepEqual(uploads, []);
    const one = editor();
    one.paste('42\r\n0\r\n', [], '<table><tr><td>42</td></tr><tr><td>0</td></tr></table>');
    assert.equal(one.field.value, '\n|42|\n|0|\n\n');
});

test('Линкът запазва маркираното заглавие и попълва само липсващите празни редове', () => {
    for (const left of ['', '\n', '\n\n', '\n\n\n']) {
        for (const right of ['', '\n', '\n\n', '\n\n\n']) {
            const before = '[img=#photo]' + left;
            const {field, paste} = editor(before + 'тук' + right + 'край', before.length, before.length + 3);
            paste('https://example.com/?a=1&b=2');
            assert.equal(field.value, '[img=#photo]' + left.padEnd(2, '\n') + '[link=https://example.com/?a=1&b=2]тук[/link]' + right.padEnd(2, '\n') + 'край');
        }
    }
});

test('Смесени файлове се поставят по ред, при спазване на ограниченията за всяка кофа', async () => {
    const {field, paste, uploads, status} = editor('начало');
    paste('', [{name:'a.PNG', size:20}, {name:'документ.pdf'}, {name:'b.bmp', type:'image/bmp'}, {name:'c.jpe'}, {name:'голям.png', size:21}]);
    assert.equal(field.form.dispatchEvent(new Event('submit', {cancelable:true})), false);
    field.value += 'още';
    field.selectionStart = field.selectionEnd = field.value.length;
    field.dispatchEvent(new Event('input'));
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(field.form.dispatchEvent(new Event('submit', {cancelable:true})), true);
    assert.deepEqual(uploads, [['gallery','a.PNG'], ['files','документ.pdf'], ['files','b.bmp'], ['gallery','c.jpg']]);
    assert.equal(field.value, 'начало\n\n[img=#photo]\n\n[file=handle]документ.pdf[/file]\n\n[file=handle]b.bmp[/file]\n\n[img=#photo]\n\nоще');
    assert.match(status.textContent, /голям.png.*size/);
});

test('Две поредни поставяния на едно място запазват реда на файловете', async () => {
    const {field, paste, uploads} = editor('преди\n\n  \nслед', 7);
    paste('', [{name: 'документ.pdf'}]);
    paste('', [{name: 'clipboard', type: 'image/png'}]);
    await new Promise(resolve => setImmediate(resolve));
    assert.deepEqual(uploads, [['files', 'документ.pdf'], ['gallery', 'clipboard.png']]);
    assert.equal(field.value, 'преди\n\n[file=handle]документ.pdf[/file]\n\n[img=#photo]\n  \nслед');
});

test('При липса на права или поле само за четене не се качва файл', () => {
    const {field, paste, uploads, options} = editor('запазен текст', 0, 5);
    field.readOnly = true;
    assert.equal(paste('', [{name:'a.jpg'}]), false);
    field.readOnly = false;
    delete options['[data-paste-file]'];
    options['[data-paste-image]'].dataset.pasteImage = '{"extensions":["jpg"]}';
    paste('', [{name:'a.jpg'}, {name:'test.pdf'}]);
    assert.deepEqual(uploads, []);
    assert.equal(field.value, 'запазен текст');
});

test('Само активно поле и адрес от текущия сайт могат да започнат качване', async () => {
    const file = [{name: 'документ.pdf'}];
    for (const json of ['{"url":"https://other.test/","token":"test-file"}', '{"url":"files"}', '']) {
        const {field, paste, uploads, options, status, context} = editor('текст');
        context.document.activeElement = null;
        assert.equal(paste('', file), false);
        context.document.activeElement = field;
        options['[data-paste-file]'].dataset.pasteFile = json;
        paste('', file);
        await new Promise(resolve => setImmediate(resolve));
        assert.deepEqual(uploads, []);
        assert.match(status.textContent, /access/);
        assert.equal(field.value, 'текст');
    }
});

test('Подменено или заключено поле и неуспешна заявка не губят текст и освобождават формата', async () => {
    for (const change of ['isConnected', 'readOnly', 'form', 'error']) {
        const {field, paste, uploads, context} = editor('текст', 0, 3);
        const form = field.form;
        if (change === 'error') context.sha256File = async () => { throw Error('read'); };
        paste('', [{name: 'снимка.jpg'}]);
        if (change === 'form') field.form = new EventTarget();
        if (change === 'isConnected') field.isConnected = false;
        if (change === 'readOnly') field.readOnly = true;
        await new Promise(resolve => setImmediate(resolve));
        assert.deepEqual(uploads, []);
        assert.equal(field.value, 'текст');
        assert.equal(form.dispatchEvent(new Event('submit', {cancelable: true})), true);
    }
});

test('Изключително големите таблици остават за обичайното поставяне като текст', () => {
    const {paste} = editor();
    assert.equal(paste('a\tb\n'.repeat(25001)), false);
    assert.equal(paste('a\t' + 'b'.repeat(1024 * 1024)), false);
});

test('Отказ и некоректен отговор не променят избрания текст или HTML на формата', async () => {
    for (const result of [{ok: false, error: '<b>отказ</b>'}, {ok: true}, {ok: true, fh: 'a[b]'}]) {
        const {field, status, paste, context} = editor('преди след', 0, 5);
        context.filemanUploadClient = () => ({init: async () => ({ok: true}), send: async () => result});
        paste('', [{name: '<тест>.txt'}]);
        await new Promise(resolve => setImmediate(resolve));
        assert.equal(field.value, 'преди след');
        assert.equal(status.className, 'red');
        assert.match(status.textContent, /^<тест>\.txt/);
        assert.equal(status.innerHTML, undefined);
        assert.ok(field.form.dispatchEvent(new Event('submit', {cancelable: true})));
    }
});

test('Името на файла не може да затвори маркера или да добави нов ред', async () => {
    const {field, paste} = editor();
    paste('', [{name: 'документ[1]\nкопие.txt'}]);
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(field.value, '\n[file=handle]документ(1) копие.txt[/file]\n\n');
});

test('Защитата при поставяне е за всяка заявка. Изтичането на времето не блокира формата', async () => {
    const requests = [];
    class Xhr {
        open() { this.headers = {}; }
        setRequestHeader(k, v) { this.headers[k] = v; }
        send() {
            requests.push(this);
            this.status = 200;
            this.responseText = '{"ok":true,"chunkSize":2,"uploadId":"id"}';
            if (requests.length === 2) {
                this.status = 0;
                this.ontimeout();
            }
            this.onloadend();
        }
    }
    const context = {XMLHttpRequest: Xhr, setTimeout: fn => fn()};
    runInNewContext(script('chunkedUpload'), context);
    const client = context.filemanUploadClient('upload', 'error', 'test');
    const server = await client.init({name:'a.txt'});
    const result = await client.send({size: 1, slice: () => 'a'}, server);
    assert.equal(result.ok, false);
    assert.equal(requests.length, 2);
    assert.ok(requests.every(req => req.headers['X-Richtext-Paste'] === 'test' && req.timeout > 0));
    for (const nextChunkIndex of [-1, 3, 'bad']) {
        assert.equal((await client.send({size: 1}, {...server, nextChunkIndex})).ok, false);
    }
    const dialog = context.filemanUploadClient('upload', 'error');
    await dialog.init({name:'a.txt'});
    assert.equal(requests.length, 3);
    assert.equal(requests[2].headers['X-Richtext-Paste'], undefined);
});

test('Не повтаря постоянен отказ или невалиден отговор и ограничава временните откази', async () => {
    for (const [status, responseText, expected] of [[403, '', 1], [200, 'null', 1], [200, '<html>', 1], [503, '', 5]]) {
        let attempts = 0;
        class Xhr {
            open() {}
            setRequestHeader() {}
            send() {
                attempts++;
                this.status = status;
                this.responseText = responseText;
                this.onloadend();
            }
        }
        const context = {XMLHttpRequest: Xhr, setTimeout: fn => fn()};
        runInNewContext(script('chunkedUpload'), context);
        const result = await context.filemanUploadClient('upload', 'error').init({name: 'a.txt'});
        assert.equal(result.ok, false);
        assert.equal(attempts, expected);
    }
});

test('Общото качване повтаря само прекъснатата част и спазва отказа от диалога', async () => {
    const requests = [];
    class Xhr {
        open() { this.headers = {}; }
        setRequestHeader(k, v) { this.headers[k] = v; }
        send(body) {
            requests.push([this.headers['X-Chunk-Index'], body]);
            this.status = requests.length === 2 ? 503 : 200;
            this.responseText = '{"ok":true,"chunkSize":2,"uploadId":"id"}';
            this.onloadend();
        }
    }
    const context = {XMLHttpRequest:Xhr, setTimeout: fn => fn()};
    runInNewContext(script('chunkedUpload'), context);
    const client = context.filemanUploadClient('upload', 'error');
    const server = await client.init({name:'a.txt'});
    const file = {size: 3, slice: (start, end) => 'abc'.slice(start, end)};
    assert.ok((await client.send(file, server)).ok);
    assert.equal(await client.send(file, server, null, () => true), null);
    assert.deepEqual(requests, [[undefined,'{"name":"a.txt","init":1}'], ['0','ab'], ['0','ab'], ['1','c']]);
});
