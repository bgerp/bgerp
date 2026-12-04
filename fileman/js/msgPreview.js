async function renderFileFormat(response, frame) {
    const compound = await readCompoundFile(response);
    const root = compound.FullPaths[0];
    const entry = path => CFB.find(compound, root+path);
    if (!entry('__properties_version1.0')) throw new Error('Not an Outlook item');
    function property(folder, tag) {
        for (const suffix of ['001F','001E']) {
            const field = entry(folder+'__substg1.0_'+tag+suffix);
            if (field && field.content && field.size) {
                const decoder = suffix === '001F' ? 'utf-16le' : codepage;
                return new TextDecoder(decoder).decode(field.content).replace(/\0+$/,'');
            }
        }
        return '';
    }
    let codepage = 'windows-1252';
    const props = entry('__properties_version1.0').content;
    if (props) {
        const data = new DataView(props.buffer, props.byteOffset, props.byteLength);
        for (let i=32; i+16<=data.byteLength; i+=16) {
            if (![0x3fde0003,0x3ffd0003].includes(data.getUint32(i,true))) continue;
            const cp = data.getUint32(i+8,true);
            try { const enc = new TextDecoder(cp === 65001 ? 'utf-8' : 'windows-'+cp); codepage = enc.encoding; } catch (e) {}
        }
    }
    const content = frame.querySelector('.content');
    const subject = property('','0037');
    if (subject) previewElement(content,'h2',subject);
    const address = (name, email) => name && email && name!==email ? name+' <'+email+'>' : name||email;
    const sender = address(property('','0C1A'), property('','5D01') || property('','0C1F'));
    if (sender) previewElement(content,'div',frame.dataset.from+' '+sender);
    const recipients = [], attachments = [];
    for (const path of compound.FullPaths) {
        const folder = path.slice(root.length);
        if (/^__recip_version1\.0_#[0-9a-f]{8}\/$/i.test(folder)) {
            recipients.push(address(property(folder,'3001'),property(folder,'39FE') || property(folder,'3003')));
        }
        const attachment = /^__attach_version1\.0_#([0-9a-f]{8})\/$/i.exec(folder);
        if (attachment) attachments.push({folder, id: attachment[1].toLowerCase()});
    }
    const to = recipients.filter(Boolean).join(', ') || property('','0E04');
    if (to) previewElement(content,'div',frame.dataset.to+' '+to);
    let body = property('','1000');
    if (!body) {
        const raw = entry('__substg1.0_10130102');
        const html = property('','1013') || (raw && new TextDecoder(codepage).decode(raw.content));
        if (html) {
            // Template contents stay inert, including images, scripts and external styles.
            const template = document.createElement('template');
            template.innerHTML = html;
            template.content.querySelectorAll('script,style').forEach(el => el.remove());
            template.content.querySelectorAll('br,p,div,tr').forEach(el => el.append('\n'));
            body = template.content.textContent;
        }
    }
    if (body) {
        previewElement(content,'p',body).style.whiteSpace='pre-wrap';
    } else if (entry('__substg1.0_10090102')) {
        previewElement(content,'p',frame.dataset.rtfBody);
    }
    if (attachments.length) previewElement(content,'h3',frame.dataset.attachments);
    const savedLinks = frame.querySelector('.msg-file-links');
    for (const {folder, id} of attachments) {
        const name = property(folder,'3707') || property(folder,'3704') || property(folder,'3001') || frame.dataset.attachment;
        const file = entry(folder+'__substg1.0_37010102');
        const row = previewElement(content,'div');
        const link = savedLinks && savedLinks.content.getElementById('msg-file-' + id);
        if (link) {
            // Show the original attachment name even if fileman renamed the stored file.
            link.querySelector('.linkWithIcon').textContent = name;
            row.appendChild(link);
        } else if (file && file.content) {
            // Keep the attachment accessible if server-side extraction is unavailable.
            const link = previewElement(row, 'a', name + ' (' + frame.dataset.download + ')');
            link.download = name.replace(/[\\/]/g,'_');
            link.href = URL.createObjectURL(new Blob([file.content],{type:'application/octet-stream'}));
        } else {
            row.textContent = name;
        }
    }
}
