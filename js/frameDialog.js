/**
 * Диалог за страници от същия произход. Изборът се връща само на отворилия го екран.
 */
(function () {
    if (window.efFrameDialog) return;

    const host = window.frameElement;
    const embedded = !!host && host.classList.contains('ef-dialog-frame');
    // Само изрично обозначен панел от същия произход споделя модалния прозорец.
    // Историята, полето и обработчиците за избор остават при отворилия го екран.
    const root = host?.dataset.dialogHost === 'parent' ? host.ownerDocument : document;
    const view = root.defaultView;

    function send(action, value) {
        if (embedded) window.parent.postMessage({dialog: host.name, action, value}, location.origin);
    }

    function canLeave(doc) {
        return !doc || doc.dispatchEvent(new Event('efdialogbeforeleave', {cancelable: true}));
    }

    function open(url, options) {
        // Повторен клик не бива да отвори втори диалог или резервния popup.
        if (root.querySelector('dialog.ef-frame-dialog[open]')) return true;
        const dialog = root.createElement('dialog');
        const address = new URL(url, document.baseURI);
        if (!dialog.showModal || address.origin !== location.origin) return false;

        const frame = root.createElement('iframe');
        const bar = root.createElement('div');
        const title = root.createElement('strong');
        const status = root.createElement('output');
        const done = root.createElement('button');
        const restored = options.restore && history.state?.efDialog;
        const id = restored || 'ef-dialog-' + Date.now() + '-' + Math.random();
        let entry = {...history.state, efDialog: id};
        const caption = root !== document && host.title ? host.title + ' · ' + options.title : options.title;
        dialog.className = 'ef-frame-dialog';
        dialog.setAttribute('aria-label', caption);
        bar.className = 'ef-frame-dialog-bar';
        frame.className = 'ef-dialog-frame';
        frame.title = title.textContent = caption;
        frame.name = id;
        frame.src = address.href;
        done.type = 'button';
        done.textContent = options.closeLabel;
        bar.append(title, status, done);
        dialog.append(bar, frame);

        function receive(event) {
            const message = event.data;
            if (!dialog.open || event.origin !== location.origin || event.source !== frame.contentWindow ||
                !message || message.dialog !== id) return;

            if (message.action === 'close') close();
            if (message.action === 'select') options.onSelect?.(message.value, status);
        }

        function close() {
            if (!dialog.open) return true;
            if (!canLeave(frame.contentDocument)) return false;
            dialog.close();
            return true;
        }

        function back() {
            if (!close()) history.pushState(entry, '');
        }

        done.addEventListener('click', close);
        dialog.addEventListener('cancel', event => {
            event.preventDefault();
            close();
        });
        dialog.addEventListener('click', event => {
            if (event.target === dialog) close();
        });
        dialog.addEventListener('keydown', event => {
            if (event.key === 'Escape') event.stopPropagation();
        });
        function remove() {
            view.removeEventListener('message', receive);
            window.removeEventListener('popstate', back);
            window.removeEventListener('pagehide', remove);
            dialog.remove();
        }
        dialog.addEventListener('close', () => {
            remove();
            if (history.state && history.state.efDialog === id) history.back();
            if (options.returnFocus && options.returnFocus.isConnected) options.returnFocus.focus({preventScroll: true});
        });

        // „Назад“ трябва да остави незаписаната форма отворена.
        if (!restored) history.pushState(entry, '');
        options.onFrame?.(frame, status, changes => {
            if (history.state?.efDialog !== id) return;
            entry = {...history.state, ...changes};
            history.replaceState(entry, '');
        }, label => { if (label) done.textContent = label; });
        window.addEventListener('popstate', back);
        view.addEventListener('message', receive);
        if (root !== document) window.addEventListener('pagehide', remove);
        root.body.appendChild(dialog);
        dialog.showModal();
        return true;
    }

    window.efFrameDialog = {open, send, embedded, root};
    if (!embedded) return;

    document.documentElement.classList.add('ef-dialog-content');
    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || event.defaultPrevented || document.querySelector('dialog[open]')) return;
        event.preventDefault();
        send('close');
    });

    // Навигацията в табове и страници на рамката иначе се добавя в историята на формата.
    document.addEventListener('click', event => {
        const tab = event.target.closest('.tab');
        const link = tab ? tab.querySelector('a.tab-title[href]') : event.target.closest('a.pager[href]');
        if (!link || link.origin !== location.origin) return;
        event.preventDefault();
        event.stopPropagation();
        if (canLeave(document)) location.replace(link.href);
    }, true);
}());
