// Изборът и прикачването принадлежат на този прозорец. Транспортът не зависи от DOM.
$(function () {
    const input = document.getElementById('ulfile');
    if (!input) return;

    const options = filemanUploadOptions;
    const {messages, callback} = options;
    options.multiple = input.multiple;
    const selected = new Set(), rows = new Map();
    const button = $('#uploadBtn');
    let singleUpload = false;
    const target = filemanPicker.target(callback);
    const field = target?.field;
    const embedded = filemanPicker.embedded;
    let hosted = false;
    if (embedded) {
        options.page = target?.page;
        document.addEventListener('efdialogbeforeleave', event => {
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
        if (!embedded || !target || !options.owner) return;
        target.pending([...rows.keys()].some(job => job.live || job.data.page === options.page));
    }

    window.addEventListener('beforeunload', event => {
        if (hosted) return;
        for (const [job, row] of rows) {
            if ((embedded || row.large) && job.busy && job.state !== 'remote') {
                event.preventDefault();
                event.returnValue = '';
                return;
            }
        }
    });
    window.addEventListener('pagehide', () => {
        manager.disconnect?.();
        for (const row of rows.values()) row.release?.();
    });

    function canAttach() {
        return target?.valid();
    }

    function link(result) {
        return $('<a target="_blank" rel="noopener">').attr('href', result.url).text(result.fileName);
    }

    function uploaded(result, action) {
        $('#add-success-info').append($('<div class="uploaded-title">').append(link(result)));
        if (action === 'close') filemanPicker.close();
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
            table.find('.fileNameRow').text(getFileName(job.data.name)).attr('title', job.data.name);
            const cancel = $('<a href="#">').attr('title', messages.cancel)
                .append($('<img>').attr({src: options.cross, alt: messages.cancel})).on('click', e => {
                    e.preventDefault();
                    manager.cancel(job);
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
                get remote() { return job.state === 'remote'; },
                wait() { window.focus(); },
                skip() { manager.cancel(job); }
            }, messages);
        }
        const progress = (job.percent || 0) + '%';
        row.bar.toggle(state === 'sending' || !!job.percent && state !== 'complete');
        row.bar.css('width', Math.max(12, job.percent || 0) + '%').find('.percent').text(progress);
        if ((state === 'sending' || state === 'remote') && row.state === state) return;
        row.state = state;
        row.cancel.toggle(state !== 'busy');
        const info = row.info.empty();
        if (state === 'sending') return;
        if (state === 'remote' || state === 'choosing') {
            info.text(state === 'remote' ? options.large.remote : options.large.heading);
        } else if (state === 'select' || state === 'mismatch') {
            const picker = $('<input type="file" hidden>').attr('accept', input.accept).on('change', function () {
                if (this.files.length) manager.resume(job, this.files[0]);
                this.value = '';
            });
            if (state === 'mismatch') info.append($('<div class="red">').text(messages.mismatch));
            info.append(picker, action(messages.select, () => picker[0].click()));
        } else if (state === 'complete') {
            info.append(link(detail), ' ');
            if (canAttach() || !callback) {
                info.append(action(messages.attach, () => manager.resume(job)));
            } else {
                info.append($('<div>').text(messages.complete + '. ' + messages.noTarget));
            }
        } else {
            info.text(state === 'error' || state === 'interrupted' ? detail || messages[state] : messages[state]);
            if (['paused', 'interrupted', 'error', 'busy'].includes(state)) {
                info.append(' ', action(messages.resume, () => manager.resume(job)));
            }
        }
    }

    // Вградената форма е само изглед към задачите на полето. Публичните качвания и
    // самостоятелните прозорци запазват собствен транспорт и защитата при затваряне.
    let manager;
    if (embedded && options.owner && target?.connect) {
        hosted = true;
        manager = target.connect(options.owner, options.bucket, {changed, uploaded});
        hosted = !!manager;
        if (hosted) $('#uploadsTitle').append($('<div role="status">').text(messages.continues));
    }
    if (!hosted) {
        manager = filemanUploadManager(options, changed, attached);
        window.addEventListener('online', manager.online);
    }
    manager.ready.then(pending);

    function getFileName(name) {
        return limitLen(name, 32);
    }

    function showSelection() {
        const list = $('.uploaded-filenames').empty();
        for (const file of selected) {
            const remove = $('<a href="#">').append($('<img>').attr({src: options.cross, alt: messages.cancel}));
            remove.on('click', e => {
                e.preventDefault();
                selected.delete(file);
                showSelection();
            });
            list.append($('<span class="uploaded-file">').text(getFileName(file.name)).append(' ', remove));
        }
        button.toggleClass('hidden', !selected.size).toggleClass('only-one-file', !input.multiple);
        const tab = document.getElementById('uploadTabBtn');
        if (tab) tab.hidden = selected.size < 2;
        $(input).toggleClass('hidden-input', singleUpload || (!input.multiple && !!selected.size));
    }

    function select(files) {
        if (singleUpload || !files || !files.length) return;
        $('#add-success-info, #add-error-info').empty();
        if (!input.multiple) selected.clear();
        for (const file of files) {
            if (options.maxSize && file.size > options.maxSize) {
                $('#add-error-info').append($('<div class="upload-error">').text(messages.oversize + ' — ' + file.name));
            } else {
                selected.add(file);
            }
            if (!input.multiple) break;
        }
        showSelection();
    }

    input.addEventListener('change', () => {
        select(input.files);
        input.value = '';
    });
    $('#uploadBtn, #uploadTabBtn').on('click', event => {
        if (!selected.size) return;
        singleUpload = !input.multiple;
        manager.add(Array.from(selected), !!options.owner, event.currentTarget.id === 'uploadTabBtn');
        selected.clear();
        showSelection();
    });
    window.addEventListener('dragover', e => e.preventDefault());
    for (const type of ['paste', 'drop']) {
        window.addEventListener(type, e => {
            const data = e.clipboardData || e.dataTransfer;
            if (type === 'drop') e.preventDefault();
            if (!data || !data.files.length) return;
            e.preventDefault();
            select(data.files);
            button.trigger('click');
        });
    }
});
