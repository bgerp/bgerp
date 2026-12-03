// EngView stores individual drawings in numbered OLE storages with zlib-compressed contents.
function readEvdDrawing(bytes) {
    const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);
    const text = new TextDecoder('latin1').decode(bytes);
    const header = /\x02[\x20\x21]\x00{6}\x10\x10\x00\x00/g;
    const entities = [];
    const point = pos => [view.getFloat64(pos,true), -view.getFloat64(pos + 8,true)];
    let match;
    while ((match = header.exec(text))) {
        const label = header.lastIndex;
        if (label + 4 > bytes.length) break;
        const length = view.getUint32(label,true), pos = label + 4 + length;
        if (length < 2 || length > 32 || pos + 80 > bytes.length) continue;
        const name = text.slice(label + 4,pos);
        if (!/^[LA]\d+$/.test(name)) continue;
        const arc = name[0] === 'A';
        const offsets = arc ? [73,97] : [68];
        const offset = offsets.find(n => text.slice(pos+n,pos+n+8) === '\x0b\x10\x00\x00\x10\x10\x00\x00');
        if (!offset || pos+offset+12 > bytes.length) continue;
        const size = view.getUint32(pos+offset+8,true);
        if (size > 128 || pos+offset+12+size > bytes.length) continue;
        const style = text.slice(pos+offset+12,pos+offset+12+size);
        const a = point(pos), b = point(pos+24), center = arc ? point(pos+48) : null;
        if (![...a,...b,...(center || [])].every(v => Number.isFinite(v) && Math.abs(v) < 1e9)) continue;
        let path = 'M' + a.join(' ');
        if (arc) {
            const r = Math.hypot(a[0]-center[0],a[1]-center[1]);
            const sweep = bytes[pos+72] ? 1 : 0;
            const cross = (a[0]-center[0])*(b[1]-center[1]) - (a[1]-center[1])*(b[0]-center[0]);
            const large = (sweep ? cross < 0 : cross > 0) ? 1 : 0;
            path += ' A' + r + ' ' + r + ' 0 ' + large + ' ' + sweep + ' ' + b.join(' ');
        } else {
            path += ' L' + b.join(' ');
        }
        entities.push({path,style});
    }
    return entities;
}

async function renderFileFormat(response, frame) {
    const compound = await readCompoundFile(response);
    const content = frame.querySelector('.content');
    const ns = 'http://www.w3.org/2000/svg';
    let rendered = 0;
    for (let i=0; i<compound.FullPaths.length; i++) {
        const path = compound.FullPaths[i];
        if (!/^[^/]+\/(EVStream\d+\/)+ZContents$/i.test(path)) continue;
        const entry = compound.FileIndex[i];
        const sibling = CFB.find(compound, path.replace(/ZContents$/,'DrawingType'));
        let name = path.split('/').slice(-2,-1)[0];
        if (sibling && sibling.size >= 8) {
            const raw = new Uint8Array(sibling.content), length = new DataView(raw.buffer).getUint32(4,true);
            if (length && length <= (raw.length-8)/2) name = new TextDecoder('utf-16le').decode(raw.subarray(8,8+length*2));
        }
        const stream = new Blob([entry.content]).stream().pipeThrough(new DecompressionStream('deflate'));
        const reader = stream.getReader(), chunks = [];
        let size = 0;
        for (;;) {
            const part = await reader.read();
            if (part.done) break;
            size += part.value.length;
            if (size > 32*1024*1024) { await reader.cancel(); throw new Error('Drawing too large'); }
            chunks.push(part.value);
        }
        const entities = readEvdDrawing(new Uint8Array(await new Blob(chunks).arrayBuffer()));
        if (!entities.length) continue;
        previewElement(content,'h3',name);
        const svg = document.createElementNS(ns,'svg');
        svg.style.cssText = 'width:100%;height:65vh;min-height:220px';
        content.appendChild(svg);
        const group = document.createElementNS(ns,'g');
        svg.appendChild(group);
        const layers = new Map();
        for (const entity of entities) {
            if (!layers.has(entity.style)) layers.set(entity.style,[]);
            layers.get(entity.style).push(entity.path);
        }
        for (const [style,paths] of layers) {
            const lines = document.createElementNS(ns,'path');
            lines.setAttribute('d',paths.join(' '));
            lines.setAttribute('fill','none');
            lines.setAttribute('stroke',/creas/i.test(style) ? '#2274ac' : '#302e2b');
            if (/creas/i.test(style)) lines.setAttribute('stroke-dasharray','5 3');
            lines.setAttribute('vector-effect','non-scaling-stroke');
            group.appendChild(lines);
        }
        const box = group.getBBox(), pad = Math.max(box.width,box.height,1)*0.035;
        svg.setAttribute('viewBox',[box.x-pad,box.y-pad,box.width+2*pad,box.height+2*pad].join(' '));
        rendered++;
    }
    if (!rendered) throw new Error('No supported drawing geometry');
}
