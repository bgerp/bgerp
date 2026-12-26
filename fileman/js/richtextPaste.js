/**
 * Поставяне на таблици, връзки, файлове и картинки в ричтекст.
 *
 * @category  bgerp
 * @package   fileman
 * @author    Stefan Arsov <stefan.arsof@gmail.com> with Codex
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
function bindRichtextPaste(messages) {
    const uploads = bindRichtextPaste.uploads || (bindRichtextPaste.uploads = new WeakMap());
    const managers = bindRichtextPaste.managers || (bindRichtextPaste.managers = new WeakMap());
    const selector = '.richEdit > textarea';
    const handled = new WeakSet();
    const plainText = new WeakSet();
    $(document).off('keydown.filemanRichtext').on('keydown.filemanRichtext', selector, function (event) {
        const key = event.originalEvent;
        if (!key || !(key.ctrlKey || key.metaKey) || key.code !== 'KeyV') return;
        if (key.shiftKey) {
            plainText.add(this);
            setTimeout(() => plainText.delete(this), 0);
            return;
        }
        if (!key.repeat) handled.delete(this);
        else if (handled.has(this)) event.preventDefault();
    });
    // При обновяване на формата по AJAX полетата и адресите за качване може да са нови.
    $(document).off('paste.filemanRichtext').on('paste.filemanRichtext', selector, function (event) {
        const data = event.originalEvent && event.originalEvent.clipboardData;
        if (!data || plainText.delete(this) || this !== document.activeElement || !this.isConnected ||
            this.readOnly || this.disabled || this.form?.inert || event.isDefaultPrevented()) return;

        const text = data.getData('text/plain') || data.getData('text/tab-separated-values');
        const html = data.getData('text/html');
        const before = this.value.slice(0, this.selectionStart).toLowerCase();
        if (['code', 'html'].some(tag => before.lastIndexOf('[' + tag) > before.lastIndexOf('[/' + tag + ']'))) return;
        // При селекция браузърът може да копира само редовете, без външния <table>.
        const tableHtml = /<(?:table|tr|th|td)\b/i.test(html) ? html : '';
        // Excel може да подава едни и същи клетки и като снимка.
        if (text || tableHtml) {
            // При много големи копирания запазваме обичайното поставяне като текст.
            if (text.length > 1024 * 1024 || (!text && html.length > 2 * 1024 * 1024)) return;
            const table = clipboardTable(text, tableHtml);
            const link = !table && clipboardLink(text, this);
            if (table || link) {
                handled.add(this);
                event.preventDefault();
                insertText(this, this.selectionStart, this.selectionEnd, table || link, !!link);
            }
            return;
        }

        addFiles(this, event, data, true);
    });

    $(document).off('dragover.filemanRichtext drop.filemanRichtext')
        .on('dragover.filemanRichtext', selector, function (event) {
            const data = event.originalEvent?.dataTransfer;
            if (data && Array.from(data.types || []).includes('Files')) event.preventDefault();
        }).on('drop.filemanRichtext', selector, function (event) {
            const data = event.originalEvent?.dataTransfer;
            if (!data || event.isDefaultPrevented() || !data.files?.length) return;
            event.preventDefault();
            if (!this.isConnected || this.readOnly || this.disabled || this.form?.inert) return;
            this.focus();
            addFiles(this, event, data, false);
        });

    function addFiles(field, event, data, clipboard) {
        const files = Array.from(data.files || []);
        if (!files.length && data.items) {
            for (const item of data.items) {
                const file = item.kind === 'file' && item.getAsFile();
                if (file) files.push(file);
            }
        }
        if (!files.length) return;
        const editor = field.closest('.richEdit');
        const fileButton = editor.querySelector('[data-paste-file]');
        const imageButton = editor.querySelector('[data-paste-image]');
        if (!fileButton && !imageButton) return;

        event.preventDefault();
        if (clipboard) handled.add(field);
        const fileOptions = fileButton && readOptions(fileButton.dataset.pasteFile);
        const imageOptions = imageButton && readOptions(imageButton.dataset.pasteImage);
        const form = field.form;
        // Мобилната клавиатура може да премести курсора при отваряне на диалога.
        let place = {value: field.value, start: field.selectionStart, end: field.selectionEnd};
        const describeUpload = file => describe(file, fileOptions, imageOptions);
        const selection = {
            files,
            describe(file) {
                const {name, image, error} = describeUpload(file);
                return {name, image, error};
            },
            reserve() {
                if (fileOptions?.url) getManager(field, fileOptions, false);
                if (imageOptions?.url) getManager(field, imageOptions, true);
            },
            start(ordered) {
                if (!field.isConnected || field.form !== form || field.readOnly || field.disabled || form?.inert) return;
                const pending = uploads.get(field) || createUpload(field);
                pending.add(ordered, describeUpload, place);
                place = null;
            }
        };
        if (!window.filemanPicker?.prepare(fileButton, field, selection)) {
            // Редактор само с галерия или браузър без вграден файлов диалог.
            filemanUploadSelection.fallback(selection, messages);
        }
    }

    function describe(file, fileOptions, imageOptions) {
        let name = file.name || 'clipboard';
        if (!name.includes('.') && /^image\/[a-z0-9]+$/i.test(file.type)) name += '.' + file.type.slice(6);
        const ext = name.includes('.') ? name.split('.').pop().toLowerCase() : '';
        const image = Array.isArray(imageOptions?.extensions) && imageOptions.extensions.includes(ext);
        const options = image ? imageOptions : fileOptions;
        if (image && ext === 'jpe' && options.extensions.includes('jpg')) name = name.slice(0, -3) + 'jpg';
        const limit = Math.min(options?.maxSize || Infinity, messages.maxBytes);
        let error;
        if (!options?.url) error = messages.notAllowed;
        else if (file.size > limit) error = messages.tooLarge + ' (' + sizeText(file.size) + ', ' + messages.limit + ' ' + sizeText(limit) + ')';
        return {name, image, options, error};
    }

    // При F5 само полетата със започнати качвания правят справка, с новите адреси и токени.
    if (window.history?.state?.filemanTargets) {
        for (const field of document.querySelectorAll(selector)) {
            if (field.readOnly || field.disabled || field.form?.inert) continue;
            const editor = field.closest('.richEdit');
            for (const image of [false, true]) {
                const button = editor.querySelector(image ? '[data-paste-image]' : '[data-paste-file]');
                if (!button) continue;
                const options = readOptions(image ? button.dataset.pasteImage : button.dataset.pasteFile);
                if (options.url) getManager(field, options, image, true);
            }
        }
    }

    function readOptions(json) {
        try {
            const options = JSON.parse(json);
            if (options.url && options.token) {
                const url = new URL(options.url, location.href);
                if (url.origin === location.origin && url.protocol === location.protocol) {
                    options.url = url.href;
                    return options;
                }
            }
            return {extensions: options.extensions};
        } catch (error) {
            return {};
        }
    }

    function htmlRows(html) {
        const template = document.createElement('template');
        template.innerHTML = /<table\b/i.test(html) ? html : '<table>' + html + '</table>';
        const tables = template.content.querySelectorAll('table');
        if (tables.length !== 1) return;

        const rows = [];
        let tools = false, cells = 0;
        for (const tr of tables[0].rows) {
            const row = [];
            for (const cell of tr.cells) {
                if (++cells > 50000 || cell.rowSpan !== 1 || cell.colSpan !== 1) return;
                if (cell.classList.contains('rowtools-column')) {
                    tools = true;
                    continue;
                }
                // Взимаме надписа без алтернативния текст на иконите за сортиране.
                row.push(cell.textContent.trim());
            }
            rows.push(row);
        }
        // При избор на цялата таблица може да е включено и празното заглавие на служебната колона.
        if (tools && rows[0][0] === '' && rows[0].length === rows[1]?.length + 1 &&
            tables[0].rows[0].cells[0].tagName === 'TH') rows[0].shift();
        return rows;
    }

    function clipboardTable(text, html) {
        let rows;
        if (text.includes('\t')) {
            // Последният нов ред на Excel не е допълнителен ред от таблицата.
            const tsv = text.replace(/\r\n?/g, '\n').replace(/\n$/, '');
            rows = [[]];
            const cell = /"((?:[^"]|"")*)"(?=\t|\n|$)|[^\t\n]*/y;
            let cells = 0;
            for (let i = 0; i <= tsv.length; i++) {
                if (++cells > 50000) return;
                cell.lastIndex = i;
                const match = cell.exec(tsv);
                rows[rows.length - 1].push(match[1] === undefined ? match[0] : match[1].replace(/""/g, '"'));
                i = cell.lastIndex;
                if (tsv[i] === '\n') rows.push([]);
            }
        }

        // Пазим табулирания текст на Excel. В bgERP иконите и блоковете в клетките
        // могат да добавят табулации и нови редове, които не са граници на клетки.
        const bgTable = /\bclass\s*=\s*["'][^"']*\b(?:listTable|rowBlock|rowtools-column|sortBtn)\b/;
        if (html && html.length <= 2 * 1024 * 1024 &&
            (!rows || bgTable.test(html) || rows.some(row => row.length !== rows[0].length))) {
            rows = htmlRows(html);
        }
        if (!rows?.length) return;

        const width = rows[0].length;
        if (width * rows.length < 2 || width * rows.length > 50000 || rows.some(row => row.length !== width)) return;
        if (!html && (width < 2 || rows.every(row => !row[0].trim()))) return;
        if (width === 1 && !/<tr\b[^>]*>[\s\S]*<tr\b/i.test(html)) return;
        // Запазваме обикновения текст, ако ричтекстът би скрил втория ред като Markdown разделител.
        if (rows[1] && rows[1].every(cell => /^\s*:?-{3,}:?\s*$/.test(cell))) return;

        // Интервалът пази крайните празни клетки при trim('|') в type_Richtext.
        return rows.map(row => '|' + row.map(value =>
            value.replace(/[\t\r\n]+/g, ' ').replace(/\|/g, '`|`') || ' '
        ).join('|') + '|').join('\n');
    }

    function isWebUrl(url) {
        if (!/^(?:https?:\/\/|ftps?:\/\/|www\.)[^\s<>"']+$/i.test(url)) return false;
        try {
            return !!new URL(/^www\./i.test(url) ? 'http://' + url : url).hostname;
        } catch (error) {
            return false;
        }
    }

    function isUrlCaption(title) {
        return isWebUrl(title.replace(/\[\/?(?:b|i|u|s|small)\]/gi, '').trim());
    }

    function clipboardLink(text, field) {
        const {value, selectionStart: start, selectionEnd: end} = field;
        if (start === end) return;
        const url = text.trim();
        const title = value.slice(start, end);
        if (!title.trim() || /[\[\]]/.test(url) || !isWebUrl(url)) return;

        const before = value.slice(0, start);
        const tag = before.slice(before.lastIndexOf('['));
        const selectedUrl = isUrlCaption(title);
        const editingUrl = selectedUrl && /^\[link=$/i.test(tag) && value[end] === ']';
        if (!editingUrl && /^\[[^\]\n]*$/.test(tag)) return;
        if (/^\[(?:code|html|img(?!=#))(?:=[^\]]*)?\]/i.test(tag)) return;

        // При избран цял линк оставяме браузъра да го замени. В надпис сменяме само адреса.
        let open;
        for (const marker of value.matchAll(/\[link(?:=[^\]]*)?\]|\[\/link\]/gi)) {
            const closing = marker[0][1] === '/';
            if (marker.index < end) {
                if (marker.index + marker[0].length > start && !editingUrl) return;
                open = closing ? null : marker;
                continue;
            }
            if (!open || !closing) break;
            const caption = value.slice(open.index + open[0].length, marker.index);
            // Не оставяме стария адрес като надпис на новия.
            const urlCaption = isUrlCaption(caption);
            if (editingUrl && !urlCaption) return;
            field.setSelectionRange(open.index, marker.index + marker[0].length);
            return urlCaption ? url : '[link=' + url + ']' + caption + '[/link]';
        }
        if (open || selectedUrl) return;
        return '[link=' + url + ']' + title + '[/link]';
    }

    function insertText(field, start, end, block, inline = false, following = false) {
        // При поредица оставяме оригиналния разделител след последния маркер.
        if (following) {
            const gap = field.value.slice(0, start).match(/\n[ \t]+\n$/);
            if (gap) {
                if (field.selectionStart === start && field.selectionEnd === end) field.setSelectionRange(start - gap[0].length, start - gap[0].length);
                start = end = start - gap[0].length;
            }
        }
        const before = field.value.slice(0, start), after = field.value.slice(end);
        const prefix = inline || /(?:^|\n)[ \t]*\n$/.test(before) ? '' : (/(?:^|\n)[ \t]*$/.test(before) ? '\n' : '\n\n');
        const suffix = inline || /^\n[ \t]*\n/.test(after) ? '' : (/^[ \t]*\n/.test(after) ? '\n' : '\n\n');
        const text = prefix + block + suffix;
        const current = start === field.selectionStart && end === field.selectionEnd;
        // Запазваме възможността за Отмяна в браузърите, които поддържат insertText.
        if (!current || field !== document.activeElement || !document.execCommand || !document.execCommand('insertText', false, text)) {
            field.setRangeText(text, start, end, current ? 'end' : 'preserve');
            field.dispatchEvent(new Event('input', {bubbles: true}));
        }
        const pos = start + prefix.length + block.length + (inline ? 0 : (suffix + after).match(/^\n[ \t]*\n/)[0].length);
        if (current) field.setSelectionRange(pos, pos);
        return {pos, start, text, length: field.value.length};
    }

    function guardForm(form, job) {
        return filemanGuardForm(form, job, messages);
    }

    function sizeText(bytes) {
        // Закръглянето може да покаже еднакви размери при превишаване с един байт.
        if (bytes >= 1048576 && bytes % 1048576 === 0) return bytes / 1048576 + ' MiB';
        if (bytes >= 1024 && bytes % 1024 === 0) return bytes / 1024 + ' KiB';
        return bytes.toLocaleString() + ' B';
    }

    // Един общ панел за напредъка и последно поставените картинки в полето.
    function statusRow(field) {
        const editor = field.closest('.richEdit');
        const viewport = window.visualViewport;
        let panel = editor.querySelector('.richtext-paste-status');
        if (!panel) {
            panel = document.createElement('div');
            panel.className = 'richtext-paste-status';
            panel.setAttribute('role', 'status');
            editor.appendChild(panel);
            // Мобилната клавиатура може да намали само видимата част на страницата.
            if (viewport) {
                panel.fitStatus = () => {
                    panel.style.bottom = Math.max(0, window.innerHeight - viewport.height - viewport.offsetTop) + 'px';
                };
                panel.fitStatus();
                viewport.addEventListener('resize', panel.fitStatus);
                viewport.addEventListener('scroll', panel.fitStatus);
            }
        }
        const status = document.createElement('div');
        panel.appendChild(status);
        function remove() {
            status.remove();
            if (panel.childElementCount) return;
            if (viewport) {
                viewport.removeEventListener('resize', panel.fitStatus);
                viewport.removeEventListener('scroll', panel.fitStatus);
            }
            panel.remove();
        }
        return {status, remove};
    }

    function button(status, label, action) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.textContent = label;
        btn.onclick = action;
        status.appendChild(btn);
        return btn;
    }

    function offerImageDelete(field, title, marker, inserted, url) {
        const form = field.form;
        const {status, remove} = statusRow(field);
        status.className = 'pasted-image';
        const label = document.createElement('span');
        label.textContent = title;
        label.title = marker;
        status.appendChild(label);
        const del = button(status, messages.deleteImage, () => deleteImage(true));
        del.className = 'delete-image';
        del.setAttribute('aria-label', messages.deleteImage + ' ' + title);
        const dismiss = button(status, '×', close);
        dismiss.className = 'dismiss-image';
        dismiss.title = messages.dismiss;
        dismiss.setAttribute('aria-label', messages.dismiss);
        status.onmousedown = event => {
            if (document.activeElement === field && event.target.type === 'button') event.preventDefault();
        };
        const expires = Date.now() + 30000;
        let timer = setTimeout(close, 30000);
        form?.addEventListener('submit', onSubmit);

        function onSubmit(event) {
            if (!event.defaultPrevented && !form.deferRichtextRefresh) close();
        }

        function close() {
            clearTimeout(timer);
            form?.removeEventListener('submit', onSubmit);
            remove();
        }

        function available() {
            return Date.now() < expires && !del.disabled && status.isConnected && field.isConnected &&
                field.form === form && !field.readOnly && !field.disabled && !form?.inert;
        }

        async function deleteImage(removeMarker) {
            if (!available()) return false;
            clearTimeout(timer);
            del.disabled = dismiss.disabled = true;
            del.textContent = messages.deleting;
            const release = guardForm(form, {busy: true, wait() {}});
            const controller = new AbortController();
            const timeout = setTimeout(() => controller.abort(), 15000);
            try {
                const response = await fetch(url, {method: 'POST', mode: 'same-origin', redirect: 'error', signal: controller.signal});
                if (!response.ok || (await response.json()).ok !== true) throw new Error();

                if (removeMarker && field.isConnected && field.form === form) filemanRemoveMarker(field, marker, inserted);
                close();
                return true;
            } catch (error) {
                label.textContent = title + ' - ' + messages.deleteError;
                status.className = 'pasted-image red';
                del.remove();
                dismiss.disabled = false;
                timer = setTimeout(close, 10000);
                return false;
            } finally {
                clearTimeout(timeout);
                release();
            }
        }

        // Само редакторът знае адреса за изтриване и живота на командата.
        return {expires, available, remove: () => deleteImage(false)};
    }

    function getManager(field, options, image, restoreOnly = false) {
        const form = field.form;
        const key = JSON.stringify([options.owner, options.bucket, options.sharedGroup, image,
            location.pathname, Array.from(document.forms || []).indexOf(form), field.name || field.id]);
        const entries = window.history?.state?.filemanTargets || {};
        const previous = entries[key];
        if (restoreOnly && !previous) return;

        let byKind = managers.get(field);
        if (!byKind) managers.set(field, byKind = new Map());
        const current = byKind.get(image);
        if (current && current.key === key && current.form === form &&
            current.url === options.url && current.token === options.token) return current.manager;

        // Две нови форми на един и същ адрес имат различни записи в историята.
        // В тях остават само идентификатори. Адресите и правата се вземат от живата форма.
        const target = options.owner && (previous || filemanUploadKey());
        if (target && !previous) {
            try {
                window.history.replaceState({...window.history.state, filemanTargets: {...entries, [key]: target}}, '');
            } catch (error) {
                // Без достъп до историята продължаваме в текущата страница.
            }
        }

        const panel = window.filemanPicker?.panelFor?.(field);
        const manager = filemanFormUploadManager({
            ...options, image, target, page: target, bucket: 'richtext|' + target, large: messages.large,
            restore: !!previous, error: messages.error, timeoutText: messages.timeout,
            hasTarget: () => field.isConnected && field.form === form && !field.readOnly && !field.disabled && !form?.inert,
            cancelled: job => job.context.cancelled(),
            duplicate: job => job.context.duplicate(job.data.sha256)
        }, (job, state, detail) => {
            panel?.changed(job, state, detail);
            if (job.live) job.context.changed(state, detail);
            else recoveredUpload(field, form, manager, job, state, detail);
        }, (job, result) => {
            if (job.live && job.context.cancelled()) return false;
            const id = image ? result.title : result.fh;
            if (typeof id !== 'string' || !id || /[\[\]\r\n]/.test(id)) throw new Error(messages.error);
            const title = (result.fileName || job.data.name).replace(/\[/g, '(').replace(/\]/g, ')').replace(/[\r\n]/g, ' ');
            const marker = image ? '[img=#' + id + ']' : '[file=' + id + ']' + title + '[/file]';
            if (!job.live && field.value.includes(image ? marker : '[file=' + id + ']')) return true;
            const pos = job.live ? job.context.position() : {start: field.selectionStart, end: field.selectionStart};
            const previous = field.value;
            const inserted = insertText(field, pos.start, pos.end, marker, false, pos.inserted);
            pos.start = pos.end = inserted.pos;
            pos.inserted = true;
            const gallery = image && result.deleteUrl && offerImageDelete(field, id, marker, inserted, result.deleteUrl);
            // Индикаторът разпознава и [img], но изтриването му принадлежи на галерията.
            window.filemanUploadCenter?.offer?.(field, job.data, image ? {title:id} : result, previous, null, inserted, gallery);
            panel?.uploaded(job, result, 'keep', inserted);
            return true;
        });
        if (previous) {
            // Не допускаме запис между презареждането и откриването на задачите за полето.
            const release = guardForm(form, {busy: true, hosted: manager.hosted, wait() {}});
            manager.ready.then(release, release);
        }
        byKind.set(image, {key, form, url: options.url, token: options.token, manager});
        return manager;
    }

    // При възстановяване не знаем дали незаписаният текст е същият. Вмъкваме само по команда.
    function recoveredUpload(field, form, manager, job, state, detail) {
        if (state === 'removed' || !field.isConnected || field.form !== form) {
            if (job.row) window.removeEventListener('online', job.row.online);
            job.row?.remove();
            job.row?.release();
            job.row = null;
            return;
        }
        if (!job.row) {
            const row = job.row = statusRow(field);
            row.line = document.createElement('span');
            row.status.appendChild(row.line);
            row.guard = {busy: true, hosted: manager.hosted, get canLeave() { return job.canLeave(); },
                wait() {}, skip: () => manager.cancel(job)};
            row.release = guardForm(form, row.guard);
            row.online = () => {
                if (field.isConnected && job.state === 'interrupted') manager.resume(job);
            };
            window.addEventListener('online', row.online);
            row.select = button(row.status, messages.select, () => {
                const picker = document.createElement('input');
                picker.type = 'file';
                picker.onchange = () => {
                    if (picker.files.length) manager.resume(job, picker.files[0]);
                };
                picker.click();
            });
            row.retry = button(row.status, messages.resume, () => manager.resume(job));
            row.attach = button(row.status, messages.attach, () => manager.resume(job));
            button(row.status, messages.cancel, row.guard.skip);
        }
        const row = job.row;
        row.guard.busy = ['checking', 'queued', 'copying', 'sending', 'remote', 'retrying', 'waiting'].includes(state);
        row.retry.hidden = !['error', 'busy', 'interrupted', 'paused'].includes(state);
        row.attach.hidden = state !== 'complete';
        row.select.hidden = state !== 'select' && state !== 'mismatch';
        const label = state === 'remote' ? messages.large.remote : state === 'waiting' ? messages.large.waiting :
            state === 'error' || state === 'interrupted' ? detail :
            state === 'sending' ? (job.percent || 0) + '%' : state === 'select' ? '' : messages[state];
        row.line.textContent = job.data.name + ' ' + (label || '') + ' ';
    }

    function createUpload(field) {
        const form = field.form;
        const {status, remove} = statusRow(field);

        const queue = [], errors = new Map(), positions = new Set();
        let previous = field.value, stopped = false, uploaded = 0;
        let progress = '', duplicate = false;
        const missing = () => !field.isConnected || field.form !== form;
        // Отпадането на полето не е команда за прекратяване на качването.
        const cancelled = () => stopped || (!missing() && (field.readOnly || field.disabled));
        const job = {
            add, busy: false,
            get hosted() { return queue.length > 0 && queue.every(item => item.manager.hosted); },
            get canLeave() {
                const pending = queue.filter(item => !item.upload.cancelled);
                return !errors.size && pending.length > 0 && pending.every(item => item.upload.canLeave());
            },
            wait() { if (job.busy) show(messages.wait); },
            skip() {
                for (const failed of errors.values()) {
                    if (failed.upload) failed.manager.cancel(failed.upload);
                }
                errors.clear();
                finish();
            }
        };
        uploads.set(field, job);
        const release = guardForm(form, job);
        field.addEventListener('input', trackPosition);
        const line = document.createElement('span');
        status.appendChild(line);
        const cancel = button(status, messages.cancel, () => {
            stopped = true;
            for (const item of queue) {
                if (!item.upload.cancelled) item.manager.cancel(item.upload);
            }
        });
        function retryFailed(interruptedOnly, only) {
            if ((job.busy && !only) || !field.isConnected || field.form !== form || field.readOnly || field.disabled || form?.inert) return;
            for (const [key, failed] of errors) {
                if (!failed.file || (only && failed !== only) || (interruptedOnly && failed.upload.state !== 'interrupted')) continue;
                errors.delete(key);
                queue.push(failed);
            }
            if (!job.busy && queue.length) run();
        }
        const retry = button(status, messages.retry, () => retryFailed(false));
        const online = () => retryFailed(true);
        window.addEventListener('online', online);
        const skip = button(status, messages.skip, job.skip);

        // Докато потребителят пише, всяко място на поставяне следва промените в текста.
        function trackPosition() {
            const value = field.value;
            for (const pos of positions) {
                if (value.startsWith(previous.slice(0, pos.end))) continue;
                if (value.endsWith(previous.slice(pos.start))) {
                    pos.start += value.length - previous.length;
                    pos.end += value.length - previous.length;
                } else {
                    pos.start = pos.end = Math.min(pos.start, field.selectionStart);
                }
            }
            previous = value;
        }

        function show(text = progress) {
            progress = text;
            status.className = errors.size ? 'red' : '';
            const failed = [...errors.values()];
            const lines = failed.map(item => item.error);
            if (uploaded && errors.size && !job.busy) lines.unshift(messages.uploaded + ' ' + uploaded + '/' + (uploaded + errors.size));
            if (duplicate) lines.push(messages.duplicate);
            if (text) lines.unshift(text);
            line.textContent = lines.join(' · ') + ' ';
            cancel.hidden = !job.busy;
            retry.hidden = job.busy || !failed.some(item => item.file);
            skip.hidden = job.busy || !errors.size;
        }

        function finish() {
            if (job.busy) return;
            if (errors.size && field.isConnected && field.form === form) {
                show('');
                return;
            }
            uploads.delete(field);
            window.removeEventListener('online', online);
            field.removeEventListener('input', trackPosition);
            remove();
            release();
        }

        function add(files, describe, place) {
            const saved = place && place.value === field.value;
            const start = saved ? place.start : field.selectionStart;
            const end = saved ? place.end : place ? start : field.selectionEnd;
            const batch = [];
            const pos = [...positions].find(p => p.start === start && p.end === end) || {start, end, hashes: new Set()};
            for (const file of files) {
                const {name, image, options, error} = describe(file);
                const size = file.size || 0, key = name + '|' + size;
                if (queue.some(item => item.pos === pos && item.file === file)) {
                    duplicate = true;
                    continue;
                }
                if (error) {
                    errors.set(key, {error: name + ' - ' + error});
                } else {
                    positions.add(pos);
                    const manager = getManager(field, options, image);
                    const item = {file, name, pos, manager, key};
                    const context = {
                        cancelled,
                        retry() { retryFailed(false, item); },
                        removed() {
                            if (errors.get(item.key) === item) {
                                errors.delete(item.key);
                                finish();
                            }
                        },
                        position() { trackPosition(); return pos; },
                        duplicate(sha) {
                            item.key = name + '|' + sha;
                            if (pos.hashes.has(item.key)) {
                                duplicate = item.duplicate = true;
                                return true;
                            }
                            pos.hashes.add(item.key);
                            return false;
                        },
                        changed(state, detail) {
                            if (state === 'error' || state === 'interrupted') item.error = detail;
                            if (!item.label || cancelled() || missing()) return;
                            if (state === 'checking' || state === 'copying') show(messages.prepare + ' ' + item.label());
                            if (state === 'retrying') show(messages.retrying + ' ' + detail + ' - ' + item.label());
                            if (state === 'waiting') show(messages.large.waiting + ' · ' + item.label());
                            if (state === 'paused') show(messages.paused + ' · ' + item.label());
                            if (state === 'remote') show(messages.large.remote + ' · ' + item.label() + ' ' + (item.upload.percent || 0) + '%');
                            if (state === 'sending') {
                                const percent = item.upload.percent || 0;
                                show((percent === 99 ? messages.processing : messages.uploading) + ' ' + item.label() + ' ' + percent + '%');
                            }
                        }
                    };
                    item.upload = manager.prepare(file, !!options.owner, name, context);
                    batch.push(item.upload);
                    queue.push(item);
                }
            }
            filemanUploadBatch(batch);
            if (job.busy) show();
            else if (queue.length) run();
            else finish();
        }

        async function run() {
            job.busy = true;
            stopped = false;
            try {
                for (const [index, item] of queue.entries()) {
                    if (cancelled()) break;
                    item.label = () => (index + 1) + '/' + queue.length + ' ' + item.name;
                    item.error = '';
                    if (!missing()) show(messages.prepare + ' ' + item.label());
                    await item.manager.run(item.upload);
                    item.label = null;
                    if (cancelled()) break;
                    if (missing() || item.duplicate || (item.upload.cancelled && !item.upload.acknowledged)) continue;
                    if (item.upload.acknowledged) {
                        uploaded++;
                        errors.delete(item.key);
                    } else {
                        const reason = item.error || messages[item.upload.state] || messages.error;
                        item.error = item.name + ' - ' + reason;
                        errors.set(item.key, item);
                        show('');
                    }
                }
            } finally {
                queue.length = 0;
                positions.clear();
                for (const failed of errors.values()) {
                    if (failed.file) {
                        failed.pos.hashes.clear();
                        positions.add(failed.pos);
                    }
                }
                duplicate = job.busy = false;
                finish();
            }
        }
        return job;
    }
}
