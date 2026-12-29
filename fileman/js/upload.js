// Изборът и прикачването принадлежат на този прозорец. Транспортът не зависи от DOM.
$(function () {
    const input = document.getElementById('ulfile');
    if (!input) return;

    const options = filemanUploadOptions;
    const {messages, callback} = options;
    options.multiple = input.multiple;
    const rows = new Map();
    const button = $('#uploadBtn');
    let singleUpload = false, selection, attachedList, attachedRows, accepted = [];
    const target = filemanPicker.target(callback);
    const field = target?.field;
    if (target?.picture && !input.accept) input.accept = 'image/*';
    const embedded = filemanPicker.embedded;
    const belongs = job => job.live || job.data.page === options.page || job.options.target;
    const unfinished = () => [...rows.keys()].filter(job => belongs(job) &&
        !job.cancelled && !['complete', 'busy', 'expired'].includes(job.state));
    const stopped = new WeakSet();
    const interrupt = action(messages.interrupt, () => {
        if (confirm(messages.confirmInterrupt)) {
            // Оригиналите остават за нов избор само в този диалог и със същия начин на прикачване.
            const retry = [];
            for (const job of unfinished()) {
                const canRetry = job.file && !!job.options.token === !!manager.describe;
                if (canRetry) retry.push(job.file);
                job.command(canRetry && job.options.owner ? 'stop' : 'cancel');
            }
            for (const file of retry) stopped.add(file);
            if (retry.length) selection.select(retry, input.multiple);
        }
    }).addClass('fm-stop-batch').hide().insertAfter('#uploads');
    let hosted = false, deleting = false;
    function sizeDialog() {
        const frame = window.frameElement;
        const dialog = frame.closest('dialog');

        // Рамката не предава естествената височина на съдържанието си на диалога.
        // Добавяме и скритите редове, а CSS ограничава резултата до екрана.
        function fitDialog() {
            if (!frame.offsetHeight) return;
            let height = dialog.offsetHeight - frame.offsetHeight + document.body.offsetHeight;
            for (const list of document.querySelectorAll('.tab-page, #add-file-info, .fm-in-text, #uploads, .uploaded-filenames')) {
                height += list.scrollHeight - list.clientHeight;
            }
            // Оставяме 1 px, за да отчетем и следващо нарастване на body до 100vh.
            dialog.style.setProperty('--ef-dialog-height', (height + 1) + 'px');
        }
        let resizeObserver;
        if (document.querySelector('.fm-source-tabs')) {
            // Всички табове ползват една и съща височина до ограничението на диалога в CSS.
            dialog.style.setProperty('--ef-dialog-height', '100vh');
        } else {
            resizeObserver = new ResizeObserver(() => requestAnimationFrame(fitDialog));
            resizeObserver.observe(document.body);
        }
        window.addEventListener('pagehide', () => {
            resizeObserver?.disconnect();
            dialog.style.removeProperty('--ef-dialog-height');
        });
    }

    if (embedded) {
        options.page = target?.page;
        document.addEventListener('efdialogbeforeleave', event => {
            if (deleting) event.preventDefault();
            if (hosted) return;
            if (![...rows.keys()].some(job => job.state !== 'remote' && (job.busy || job.state === 'queued'))) return;
            event.preventDefault();
            if (!$('#upload-wait').length) {
                $('<div id="upload-wait" role="alert">').text(messages.wait).prependTo('#add-error-info');
            }
        });
    } else {
        try {
            // Отделният прозорец има собствен запис в историята.
            const state = history.state || {};
            options.page = state.filemanPage || Date.now() + '-' + Math.random();
            history.replaceState({...state, filemanPage: options.page}, '');
        } catch (error) {
            options.page = null;
        }
    }

    function pending() {
        interrupt.toggle(unfinished().length > 0);
        if (attachedList) attachedList.inert = rows.size > 0;
        for (const btn of document.querySelectorAll('.fm-delete')) btn.disabled = rows.size > 0;
        if (!embedded || !target || !options.owner) return;
        target.pending([...rows.keys()].some(belongs));
        if (!rows.size && selection) loadPreviews();
    }

    function loadPreviews() {
        if (attachedRows) attachedRows.loadInfo(options.infoUrl);
        else if (manager.recentGroup) selection.loadInfo(options.infoUrl, manager.recentGroup());
        target.refresh();
    }

    window.addEventListener('beforeunload', event => {
        if (hosted) return;
        for (const [job, row] of rows) {
            if ((embedded || row.large) && job.busy && !job.canLeave()) {
                event.preventDefault();
                event.returnValue = '';
                return;
            }
        }
    });
    window.addEventListener('pagehide', () => {
        manager?.disconnect?.();
        selection?.dispose();
        attachedRows?.dispose();
        for (const row of rows.values()) row.release?.();
    });

    function canAttach() {
        return target?.valid();
    }

    function link(result) {
        const label = result.fileName || result.title;
        if (!result.url) return $('<span>').text(label);
        return $('<a target="_blank" rel="noopener">').attr('href', result.url).text(label);
    }

    // Една команда за отметнатите препратки или за отделен ред от клипборда.
    // „Махни от текста“ винаги запазва оригинала.
    function showDeletion(container, selected, refresh) {
        const previous = container.querySelector('.fm-delete');
        if (previous) {
            clearTimeout(previous.expiry);
            previous.remove();
        }
        const command = target?.deletion?.(selected);
        if (!command) return;
        const btn = action(command.label, async () => {
            if (deleting || rows.size) return;
            deleting = true;
            document.body.inert = true;
            btn.setAttribute('aria-busy', 'true');
            btn.textContent = '…';
            const errors = $('#add-error-info');
            errors.find('.fm-delete-error').remove();
            try {
                const error = await command.run();
                if (error) $('<div class="red fm-delete-error" role="alert">').text(error).appendTo(errors);
            } finally {
                deleting = document.body.inert = false;
                refresh();
                loadPreviews();
            }
        }).addClass('fm-delete').appendTo(container)[0];
        btn.disabled = rows.size > 0;
        btn.expiry = setTimeout(() => btn.remove(), Math.max(0, command.expires - Date.now()));
    }

    function uploaded(result, after) {
        if (attachedRows) {
            attachedRows.render();
            return;
        }
        const row = $('<div class="uploaded-title">').append(link(result));
        if (result.size != null) row.append(' · ' + filemanUploadSize(result.size));
        if (result.detach) {
            const detach = action(messages.detach, () => {
                if (result.detach()) {
                    row.remove();
                    loadPreviews();
                }
                else detach.replaceWith($('<span>').text(messages.detachManually));
            }).addClass('fm-detach');
            row.append(detach);
            function refresh() {
                if (field.value.includes(result.marker)) showDeletion(row[0], [result], refresh);
                else row.remove();
            }
            refresh();
        }
        $('#add-success-info').append(row);
        if (after === 'close') filemanPicker.close();
    }

    function clear() {
        $('#add-success-info').empty();
    }

    function attached(job, result) {
        if (!options.owner && !embedded) {
            // Старите публични прозорци получават HTML с извикване на window.opener.
            $('#add-success-info').append(result.res);
            return true;
        }
        if (callback) {
            if (!job.live && field?.tagName === 'TEXTAREA' && field.value.includes('[file=' + result.fh + ']')) return true;
            const previous = field?.value;
            const action = target?.attach(result.fh, result.storedName || result.fileName);
            if (!action) return false;
            if (field && options.owner) {
                field.ownerDocument.defaultView.filemanUploadCenter?.offer?.(field, job.data, result, previous, callback);
            }
            if (action === 'close') job.close = true;
            else if (!embedded) window.focus();
        }
        uploaded(result);
        return true;
    }

    function action(text, handler) {
        return $('<button type="button">').text(text).on('click', handler);
    }

    function changed(job, state, detail) {
        let row = rows.get(job);
        if (state === 'close') return filemanPicker.close();
        if (state === 'removed') {
            row?.release?.();
            if (row) row.block.remove();
            rows.delete(job);
            pending();
            if (!rows.size) $('#upload-wait').remove();
            if (!input.multiple && job.live) {
                singleUpload = false;
                showSelection();
            }
            $('#uploadsTitle').toggle(rows.size > 0);
            return;
        }
        if (!row) {
            const block = $('<div class="uploadFileBlock">').appendTo('#uploads');
            const table = $('<table><tbody><tr><td class="fileNameRow"></td><td class="cancelButton"></td></tr></tbody></table>').appendTo(block);
            table.find('.fileNameRow').text(getFileName(job.data.name) + ' · ' + filemanUploadSize(job.data.size)).attr('title', job.data.name);
            const cancel = $('<a href="#">').attr('title', messages.cancel)
                .append($('<img>').attr({src: options.cross, alt: messages.cancel})).on('click', e => {
                    e.preventDefault();
                    job.command('cancel');
                });
            table.find('.cancelButton').append(cancel);
            const bar = $('<div class="progressBarBlock"><span class="percent"></span></div>').appendTo(block);
            row = {block, bar, cancel, info: $('<div role="status">').appendTo(block)};
            row.large = options.large && job.data.size >= options.large.threshold;
            rows.set(job, row);
            if (hosted && !input.multiple && job.live) {
                singleUpload = true;
                showSelection();
            }
            pending();
            $('#uploadsTitle').show();
        }

        if (!hosted && (embedded || row.large) && !row.release && field?.form && canAttach() && (job.live || job.data.page === options.page)) {
            row.release = filemanGuardForm(field.form, {
                get busy() { return job.busy || job.state === 'queued'; },
                get canLeave() { return job.canLeave(); },
                wait() { window.focus(); },
                skip() { job.command('cancel'); }
            }, messages);
        }
        const progress = (job.percent || 0) + '%';
        row.bar.toggle(state === 'sending' || !!job.percent && state !== 'complete');
        row.bar.css('width', Math.max(12, job.percent || 0) + '%').find('.percent').text(progress);
        if ((state === 'sending' || state === 'remote') && row.state === state) return;
        row.state = state;
        interrupt.toggle(unfinished().length > 0);
        row.cancel.toggle(state !== 'busy');
        const info = row.info.empty();
        if (state === 'sending') return;
        if (state === 'remote') {
            info.text(options.large.remote);
        } else if (state === 'select' || state === 'mismatch') {
            const picker = $('<input type="file" hidden>').attr('accept', input.accept).on('change', function () {
                if (this.files.length) job.command('select', this.files[0]);
                this.value = '';
            });
            if (state === 'mismatch') info.append($('<div class="red">').text(messages.mismatch));
            info.append(picker, action(messages.select, () => picker[0].click()));
        } else if (state === 'complete') {
            info.append(link(detail), ' ');
            if (canAttach() || !callback) {
                info.append(action(messages.attach, () => job.command('attach')));
            } else {
                info.append($('<div>').text(messages.complete + '. ' + messages.noTarget));
            }
        } else {
            info.text(state === 'error' || state === 'interrupted' ? detail || messages[state] : messages[state]);
            if (['paused', 'interrupted', 'error', 'busy'].includes(state)) {
                info.append(' ', action(messages.resume, () => job.command(state === 'paused' ? 'resume' : state === 'busy' ? 'check' : 'retry')));
            }
        }
    }

    // Вградената форма е само изглед към задачите на полето. Публичните качвания и
    // самостоятелните прозорци запазват собствен транспорт и защитата при затваряне.
    let manager;
    if (embedded && options.owner && target?.connect) {
        hosted = true;
        manager = target.connect(options.owner, options.bucket, {changed, uploaded, clear, updateList() {
            attachedRows?.render();
            if (!rows.size) loadPreviews();
        }});
        hosted = !!manager;
    }
    if (!hosted) {
        // Предварителният избор е за конкретно поле, кофа и потребител.
        if (embedded && (target?.files?.length || target?.hasSelection || target?.initialFiles && target.connect)) {
            $('#uploadform').hide();
            $('<div class="red" role="alert">').text(messages.noTarget).prependTo('#add-error-info');
            return;
        }
        manager = filemanUploadManager(options, changed, attached);
        window.addEventListener('online', manager.online);
    }
    manager.ready.then(pending);

    function getFileName(name) {
        return limitLen(name, 32);
    }

    function showSelection(next, label) {
        if (next) {
            accepted = next;
            const text = next.length && next.every(file => stopped.has(file)) ? messages.uploadAgain : label;
            button.val(text);
            if (button.is('button')) button.text(text);
        }
        button.toggleClass('hidden', !accepted.length).toggleClass('only-one-file', !input.multiple);
        $(input).closest('.uploadBox').toggle(!singleUpload && (input.multiple || !accepted.length));
        target?.refresh?.();
    }

    function describe(file) {
        if (manager.describe) return manager.describe(file);
        const error = options.maxSize && file.size > options.maxSize ? messages.oversize : '';
        return {name: file.name, error};
    }

    const files = hosted && target.files || [];
    if (manager.group) {
        attachedList = document.createElement('div');
        attachedList.className = 'fm-in-text';
        document.getElementById('uploads').before(attachedList);
        manager.group.showDeletion = showDeletion;
        attachedRows = filemanUploadSelection(attachedList, manager.group.items, messages, item => item,
            target.refresh, manager.group);
        // След първия запис в другия таб файлът вече не е бланка.
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) attachedRows.loadInfo(options.infoUrl, manager.group, true);
        });
    }
    selection = filemanUploadSelection(document.querySelector('.uploaded-filenames'), files, messages, describe, showSelection);
    // Същите правила за един или много файлове като при пускане в отворения диалог.
    if (target?.initialFiles && canAttach()) {
        selection.select(target.initialFiles, input.multiple);
        delete target.initialFiles;
    }
    if (hosted) {
        loadPreviews();
        filemanPicker.sources();
    }
    if (embedded) sizeDialog();
    input.addEventListener('change', () => {
        if (!singleUpload) selection.select(input.files, input.multiple);
        input.value = '';
    });
    button.on('click', () => {
        if (!accepted.length || singleUpload || (callback && target && !canAttach())) return;
        if (!hosted && !rows.size) clear();
        singleUpload = !input.multiple;
        if (manager.add(accepted, !!options.owner) === false) {
            singleUpload = false;
            attachedRows?.render();
            return;
        }
        for (const file of accepted) stopped.delete(file);
        selection.submitted(accepted);
    });
    window.addEventListener('dragover', e => e.preventDefault());
    for (const type of ['paste', 'drop']) {
        window.addEventListener(type, e => {
            if (e.defaultPrevented) return;
            const data = e.clipboardData || e.dataTransfer;
            if (type === 'drop') e.preventDefault();
            if (!data || !data.files.length) return;
            e.preventDefault();
            if (!singleUpload) selection.select(data.files, input.multiple);
        });
    }
    // Фокусът трябва да е в рамката и когато първата снимка вече е в списъка.
    if (embedded && document.activeElement === document.body) {
        const initial = accepted.length ? button[0] : input;
        // Задържаният Ctrl+V от редактора не бива да добавя още копия в диалога.
        initial.addEventListener('keydown', e => {
            if (e.repeat && (e.ctrlKey || e.metaKey) && e.code === 'KeyV') e.preventDefault();
        });
        initial.focus({preventScroll: true});
    }
});
