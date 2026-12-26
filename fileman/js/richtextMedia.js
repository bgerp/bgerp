// Зареждаме Slick само ако е поискан интерактивен преглед. Рамката може да е в друг документ.
function loadFilemanSlider(doc, assets) {
    const win = doc.defaultView;
    if (win.filemanSliderReady) return win.filemanSliderReady;
    if (win.jQuery?.fn.slick) return Promise.resolve();
    const css = doc.createElement('link');
    css.rel = 'stylesheet';
    css.href = assets.css;
    const script = doc.createElement('script');
    script.src = assets.js;
    win.filemanSliderReady = Promise.all([css, script].map(node => new Promise((resolve, reject) => {
        node.onload = resolve;
        node.onerror = reject;
        doc.head.append(node);
    }))).catch(error => {
        win.filemanSliderReady = null;
        throw error;
    });
    return win.filemanSliderReady;
}

// Втора стъпка в същия диалог. При Аида документът на диалога е този на родителя.
function filemanRichtextMedia(frame, status, labels, valid, shortcut) {
    const doc = frame.ownerDocument;
    const dialog = frame.closest('dialog');
    const done = status.nextElementSibling;
    const button = doc.createElement('button');
    button.type = 'button';
    button.className = 'fm-media-button';
    button.textContent = labels.title;
    let panel, current, stopPlayer;

    function back() {
        stopPlayer?.();
        stopPlayer = null;
        panel?.remove();
        panel = null;
        dialog.classList.remove('fm-show-media');
        button.focus();
    }

    function available(item) {
        return item.checked && (item.preview || (item.fh && item.playback?.src &&
            ['audio', 'video'].includes(item.playback.kind)));
    }

    function open() {
        const group = current;
        if (panel || !valid() || !group?.valid()) return;
        const media = group.items.filter(available);
        if (!media.length) return;
        const photos = media.filter(item => item.preview);
        const formatted = media.filter(item => item.block);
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
        const title = add(bar, 'strong', labels.title);
        const apply = add(bar, 'button', labels.apply);
        const layouts = add(panel, 'div', '', 'fm-layouts');
        const preview = add(panel, 'div', '', 'fm-media-preview');
        const error = add(panel, 'div', '', 'fm-media-error');
        error.setAttribute('role', 'alert');
        const initial = media[0].block?.layout;
        const choices = !photos.length ? [] : photos.length === 1 ? ['auto', 'grid'] : ['auto', 'grid', 'stack'];
        if (labels.player && group.canSlide(photos)) choices.push('slider', 'gallery');
        for (const kind of ['video', 'audio']) {
            if (media.some(item => item.playback?.kind === kind)) choices.push(kind);
        }
        if (formatted.length) choices.push('none');
        const pictures = [];
        let selected, chosen;

        // Същите граници като при запис: непосочените файлове не се преместват.
        function playlists(kind) {
            const stops = [];
            let list;
            for (const item of group.items) {
                if (!available(item) || item.playback?.kind !== kind) {
                    list = null;
                    continue;
                }
                if (!list) {
                    const player = add(preview, 'div', '', 'fm-playlist');
                    Object.assign(player.dataset, {kind, preview:'', error:labels.playbackError});
                    list = add(player, 'ol');
                }
                const row = add(list, 'li');
                row.dataset.src = item.playback.src;
                const link = add(row, 'a', item.name);
                link.href = item.url;
                link.target = '_blank';
                link.rel = 'noopener';
            }
            for (const root of preview.children) stops.push(filemanMediaPlaylist(root));
            return () => stops.forEach(stop => stop());
        }

        function choose(layout) {
            selected = layout;
            for (const option of layouts.children) {
                option.setAttribute('aria-pressed', String(option.dataset.layout === layout));
            }
            stopPlayer?.();
            stopPlayer = null;
            preview.dataset.layout = layout;
            preview.replaceChildren();
            if (layout === 'video' || layout === 'audio') {
                chosen = media.filter(item => item.playback?.kind === layout);
                stopPlayer = playlists(layout);
                return;
            }
            if (layout === 'none') {
                chosen = formatted;
                for (const item of chosen) add(preview, 'span', item.name);
                return;
            }
            chosen = photos;
            if (layout !== 'slider' && layout !== 'gallery') {
                preview.append(...pictures);
                return;
            }
            const player = add(preview, 'div', '', 'fm-media-player fm-media-' + layout);
            player.dataset.preview = '';
            player.dataset.prev = labels.player.prev;
            player.dataset.next = labels.player.next;
            const track = add(player, 'div', '', 'fm-slides');
            pictures.forEach((img, i) => {
                const slide = add(track, 'div');
                slide.dataset.thumb = photos[i].preview;
                slide.append(img);
            });
            loadFilemanSlider(doc, labels.player).then(() => {
                if (player.isConnected) stopPlayer = filemanMediaSlider(player);
            }, () => {
                // При проблем с библиотеката снимките остават видими и изборът се запазва.
                if (player.isConnected) player.replaceWith(...pictures);
            });
        }
        if (choices.length === 1) {
            title.textContent = labels[choices[0]];
            layouts.remove();
        } else {
            for (const layout of choices) {
                const name = photos.length === 1 && layout === 'grid' ? labels.small : labels[layout];
                const option = add(layouts, 'button', name);
                option.dataset.layout = layout;
                option.onclick = () => choose(layout);
            }
        }
        for (const item of photos) {
            const img = doc.createElement('img');
            pictures.push(img);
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
        }
        choose(choices.includes(initial) && media.every(item => item.block?.layout === initial) ? initial : choices[0]);
        apply.onclick = () => {
            if (current !== group || !valid() || !group.format(chosen, selected)) {
                error.textContent = labels.changed;
                apply.disabled = true;
                return;
            }
            done.click();
        };
        dialog.classList.add('fm-show-media');
        (panel.querySelector('[aria-pressed=true]') || bar.firstElementChild).focus();
    }

    button.onclick = open;
    return {
        refresh(group) {
            current = group;
            if (panel) return;
            if (group?.valid() && group.items.every(item => item.inspected) &&
                group.items.some(available)) {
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
