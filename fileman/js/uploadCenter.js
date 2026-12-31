// Списъкът се възстановява от IndexedDB. Между табовете обменяме само състояние
// и команди по случаен ключ. Изборът и прикачването принадлежат на живата форма.
function filemanUploadCenter(text) {
    if (filemanUploadCenter.changed) return;
    const shared = filemanUploadHost(text)?.filemanUploadCenter;
    if (shared) {
        // Панелът споделя индикатора и транспорта. Забравяме само връзките с полетата му.
        window.filemanUploadCenter = shared;
        window.addEventListener('pagehide', event => {
            if (!event.persisted) shared.release([], document);
        });
        return;
    }
    const busName = 'fileman-' + text.app + '-' + text.owner;
    filemanUploadCenter.scope = busName;
    filemanUploadCenter.partHashing = text.partHashing;
    const store = filemanUploadStore(text.app);
    const jobs = new Map(), rows = new Map(), remote = new Map();
    const progressViews = new Map();
    // Кога е приключил файлът, за да не го върне по-рано започнало четене на списъка.
    const ended = new Map();
    let changes = 0;
    const recent = filemanRecentUploads(text, () => {
        if (list) list.shape = null;
        drawSoon();
    }, data => {
        rows.delete(data.key);
        send({action: 'change', key: data.key, row: null});
        store.settle(data, false);
    });
    filemanUploadCenter.offer = recent.offer;
    filemanUploadCenter.deletion = recent.deletion;
    filemanUploadCenter.detach = (field, key) => {
        const item = recent.items.get(key);
        if (!item || item.field !== field) return false;
        recent.detach(item);
        return true;
    };
    const sender = filemanUploadKey();
    let channel, badge, dialog, list, drawTimer, refreshTimer;
    try {
        channel = new BroadcastChannel(busName);
        channel.onmessage = event => receive(event.data);
    } catch (e) {
        window.addEventListener('storage', event => {
            if (event.key === busName && event.newValue) receive(JSON.parse(event.newValue));
        });
    }

    function send(message) {
        message.sender = sender;
        if (channel) channel.postMessage(message);
        else {
            try {
                localStorage.setItem(busName, JSON.stringify(message));
                localStorage.removeItem(busName);
            } catch (e) {}
        }
    }

    function receive(message) {
        if (!message || message.sender === sender) return;
        const {key, action, row} = message;
        if (action === 'sync') {
            for (const job of jobs.values()) publish(job);
        } else if (action === 'leave') {
            for (const [id, source] of remote) if (source === message.sender) remote.delete(id);
            refreshSoon();
        } else if (action === 'change') {
            if (jobs.has(key) && !['busy', 'remote'].includes(jobs.get(key).state)) return;
            ended.set(key, ++changes);
            if (row) {
                remote.set(key, message.sender);
                rows.set(key, row);
            } else {
                remote.delete(key);
                rows.delete(key);
            }
            drawSoon();
        } else if (message.to === sender && ['pause', 'resume', 'cancel', 'retry'].includes(action)) {
            const job = jobs.get(key);
            if (job) job.command(action);
            else send({action: 'leave'});
        }
    }

    function label(name, panelTitle) {
        return panelTitle ? panelTitle + ' · ' + name : name;
    }

    function publish(job) {
        const {key, batch, created, position, size, total, bytes} = job.data;
        if (job.state === 'busy' || job.state === 'remote') return;
        const name = label(job.data.name, job.panelTitle);
        const row = !job.cancelled || (batch && job.acknowledged) ?
            {key, batch, created, position, size, name, total, bytes,
                state: job.acknowledged ? 'done' : job.state, percent: job.percent || 0} : null;
        if (job.cancelled) ended.set(key, ++changes);
        remote.delete(key);
        if (row) rows.set(key, row);
        else rows.delete(key);
        send({action: 'change', key, row});
    }

    filemanUploadCenter.inUse = key => jobs.has(key) || remote.has(key);
    filemanUploadCenter.owns = key => jobs.has(key);
    filemanUploadCenter.show = () => {
        if (!document.querySelector('dialog[open]')) {
            draw();
            if (badge && !badge.hidden) showCenter();
        }
    };
    filemanUploadCenter.release = (released, leaving) => {
        if (leaving) {
            for (const item of recent.items.values()) {
                if (item.field.ownerDocument === leaving) recent.dismiss(item);
            }
        }
        let changed = false;
        for (const job of released) {
            if (jobs.get(job.data.key) !== job) continue;
            jobs.delete(job.data.key);
            changed = true;
        }
        if (!changed) return;
        send({action: 'leave'});
        for (const job of jobs.values()) publish(job);
        refreshSoon();
    };

    filemanUploadCenter.changed = job => {
        if (job.data.owner !== text.owner) return;
        const key = job.data.key;
        if (job.cancelled) jobs.delete(key);
        else jobs.set(key, job);
        const stamp = [job.state, job.percent, job.data.batch, job.cancelled].join('/');
        if (job.lastReport === stamp) return;
        job.lastReport = stamp;
        publish(job);
        drawSoon();
    };

    function refreshSoon() {
        clearTimeout(refreshTimer);
        refreshTimer = setTimeout(refresh, 150);
    }

    async function refresh() {
        const started = changes;
        const local = await store.list(text.owner);
        const keys = new Set(local.map(data => data.key));
        const active = filemanUploadCenter.inUse;
        for (const key of rows.keys()) if (!keys.has(key) && !active(key)) rows.delete(key);
        for (const data of local) {
            if (active(data.key) || data.cleanup === 'ack' || ended.get(data.key) > started) continue;
            const state = data.cleanup ? 'cleanup' : data.delivered ? 'done' : data.complete ? 'complete' :
                data.paused ? 'paused' : 'interrupted';
            rows.set(data.key, {...data, state});
            if (data.cleanup === 'discard') discard(data);
        }
        drawSoon();
    }

    // Когато страницата вече я няма, отказваме по номер на текущия потребител.
    async function discard(data) {
        if (data.uploadId) {
            data.cleanup = 'discard';
            await store.save(data);
            await store.removeCopy(data.key);
            try {
                const response = await fetch(text.url, {method: 'POST', mode: 'same-origin', redirect: 'error',
                    headers: {'Content-Type': 'application/json', 'X-Fileman-Discard': text.token},
                    body: JSON.stringify({uploadId: data.uploadId})});
                const result = await response.json();
                if (!result.ok && !result.expired && !result.undone) return;
            } catch (e) {
                return;
            }
        }
        await store.settle(data, false);
        ended.set(data.key, ++changes);
        rows.delete(data.key);
        send({action: 'change', key: data.key, row: null});
        drawSoon();
    }

    async function command(selected, action) {
        if (action === 'cancel' && !window.confirm(text.confirm)) return;
        const inactive = [];
        for (const {key} of selected) {
            const job = jobs.get(key);
            if (remote.has(key)) send({action, key, to: remote.get(key)});
            else if (job) job.command(action);
            else if (action === 'cancel') {
                const data = rows.get(key);
                if (data?.owner === text.owner) {
                    data.state = 'cleanup';
                    drawSoon();
                    inactive.push(data);
                }
            }
        }
        for (const data of inactive) await discard(data);
    }

    function node(parent, tag, content, cls) {
        const el = document.createElement(tag);
        if (cls) el.className = cls;
        if (content) el.textContent = content;
        parent.appendChild(el);
        return el;
    }
    function button(parent, label, fn) {
        const el = node(parent, 'button', label);
        el.type = 'button';
        el.onclick = fn;
        return el;
    }

    function showCenter(field) {
        list.shape = null;
        const markers = [];
        for (const item of recent.items.values()) {
            if (!item.field.isConnected || item.field.form !== item.form || item.expires <= Date.now() ||
                (!item.attached() && !item.undo)) recent.dismiss(item);
            else if (item.field === field && item.attached()) markers.push(item.marker);
        }
        if (!rows.size && markers.length && field.tagName === 'TEXTAREA' &&
            field.ownerDocument.defaultView?.filemanPicker?.openRecent(field, markers)) return;
        if (!dialog.open) {
            if (dialog.showModal) dialog.showModal();
            else dialog.setAttribute('open', '');
        }
        draw();
    }

    function setup() {
        // При натискане браузърът премества фокуса върху индикатора преди click.
        function activeField() {
            const active = document.activeElement;
            return active?.matches('iframe[data-dialog-host="parent"]') ? active.contentDocument?.activeElement : active;
        }
        let editor;
        badge = button(document.body, '', () => {
            showCenter(editor || activeField());
            editor = null;
        });
        badge.onpointerdown = () => { editor = activeField(); };
        badge.onpointercancel = badge.onblur = () => { editor = null; };
        badge.className = 'fm-upload-badge';
        dialog = node(document.body, 'dialog', '', 'fm-upload-center');
        dialog.onkeydown = event => {
            if (event.key === 'Escape') event.stopPropagation();
        };
        dialog.setAttribute('aria-label', text.title);
        const header = node(dialog, 'header');
        node(header, 'strong', text.title);
        button(header, '×', close).setAttribute('aria-label', text.close);
        list = node(dialog, 'div', '', 'fm-upload-list');
    }
    function close() {
        if (dialog?.close) dialog.close();
        else dialog?.removeAttribute('open');
    }

    function pick(items) {
        const picker = document.createElement('input');
        picker.type = 'file';
        picker.multiple = true;
        picker.onchange = async () => {
            const matches = await filemanMatchOriginals(items, picker.files);
            const matched = new Set(matches.map(([job]) => job));
            for (const job of items) if (!matched.has(job)) job.report('mismatch');
            for (const [job, file] of matches) await job.command('select', file);
        };
        picker.click();
    }

    function drawSoon() {
        if (!drawTimer) drawTimer = setTimeout(draw, 100);
    }

    function draw() {
        drawTimer = null;
        const groups = new Map();
        for (const row of rows.values()) {
            const key = row.batch || row.key;
            if (!groups.has(key)) groups.set(key, []);
            groups.get(key).push(row);
        }
        const all = [];
        for (const [id, group] of groups) {
            if (group.every(row => row.state === 'done')) {
                groups.delete(id);
                for (const row of group) {
                    rows.delete(row.key);
                    remote.delete(row.key);
                }
            } else all.push(...group);
        }
        if (!all.length && !recent.items.size) {
            if (badge) badge.hidden = true;
            close();
            if (list) {
                list.replaceChildren();
                list.shape = '';
                progressViews.clear();
            }
            return;
        }
        if (!badge) setup();
        const summary = filemanUploadSummary(all);
        badge.hidden = false;
        badge.textContent = all.length ? '↑ ' + text.title + ' ' + summary.count + ' · ' + summary.percent + '%' :
            '✓ ' + text.recent + ' (' + recent.items.size + ')';
        badge.style.setProperty('--fm-percent', summary.percent + '%');
        if (!dialog.hasAttribute('open')) return;
        // По време на изпращане пазим бутоните на място и обновяваме само числата.
        const shape = recent.items.size + '/' + all.map(row => [row.key, row.state, jobs.has(row.key), remote.has(row.key)].join(':')).join('|');
        if (list.shape === shape) {
            for (const [id, group] of groups) progressViews.get(id)?.(group);
            return;
        }
        list.shape = shape;
        progressViews.clear();
        const focused = document.activeElement;
        const index = Array.from(list.querySelectorAll('button')).indexOf(focused);
        const scroll = list.scrollTop;
        list.replaceChildren();
        for (const [id, group] of groups) renderGroup(id, group.sort(filemanUploadOrder));
        if (recent.items.size) renderRecent();
        list.scrollTop = scroll;
        if (index >= 0) list.querySelectorAll('button')[index]?.focus({preventScroll: true});
    }

    function renderRecent() {
        const section = node(list, 'section');
        node(section, 'strong', text.recent);
        node(section, 'small', text.undoHint);
        for (const item of recent.items.values()) {
            const row = node(section, 'div', '', 'fm-upload-recent');
            const title = node(row, 'div', '', 'fm-upload-item');
            const name = label(item.name, item.field.ownerDocument.defaultView?.frameElement?.title);
            node(title, 'span', name).title = name;
            const dismiss = button(title, '×', () => recent.dismiss(item));
            dismiss.setAttribute('aria-label', text.dismiss + ' ' + name);
            dismiss.disabled = item.busy;
            const actions = node(row, 'div', '', 'fm-upload-actions');
            if (item.attached()) button(actions, text.detach, () => recent.detach(item)).disabled = item.busy;
            if (item.undo) {
                const undo = button(actions, item.busy ? '…' : text.undo, () => recent.undo(item));
                undo.className = 'fm-upload-delete';
                undo.disabled = item.busy;
            }
            if (item.error) node(row, 'small', item.error).setAttribute('role', 'alert');
        }
    }

    function renderGroup(id, group) {
        const section = node(list, 'section');
        const pending = group.filter(row => row.state !== 'done');
        const active = pending.filter(row => filemanUploadCenter.inUse(row.key));
        const local = pending.map(row => jobs.get(row.key)).filter(job => job && !job.options.transfer);
        const heading = node(section, 'strong'), percentages = new Map();
        const bar = node(section, 'progress');
        bar.max = 100;
        function paint(items) {
            const summary = filemanUploadSummary(items);
            heading.textContent = summary.count + ' · ' + summary.percent + '% · ' + summary.size;
            bar.value = summary.percent;
            for (const row of items) {
                if (percentages.has(row.key)) percentages.get(row.key).textContent = row.percent + '%';
            }
        }
        progressViews.set(id, paint);
        const actions = node(section, 'div', '', 'fm-upload-actions');
        const running = active.filter(row => ['queued','checking','copying','sending','waiting','retrying'].includes(row.state));
        const paused = active.filter(row => row.state === 'paused');
        const failed = active.filter(row => row.state === 'error' || row.state === 'interrupted');
        const missing = local.filter(job => ['select','mismatch'].includes(job.state));
        const complete = local.filter(job => job.state === 'complete');
        if (running.length) button(actions, text.pause, () => command(running, 'pause'));
        if (paused.length) button(actions, text.resume, () => command(paused, 'resume'));
        if (failed.length) button(actions, text.retry, () => command(failed, 'retry'));
        if (missing.length) button(actions, text.choose, () => pick(missing));
        if (complete.length && complete.every(job => job.options.multiple !== false)) button(actions, text.attach, async () => {
            for (const job of complete) await job.command('attach');
        });
        const unfinished = pending.filter(row => row.state !== 'complete' && row.state !== 'cleanup');
        if (group.length > 1 && unfinished.length) button(actions, text.stop, () => command(unfinished, 'cancel'));
        if (!local.length && pending.every(row => row.state === 'complete')) {
            node(section, 'small', text.available);
        } else if (unfinished.some(row => !filemanUploadCenter.inUse(row.key))) {
            node(section, 'small', text.return);
        }
        for (const row of group) {
            const item = node(section, 'div', '', 'fm-upload-item');
            node(item, 'span', row.name).title = row.name;
            const state = row.state;
            if (state === 'sending') percentages.set(row.key, node(item, 'span'));
            else node(item, 'span', state === 'done' ? '✓' : text[state] || text.queued);
            const ready = jobs.get(row.key);
            if (state === 'complete' && ready?.options.multiple === false && !ready.options.transfer) {
                button(item, text.attachOne, () => ready.command('attach')).className = 'fm-upload-attach';
            }
            if (!['done','cleanup'].includes(state)) {
                button(item, '×', () => command([row], 'cancel')).setAttribute('aria-label', text.cancel + ' ' + row.name);
            }
        }
        paint(group);
    }

    if (text.resumeUrl && window === window.top) {
        filemanUploadCenter.navigation = filemanUploadNavigation(text, store, jobs, filemanUploadCenter.inUse);
    }
    window.addEventListener('pagehide', () => send({action: 'leave'}));
    window.addEventListener('pageshow', event => { if (event.persisted) { send({action: 'sync'}); refresh(); } });
    window.addEventListener('online', () => {
        for (const job of jobs.values()) {
            if (job.state === 'interrupted' && !job.hasTarget()) job.command('retry');
        }
        refresh();
    });
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            send({action: 'sync'});
            refresh();
        }
    });
    send({action: 'sync'});
    refresh();
}


