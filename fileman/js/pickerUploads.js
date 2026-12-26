// Опашката принадлежи на полето или на бутона за качване. Рамката е временен изглед.
// Тя не предоставя адреси за качване или функция за запис в полето.
function filemanPickerUploads(target, options, panel) {
    const {field, callback} = target;
    const form = field?.form;
    const jobs = new Map();
    const rich = field?.tagName === 'TEXTAREA';
    let view, anchor, ready = false;

    function current() {
        if (view && !view.valid()) view = null;
        return view;
    }

    function changed(job, state, detail) {
        let row = jobs.get(job);
        if (state === 'removed') {
            jobs.delete(job);
            panel.changed(job, state);
            row?.release?.();
            if (!jobs.size) window.removeEventListener('online', online);
            return;
        }
        if (!row) {
            row = {anchor: job.live ? anchor : null};
            jobs.set(job, row);
            window.addEventListener('online', online);
            if (form && target.valid() && (job.live || job.data.page === options.page)) {
                row.release = filemanGuardForm(form, {
                    hosted: manager.hosted,
                    get busy() { return job.busy || job.state === 'queued'; },
                    get remote() { return job.state === 'remote'; },
                    wait() { if (!current()) window.filemanUploadCenter?.show?.(); },
                    skip() { manager.cancel(job); }
                }, options);
            }
        }
        // При AJAX подмяна запазваме готовия резултат за изрично прикачване от новата форма.
        if (state === 'complete' && !target.valid()) {
            jobs.delete(job);
            panel.changed(job, 'removed');
            row.release?.();
            if (!jobs.size) window.removeEventListener('online', online);
            return;
        }
        panel.changed(job, state, detail);
    }

    // Вмъкнатото от нас не е редакция на потребителя. Следващите избори остават след него.
    function moveAnchors(done, before, start, end) {
        const shift = field.value.length - before.length;
        const move = place => place < start ? place : Math.max(place, end) + shift;
        for (const other of new Set(Array.from(jobs.values(), row => row.anchor))) {
            if (!other || other === done || other.value !== before) continue;
            other.value = field.value;
            other.position = {start: move(other.position.start), end: move(other.position.end)};
        }
    }

    function attached(job, result) {
        if (!target.valid()) return false;
        const name = result.storedName || result.fileName;
        const active = current();
        if (options.uploadOnly) {
            const action = (active || target).attach(result.fh, name);
            if (action) panel.uploaded(job, result, action);
            return !!action;
        }
        const before = field.value;
        if (!job.live && rich && before.includes('[file=' + result.fh + ']')) return true;
        const saved = jobs.get(job)?.anchor;
        // Не презаписваме редакции или нов единичен избор, направени през това време.
        if (saved && !job.explicitAttach && (rich || !options.multiple) && before !== saved.value) return false;
        let position;
        const group = job.explicitAttach ? active?.group : saved?.group;
        if (group) {
            position = group.position();
        } else if (rich && (!active || saved && !job.explicitAttach)) {
            const start = field.selectionStart;
            position = saved && !job.explicitAttach ? saved.position : {start, end: start};
        }
        // Функцията за вмъкване променя подадената позиция.
        const {start, end} = position || {start: field.selectionStart, end: field.selectionEnd};
        const insert = pos => (active || target).attach(result.fh, name, pos);
        const action = group ? group.append(insert, result.fh, {size: job.data.size, url: result.url}) : insert(position);
        if (!action) return false;
        if (rich) moveAnchors(saved, before, start, end);
        if (saved) {
            saved.value = field.value;
            if (rich && !position) saved.position = {start: field.selectionStart, end: field.selectionEnd};
        }
        window.filemanUploadCenter?.offer?.(field, job.data, result, before, callback);
        const inserted = rich && !group ? {
            start, text: field.value.slice(start, end + field.value.length - before.length), length: field.value.length
        } : null;
        panel.uploaded(job, result, action, inserted);
        return true;
    }

    // Изборът от „Последни“ също не е редакция на текста.
    function choose(insert, position) {
        const before = field.value;
        const {start, end} = position || {start: field.selectionStart, end: field.selectionEnd};
        const action = insert();
        if (action && rich) moveAnchors(null, before, start, end);
        return action;
    }

    function online() {
        manager.online();
    }

    const recovering = options.onlyPage || history.state?.filemanPicker;
    const manager = filemanFormUploadManager({...options, hasTarget: target.valid}, changed, attached);
    const release = recovering && form ? filemanGuardForm(form, {busy: true, hosted: manager.hosted, wait() {}}, options) : null;
    manager.ready.finally(() => {
        ready = true;
        release?.();
    });

    function connect(next) {
        view = next;
        return {
            ready: manager.ready,
            add(files, copy) {
                if (current() !== next || !target.valid()) return;
                if (field) anchor = {value: field.value, group: next.group,
                    position: next.group ? next.group.position() : {start: field.selectionStart, end: field.selectionEnd}};
                const pending = manager.add(files, copy);
                anchor = null;
                return pending;
            },
            disconnect() {
                if (view === next) view = null;
            }
        };
    }

    return {connect, choose, valid: target.valid, page: options.page, idle: () => ready && !current() && !jobs.size};
}
