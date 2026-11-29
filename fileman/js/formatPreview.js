async function showFileFormatPreview() {
    const frame = document.getElementById('formatPreview');
    try {
        const response = await fetch(frame.dataset.src, {credentials: 'same-origin'});
        if (!response.ok || response.redirected) throw new Error('File unavailable');
        await renderFileFormat(response, frame);
    } catch (error) {
        frame.querySelector('.error').hidden = false;
    } finally {
        frame.querySelector('.loading').hidden = true;
    }
}

function previewElement(parent, tag, text) {
    const child = document.createElement(tag);
    if (text !== undefined) child.textContent = text;
    parent.appendChild(child);
    return child;
}

async function readCompoundFile(response) {
    const bytes = new Uint8Array(await response.arrayBuffer());
    const magic = [0xd0, 0xcf, 0x11, 0xe0, 0xa1, 0xb1, 0x1a, 0xe1];
    if (!magic.every((b, i) => bytes[i] === b)) throw new Error('Invalid compound file');
    const compound = CFB.read(bytes, {type:'array'});
    for (const entry of compound.FileIndex) {
        if (entry.content && !(entry.content instanceof Uint8Array)) entry.content = Uint8Array.from(entry.content);
    }
    return compound;
}
