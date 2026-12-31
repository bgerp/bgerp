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
import {webcrypto} from 'node:crypto';

const script = name => readFileSync(new URL('../js/' + name + '.js', import.meta.url), 'utf8');

function editor(value = '', start = value.length, end = start) {
    const uploads = [], rows = [];
    const status = {
        get removed() { return !rows.length; },
        get className() { return rows[0]?.className; },
        get innerHTML() { return rows[0]?.innerHTML; },
        get textContent() { return rows[0]?.line.textContent; },
        get buttons() { return rows[0]?.buttons; }
    };
    function element() {
        return {
            style: {}, buttons: {}, setAttribute() {}, isConnected: true,
            get childElementCount() { return rows.length; },
            remove() {
                this.isConnected = false;
                if (rows.includes(this)) rows.splice(rows.indexOf(this), 1);
                if (this.className === 'richtext-paste-status') delete options['.richtext-paste-status'];
            },
            appendChild(el) {
                if (this.className === 'richtext-paste-status') rows.push(el);
                else if (el.type === 'button') this.buttons[el.textContent] = el;
                else this.line = el;
            }
        };
    }
    const template = {
        set innerHTML(html) {
            const tables = [...html.matchAll(/<table\b[^>]*>([\s\S]*?)<\/table>/gi)].map(table => ({
                rows: [...table[1].matchAll(/<tr\b[^>]*>([\s\S]*?)<\/tr>/gi)].map(row => ({
                    cells: [...row[1].matchAll(/<(td|th)\b([^>]*)>([\s\S]*?)<\/\1>/gi)].map(([, tag, attrs, body]) => ({
                        tagName: tag.toUpperCase(),
                        classList: {contains: name => attrs.includes(name)},
                        colSpan: Number(attrs.match(/colspan="(\d+)"/)?.[1] ?? 1),
                        rowSpan: Number(attrs.match(/rowspan="(\d+)"/)?.[1] ?? 1),
                        textContent: body.replace(/<[^>]*>/g, '').replace(/&nbsp;/g, '\u00a0')
                    }))
                }))
            }));
            this.content = {querySelectorAll: () => tables};
        }
    };
    const options = {
        '[data-paste-file]': {dataset: {pasteFile: '{"url":"files","token":"test-file","maxSize":300}'}},
        '[data-paste-image]': {dataset: {pasteImage: '{"url":"gallery","token":"test-image","maxSize":20,"extensions":["png","jpg","jpe","webp"]}'}}
    };
    const field = Object.assign(new EventTarget(), {
        name: 'body', focus() { context.document.activeElement = field; },
        value, selectionStart: start, selectionEnd: end, isConnected: true, form: new EventTarget(),
        closest: () => ({appendChild(el) { options['.' + el.className] = el; }, querySelector: key => options[key]}),
        setRangeText(text, from, to) { this.value = this.value.slice(0, from) + text + this.value.slice(to); },
        setSelectionRange(from, to) { this.selectionStart = from; this.selectionEnd = to; }
    });
    let handler, keydown, dropHandler;
    const context = {
        URL, Event, setTimeout, clearTimeout, AbortController, crypto: webcrypto, navigator: {}, location: new URL('https://example.test/'), window: new EventTarget(), confirm: () => true,
        document: {activeElement: field, createElement: tag => tag === 'template' ? template : element()},
        $: () => ({off() { return this; }, on(event, selector, fn) {
            if (event.startsWith('keydown')) keydown = fn;
            else if (event.startsWith('paste')) handler = fn;
            else if (event.startsWith('drop')) dropHandler = fn;
            return this;
        }}),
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
    // Тези проверки са за транспорта и вмъкването след натискане на „Качи“.
    context.window.filemanPicker = {prepare(button, editor, selection) {
        selection.start(selection.files);
        return true;
    }};
    runInNewContext(script('uploadManager'), context);
    runInNewContext(script('richtextPaste'), context);
    const messages = {tooLarge: 'size', notAllowed: 'access', maxFiles: 20, maxBytes: 500,
        cancel: 'cancel', retry: 'retry', skip: 'skip', limit: 'limit', queueFull: 'full', uploaded: 'uploaded',
        attach: 'attach', resume: 'resume', select: 'select', mismatch: 'mismatch', error: 'error'};
    context.bindRichtextPaste(messages);
    function paste(text, files = [], html = '') {
        const clipboardData = {files, getData: type => ({'text/plain': text, 'text/html': html})[type] || ''};
        let prevented = false;
        handler.call(field, {originalEvent: {clipboardData}, isDefaultPrevented: () => false, preventDefault() { prevented = true; }});
        return prevented;
    }

    function pressV(repeat, shiftKey = false) {
        let prevented = false;
        keydown.call(field, {originalEvent: {code: 'KeyV', ctrlKey: true, repeat, shiftKey}, preventDefault() { prevented = true; }});
        return prevented;
    }

    function drop(files) {
        let prevented = false;
        dropHandler.call(field, {originalEvent: {dataTransfer: {files}}, isDefaultPrevented: () => false,
            preventDefault() { prevented = true; }});
        return prevented;
    }

    return {field, paste, drop, uploads, status, rows, options, context, pressV, messages};
}

function selectFiles(selected, before = '', after = '') {
    const {field, context} = editor(before + selected + after, before.length, before.length + selected.length);
    runInNewContext(script('richtextFiles'), context);
    return {field, group: context.filemanRichtextFiles(field)};
}

test('Само цели файлови и картинни маркери от селекцията образуват списък', () => {
    const file = '[file=abcd-2]отчет.pdf[/file]', image = '[img=#Снимка-1]';
    for (const text of ['', ' \t\n', 'x' + file, file + 'x', file + ' и ' + image, '[file=abc]a[/file]',
        '[img=#]', '[file=abcd-0]f[/file]', '[file=abcd][img=#nested][/file]', image.slice(0, -1), file.slice(0, -1)]) {
        assert.equal(selectFiles(text, '', ']').group, undefined, text);
    }
    const {field, group} = selectFiles(' \n' + file + image + '\t', file, image);
    assert.equal(group.items.length, 2);
    assert.equal(group.items[0].fh, 'abcd-2');
    assert.equal(group.items[1].title, 'Снимка-1');
    assert.ok(group.move(group.items[1], 0));
    assert.equal(field.value, file + ' \n' + image + file + '\t' + image);
});

test('Частичен избор в медия обхваща целия блок, включително при избор в самия таг', () => {
    const photo = '[img=#photo]', file = '[file=abcd]тест.jpg[/file]';
    const block = '[media=gallery]' + photo + '\n' + file + '[/media]';
    for (const part of ['gallery', 'тест', 'pho', '/media', '\n', photo, file]) {
        const i = block.indexOf(part);
        const {field, group} = selectFiles(part, 'преди ' + block.slice(0, i), block.slice(i + part.length) + ' след');
        group.select();
        assert.equal(field.value.slice(field.selectionStart, field.selectionEnd), block);
        assert.equal(group.items.length, 2);
        group.items.forEach(item => item.preview = '/image');
        assert.ok(group.format(group.items, 'separate'));
        assert.equal(field.value, 'преди \n' + photo + '\n\n[media=auto]' + file + '[/media]\n\n след');
    }
    assert.equal(selectFiles('текст', '[media=auto]' + photo, file + '[/media]').group, undefined);
    const spaced = selectFiles('photo', '[media=auto]\n[img=#', ']\n[/media]');
    assert.equal(spaced.group.items[0].block.layout, 'auto');
    assert.equal(selectFiles('тест', '[media=auto][file=abcd]', '[/file]').group, undefined);
});

test('Маркиране между две имена допуска съвместно оформление без обвивка, но запазва коментарите', () => {
    const first = '[file=abcd]един.pdf[/file]', last = '[file=efgh]два.pdf[/file]';
    const {field, group} = selectFiles('един.pdf[/file]\n[file=efgh]два', 'a [file=abcd]', '.pdf[/file] b');
    group.items.forEach(item => Object.assign(item, {details:{}, url:'#'}));
    assert.ok(group.format(group.items, 'files'));
    assert.equal(field.value, 'a [media=files]' + first + '\n' + last + '[/media] b');
    assert.equal(selectFiles(first + '\nкоментар\n' + last).group, undefined);
    assert.equal(selectFiles('един', '[file=abcd]', '.pdf[/file]').group, undefined);
});

test('Поотделно запазва картинките от галерията и мястото за коментар при повторно прилагане', () => {
    const raw = '[img=#първа]\n\n[img=#втора]';
    const {field, group} = selectFiles('[media=stack]' + raw + '[/media]', '', '\n\nкрай');
    group.items.forEach(item => item.preview = '/thumb');
    assert.ok(group.format(group.items, 'separate'));
    assert.equal(field.value, raw + '\n\nкрай');
    assert.ok(group.format(group.items, 'separate'));
    assert.equal(field.value, raw + '\n\nкрай');
});

test('„Картинка“ пази мястото на курсора и пропуска непълни маркери и остарял текст', () => {
    const {field, context} = editor('преди след', 5);
    runInNewContext(script('richtextFiles'), context);
    const group = context.filemanRichtextFiles(field, 5, 5, true);
    assert.equal(context.filemanRichtextFiles(field), undefined);
    assert.equal(group.items.length, 0);
    assert.equal(group.appendImage('невалидна]'), false);
    assert.equal(group.appendImage('първа'), true);
    assert.equal(group.appendImage('втора'), true);
    assert.equal(field.value, 'преди\n[img=#първа]\n[img=#втора] след');
    assert.ok(group.remove([group.items[0]]));
    assert.equal(field.value, 'преди\n[img=#втора] след');
    field.value += ' промяна';
    assert.equal(group.appendImage('трета'), false);
    for (const prefix of ['[file=abcd]текст', '[img=#начало', '[media=auto]']) {
        field.value = prefix + 'край';
        assert.equal(context.filemanRichtextFiles(field, prefix.length, prefix.length, true), undefined);
    }
});

test('Оформлението пази оригиналните маркери, разделителите и непосочените файлове', () => {
    const file = '[file=abcd-2]снимка.jpg[/file]', image = '[img=#Снимка]', pdf = '[file=doc01]a.pdf[/file]';
    const {field, group} = selectFiles(file + '\n\n' + image + ' ' + pdf + ' ' + file, file, image);
    const [first, second, document, last] = group.items;
    first.preview = second.preview = last.preview = '/thumb';
    last.checked = false;
    assert.equal(group.format([document], 'auto'), false);
    assert.equal(group.format([last], 'auto'), false);
    assert.equal(group.format([first], 'unknown'), false);
    assert.ok(group.format([first, second], 'auto'));
    assert.equal(field.value, file + '[media=auto]' + file + '\n\n' + image + '[/media] ' + pdf + ' ' + file + image);
    assert.ok(group.format([second], 'stack'));
    assert.equal(field.value, file + '[media=auto]' + file + '[/media]\n\n[media=stack]' + image + '[/media] ' + pdf + ' ' + file + image);
    assert.ok(group.format([first, second], 'none'));
    assert.equal(field.value, file + file + '\n\n' + image + ' ' + pdf + ' ' + file + image);
    field.value += ' edited';
    assert.equal(group.format([first], 'auto'), false);
});

test('Слайдерът и галерията пазят версиите, повторенията и реда и не прескачат други файлове', () => {
    const file = '[file=abcd-2]a.jpg[/file]', image = '[img=#photo]';
    const raw = file + '\n' + image + ' ' + file;
    for (const layout of ['slider', 'gallery']) {
        const {field, group} = selectFiles(raw);
        group.items.forEach(item => item.preview = '/thumb');
        assert.equal(group.format([group.items[0]], layout), false);
        assert.equal(group.format([group.items[0], group.items[2]], layout), false);
        assert.ok(group.format(group.items, layout));
        const start = '[media=' + layout + ']';
        assert.equal(field.value, start + raw + '[/media]');
        const reopened = selectFiles(raw, start, '[/media]');
        assert.equal(reopened.group.items[2].block.layout, layout);
        reopened.group.items.forEach(item => item.preview = '/thumb');
        assert.ok(reopened.group.format(reopened.group.items, 'none'));
        assert.equal(reopened.field.value, raw);
        const view = editor('a ' + start + file + '[/media] b');
        view.context.filemanRemoveMarker(view.field, file);
        assert.equal(view.field.value, 'a  b');
    }
});

test('Автоматичното оформление групира по проверения тип и запазва всяко срещане', () => {
    const photo = '[img=#Снимка]', pdf = '[file=note1-2]clip.mp4[/file]';
    const sound = '[file=song1]track[/file]', clip = '[file=clip1]movie[/file]';
    const raw = [photo, pdf, sound, sound, pdf, sound, clip].join('\n');
    const {field, group} = selectFiles(raw);
    const [image, doc, first, second, skipped, last, movie] = group.items;
    for (const item of group.items) Object.assign(item, {url:'/single', details:{size:'1 kB'}});
    image.preview = '/thumb';
    first.playback = second.playback = last.playback = {kind:'audio', src:'/play'};
    movie.playback = {kind:'video', src:'/play'};
    skipped.checked = false;
    const chosen = group.items.filter(item => item.checked);
    assert.equal(group.format(group.items, 'mixed'), false);
    assert.equal(field.value, raw);
    assert.ok(group.format(chosen, 'mixed'));
    const wrap = (layout, body) => '[media=' + layout + ']' + body + '[/media]';
    assert.equal(field.value, [wrap('auto', photo), wrap('files', pdf), wrap('audio', sound + '\n' + sound),
        pdf, wrap('audio', sound), wrap('video', clip)].join('\n'));
    const reopened = selectFiles(field.value);
    assert.equal(reopened.group.items[1].block.layout, 'files');
    assert.equal(reopened.group.items[3].block.layout, 'audio');
    assert.ok(group.format(chosen, 'none'));
    assert.equal(field.value, raw);
    delete doc.details;
    assert.equal(group.format(chosen, 'mixed'), false);
    assert.equal(group.format(chosen, 'files'), false);
    assert.equal(field.value, raw);
});

test('Списъкът се редактира, подрежда и премахва без вложени или празни блокове', () => {
    const doc = '[file=abcd-2]отчет.pdf[/file]', image = '[img=#Снимка]';
    const raw = doc + '\t' + image;
    const {field, group} = selectFiles(raw);
    for (const item of group.items) Object.assign(item, {url:'/single', details:{size:'1 kB'}});
    group.items[1].preview = '/thumb';
    assert.ok(group.format(group.items, 'files'));
    assert.equal(field.value, '[media=files]' + raw + '[/media]');
    assert.ok(group.move(group.items[1], 0));
    assert.equal(field.value, '[media=files]' + image + '\t' + doc + '[/media]');
    assert.ok(group.remove([group.items[0]]));
    const view = editor('a ' + field.value + ' b');
    view.context.filemanRemoveMarker(view.field, doc);
    assert.equal(view.field.value, 'a  b');
    assert.ok(group.format(group.items, 'none'));
    assert.equal(field.value, doc);
});

test('Поредиците изискват правилния тип, пазят версиите и не поглъщат другите файлове', () => {
    const file = '[file=abcd-2]clip.mp4[/file]', doc = '[file=note1]clip.mp4[/file]';
    const raw = file + '\n' + file + ' ' + doc + ' ' + file;
    for (const kind of ['video', 'audio']) {
        const {field, group} = selectFiles(raw);
        const [first, second, other, last] = group.items;
        first.playback = second.playback = last.playback = {kind, src:'/play'};
        assert.equal(group.format([other], kind), false);
        assert.equal(group.format([first], kind === 'audio' ? 'video' : 'audio'), false);
        assert.equal(group.format([first], 'grid'), false);
        second.checked = false;
        assert.equal(group.format([first, second], kind), false);
        second.checked = true;
        assert.ok(group.format([first, second, last], kind));
        const start = '[media=' + kind + ']';
        assert.equal(field.value, start + file + '\n' + file + '[/media] ' + doc + ' ' + start + file + '[/media]');
        const reopened = selectFiles(field.value);
        assert.equal(reopened.group.items[1].block.layout, kind);
        assert.ok(group.format([first, second, last], 'none'));
        assert.equal(field.value, raw);
        const view = editor('a ' + start + file + '[/media] b');
        view.context.filemanRemoveMarker(view.field, file);
        assert.equal(view.field.value, 'a  b');
    }
});

test('Повторното оформление не влага блокове и изтриването на последната снимка маха обвивката', () => {
    const marker = '[img=#photo]';
    const {field, group} = selectFiles(marker, 'a [media=auto]', '[/media] b');
    assert.equal(group.items[0].block.layout, 'auto');
    group.items[0].preview = '/thumb';
    assert.ok(group.format(group.items, 'grid'));
    assert.equal(field.value, 'a [media=grid]' + marker + '[/media] b');
    assert.ok(group.remove([group.items[0]]));
    assert.equal(field.value, 'a  b');
    for (const text of ['[media=grid]' + marker, '[media=grid][media=auto]' + marker + '[/media][/media]', marker + '[/media]']) {
        assert.equal(selectFiles(text).group, undefined);
    }
    const view = editor('a [media=auto]' + marker + '\n[img=#second][/media] b');
    view.context.filemanRemoveMarker(view.field, marker);
    assert.equal(view.field.value, 'a [media=auto][img=#second][/media] b');
    view.context.filemanRemoveMarker(view.field, '[img=#second]');
    assert.equal(view.field.value, 'a  b');
});

test('При еднакви маркери се редактира точно избраното срещане и се уведомява само неговото поле', () => {
    const marker = '[file=AB12]снимка.jpg[/file]';
    const {field, group} = selectFiles(marker + '\n' + marker + '\n\n[img=#last]', marker + ' ', ' ' + marker);
    let edits = 0;
    field.addEventListener('input', () => edits++);
    const second = group.items[1];
    assert.ok(group.remove([second]));
    assert.equal(field.value, marker + ' ' + marker + '\n\n[img=#last] ' + marker);
    assert.equal(group.remove([second]), false);
    assert.ok(group.remove([...group.items]));
    assert.equal(field.value, marker + '  ' + marker);
    assert.equal(edits, 2);
});

test('Променен текст, подменена форма и неактивно поле не се редактират от стария прозорец', () => {
    for (const change of [{value:'нова редакция'}, {form: {}}, {disabled:true}, {isConnected:false}, {readOnly:true}]) {
        const {field, group} = selectFiles('[img=#first]\n[img=#second]');
        Object.assign(field, change);
        const text = field.value;
        assert.equal(group.move(group.items[0], 1), false);
        assert.equal(group.remove(group.items), false);
        assert.equal(group.append(() => assert.fail('stale callback'), 'abcd'), false);
        assert.equal(field.value, text);
    }
});

test('Поставянето изчаква „Качи“ и пази позицията, дори ако диалогът премести курсора', async () => {
    const {context, field, paste, uploads, status} = editor('преди след', 5);
    let choice;
    context.window.filemanPicker.prepare = (button, target, selection) => {
        assert.equal(target, field);
        choice = selection;
        return true;
    };
    assert.equal(paste('', [{name: 'first.png', size: 1}, {name: 'second.txt', size: 2}]), true);
    await settle();
    assert.equal(status.removed, true);
    assert.deepEqual(uploads, []);
    assert.equal(field.value, 'преди след');
    assert.equal(field.form.dispatchEvent(new Event('submit', {cancelable: true})), true);
    field.selectionStart = field.selectionEnd = field.value.length;
    choice.start([...choice.files].reverse());
    await settle();
    assert.deepEqual(uploads, [['files', 'second.txt'], ['gallery', 'first.png']]);
    assert.match(field.value, /^преди\s+\[file=handle\]second.txt\[\/file\]\s+\[img=#photo\]\s+след$/);
});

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
    const html = '<table><tr><td>А</td><td>Б</td><td>В</td></tr>' +
        '<tr><td></td><td>два<br>реда "тук"</td><td></td></tr></table>';
    assert.ok(paste('А\tБ\tВ\r\n\t"два\nреда ""тук"""\t\r\n', [{name:'image.png'}], html));
    assert.equal(field.value, 'преди\n\n|А|Б|В|\n| |два реда "тук"| |\n\nслед');
    assert.deepEqual(uploads, []);
    const labeled = editor();
    labeled.paste('rowBlock\t"два\nреда"', [], '<table><tr><td>rowBlock</td><td>два<br>реда</td></tr></table>');
    assert.equal(labeled.field.value, '\n|rowBlock|два реда|\n\n');
    const one = editor();
    one.paste('42\r\n0\r\n', [], '<table><tr><td>42</td></tr><tr><td>0</td></tr></table>');
    assert.equal(one.field.value, '\n|42|\n|0|\n\n');
});

test('Фактура от bgERP с икони за сортиране и служебна колона само в редовете', () => {
    const header = '<thead><tr><th>№</th><th>Код</th><th><div class="rowtools"><div>Артикул</div>' +
        '<a><img alt="sort" class="sortBtn"></a></div></th><th>Мярка</th><th>К-во</th><th>Цена</th><th>Сума</th></tr></thead>';
    const row = (n, unit, qty, price, sum) => '<tbody class="rowBlock"><tr class="zebra1">' +
        '<td class="rowtools-column centerCol"><a><img></a></td><td>' + n + '</td><td>00000' + n + '</td>' +
        '<td><span>Стока ' + n + '</span>&nbsp;<a><img></a></td><td>' + unit + '</td><td>' + qty +
        '</td><td>' + price + '</td><td>' + sum + '</td></tr></tbody>';
    const html = header + row(1, 'стек', '10', '20.00', '200.00') + row(2, 'бр.', '40', '3.00', '120.00');
    const text = '№\tКод\tАртикул\nsort\n\tМярка\nsort\n\tsortК-во\tЦена\tСума\n' +
        '\t1\t000001\tСтока 1\tстек\t10\t20.00\t200.00\n\t2\t000002\tСтока 2\tбр.\t40\t3.00\t120.00';
    const expected = '|№|Код|Артикул|Мярка|К-во|Цена|Сума|\n|1|000001|Стока 1|стек|10|20.00|200.00|\n|2|000002|Стока 2|бр.|40|3.00|120.00|';
    for (const copy of [html, '<table class="listTable">' + html.replace('<tr>', '<tr><th><img></th>') + '</table>']) {
        const {field, paste} = editor('За: #Inv0000000003\n\n');
        assert.ok(paste(text, [], copy));
        assert.equal(field.value, 'За: #Inv0000000003\n\n' + expected + '\n\n');
    }
});

test('Детайли без заглавия от експедиция запазват двете празни крайни колони', () => {
    const row = (n, product, unit, qty) => '<tbody class="rowBlock"><tr class="zebra0"><td>' + n +
        '</td><td>00000' + n + '</td><td><span>' + product + '</span>&nbsp;<div>\n\n</div></td><td>' +
        unit + '</td><td>' + qty + '</td><td>&nbsp;</td><td>&nbsp;</td></tr></tbody>';
    const html = row(1, 'Стока 1', 'стек', 5) + row(2, 'Стока 5', 'бр.', 20);
    const {field, paste} = editor('За: #Exp5\n\n');
    assert.ok(paste('1\t000001\tСтока 1\n\tстек\t5\n2\t000002\tСтока 5\n\tбр.\t20', [], html));
    assert.equal(field.value, 'За: #Exp5\n\n|1|000001|Стока 1|стек|5| | |\n|2|000002|Стока 5|бр.|20| | |\n\n');
});

test('Еднакво дълги текстови редове от bgERP могат да са с отрязани празни колони', () => {
    const {field, paste} = editor();
    const html = '<tbody class="rowBlock"><tr><td>sort</td><td>1</td><td></td></tr>' +
        '<tr><td>Б</td><td>2</td><td></td></tr></tbody>';
    assert.ok(paste('sort\t1\nБ\t2', [], html));
    assert.equal(field.value, '\n|sort|1| |\n|Б|2| |\n\n');
});

test('Слети клетки, непълни редове и няколко таблици остават за обичайното поставяне', () => {
    const {paste} = editor();
    const row = '<tr><td>А</td><td>Б</td></tr>';
    assert.equal(paste('А\tБ\nВ', [], row + '<tr><td colspan="2">В</td></tr>'), false);
    assert.equal(paste('А\tБ\nВ', [], row + '<tr><td>В</td></tr>'), false);
    assert.equal(paste('А\tБ\n\nА\tБ', [], ('<table>' + row + '</table>').repeat(2)), false);
});

test('Без маркиран текст външният адрес се поставя от браузъра', () => {
    const url = 'https://example.com/report/42';
    assert.equal(editor().paste(url), false);
    assert.equal(editor('Виж тук', 4).paste(url), false);
    assert.equal(editor('Виж тук', 3, 4).paste(url), false);
});

test('Браузърът заменя маркиран URL или цял линк, без да ги превръща в надпис', () => {
    const url = 'https://new.example/София';
    for (const old of ['https://old.example/path?a=1&b=2', 'https://old.example/?id[]=1', ' www.old.example ', 'ftp://old.example/a',
        '[b]https://old.example[/b]', '[link=https://old.example]Тук[/link]', '[LINK=https://old.example][/LINK]',
        'Виж [link=https://old.example]тук[/link] и там']) {
        const {paste} = editor('преди ' + old + ' след', 6, 6 + old.length);
        assert.equal(paste(url), false, old);
    }
    const tag = '[link=https://old.example]Тук[/link]';
    assert.equal(editor(tag, 6, tag.indexOf(']')).paste(url), false);
});

test('Поставянето върху надпис на готов линк сменя адреса без вложени линкове', () => {
    const url = 'https://new.example/view';
    for (const title of ['Тук', '[b]Тук[/b]']) {
        const text = 'Виж [link=https://old.example]' + title + '[/link].';
        const start = text.indexOf('Тук');
        const {field, paste} = editor(text, start, start + 3);
        assert.ok(paste(url));
        assert.equal(field.value, 'Виж [link=' + url + ']' + title + '[/link].');
    }
    const old = 'https://old.example';
    for (const title of [old, '[b]' + old + '[/b]']) {
        const text = '[link=' + old + ']' + title + '[/link]';
        for (const start of [text.indexOf(old), text.lastIndexOf(old)]) {
            const {field, paste} = editor(text, start, start + old.length);
            assert.ok(paste(url));
            assert.equal(field.value, url);
        }
    }
});

test('Линкът запазва маркираното заглавие и околните интервали и редове', () => {
    for (const left of ['', '\n', '\n\n', '\n\n\n']) {
        for (const right of ['', '\n', '\n\n', '\n\n\n']) {
            const before = '[img=#photo]' + left;
            const {field, paste} = editor(before + 'тук' + right + 'край', before.length, before.length + 3);
            paste('https://example.com/?a=1&b=2');
            assert.equal(field.value, before + '[link=https://example.com/?a=1&b=2]тук[/link]' + right + 'край');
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
    assert.match(status.textContent, /голям.png.*size/);
    assert.equal(field.form.dispatchEvent(new Event('submit', {cancelable:true})), true);
    assert.deepEqual(uploads, [['gallery','a.PNG'], ['files','документ.pdf'], ['files','b.bmp'], ['gallery','c.jpg']]);
    assert.equal(field.value, 'начало\n\n[img=#photo]\n\n[file=handle]документ.pdf[/file]\n\n[file=handle]b.bmp[/file]\n\n[img=#photo]\n\nоще');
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

test('Подменено поле не спира качването, заключено поле и грешка не губят текст', async () => {
    for (const change of ['isConnected', 'readOnly', 'form', 'error']) {
        const {field, paste, uploads, context} = editor('текст', 0, 3);
        const form = field.form;
        if (change === 'error') context.sha256File = async () => { throw Error('read'); };
        paste('', [{name: 'снимка.jpg'}]);
        if (change === 'form') field.form = new EventTarget();
        if (change === 'isConnected') field.isConnected = false;
        if (change === 'readOnly') field.readOnly = true;
        await new Promise(resolve => setImmediate(resolve));
        const missing = change === 'isConnected' || change === 'form';
        assert.deepEqual(uploads, missing ? [['gallery', 'снимка.jpg']] : []);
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

const settle = () => new Promise(resolve => setImmediate(resolve));

test('Задържан клавиш и повторни събития за един файл не добавят копия', async () => {
    const {paste, pressV, uploads, field, context} = editor();
    const file = {name: 'образец.pdf', size: 7};
    let hashes = 0;
    context.sha256File = async () => { hashes++; return 'content'; };
    assert.equal(pressV(false), false);
    for (let i = 0; i < 100; ++i) {
        paste('', [file]);
        assert.equal(pressV(true), true);
    }
    await settle();
    assert.equal(hashes, 1);
    assert.equal(uploads.length, 1);
    assert.equal(pressV(false), false);
    paste('', [{...file}, {...file}]);
    await settle();
    assert.equal(uploads.length, 2);
    assert.equal((field.value.match(/\[file=/g) || []).length, 2);
    assert.equal(pressV(false), false);
    assert.equal(paste('текст'), false);
    assert.equal(pressV(true), false);
});

test('Опашката запазва всички файлове над минутната квота и не пропуска следващите при твърде голям файл', async () => {
    const {context, paste, uploads, status} = editor();
    context.sha256File = async file => file.content;
    paste('', Array.from({length: 50}, (_, n) => ({name:'a.pdf', size:1, content:String(n)})));
    await settle();
    assert.equal(uploads.length, 50);
    assert.ok(status.removed);
    const second = editor();
    second.drop([{name:'a.pdf',size:300},{name:'big.pdf',size:501},{name:'b.pdf',size:201}]);
    await settle();
    assert.deepEqual(second.uploads.map(item => item[1]), ['a.pdf', 'b.pdf']);
    assert.match(second.status.textContent, /big\.pdf.*size/);
});

test('След „Качи“ картинките не искат второ потвърждение и посочват споделената група', async () => {
    const {context, paste, options, field, uploads, rows} = editor('текст');
    const image = options['[data-paste-image]'].dataset;
    image.pasteImage = JSON.stringify({...JSON.parse(image.pasteImage), sharedGroup:12});
    let prompts = 0;
    context.efConfirm = context.confirm = () => { ++prompts; return false; };
    const client = context.filemanUploadClient;
    const groups = [];
    context.filemanUploadClient = (...args) => { groups.push(args[3].sharedGroup); return client(...args); };
    paste('', [{name:'a.png',size:1},{name:'b.jpg',size:2}]);
    await settle();
    assert.equal(prompts, 0);
    assert.deepEqual(groups, [12, 12]);
    assert.equal(rows.length, 0, 'Без адрес за изтриване няма бутон');
    assert.deepEqual(uploads, [['gallery','a.png'], ['gallery','b.jpg']]);
    assert.equal(field.value, 'текст\n\n[img=#photo]\n\n[img=#photo]\n\n');
    assert.equal(field.form.deferRichtextRefresh, undefined);
});

function galleryEditor(...args) {
    const view = editor(...args);
    const {context, field} = view;
    const timers = new Map();
    context.setTimeout = (fn, delay) => { timers.set(fn, delay); return fn; };
    context.clearTimeout = fn => timers.delete(fn);
    context.filemanUploadClient = () => ({
        init: async ({name}) => ({ok:true, uploadId:name}),
        send: async file => ({ok:true, title:file.name, deleteUrl:'/gallery/delete/' + file.name})
    });
    field.tagName = 'TEXTAREA';
    context.document.querySelectorAll = selector => selector.startsWith('textarea') ? [field] : [];
    context.window.confirm = () => true;
    runInNewContext(script('uploadCenter'), context);
    const recent = context.window.filemanUploadCenter = context.filemanRecentUploads({
        undoUrl:'/undo', deleteImage:'delete', undoBlocked:'blocked', undoUnknown:'delete failed'
    }, () => {}, () => {});
    const deletion = name => recent.deletion(field, ['[img=#' + name + ']']);
    const run = command => command.run(() => true, (index, remove) => remove());
    return {...view, timers, deletion, run};
}

test('Само диалогът предлага изтриване и изчаква сървъра за избраната картинка', async () => {
    const {field, context, rows, paste, timers, deletion, run} = galleryEditor('преди');
    let done;
    const calls = [];
    context.fetch = (url, opts) => {
        calls.push([url, opts.method, opts.mode, opts.redirect, opts.signal instanceof AbortSignal]);
        return new Promise(resolve => {done = resolve;});
    };
    paste('', [{name:'a.png'}, {name:'b.png'}]);
    await settle();
    assert.equal(rows.length, 0);
    assert.equal(field.form.deferRichtextRefresh, undefined);
    const del = deletion('a.png');
    assert.equal(del.label, 'delete');
    const pending = run(del);
    assert.equal(await run(del), 'blocked');
    assert.deepEqual(calls, [['/gallery/delete/a.png', 'POST', 'same-origin', 'error', true]]);
    assert.equal(field.form.dispatchEvent(new Event('submit', {cancelable:true})), false);
    field.value = 'още ' + field.value + 'край';
    assert.match(field.value, /a\.png/);
    done({ok:true, json:async () => ({ok:true})});
    await pending;
    assert.doesNotMatch(field.value, /a\.png/);
    assert.equal(field.value, 'още преди\n\n[img=#b.png]\n\nкрай');
    assert.ok(deletion('b.png'));
    assert.equal(field.form.dispatchEvent(new Event('submit', {cancelable:true})), true);
    assert.equal(deletion('b.png'), undefined);
    assert.equal(timers.size, 0);
});

test('Изтриването пази съседния текст и при преместен или премахнат маркер', async () => {
    for (const [edited, expected, requests] of [[null, 'преди след', 1], ['А[img=#a.png]Б', 'АБ', 1], ['друг текст', 'друг текст', 0]]) {
        const {field, context, rows, paste, deletion, run} = galleryEditor('преди след', 6);
        let deleted = 0;
        context.fetch = async () => { ++deleted; return {ok:true, json:async () => ({ok:true})}; };
        paste('', [{name:'a.png'}]);
        await settle();
        const del = deletion('a.png');
        if (edited !== null) field.value = edited;
        await run(del);
        assert.equal(deleted, requests);
        assert.equal(field.value, expected);
        assert.equal(rows.length, 0);
    }
});

test('Отказът и изгубеният отговор оставят маркера и освобождават формата', async () => {
    for (const fetch of [async () => ({ok:false}), async () => ({ok:true, json:async () => ({ok:false})}),
        async () => { throw Error('network'); }]) {
        const {field, context, rows, paste, deletion, run} = galleryEditor();
        context.fetch = fetch;
        paste('', [{name:'a.png'}]);
        await settle();
        const before = field.value;
        assert.match(await run(deletion('a.png')), /delete failed/);
        assert.equal(rows.length, 0);
        assert.equal(field.value, before);
        assert.equal(field.form.deferRichtextRefresh, undefined);
        assert.equal(deletion('a.png'), undefined);
    }
});

test('След 30 секунди командата в диалога изтича, а картинката остава в текста', async () => {
    const {field, context, rows, paste, deletion, run} = galleryEditor();
    let calls = 0;
    let now = Date.now();
    context.Date = {now: () => now};
    context.fetch = () => { ++calls; };
    paste('', [{name:'a.png'}]);
    await settle();
    const before = field.value;
    const del = deletion('a.png');
    assert.equal(del.expires, now + 30000);
    now += 30000;
    assert.equal(deletion('a.png'), undefined);
    assert.equal(await run(del), 'blocked');
    assert.equal(rows.length, 0);
    assert.equal(field.value, before);
    assert.equal(calls, 0);
});

test('При обновяване на форма се изчаква последната част и се запазват готовите маркери', async () => {
    const {context, field, paste} = editor('начало');
    field.form.isConnected = true;
    const refreshed = [];
    context.refreshForm = (form, fields) => refreshed.push([form, [...fields], field.value]);
    let done;
    context.filemanUploadClient = () => ({
        init:async () => ({ok:true}), send: () => new Promise(resolve => {done = resolve;})
    });
    paste('', [{name:'a.pdf'}, {name:'b.pdf'}]);
    await settle();
    done({ok:true,fh:'first'});
    await settle();
    assert.match(field.value, /first/);
    field.form.deferRichtextRefresh(['a','b']);
    field.form.deferRichtextRefresh(['b','c']);
    assert.equal(refreshed.length, 0);
    done({ok:true,fh:'second'});
    await settle();
    assert.match(field.value, /first.*second/s);
    assert.deepEqual(refreshed, [[field.form,['a','b','c'],field.value]]);
});

test('Грешките позволяват повторен опит или изричен избор за продължаване', async () => {
    const {context, field, paste, status} = editor('начало');
    context.confirm = () => false;
    const original = context.filemanUploadClient;
    context.filemanUploadClient = () => ({init:async () => ({ok:false,error:'network'})});
    paste('', [{name:'retry.pdf',size:8}]);
    await settle();
    assert.equal(field.form.dispatchEvent(new Event('submit',{cancelable:true})), false);
    assert.match(status.textContent,/network/);
    context.filemanUploadClient = original;
    status.buttons.retry.onclick();
    await settle();
    assert.match(field.value,/retry.pdf/);
    assert.ok(status.removed);
    assert.equal(field.form.dispatchEvent(new Event('submit',{cancelable:true})), true);
    for (let i=0;i<100;i++) paste('', [{name:'big.png', size:21}]);
    assert.match(status.textContent,/21 B.*limit 20 B/);
    assert.equal(status.textContent.split('big.png').length, 2);
    assert.equal(field.form.dispatchEvent(new Event('submit',{cancelable:true})),false);
    status.buttons.skip.onclick();
    assert.equal(field.form.dispatchEvent(new Event('submit',{cancelable:true})),true);
});

test('Отказът спира активната заявка и опашката без да променя текста', async () => {
    const {context, field, status, paste} = editor('начало');
    let done, requests = 0;
    context.filemanUploadClient = () => ({
        init() {requests++; return new Promise(resolve => {done = resolve;});},
        cancel() {done({ok:false});}
    });
    paste('', [{name:'a.pdf'}, {name:'b.pdf'}]);
    await settle();
    status.buttons.cancel.onclick();
    await settle();
    assert.equal(requests, 1);
    assert.equal(field.value, 'начало');
    assert.equal(field.form.deferRichtextRefresh, undefined);
});

test('Вътрешен адрес без заглавие, таблица с HTML колони и обикновен текст в код', () => {
    const plain = editor();
    plain.pressV(false, true);
    assert.equal(plain.paste('a\tb\nc\td'),false);
    assert.equal(plain.paste('a\tb\nc\td'),true);
    assert.equal(editor().paste('https://example.test/doc_Threads/list/?folderId=17'),false);
    assert.equal(editor('[code]тук[/code]',6).paste('a\tb\nc\td'),false);
    assert.equal(editor().paste('a\tb\n---\t---\n1\t2'),false);
    const {paste,field} = editor();
    paste('A\nB\nC\nD', [], '<table><tr><td>A</td><td>B</td></tr><tr><td>C</td><td>D</td></tr></table>');
    assert.equal(field.value,'\n|A|B|\n|C|D|\n\n');
});

test('Потвърждението придружава всяка част, а повторният опит продължава от прекъсването', async () => {
    const requests = [];
    class Xhr {
        constructor() { this.headers = {}; this.upload = {}; }
        open() {}
        setRequestHeader(k, v) { this.headers[k] = v; }
        send() {
            requests.push(this.headers);
            if (requests.length === 3) {
                this.status = 0;
                this.ontimeout();
            } else {
                this.status = 200;
                this.responseText = '{"ok":true,"chunkSize":2,"uploadId":"sample"}';
            }
            this.onloadend();
        }
    }
    const context = {XMLHttpRequest:Xhr};
    runInNewContext(script('chunkedUpload'), context);
    const client = context.filemanUploadClient('upload','error','token',{sharedGroup:12, timeoutText:'timeout', target:'a'.repeat(32)});
    const file = {size:3, slice:(start,end)=>'abc'.slice(start,end)};
    const server = await client.init({name:'a.jpg'});
    const result = await client.send(file, server, () => {});
    assert.equal(result.error, 'timeout');
    assert.equal(result.resume.nextChunkIndex, 1);
    assert.ok((await client.send(file,result.resume)).ok);
    assert.deepEqual(requests.map(h => h['X-Chunk-Index']), [undefined,'0','1','1']);
    await client.control('status', server.uploadId);
    assert.ok(requests.every(h=>h['X-Richtext-Target']==='a'.repeat(32) && h['X-Richtext-Paste']==='token'));
    assert.ok(requests.every(h=>h['X-Richtext-Shared']==='12'));
});

test('Индикаторът получава двата маркера, а изтриването на снимката остава в галерията', async () => {
    const {paste, context, field, rows} = galleryEditor('преди');
    const offered = [];
    context.window.filemanUploadCenter = {offer(...args) { offered.push(args); }};
    context.filemanUploadClient = url => ({
        init: async () => ({ok:true, uploadId:'session'}),
        send: async () => url.endsWith('/gallery') ? {ok:true, title:'photo', deleteUrl:'/delete'} :
            {ok:true, fh:'handle', fileName:'report.txt', undo:{token:'test'}}
    });
    paste('', [{name:'a.png', size:2}, {name:'report.txt', size:3}]);
    await settle();
    assert.equal(offered.length, 2);
    assert.equal(offered[0][0], field);
    assert.deepEqual({...offered[0][2]}, {title:'photo'});
    assert.equal(rows.length, 0);
    assert.ok(offered[0][6].available());
    const [target, data, result, previous, callback, inserted] = offered[1];
    assert.equal(target, field);
    assert.equal(data.uploadId, 'session');
    assert.equal(result.undo.token, 'test');
    assert.match(previous, /\[img=#photo\]/);
    assert.equal(callback, null);
    context.filemanRemoveMarker(field, '[file=handle]report.txt[/file]', inserted);
    assert.equal(field.value, previous);
});

test('Провлачени файлове се поставят по ред в полето, без да се прихваща обикновен текст', async () => {
    const {drop, context, uploads, field} = editor('преди');
    context.document.activeElement = null;
    assert.equal(drop([]), false);
    assert.ok(drop([{name: 'a.png', size: 2}, {name: 'b.txt', size: 3}]));
    await settle();
    assert.equal(context.document.activeElement, field);
    assert.deepEqual(uploads, [['gallery', 'a.png'], ['files', 'b.txt']]);
    assert.match(field.value, /преди.*\[img=#photo\].*\[file=handle\]b.txt/s);
    field.readOnly = true;
    drop([{name: 'private.txt'}]);
    await settle();
    assert.equal(uploads.length, 2);
});

function managedPaste() {
    const records = new Map(), copies = new Map(), requests = [], history = {
        state: {other: 1}, replaceState(state) { this.state = state; }
    };
    let server = {ok: true, fileHash: 'hash', received: 4, nextChunkIndex: 1};
    let response = {ok: false, error: 'interrupted', interrupted: true};
    const store = {
        list: async (owner, bucket) => [...records.values()].filter(item => item.owner === owner && item.bucket === bucket),
        save: async data => { records.set(data.key, structuredClone(data)); return data.key; },
        copy: async (key, file) => { copies.set(key, file); return true; },
        read: async key => copies.get(key),
        removeCopy: async key => copies.delete(key),
        remove: async key => { copies.delete(key); records.delete(key); }
    };
    function open(name = 'body', token = 'token') {
        const view = editor('нов текст');
        const {field, context, options, messages} = view;
        field.name = name;
        context.window.history = history;
        context.document.querySelectorAll = () => [field];
        context.filemanUploadStore = () => store;
        options['[data-paste-image]'].dataset.pasteImage = JSON.stringify({
            url: 'gallery', token, app: 'test', owner: 'user', bucket: 7, sharedGroup: 12, extensions: ['png']
        });
        context.filemanUploadClient = (url, error, actualToken, cfg) => {
            assert.equal(actualToken, token);
            assert.equal(cfg.sharedGroup, 12);
            assert.match(cfg.target, /^[0-9a-f]{32}$/);
            return {
                init: async () => {
                    requests.push('init');
                    return {ok: true, uploadId: 'image', nextChunkIndex: 0};
                },
                send: async (file, state) => {
                    requests.push('send:' + state.nextChunkIndex);
                    return response;
                },
                control: async action => {
                    requests.push(action);
                    if (action === 'pending') return {ok: true, jobs: [{uploadId: 'image', complete: !!server.title}]};
                    return action === 'status' ? server : {ok: true};
                },
                cancel() {}
            };
        };
        context.bindRichtextPaste(messages);
        return view;
    }
    function finish() { server = {...server, title: 'photo'}; }
    return {open, history, requests, records, copies, finish, online: () => { response = {ok: true, title: 'photo'}; }};
}

test('Снимка без оригинал на диска се възстановява само в същия редактор с нов токен', async () => {
    const session = managedPaste();
    const first = session.open();
    first.paste('', [{name: 'clipboard', size: 10, type: 'image/png'}]);
    await settle();
    assert.equal(session.copies.size, 1);
    assert.equal(session.history.state.other, 1);
    assert.equal([...session.records.values()][0].name, 'clipboard.png');
    assert.doesNotMatch(JSON.stringify([...session.records.values()]), /token|gallery|нов текст/);
    const wrong = session.open('subject');
    await settle();
    assert.equal(wrong.rows.length, 0);
    session.online();
    const restored = session.open('body', 'new-token');
    assert.equal(restored.field.form.dispatchEvent(new Event('submit', {cancelable: true})), false, 'guard before status');
    await settle();
    assert.deepEqual(session.requests, ['init', 'send:0', 'pending', 'status', 'send:1']);
    assert.equal(session.copies.size, 0);
    assert.equal(restored.field.value, 'нов текст');
    restored.context.confirm = () => false;
    assert.equal(restored.field.form.dispatchEvent(new Event('submit', {cancelable: true})), false);
    assert.equal(restored.status.buttons.attach.hidden, false);
    session.finish();
    restored.field.selectionStart = restored.field.selectionEnd = 3;
    restored.status.buttons.attach.onclick();
    await settle();
    assert.match(restored.field.value, /^нов.*\[img=#photo\].* текст$/s);
    assert.ok(restored.status.removed);
    assert.equal(session.records.size, 0);
    assert.equal(session.requests.at(-1), 'ack');
    assert.equal(restored.field.form.deferRichtextRefresh, undefined);
});

test('Единична провлачена снимка се възстановява автоматично и не дублира маркера след изгубен отговор', async () => {
    const session = managedPaste();
    session.open().drop([{name: 'a.png', size: 10}]);
    await settle();
    assert.equal(session.copies.size, 1);
    session.finish();
    const view = session.open();
    await settle();
    view.field.value = 'запазено [img=#photo]';
    view.status.buttons.attach.onclick();
    await settle();
    assert.equal(view.field.value, 'запазено [img=#photo]');
    assert.equal(session.copies.size, 0);
    assert.deepEqual(session.requests, ['init', 'send:0', 'pending', 'status', 'status', 'ack']);
});

test('Поставена снимка се довършва и остава неприкачена при изчезнал редактор', async () => {
    const session = managedPaste(), first = session.open();
    session.online();
    first.paste('', [{name:'photo.png', size:10, type:'image/png'}]);
    first.field.isConnected = false;
    await settle();
    assert.deepEqual(session.requests, ['init', 'send:0']);
    assert.equal(first.field.value, 'нов текст');
    assert.equal(first.field.form.deferRichtextRefresh, undefined);
    assert.equal(session.copies.size, 0);
    assert.equal([...session.records.values()][0].complete, true);
    session.finish();
    const restored = session.open();
    await settle();
    assert.equal(restored.field.value, 'нов текст');
    restored.status.buttons.attach.onclick();
    await settle();
    assert.match(restored.field.value, /\[img=#photo\]/);
    assert.deepEqual(session.requests, ['init', 'send:0', 'pending', 'status', 'status', 'ack']);
});

test('Възстановена връзка при активно поле довършва същата задача и освобождава формата', async () => {
    const session = managedPaste();
    const view = session.open();
    view.paste('', [{name: 'a.png', size: 10}]);
    await settle();
    session.online();
    view.context.window.dispatchEvent(new Event('online'));
    await settle();
    assert.deepEqual(session.requests, ['init', 'send:0', 'status', 'send:1', 'ack']);
    assert.match(view.field.value, /\[img=#photo\]/);
    assert.equal(view.field.form.deferRichtextRefresh, undefined);
    assert.equal(session.copies.size + session.records.size, 0);
});

test('Отказът прекратява и заявката за начало на качването', async () => {
    let calls = 0, aborted = 0;
    class Xhr {
        open() {}
        setRequestHeader() {}
        send() { calls++; }
        abort() { aborted++; this.status = 0; this.onloadend(); }
    }
    const context = {XMLHttpRequest:Xhr, setTimeout:fn=>fn()};
    runInNewContext(script('chunkedUpload'), context);
    const client = context.filemanUploadClient('upload','error','token');
    const pending = client.init({name:'a.pdf'});
    client.cancel();
    assert.equal((await pending).ok,false);
    assert.equal(aborted,1);
    assert.equal(calls,1);
});

function largePaste() {
    const session = managedPaste(), view = session.open();
    view.messages.large = {threshold: 10};
    view.field.form.isConnected = true;
    const client = view.context.filemanUploadClient;
    let finish;
    view.context.filemanUploadClient = (...args) => {
        const transport = client(...args);
        return {...transport,
            send: async (file, state, progress) => {
                await transport.send(file, state);
                progress(42);
                return new Promise(resolve => { finish = resolve; });
            },
            cancel: () => finish({ok:false, interrupted:true})
        };
    };
    view.paste('', [{name:'big.png', size:10, type:'image/png'}]);
    return {...view, session, finish: () => finish({ok:true, title:'photo'})};
}

test('След „Качи“ голям файл тръгва веднага, а записът и обновяването изчакват', async () => {
    const {context, field, status, session, finish} = largePaste();
    const refresh = [];
    context.refreshForm = (form, fields) => refresh.push([...fields]);
    await settle();
    assert.match(status.textContent, /42%/);
    assert.equal(context.window.dispatchEvent(new Event('beforeunload', {cancelable: true})), false);
    assert.equal(field.form.dispatchEvent(new Event('submit', {cancelable: true})), false);
    field.form.deferRichtextRefresh(['attachment']);
    assert.deepEqual(refresh, []);
    finish();
    await settle();
    assert.deepEqual(session.requests, ['init', 'send:0', 'ack']);
    assert.match(field.value, /\[img=#photo\]/);
    assert.deepEqual(refresh, [['attachment']]);
    assert.equal(field.form.dispatchEvent(new Event('submit', {cancelable: true})), true);
});

test('Отказ от голям файл при поставяне изтрива копието и освобождава редактора', async () => {
    const {session, field, status} = largePaste();
    await settle();
    assert.equal(session.copies.size, 1);
    status.buttons.cancel.onclick();
    await settle();
    assert.equal(field.value, 'нов текст');
    assert.deepEqual(session.requests, ['init', 'send:0', 'discard']);
    assert.equal(session.copies.size + session.records.size, 0);
    assert.equal(field.form.deferRichtextRefresh, undefined);
});
