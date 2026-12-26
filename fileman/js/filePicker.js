// Изборът и потвърждението са синхронни. Мениджърът изпраща ack едва след
// прикачване в същото поле. В рамката няма произволен избор на функция в родителя.
(function () {
    if (window.filemanPicker) return;
    const embedded = window.efFrameDialog?.embedded;
    const host = embedded && window.frameElement.filemanPicker;
    const queues = new WeakMap();
    let settings;

    function fieldFor(win, callback) {
        const input = /^(?:placeFile_)?setInputFile(.+)$/.exec(callback);
        if (input) return win.document.getElementById(input[1] + '_id');
        if (callback?.startsWith('placeFile_')) return win.document.getElementById(callback.slice('placeFile_'.length));
    }

    function bind(win, callback, status) {
        const handler = win[callback];
        const field = fieldFor(win, callback);
        const form = field?.form;
        let count = 0;
        function valid() {
            try {
                if (status && !status.closest('dialog[open]')) return false;
                if (win.closed || typeof handler !== 'function' || win[callback] !== handler) return false;
                return field === undefined || !!field && field.isConnected && field.form === form &&
                    !field.disabled && !field.readOnly && !form?.inert && fieldFor(win, callback) === field;
            } catch (error) {
                return false;
            }
        }
        function attach(fh, name, position) {
            if (!valid() || typeof fh !== 'string' || !/^[a-z0-9]{1,64}$/i.test(fh) ||
                typeof name !== 'string' || !name) return false;
            try {
                const keep = (position ? handler.call(win, fh, name, position) : handler.call(win, fh, name)) === true;
                if (status) {
                    status.title = name;
                    status.textContent = (name.length > 38 ? name.slice(0, 35) + '…' : name) + ' ✓ (' + (++count) + ')';
                }
                return keep ? 'keep' : 'close';
            } catch (error) {
                return false;
            }
        }
        return {callback, field, valid, attach};
    }

    function target(callback) {
        if (embedded) return host && host.callback === callback ? host : null;
        try {
            if (window.opener && !window.opener.closed) return bind(window.opener, callback);
        } catch (error) {
            // Отварящият прозорец вече е на друг адрес.
        }
        return null;
    }

    function close() {
        if (embedded) efFrameDialog.send('close');
        else window.close();
    }

    function select(choice) {
        const {fileCallback, fileHandle, fileName} = choice.dataset;
        const result = target(fileCallback)?.attach(fileHandle, fileName);
        if (result === 'close') close();
        return !!result;
    }

    // Не пазим URL, сесийни данни или имена на файлове в историята.
    function fieldKey(button) {
        const {fileScope, fileCallback} = button.dataset;
        const field = fieldFor(window, fileCallback);
        if (!fileScope || !field) return null;
        return JSON.stringify([fileScope, location.pathname, Array.from(document.forms).indexOf(field.form),
            field.name || field.id, field.type]);
    }

    // Преди pushState на диалога запазваме връзката с полето и в записа на самата форма.
    function uploadPage(key, button) {
        if (!key || !button.dataset.fileUpload) return;
        const pages = history.state?.filemanUploadPages || {};
        if (pages[key]) return pages[key];
        const page = filemanUploadKey();
        try {
            history.replaceState({...history.state, filemanUploadPages: {...pages, [key]: page}}, '');
        } catch (e) {
            // Опашката в паметта продължава да работи и при забранена история.
        }
        return page;
    }

    function queueFor(button, page, onlyPage = false) {
        const {fileCallback, fileScope, fileUpload} = button.dataset;
        if (!settings || !page || !fileUpload || !fileScope?.startsWith(settings.owner + '-')) return;
        const target = bind(window, fileCallback);
        const {field} = target;
        if (!field || !target.valid()) return;
        const bucket = Number(fileScope.slice(settings.owner.length + 1));
        if (!Number.isInteger(bucket) || bucket <= 0) return;
        const current = queues.get(field);
        if (current && !current.idle()) {
            if (current.page === page && current.valid()) return current;
            return;
        }
        const options = {...settings, page, onlyPage, bucket, url: fileUpload,
            multiple: fileCallback.startsWith('placeFile_')};
        const queue = filemanPickerUploads(target, options);
        queues.set(field, queue);
        return queue;
    }

    function configure(options) {
        if (settings || embedded) return;
        settings = options;
        function recover() {
            const pages = history.state?.filemanUploadPages;
            if (!pages) return;
            const buttons = Array.from(document.querySelectorAll('[data-file-upload]'));
            for (const [key, page] of Object.entries(pages)) {
                if (history.state?.efDialog && history.state.filemanPicker === key) continue;
                const matched = buttons.filter(button => fieldKey(button) === key);
                if (matched.length === 1) queueFor(matched[0], page, true);
            }
        }
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', recover);
        else recover();
    }

    function open(button, data = button.dataset, restore = false) {
        const {filePicker, fileCallback, dialogTitle, dialogClose} = data;
        const field = fieldFor(window, fileCallback);
        if (field === null || field?.disabled || field?.readOnly) return;
        const key = data.fileResume && fieldKey(button);
        const page = uploadPage(key, button);
        const editor = field?.tagName === 'TEXTAREA';
        if (window.efFrameDialog?.open(restore ? data.fileResume : filePicker, {
            title: dialogTitle, closeLabel: dialogClose, restore,
            returnFocus: editor ? field : button,
            onFrame(frame, status, saveState) {
                const picker = frame.filemanPicker = bind(window, fileCallback, status);
                const {attach} = picker;
                // Качванията на същото поле трябва да знаят за избора от „Последни“ и „От URL“.
                picker.attach = (...choice) => {
                    const queue = picker.field && queues.get(picker.field);
                    return queue ? queue.choose(() => attach(...choice)) : attach(...choice);
                };
                picker.page = page || frame.name;
                if (page) picker.connect = (owner, bucket, view) => {
                    if (!picker.valid() || owner !== settings?.owner || data.fileScope !== owner + '-' + bucket) return;
                    return queueFor(button, page)?.connect({...view, valid: picker.valid, attach});
                };
                picker.chosen = new Set();
                picker.pending = active => {
                    if (key) saveState({filemanPicker: active ? key : null});
                };
            }
        })) return;

        if (restore) return;
        try { sessionStorage.removeItem('disabledRowArr'); } catch (error) {}
        const size = matchMedia('(max-width: 700px)').matches ? '' : 'width=400,height=530,';
        openWindow(filePicker, editor ? fileCallback : 'addFileDialog', size + 'resizable=yes,scrollbars=yes');
    }

    // При затворен диалог редакторът може вече да няма фокус. Променяме само
    // запомненото място и оставяме потребителя да работи в текущото поле.
    function insertFile(field, fh, name, position) {
        const marker = '[file=' + fh + ']' + name.replace(/[\[\]\r\n]/g, ' ') + '[/file]';
        if (position) {
            const {start, end} = position;
            const prefix = start && field.value[start - 1] !== '\n' ? '\n' : '';
            const advance = field.selectionStart === start && (field.selectionEnd === end || start === end);
            field.setRangeText(prefix + marker, start, end, advance ? 'end' : 'preserve');
            position.start = position.end = start + prefix.length + marker.length;
        } else {
            rp(marker, field, 1);
        }
        field.dispatchEvent(new Event('input', {bubbles: true}));
    }

    window.filemanPicker = {open, target, close, select, embedded, host, configure, insertFile};

    document.addEventListener('click', event => {
        const button = event.target.closest('[data-file-picker]');
        if (!button || event.defaultPrevented) return;
        event.preventDefault();
        open(button);
    });
    document.addEventListener('keydown', event => {
        if (event.key !== 'Enter' && event.key !== ' ') return;
        const button = event.target.closest('a.rtbutton[data-file-picker]');
        if (button) {
            event.preventDefault();
            button.click();
        }
    });

    if (embedded) {
        // Търсенето и вземането от URL са GET форми. Не добавяме техни стъпки
        // между диалога и незаписания документ при натискане на „Назад“.
        document.addEventListener('submit', event => {
            const form = event.target;
            if (event.defaultPrevented || form.method !== 'get' || form.target || !form.closest('.filemanUpload')) return;
            const url = new URL(form.action, document.baseURI);
            if (url.origin !== location.origin) return;
            const data = new FormData(form);
            if (event.submitter?.name) data.append(event.submitter.name, event.submitter.value);
            event.preventDefault();
            url.search = new URLSearchParams(data);
            location.replace(url.href);
        });
    }

    function ready() {
        const result = document.querySelector('.fileman-url-result[data-file-handle]');
        if (result) select(result);
        if (embedded || !history.state?.efDialog || !history.state.filemanPicker) return;
        const buttons = Array.from(document.querySelectorAll('[data-file-resume]'))
            .filter(button => fieldKey(button) === history.state.filemanPicker);
        if (buttons.length === 1) open(buttons[0], buttons[0].dataset, true);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready);
    else ready();
}());
