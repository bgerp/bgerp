// Подготовка на избора. До изричната команда „Качи“ няма заявки, копия или задачи.
function filemanUploadSelection(list, files, messages, describe, changed) {
    const previews = new Map();
    let dragging;

    function release(file) {
        const url = previews.get(file);
        if (url) URL.revokeObjectURL(url);
        previews.delete(file);
    }

    function dispose() {
        for (const file of previews.keys()) release(file);
    }

    function element(tag, parent, text, cls) {
        const node = document.createElement(tag);
        if (text) node.textContent = text;
        if (cls) node.className = cls;
        parent.appendChild(node);
        return node;
    }

    function move(file, index, focus) {
        const from = files.indexOf(file);
        if (from < 0 || from === index || index < 0 || index >= files.length) return;
        files.splice(from, 1);
        files.splice(index, 0, file);
        render();
        if (focus !== undefined) {
            const buttons = list.querySelectorAll('.fm-choice')[index].querySelectorAll('button');
            (buttons[focus].disabled ? buttons[1 - focus] : buttons[focus]).focus();
        }
    }

    function render() {
        list.replaceChildren();
        let count = 0, bytes = 0;
        const accepted = [];
        for (const [index, file] of files.entries()) {
            const {name, image, error} = describe(file);
            const row = element('div', list, null, 'fm-choice');
            if (!error) {
                accepted.push(file);
                count++;
                bytes += file.size;
            }
            if (!error && /^image\/(png|jpeg|gif|webp|avif|bmp)$/i.test(file.type) && URL.createObjectURL) {
                if (!previews.has(file)) previews.set(file, URL.createObjectURL(file));
                const img = element('img', row);
                img.alt = '';
                img.loading = 'lazy';
                img.draggable = false;
                img.src = previews.get(file);
            } else {
                const ext = name.includes('.') ? name.split('.').pop().slice(0, 5).toUpperCase() : '';
                element('span', row, ext || '–', 'fm-ext');
            }
            const caption = element('div', row, name, 'fm-name');
            const kind = image ? messages.inlineImage : messages.attachment;
            element('small', caption, error || (kind ? kind + ' · ' : '') + filemanUploadSize(file.size), error ? 'red' : '');
            const tools = element('div', row, null, 'fm-actions');
            function button(icon, label, action, disabled = false) {
                const btn = element('button', tools, icon);
                btn.type = 'button';
                btn.disabled = disabled;
                btn.title = label;
                btn.setAttribute('aria-label', label + ' ' + name);
                btn.onclick = action;
            }
            if (files.length > 1) {
                button('↑', messages.up, () => move(file, index - 1, 0), !index);
                button('↓', messages.down, () => move(file, index + 1, 1), index === files.length - 1);
                row.draggable = true;
                row.ondragstart = event => {
                    dragging = file;
                    event.dataTransfer.effectAllowed = 'move';
                    event.dataTransfer.setData('text/plain', name);
                };
                row.ondragend = () => { dragging = null; };
                row.ondragover = event => { if (dragging) event.preventDefault(); };
                row.ondrop = event => {
                    if (!dragging) return;
                    event.preventDefault();
                    event.stopPropagation();
                    move(dragging, index);
                    dragging = null;
                };
            }
            button('×', messages.remove, () => {
                files.splice(index, 1);
                release(file);
                render();
            });
        }
        const label = count + ' ' + (count === 1 ? messages.file : messages.files);
        if (count) element('div', list, label + ' · ' + filemanUploadSize(bytes), 'fm-total');
        changed(accepted, messages.upload + ' ' + label);
    }

    function select(incoming, multiple) {
        if (!incoming.length) return;
        if (!multiple) {
            dispose();
            files.length = 0;
        }
        for (const file of incoming) {
            if (!files.includes(file)) files.push(file);
            if (!multiple) break;
        }
        render();
    }

    function submitted(accepted) {
        for (const file of accepted) {
            release(file);
            files.splice(files.indexOf(file), 1);
        }
        render();
    }

    render();
    return {select, submitted, dispose};
}

// Когато редакторът няма бутон „Файл“, е достъпна само галерията.
filemanUploadSelection.fallback = function (selection, messages) {
    const dialog = document.createElement('dialog');
    if (!dialog.showModal) {
        const names = selection.files.map(file => file.name + ' · ' + filemanUploadSize(file.size));
        if (confirm(messages.upload + '?\n' + names.join('\n'))) selection.start(selection.files);
        return;
    }
    dialog.className = 'fm-selection-dialog';
    const list = document.createElement('div');
    list.className = 'uploaded-filenames';
    const close = document.createElement('button'), start = document.createElement('button');
    close.type = start.type = 'button';
    close.textContent = messages.close;
    close.onclick = () => dialog.close();
    dialog.append(close, list, start);
    const selectionView = filemanUploadSelection(list, selection.files, messages, selection.describe, (files, label) => {
        start.textContent = label;
        start.disabled = !files.length;
        start.onclick = () => { dialog.close(); selection.start(files); };
    });
    dialog.onclose = () => { selectionView.dispose(); dialog.remove(); };
    document.body.appendChild(dialog);
    dialog.showModal();
};
