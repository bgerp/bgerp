// Данните и потвърждението за запис остават в страницата на bgERP.
(function () {
    function init() {
        const root = document.getElementById('mp-editor');
        if (!root) return;
        const config = JSON.parse(root.dataset.options);
        const frame = root.querySelector('iframe');
        const status = root.querySelector('#mp-status');
        const back = root.querySelector('#mp-back');
        const title = root.querySelector('#mp-name');
        const save = root.querySelector('#mp-save');
        const copy = root.querySelector('#mp-copy');
        const dialog = root.querySelector('dialog');
        const form = dialog.querySelector('form');
        const fields = form.elements;
        const channel = new MessageChannel();
        const port = channel.port1;
        let state = config.state;
        let name = state.name;
        let busy = false, writing = false, attached = '', dirty = false;
        const nested = config.dialog && window.filemanPicker?.host?.source;
        const canCopy = Object.keys(config.formats).length > 0;
        copy.hidden = !canCopy;
        back.href = config.dialog ? config.back : state.single || config.back;
        if (nested) {
            back.onclick = event => {
                event.preventDefault();
                window.filemanPicker.close();
            };
        }

        function message(text, error = false) {
            status.textContent = text;
            status.classList.toggle('error', error);
        }

        function displayName() {
            title.textContent = title.title = name;
            document.title = name + ' • miniPaint';
        }

        function setDirty(value) {
            dirty = value;
            filemanEditor.setState(false, dirty || !state.fh);
        }

        function pending(value) {
            busy = value;
            save.disabled = copy.disabled = value;
            frame.inert = value;
        }

        async function loadSource(url, allowProject = false) {
            const response = await fetch(url, {credentials:'same-origin'});
            const blob = await response.blob();
            const types = ['image/png','image/jpeg','image/webp'];
            if (allowProject) types.push('application/json');
            if (!response.ok || !types.includes(blob.type)) throw Error(config.cannotOpen);
            return blob;
        }

        function finishInsert(ok) {
            pending(false);
            message(ok ? '' : config.cannotInsert, !ok);
            frame.focus();
        }

        // Името на обработчика съвпада с minipaint_Editor::IMAGE_CALLBACK.
        window.minipaintImage = async (fh, filename) => {
            if (busy) return;
            pending(true);
            message(config.loading);
            try {
                const url = new URL(config.image, document.baseURI);
                url.searchParams.set('fh', fh);
                const blob = await loadSource(url);
                port.postMessage({type:'image', blob, name:filename});
            } catch (error) {
                finishInsert(false);
            }
        };

        for (const ext of Object.keys(config.formats)) fields.format.add(new Option(ext.toUpperCase(), ext));
        fields.format.onchange = () => {
            const jpeg = config.formats[fields.format.value] === 'image/jpeg';
            fields.background.options[1].disabled = jpeg;
            if (jpeg && fields.background.value === 'transparent') fields.background.value = 'white';
        };
        form.onsubmit = event => {
            const width = fields.width, height = fields.height;
            height.setCustomValidity(!height.disabled && width.value * height.value > config.maxPixels ? config.large : '');
            fields.filename.value = fields.filename.value.trim().replace(/\.(png|jpe?g|webp)$/i, '');
            if (!form.reportValidity()) event.preventDefault();
        };
        form.oninput = () => fields.height.setCustomValidity('');
        root.querySelector('#mp-cancel').onclick = () => dialog.close('cancel');

        function ask(isNew) {
            dialog.returnValue = '';
            const ext = name.split('.').pop().toLowerCase();
            fields.format.value = Object.keys(config.formats).find(key => key === ext ||
                [key, ext].every(item => /^jpe?g$/.test(item))) || Object.keys(config.formats)[0];
            fields.format.onchange();
            fields.filename.value = name.replace(/\.[^.]+$/, '') || config.defaultName;
            const size = form.querySelector('fieldset');
            size.hidden = size.disabled = !isNew;
            form.querySelector('h1').textContent = isNew ? config.newTitle : config.copyTitle;
            form.querySelector('[type=submit]').textContent = isNew ? config.newTitle : save.textContent;
            return new Promise(resolve => {
                dialog.onclose = () => resolve(dialog.returnValue === 'ok' ? {
                    name: fields.filename.value + '.' + fields.format.value,
                    width: Number(fields.width.value), height: Number(fields.height.value),
                    background: fields.background.value
                } : null);
                dialog.showModal();
                fields.filename.select();
            });
        }

        async function store(data) {
            if (busy) return;
            writing = true;
            pending(true);
            message(config.saving);
            try {
                const body = new FormData();
                if (data.project.size > config.maxProject) throw Error(config.large);
                const values = {fh:state.fh, revision:state.revision, mpToken:state.token,
                    mpBucket:config.bucket, mpSession:config.session, mpUntil:config.until,
                    mpName:data.name, copy:Number(data.copy)};
                for (const [key, value] of Object.entries(values)) body.append(key, value);
                body.append('image', data.image, data.name);
                body.append('project', data.project, 'layers.json');
                const response = await fetch(config.store, {method:'POST', body, credentials:'same-origin'});
                const result = await response.json().catch(() => null);
                if (!response.ok || !result?.fh) throw Error(result?.error || config.failed);
                state = result;
                name = result.name;
                displayName();
                message(config.saved);
                setDirty(false);
                writing = false;
                port.postMessage({type:'stored', name});
                if (!config.dialog) {
                    back.href = result.single;
                    history.replaceState(null, '', result.edit);
                } else if (config.callback && attached !== result.fh) {
                    const picker = window.filemanPicker;
                    if (picker?.select({dataset:{fileHandle:result.fh, fileName:name, fileCallback:config.callback}})) {
                        attached = result.fh;
                    } else {
                        message(config.unattached);
                    }
                }
            } catch (error) {
                const reason = error instanceof TypeError ? config.failed : error.message;
                message(reason, true);
                port.postMessage({type:'failed', reason});
            } finally {
                writing = false;
                pending(false);
                frame.focus();
            }
        }

        let timeout;
        port.onmessage = async ({data}) => {
            switch (data.type) {
                case 'ready':
                    clearTimeout(timeout);
                    setDirty(data.dirty);
                    pending(false);
                    message('');
                    frame.focus();
                    break;
                case 'error':
                    clearTimeout(timeout);
                    message(config.cannotOpen, true);
                    break;
                case 'new':
                    if (!busy) location.assign(config.dialog ? location.href : config.newUrl);
                    break;
                case 'images':
                    if (!busy && !dialog.open) {
                        window.filemanPicker.open(frame, {
                            filePicker:config.images, fileCallback:'minipaintImage',
                            dialogTitle:config.insertTitle, dialogClose:config.close
                        });
                    }
                    break;
                case 'inserted':
                    finishInsert(data.ok);
                    break;
                case 'dirty':
                    setDirty(data.value);
                    if (dirty && !busy) message('');
                    break;
                case 'copy':
                    if (canCopy && !busy && !dialog.open) {
                        const options = await ask(false);
                        if (options) port.postMessage({type:'save', copy:true, name:options.name});
                        frame.focus();
                    }
                    break;
                case 'store':
                    await store(data);
                    break;
            }
        };
        save.onclick = () => port.postMessage({type:'save', name});
        copy.onclick = () => port.postMessage({type:'copy'});
        document.addEventListener('keydown', event => {
            if ((event.ctrlKey || event.metaKey) && event.code === 'KeyS') {
                event.preventDefault();
                if (!dialog.open) (event.shiftKey ? copy : save).click();
            }
        });
        const owner = nested ? window.parent.document : document;
        function beforeLeave(event) {
            if (writing || (dirty && !confirm(config.leave))) event.preventDefault();
        }
        owner.addEventListener('efdialogbeforeleave', beforeLeave);
        window.addEventListener('pagehide', () => owner.removeEventListener('efdialogbeforeleave', beforeLeave));

        async function start() {
            pending(true);
            message(config.loading);
            let source, options;
            if (state.fh) {
                source = await loadSource(config.source, true);
            } else {
                options = await ask(true);
                if (!options) {
                    if (nested) window.filemanPicker.close();
                    else location.replace(back.href);
                    return;
                }
                name = options.name;
            }
            displayName();
            timeout = setTimeout(() => {
                if (busy) message(config.cannotOpen, true);
            }, 60000);
            // Само двата локални скрипта. Рамката няма достъп до origin-а на bgERP.
            const nonce = Array.from(crypto.getRandomValues(new Uint32Array(4))).join('');
            const bundle = new URL(config.bundle, document.baseURI);
            const bridge = new URL(config.bridge, document.baseURI);
            const policy = "default-src 'none'; script-src 'nonce-" + nonce + "'; style-src 'unsafe-inline'; " +
                "img-src data: blob:; font-src data: blob:; worker-src blob:; connect-src data: blob:; form-action 'none'";
            frame.addEventListener('load', () => {
                frame.contentWindow.postMessage({type:'open', lang:config.lang, source, options, name, canCopy,
                    dark:filemanEditor.dark}, '*', [channel.port2]);
                window.addEventListener('filemanThemeChange', e => port.postMessage({type:'theme', dark:e.detail}));
            }, {once:true});
            frame.srcdoc = '<!doctype html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="' +
                policy + '"><title>miniPaint</title><script nonce="' + nonce + '" src="' + bundle.href +
                '"></script><script nonce="' + nonce + '" src="' + bridge.href + '"></script><body>' +
                root.querySelector('template').innerHTML + '</body>';
        }

        start().catch(() => message(config.cannotOpen, true));
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
}());
