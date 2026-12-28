// Еднакви редове за местните файлове преди „Качи“ и за препратките в текста.
// Само местните файлове попадат в списъка за изпращане.
function filemanUploadSelection(list, files, messages, describe, changed, group) {
    const previews = new Map();
    const captions = new WeakMap();
    const controller = new AbortController();
    const requested = new WeakSet();
    let dragging;

    function release(file) {
        const url = previews.get(file);
        if (url) URL.revokeObjectURL(url);
        previews.delete(file);
    }

    function dispose() {
        controller.abort();
        for (const file of previews.keys()) release(file);
    }

    // Заявяваме само идентификаторите. Отговорът може да дойде след
    // подреждане или махане на ред, затова пазим връзката с обекта му.
    async function loadInfo(url, source = group, refreshBlanks = false) {
        if (!url || !source?.valid()) return;
        const refs = new Map();
        for (const item of source.items) {
            if (refreshBlanks) {
                if (!item.editUrl) continue;
            } else {
                if (requested.has(item)) continue;
                requested.add(item);
                item.inspected = false;
            }
            const ref = item.fh || '#' + item.title;
            if (!refs.has(ref)) refs.set(ref, []);
            refs.get(ref).push(item);
        }
        if (!refs.size) return;
        const loaded = await filemanPicker.fetchFileInfo(url, [...refs.keys()], (key, info) => {
            if (!source.valid()) return false;
            for (const item of refs.get(key)) {
                const {size, url, editUrl, preview, mediaPreview, playback, details} = info || {};
                Object.assign(item, {editUrl, preview, mediaPreview, playback, details});
                if (info) Object.assign(item, {size, url});
                item.inspected = true;
                captions.get(item)?.();
            }
        }, controller.signal);
        if (loaded) changed();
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
        if (group) {
            if (list.inert || !group.move(file, index)) return render();
        } else {
            files.splice(from, 1);
            files.splice(index, 0, file);
        }
        render();
        if (focus !== undefined) {
            const buttons = list.querySelectorAll('.fm-choice')[index].querySelectorAll('button');
            (buttons[focus].disabled ? buttons[1 - focus] : buttons[focus]).focus();
        }
    }

    function remove(filesToRemove) {
        if (group) {
            if (!list.inert) group.remove(filesToRemove);
        } else {
            for (const file of filesToRemove) {
                files.splice(files.indexOf(file), 1);
                release(file);
            }
        }
        render();
    }

    function check(parent, label, checked, select) {
        const box = element('input', parent);
        box.type = 'checkbox';
        box.setAttribute('aria-label', label);
        box.checked = checked;
        box.onchange = () => {
            select(box.checked);
            changed();
        };
        return box;
    }

    function render() {
        if (group) clearTimeout(list.querySelector('.fm-delete')?.expiry);
        list.replaceChildren();
        if (group && !group.valid()) {
            element('div', list, messages.selectionChanged, 'red').setAttribute('role', 'alert');
            changed();
            return;
        }
        let all, detach, bar;
        function checked() {
            const selected = files.filter(item => item.checked);
            group.showDeletion?.(bar, selected, render);
            if (!all) return;
            const count = selected.length;
            all.checked = count === files.length;
            all.indeterminate = count > 0 && !all.checked;
            detach.disabled = !count;
            detach.textContent = messages.detach + ' (' + count + ')';
        }
        if (group && files.length) {
            if (files.length === 1) files[0].checked = true;
            bar = element('div', list, null, 'fm-in-text-bar');
            if (files.length > 1) {
                all = check(bar, messages.selectAll, true, on => {
                    for (const item of files) item.checked = on;
                    for (const box of list.querySelectorAll('.fm-choice input')) box.checked = on;
                    checked();
                });
            }
            element('strong', bar, messages.inText);
            if (all) {
                detach = element('button', bar, null, 'fm-detach');
                detach.type = 'button';
                detach.onclick = () => remove(files.filter(item => item.checked));
            }
            checked();
        }
        let count = 0, bytes = 0;
        const accepted = [];
        for (const [index, file] of files.entries()) {
            const {name, image, error} = describe(file);
            const row = element('div', list, null, 'fm-choice');
            if (all) {
                row.classList.add('fm-checkable');
                check(row, name, file.checked, on => { file.checked = on; checked(); });
            }
            if (!group && !error) {
                accepted.push(file);
                count++;
                bytes += file.size;
            }
            if (!group && !error && /^image\/(png|jpeg|gif|webp|avif|bmp)$/i.test(file.type) && URL.createObjectURL) {
                if (!previews.has(file)) previews.set(file, URL.createObjectURL(file));
            }
            const ext = image ? '▧' : name.includes('.') ? name.split('.').pop().slice(0, 5).toUpperCase() : '';
            const icon = element('span', row, ext || '–', 'fm-ext');
            const caption = element('div', row, null, 'fm-name');
            const tools = element('div', row, null, 'fm-actions');
            function showCaption() {
                const src = group ? file.preview : previews.get(file);
                row.querySelector('img')?.replaceWith(icon);
                if (src && icon.parentNode) {
                    const img = document.createElement('img');
                    img.alt = '';
                    img.loading = 'lazy';
                    img.draggable = false;
                    img.onerror = () => img.replaceWith(icon);
                    img.src = src;
                    icon.replaceWith(img);
                }
                caption.replaceChildren();
                if (group && file.url) {
                    const link = element('a', caption, name);
                    link.href = file.url;
                    link.target = '_blank';
                    link.rel = 'noopener';
                } else {
                    caption.textContent = name;
                }
                const kind = group && file.editUrl ? messages.blank : image ? messages.inlineImage : messages.attachment;
                const size = file.size != null ? filemanUploadSize(file.size) : '';
                element('small', caption, error || [kind, size].filter(Boolean).join(' · '), error ? 'red' : '');
                tools.querySelector('.fm-blank-edit')?.remove();
                if (group && file.editUrl) {
                    const edit = document.createElement('a');
                    edit.className = 'fm-blank-edit';
                    edit.href = file.editUrl;
                    edit.target = '_blank';
                    edit.rel = 'noopener';
                    edit.title = messages.edit;
                    edit.setAttribute('aria-label', messages.edit + ' ' + name);
                    tools.prepend(edit);
                }
            }
            showCaption();
            if (group) captions.set(file, showCaption);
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
            button('×', group ? messages.detach : messages.remove, () => remove([file]));
        }
        if (group) return changed();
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

    render();
    return {select, submitted: remove, dispose, render, loadInfo};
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