// Само при напускане предаваме номерата на незавършените задачи на следващата
// страница в този таб. Нито адреси, нито сесийни токени се записват в браузъра.
function filemanUploadNavigation(text, store, jobs, inUse) {
    const key = 'fileman-next-' + text.app;
    const pages = new Set(), preparing = new WeakSet();
    let leaving = false, recovering = false;

    function take() {
        try {
            const previous = JSON.parse(sessionStorage.getItem(key));
            sessionStorage.removeItem(key);
            return new Map(previous?.owner === text.owner ? previous.entries : []);
        } catch (e) {
            // При забранено sessionStorage остава възстановяването от самата форма.
        }
    }

    let pending = take();
    if (!pending) return;

    function prepare(options, request) {
        if (options.continuation || preparing.has(options)) return;
        preparing.add(options);
        request().then(result => {
            if (result?.ok && result.continuation) options.continuation = result.continuation;
        }).catch(() => {}).finally(() => preparing.delete(options));
    }

    window.addEventListener('pagehide', event => {
        leaving = true;
        const entries = new Map(pending);
        for (const [id, job] of jobs) {
            const {data, options, state} = job;
            if (!options.continuation || data.cleanup || data.delivered || data.complete || job.cancelled ||
                ['expired', 'error', 'busy', 'remote'].includes(state)) continue;
            entries.set(id, options.continuation);
            if (event.persisted) {
                job.suspend();
                jobs.delete(id);
            }
        }
        try {
            if (entries.size) sessionStorage.setItem(key, JSON.stringify({owner: text.owner, entries: [...entries]}));
            else sessionStorage.removeItem(key);
        } catch (e) {}
    });

    window.addEventListener('pageshow', event => {
        if (!event.persisted) return;
        pages.clear();
        leaving = false;
        pending = take() || new Map();
        recover();
    });

    async function destination(continuation) {
        try {
            const response = await fetch(text.resumeUrl, {method: 'POST', mode: 'same-origin', redirect: 'error',
                headers: {'Content-Type': 'application/json', 'X-Fileman-Resume': text.resumeToken},
                body: JSON.stringify({continuation})});
            if (response.ok) return await response.json();
        } catch (e) {}
    }

    async function remaining() {
        const records = await store.list(text.owner);
        const tasks = records.filter(data => pending.has(data.key) && data.owner === text.owner &&
            !data.complete && !data.delivered && !data.cleanup && !pages.has(data.page) && !inUse(data.key));
        const keys = new Set(tasks.map(data => data.key));
        for (const id of pending.keys()) if (!keys.has(id)) pending.delete(id);
        return tasks;
    }

    async function recover() {
        if (leaving || recovering || !pending.size) return;
        recovering = true;
        try {
            // При F5 формата и RichEdit възстановяват собствената опашка с новите си адреси.
            const destinations = new Map();
            for (const data of await remaining()) {
                const id = pending.get(data.key);
                if (!destinations.has(id)) destinations.set(id, destination(id));
            }
            if (!destinations.size) return;
            await Promise.all(destinations.values());

            // В друг таб или от самия индикатор междувременно може да има отказ или пауза.
            const managers = new Map();
            for (const data of await remaining()) {
                const id = pending.get(data.key);
                const config = await destinations.get(id);
                if (leaving || !config) continue;
                pending.delete(data.key);
                const bucket = config.target ? 'richtext|' + config.target : config.bucket;
                if (!config.ok || bucket !== data.bucket) continue;
                if (!managers.has(id)) {
                    managers.set(id, filemanUploadManager({...config, app: text.app, owner: text.owner,
                        bucket, error: text.error, continuation: id, detached: true}));
                }
                const manager = managers.get(id);
                const job = manager.adopt(data);
                if (!data.paused) manager.run(job);
            }
        } finally {
            recovering = false;
        }
    }

    // Изчакваме инициализацията на всички полета, включително вградения редактор.
    if (document.readyState === 'complete') recover();
    else window.addEventListener('load', recover, {once: true});
    window.addEventListener('online', recover);
    return {claim: page => pages.add(page), prepare};
}


