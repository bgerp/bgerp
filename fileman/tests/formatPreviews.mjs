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
