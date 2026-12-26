// Втора стъпка в същия диалог. При Аида документът на диалога е този на родителя.
function filemanRichtextMedia(frame, status, labels, valid, shortcut) {
    const doc = frame.ownerDocument;
    const dialog = frame.closest('dialog');
    const done = status.nextElementSibling;
    const button = doc.createElement('button');
    button.type = 'button';
    button.className = 'fm-media-button';
    button.textContent = labels.title;
    let panel, current;

    function back() {
        panel?.remove();
        panel = null;
        dialog.classList.remove('fm-show-media');
        button.focus();
    }

    function open() {
        const group = current;
        if (panel || !valid() || !group?.valid()) return;
        const photos = group.items.filter(item => item.checked && item.preview);
        if (!photos.length) return;
        function add(parent, tag, text, cls) {
            const element = doc.createElement(tag);
            if (text) element.textContent = text;
            if (cls) element.className = cls;
            if (tag === 'button') element.type = 'button';
            parent.append(element);
            return element;
        }
        panel = add(dialog, 'section', '', 'fm-media-panel');
        const bar = add(panel, 'div', '', 'ef-frame-dialog-bar');
        add(bar, 'button', labels.back, 'fm-media-button').onclick = back;
        add(bar, 'strong', labels.title);
        const apply = add(bar, 'button', labels.apply);
        const layouts = add(panel, 'div', '', 'fm-layouts');
        const preview = add(panel, 'div', '', 'fm-media-preview');
        const error = add(panel, 'div', '', 'fm-media-error');
        error.setAttribute('role', 'alert');
        const initial = photos[0].block?.layout;
        const choices = photos.length === 1 ? ['auto', 'grid'] : ['auto', 'grid', 'stack'];
        if (photos.some(item => item.block)) choices.push('none');
        let selected;
        function choose(layout) {
            selected = layout;
            for (const option of layouts.children) {
                option.setAttribute('aria-pressed', String(option.dataset.layout === layout));
            }
            preview.dataset.layout = layout;
        }
        for (const layout of choices) {
            const name = photos.length === 1 && layout === 'grid' ? labels.small : labels[layout];
            const option = add(layouts, 'button', name);
            option.dataset.layout = layout;
            option.onclick = () => choose(layout);
        }
        for (const item of photos) {
            const img = add(preview, 'img');
            img.alt = item.name;
            img.loading = 'lazy';
            if (item.mediaPreview) {
                // Запазваме място за бавните снимки, за да остане списъкът видим и да работи lazy loading.
                img.className = 'fm-preview-loading';
                img.style.backgroundImage = 'url(' + JSON.stringify(item.preview) + ')';
                img.onload = () => {
                    img.className = '';
                    img.style.backgroundImage = '';
                };
                img.onerror = () => {
                    img.onerror = null;
                    img.src = item.preview;
                };
            }
            img.src = item.mediaPreview || item.preview;
            add(preview, 'span', item.name);
        }
        choose(choices.includes(initial) && photos.every(item => item.block?.layout === initial) ? initial : 'auto');
        apply.onclick = () => {
            if (current !== group || !valid() || !group.format(photos, selected)) {
                error.textContent = labels.changed;
                apply.disabled = true;
                return;
            }
            done.click();
        };
        dialog.classList.add('fm-show-media');
        layouts.querySelector('[aria-pressed=true]').focus();
    }

    button.onclick = open;
    return {
        refresh(group) {
            current = group;
            if (panel) return;
            if (group?.valid() && group.items.every(item => item.inspected) &&
                group.items.some(item => item.checked && item.preview)) {
                if (!button.isConnected) status.after(button);
                if (shortcut) {
                    shortcut = false;
                    open();
                }
            } else {
                button.remove();
            }
        },
        dispose() {
            if (panel) back();
            button.remove();
        }
    };
}