// Разписките остават само в паметта на страницата със съответното поле.
// Не се пренасят с опашката, между табове или към друга форма при презареждане.
function filemanRecentUploads(text, changed, removed) {
    const items = new Map();

    function dismiss(item) {
        if (item.busy || !items.delete(item.data.key)) return;
        clearTimeout(item.timer);
        item.form?.removeEventListener('submit', item.submitted);
        changed();
    }

    function offer(field, data, result, previous, callback, inserted, gallery) {
        const {key, owner, batch, uploadId} = data;
        const {fh, title} = result;
        const rich = field.tagName === 'TEXTAREA';
        const image = rich && !fh && typeof title === 'string' && /^[^\[\]\r\n]{1,128}$/u.test(title);
        if (owner !== text.owner || !text.undoUrl || !uploadId || items.has(key) ||
            !image && !/^[a-z0-9]{4,32}$/i.test(fh || '')) return;
        const undo = !image && result.undo;
        const form = field.form;
        const name = result.storedName || result.fileName || data.name;
        const input = /^(placeFile_)?setInputFile(.+)$/.exec(callback);
        let marker;
        if (rich) {
            marker = image ? '[img=#' + title + ']' : filemanAttachmentMarker(field, fh);
            if (!marker || previous.includes(image ? marker : '[file=' + fh + ']')) return;
        } else if (!input || previous.split(',').includes(fh) || field.id !== input[2] + '_id') return;

        const attached = () => rich ? field.value.includes(marker) : field.value.split(',').includes(fh);
        if (!attached()) return;
        const lifetime = undo ? Math.min(300000, undo.seconds * 1000) : 300000;
        if (!(lifetime > 0)) return;
        const item = {data: {key, batch, owner}, field, form, name, fh, marker, attached, uploadId,
            undo: undo?.token, gallery: image && gallery ? gallery : null, busy: false, expires: Date.now() + lifetime};
        item.remove = () => {
            if (!attached() || !field.isConnected || field.form !== form) return;
            if (rich) return filemanRemoveMarker(field, marker, inserted);
            const doc = field.ownerDocument || document;
            if (doc.getElementById(field.id) !== field) return;
            const win = doc.defaultView || window;
            if (input[1]) win.unsetOneFile(input[2], fh);
            else win.unsetInputFile(input[2]);
            field.dispatchEvent(new Event('input', {bubbles: true}));
        };
        item.submitted = event => {
            if (!event.defaultPrevented && !form.deferRichtextRefresh) dismiss(item);
        };
        form?.addEventListener('submit', item.submitted);
        item.timer = setTimeout(() => dismiss(item), lifetime);
        items.set(key, item);
        changed();
    }

    function valid(item) {
        const {field, form} = item;
        return items.get(item.data.key) === item && item.expires > Date.now() && !item.busy && field.isConnected && field.form === form &&
            !field.readOnly && !field.disabled && !form?.inert;
    }

    function detach(item) {
        if (!valid(item)) return;
        item.remove();
        removed(item.data);
        dismiss(item);
    }

    // Включваме незаписаните копия в другите полета на страницата.
    function referenced(item) {
        const ref = item.fh && new RegExp('\\[file=' + item.fh + '(?:-\\d+)?\\]', 'ig');
        const docs = [document];
        for (const panel of document.querySelectorAll('iframe[data-dialog-host="parent"]')) {
            if (panel.contentDocument) docs.push(panel.contentDocument);
        }
        for (const doc of docs) {
            for (const field of doc.querySelectorAll('textarea,input[type=hidden]')) {
                // Старият autosize използва скрито копие на последния редактор за измерване.
                if (!field.form && !field.name && field.matches?.('body > textarea.autosizejs[tabindex="-1"]')) continue;
                const count = !ref ? field.value.toLowerCase().split(item.marker.toLowerCase()).length - 1 :
                    field.tagName === 'TEXTAREA' ? (field.value.match(ref) || []).length :
                    field.value.split(',').filter(value => value === item.fh).length;
                if (count > (field === item.field && item.attached() ? 1 : 0)) return true;
            }
        }
        return false;
    }

    // Диалогът получава команда за конкретния избор, без адреси и разписки.
    // При смесване със стари файлове остава само безопасното махане от текста.
    function deletion(field, markers) {
        if (!markers.length || new Set(markers).size !== markers.length) return;
        const byMarker = new Map();
        for (const item of items.values()) {
            if (item.field === field && item.marker) byMarker.set(item.marker, item);
        }
        const selected = markers.map(marker => byMarker.get(marker));
        const allowed = item => item && valid(item) && item.attached() && (item.undo || item.gallery?.available());
        if (!selected.every(allowed) || markers.some(marker => field.value.indexOf(marker) !== field.value.lastIndexOf(marker))) return;
        const many = selected.length > 1, image = selected[0].gallery;
        return {
            label: many ? text.deleteMany + ' (' + selected.length + ')' : image ? text.deleteImage : text.undo,
            expires: Math.min(...selected.map(item => item.gallery?.expires || item.expires)),
            async run(current, apply) {
                if (!current() || !selected.every(allowed) || selected.some(referenced)) return text.undoBlocked;
                const question = many ? text.confirmMany : image ? text.confirmImage : text.confirmUndo;
                if (!window.confirm(question + '\n\n' + selected.map(item => item.name).join('\n'))) return;
                // Всяко изтриване има собствено потвърждение от сървъра. При отказ
                // спираме с останалите редове непокътнати и показваме името на файла.
                for (const [index, item] of selected.entries()) {
                    if (!current() || !allowed(item)) return item.name + ' — ' + text.undoBlocked;
                    const ok = await undo(item, remove => apply(index, remove));
                    if (!ok) return item.name + ' — ' + (item.error || text.undoBlocked);
                }
            }
        };
    }

    async function undo(item, apply) {
        if (!valid(item) || !(item.undo || item.gallery?.available())) return;
        if (referenced(item)) {
            item.error = text.undoBlocked;
            return changed();
        }
        if (!apply && !window.confirm(text.confirmUndo + '\n\n' + item.name)) return;
        item.busy = true;
        item.error = '';
        changed();
        const release = filemanGuardForm(item.form, {busy: true, wait() {}}, text);
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 15000);
        try {
            if (item.gallery) {
                if (!await item.gallery.remove(controller.signal)) {
                    item.error = text.undoUnknown;
                    return false;
                }
            } else {
                const response = await fetch(text.undoUrl, {method: 'POST', mode: 'same-origin', redirect: 'error',
                    headers: {'Content-Type': 'application/json', 'X-Fileman-Undo': item.undo},
                    body: JSON.stringify({uploadId: item.uploadId}), signal: controller.signal});
                if (!response.ok) throw new Error();
                if ((await response.json()).ok !== true) {
                    item.error = text.undoBlocked;
                    item.undo = null;
                    return false;
                }
            }
            if (apply) apply(item.remove);
            else item.remove();
            removed(item.data);
            return true;
        } catch (e) {
            item.error = text.undoUnknown;
        } finally {
            clearTimeout(timeout);
            item.busy = false;
            if (!item.error || item.expires <= Date.now()) dismiss(item);
            else changed();
            release();
        }
    }
    return {items, offer, dismiss, detach, undo, deletion};
}


function filemanUploadSummary(rows) {
    let count = 0, bytes = 0, sent = 0;
    for (const row of rows) {
        const complete = row.state === 'complete' || row.state === 'done';
        if (complete) count++;
        bytes += row.size;
        sent += complete ? row.size : row.size * (row.percent || 0) / 100;
    }
    return {count: count + '/' + rows.length, size: filemanUploadSize(sent) + ' / ' + filemanUploadSize(bytes),
        percent: count === rows.length ? 100 : Math.min(99, Math.floor(bytes ? sent * 100 / bytes : 0))};
}
