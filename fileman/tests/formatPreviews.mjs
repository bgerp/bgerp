import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {test} from 'node:test';
import {runInNewContext} from 'node:vm';
import CFB from '../lib/cfb-1.2.2/cfb.min.js';

function load(script, globals = {}) {
    const source = readFileSync(new URL('../js/' + script + '.js', import.meta.url), 'utf8');
    const context = {TextDecoder, ...globals};
    runInNewContext(source, context);
    return context;
}

test('XLS keeps original coordinates, continued strings, zero and cached formula values', () => {
    const {readXls} = load('xlsWorker', {CFB, self:{}});
    const u16 = n => Buffer.from([n & 255, n >> 8]);
    const u32 = n => Buffer.concat([u16(n), u16(n >> 16)]);
    const record = (id, ...parts) => {
        const body = Buffer.concat(parts);
        return Buffer.concat([u16(id), u16(body.length), body]);
    };
    const start = record(0x809, u16(0x600), u16(5)), end = record(10);
    const names = [Buffer.from('Цени', 'utf16le'), Buffer.from('Брой', 'utf16le')];
    const sheet = (n, offset) => record(0x85, u32(offset), u16(0), Buffer.from([names[n].length / 2, 1]), names[n]);
    const shared = record(0xfc, u32(1), u32(1), u16(4), Buffer.from([0, 65, 66]));
    const more = record(0x3c, Buffer.from([1]), Buffer.from('ВГ', 'utf16le'));
    const amount = Buffer.alloc(8);
    amount.writeDoubleLE(42);
    const first = Buffer.concat([start, record(0xfd, u16(5), u16(2), u16(0), u32(0)),
        record(6, u16(5), u16(3), u16(0), amount), end]);
    const second = Buffer.concat([start, record(0xbd, u16(2), u16(0), u16(0), u32(2), u16(0), u32(503), u16(1)), end]);
    const head = offset => Buffer.concat([start, sheet(0, offset), sheet(1, offset + first.length), shared, more, end]);
    const compound = CFB.utils.cfb_new();
    CFB.utils.cfb_add(compound, 'Workbook', Buffer.concat([head(head(0).length), first, second]));
    const read = readXls(CFB.write(compound, {type:'buffer'}));
    assert.deepEqual([...read(0).names], ['Цени', 'Брой']);
    assert.equal(read(0).rows[5][2], 'ABВГ');
    assert.equal(read(0).rows[5][3], 42);
    assert.equal(read(1).rows[2][0], 0);
    assert.equal(read(1).rows[2][1], 1.25);
    assert.throws(() => read(2), /Missing worksheet/);
    assert.throws(() => readXls(new Uint8Array(8)), /Not OLE/);
});

test('Outlook attachments with the same name retain their native file links and icons', async () => {
    const compound = CFB.utils.cfb_new();
    CFB.utils.cfb_add(compound, '__properties_version1.0', Buffer.alloc(32));
    const urls = {'00000000': '/fileman_Files/single/first', '0000000a': '/fileman_Files/single/second'};
    const saved = new Map();
    for (const [id, href] of Object.entries(urls)) {
        const path = '__attach_version1.0_#' + id.toUpperCase() + '/__substg1.0_';
        CFB.utils.cfb_add(compound, path + '3707001F', Buffer.from('proof.pdf', 'utf16le'));
        CFB.utils.cfb_add(compound, path + '37010102', Buffer.from(id));
        const label = {textContent: 'stored-name.pdf'};
        saved.set('msg-file-' + id, {href, label, querySelector: selector => selector === '.linkWithIcon' ? label : null});
    }
    const links = [];
    const {renderFileFormat} = load('msgPreview', {CFB, readCompoundFile: async () => compound,
        previewElement: () => ({appendChild: link => links.push(link)})
    });
    const template = {content: {getElementById: id => saved.get(id)}};
    await renderFileFormat(null, {dataset: {}, querySelector: selector => selector === '.msg-file-links' ? template : {}});
    assert.deepEqual(links, Array.from(saved.values()));
    assert.ok(links.every(link => link.label.textContent === 'proof.pdf'));
});

test('font collections relocate shared tables and recalculate each face checksum', () => {
    const font = Buffer.alloc(88);
    font.write('ttcf');
    font.writeUInt32BE(0x10000, 4);
    font.writeUInt32BE(2, 8);
    for (let index = 0; index < 2; index++) {
        const face = 20 + index * 28;
        font.writeUInt32BE(face, 12 + 4 * index);
        font.writeUInt32BE(0x10000, face);
        font.writeUInt16BE(1, face + 4);
        font.writeUInt16BE(16, face + 6);
        font.write('head', face + 12);
        font.writeUInt32BE(76, face + 20);
        font.writeUInt32BE(12, face + 24);
    }
    const {readFontCollection} = load('fontCollection');
    const faces = readFontCollection(Uint8Array.from(font).buffer);
    assert.equal(faces.length, 2);
    for (const face of faces) {
        const data = Buffer.from(face.extract());
        assert.equal(data.length, 40);
        assert.equal(data.readUInt32BE(20), 28);
        let sum = 0;
        for (let i = 0; i < data.length; i += 4) sum = (sum + data.readUInt32BE(i)) >>> 0;
        assert.equal(sum, 0xb1b0afba);
    }
    font.writeUInt32BE(200, 40);
    assert.throws(() => readFontCollection(Uint8Array.from(font).buffer), /Invalid font table/);
});

test('INDD thumbnails survive split XMP elements and attributes without duplicating pages', async () => {
    const images = [];
    const empty = {hidden: true};
    const frame = {querySelector: name => name === '.empty' ? empty : images};
    const {renderFileFormat} = load('inddPreview', {atob, previewElement(parent) {
        const image = {style: {}};
        parent.push(image);
        return image;
    }});
    const jpeg = '/9j/2Q==';
    const xmp = '<xmpGImg:image>' + jpeg + '</xmpGImg:image> xmpGImg:image="' + jpeg + '"';
    const stream = new ReadableStream({start(controller) {
        for (const byte of Buffer.from(xmp)) controller.enqueue(Uint8Array.of(byte));
        controller.close();
    }});
    await renderFileFormat(new Response(stream), frame);
    assert.equal(images.length, 1);
    assert.equal(images[0].src, 'data:image/jpeg;base64,' + jpeg);
    assert.equal(empty.hidden, true);
    await renderFileFormat(new Response('no thumbnail'), frame);
    assert.equal(empty.hidden, false);
});
