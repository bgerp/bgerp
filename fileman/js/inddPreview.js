// Scan incrementally: an InDesign document can be much larger than its XMP previews.
async function renderFileFormat(response, frame) {
    // XMP can serialize a thumbnail as an element or as a quoted RDF attribute.
    const start = /<xmpGImg:image\s*>|\bxmpGImg:image\s*=\s*(["'])/i;
    const decoder = new TextDecoder('latin1');
    const reader = response.body.getReader();
    const seen = new Set();
    let pending = '', end = '', total = 0;
    for (;;) {
        const chunk = await reader.read();
        if (chunk.done) break;
        pending += decoder.decode(chunk.value, {stream:true});
        for (;;) {
            const open = end ? null : start.exec(pending);
            const pos = end ? pending.indexOf(end) : (open ? open.index : -1);
            if (pos < 0) {
                if (end && pending.length > 12*1024*1024) end = '';
                if (!end) pending = pending.slice(-64);
                break;
            }
            if (open) {
                pending = pending.slice(pos + open[0].length);
                end = open[1] || '</xmpGImg:image>';
            } else {
                const b64 = pending.slice(0,pos).replace(/\s|&#(?:x(?:a|d)|10|13);/gi,'');
                if (b64.startsWith('/9j/') && !seen.has(b64) && total+b64.length <= 32*1024*1024) {
                    try {
                        const jpeg = atob(b64);
                        if (jpeg.endsWith('\xff\xd9')) {
                            const img = previewElement(frame.querySelector('.content'),'img');
                            img.src = 'data:image/jpeg;base64,'+b64;
                            img.style.cssText = 'display:block;max-width:100%;height:auto;margin:0 auto .5em';
                            total += b64.length;
                            seen.add(b64);
                        }
                    } catch (ignore) { /* An older XMP packet can be incomplete. */ }
                }
                pending = pending.slice(pos + end.length);
                end = '';
            }
        }
    }
    if (!seen.size) frame.querySelector('.empty').hidden = false;
}
