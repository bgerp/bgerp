// В адреса на таба няма
// име на файл, идентификатор на качването или сесиен токен.
function filemanTransferLock(id) {
    return 'fileman-transfer-' + id;
}


function filemanTransferItem({data, file, options}) {
    const {url, app, owner, bucket, page, image, target, token, sharedGroup, error, timeoutText} = options;
    return {data, file, options: {app, owner, bucket, page, image, target, token, sharedGroup, error,
        timeoutText, url: new URL(url, location.href).href}};
}


// Предаваме наведнъж всички оригинали. Новият таб започва сесии една по една,
// дори ако първата страница вече е затворена. Връща само номерата за справка.
async function filemanChooseBatch(jobs) {
    await Promise.all(jobs.map(job => job.saved));
    const active = jobs.filter(job => !job.cancelled);
    if (!active.length) return;
    const first = active[0], {batch} = first.data;
    const group = {
        data: {key: batch, uploadId: batch, name: active.length + ' ' + first.options.large.files,
            size: first.data.bytes},
        batch: active.map(filemanTransferItem)
    };
    first.report('choosing');
    const choice = await filemanChooseUpload(group, first.options);
    if (choice === 'local') return;
    if (choice === 'cancel') {
        await Promise.all(active.map(job => job.command('cancel')));
        return;
    }

    const byKey = new Map(active.map(job => [job.data.key, job]));
    for (const job of active) {
        job.delegated = true;
        job.report('remote');
        job.stopTransfer = () => group.port.postMessage({action: 'cancel', key: job.data.key});
    }
    group.port.onmessage = ({data}) => {
        const job = byKey.get(data.key);
        if (!job || job.cancelled) return;
        if (data.cancelled) return job.command('cancel');
        if (data.uploadId) Object.assign(job.data, {uploadId: data.uploadId, sha256: data.sha256});
        job.percent = data.percent;
        job.report('remote');
    };
    await navigator.locks.request(filemanTransferLock(batch), {mode: 'shared'}, () => {});
    const records = await filemanUploadStore(first.options.app).list(first.options.owner);
    const latest = new Map(records.map(data => [data.key, data]));
    group.port.close();
    for (const job of active) {
        job.delegated = false;
        job.stopTransfer = null;
        if (job.cancelled) continue;
        const saved = latest.get(job.data.key);
        if (saved) job.data = saved;
        // Липсващ отговор не разрешава ново качване без проверка на сървъра.
        job.remoteFailed = !job.data.uploadId;
        job.report('queued');
    }
}


function filemanChooseUpload(job, options) {
    const text = options.large;
    // Изборът на таб трябва да е достъпен над отворения файлов диалог.
    const root = window.efFrameDialog?.root || document;
    const dialog = root.createElement('dialog');
    if (!dialog.showModal) return Promise.resolve('local');

    return new Promise(resolve => {
        dialog.className = 'fileman-large-upload';
        dialog.setAttribute('aria-label', job.batch ? text.batch : text.heading);
        function add(tag, value) {
            const node = root.createElement(tag);
            node.textContent = value;
            dialog.appendChild(node);
            return node;
        }
        add('h2', job.batch ? text.batch : text.heading);
        add('strong', job.data.name + ' · ' + filemanUploadSize(job.data.size));
        const info = add('p', text.hint);
        info.setAttribute('role', 'status');
        const local = add('button', text.local);
        const separate = add('button', text.tab);
        const cancel = add('button', text.cancel);
        local.autofocus = true;
        if (!navigator.locks || !window.MessageChannel || !options.owner) {
            separate.disabled = true;
            info.textContent = text.unavailable;
        }

        let child, timer, port;
        function clear() {
            clearTimeout(timer);
            window.removeEventListener('message', connect);
        }
        function failed() {
            clear();
            port?.close();
            child?.close();
            local.disabled = separate.disabled = false;
            info.textContent = text.blocked;
        }
        function finish(choice) {
            clear();
            window.removeEventListener('pagehide', remove);
            if (choice !== 'remote') {
                port?.close();
                child?.close();
            }
            job.stopTransfer = null;
            dialog.close();
            dialog.remove();
            resolve(choice);
        }
        function remove() {
            clear();
            dialog.remove();
        }
        function connect(event) {
            if (event.source !== child || event.origin !== location.origin ||
                event.data?.type !== 'fileman-transfer' || event.data.key !== job.data.key ||
                !event.ports?.[0]) return;
            window.removeEventListener('message', connect);
            port = event.ports[0];
            if (event.data.owner !== options.owner) return failed();
            port.onmessage = ({data}) => {
                if (data !== 'accepted') return failed();
                // Табът държи заключването и вече има собствен File. Едва тогава разрешаваме изпращането.
                job.port = port;
                port.onmessage = null;
                port.postMessage('start');
                finish('remote');
            };
            try {
                port.postMessage({id: job.data.uploadId, owner: options.owner,
                    batch: job.batch || [filemanTransferItem({...job, options})]});
            } catch (error) {
                failed();
            }
        }
        separate.onclick = () => {
            local.disabled = separate.disabled = true;
            info.textContent = text.opening;
            window.addEventListener('message', connect);
            try {
                const url = new URL(text.tabUrl, location.href);
                if (url.origin !== location.origin) return failed();
                url.hash = job.data.key;
                child = window.open(url.href, '_blank');
                if (!child) return failed();
                timer = setTimeout(failed, 20000);
            } catch (error) {
                failed();
            }
        };
        local.onclick = () => finish('local');
        cancel.onclick = job.stopTransfer = () => finish('cancel');
        dialog.oncancel = event => {
            event.preventDefault();
            finish('cancel');
        };
        dialog.onkeydown = event => {
            if (event.key === 'Escape') event.stopPropagation();
        };
        if (root !== document) window.addEventListener('pagehide', remove, {once: true});
        root.body.appendChild(dialog);
        dialog.showModal();
    });
}


// След F5 няма връзка с предишния прозорец. Изчакваме същото заключване,
// без да създаваме втора заявка за изпращане или да разчитаме на таймер във фонов таб.
async function filemanWaitForTab(job, progress) {
    const name = filemanTransferLock(job.data.uploadId);
    if (!job.port && await navigator.locks.request(name, {ifAvailable: true}, lock => !!lock)) return false;
    const controller = new AbortController();
    job.stopTransfer = () => {
        job.port?.postMessage('stop');
        controller.abort();
    };
    if (job.port) {
        job.port.onmessage = ({data}) => {
            if (data.cancelled) job.command('cancel');
            else if (Number.isFinite(data.percent) && data.percent >= 0 && data.percent <= 100) progress(data.percent);
        };
    }
    try {
        progress(job.percent || 0);
        await navigator.locks.request(name, {mode: 'shared', signal: controller.signal}, () => {});
    } finally {
        job.port?.close();
        job.port = job.stopTransfer = null;
    }
    return true;
}


// Един и същ мениджър и проверки на квотата в диалога, редактора и самостоятелния таб.
async function filemanReceiveBatch(items, port, root, settings) {
    const bar = root.querySelector('progress'), button = root.querySelector('button');
    const status = root.querySelector('[role=status]');
    let total = items.reduce((sum, item) => sum + item.file.size, 0);
    const jobs = new Map();
    let finished = 0, bytes = 0, current, started, initial;
    for (const {data, file, options} of items) {
        const manager = filemanUploadManager({...options, restore: false, transfer: true, large: null}, (job, state) => {
            if (job.cancelled) total -= file.size;
            const percent = state === 'complete' ? 100 : job.percent || 0;
            port.postMessage({key: data.key, uploadId: data.uploadId, sha256: data.sha256, percent, cancelled: job.cancelled});
            if (job !== current) return;
            bar.value = Math.floor(total ? (bytes + file.size * percent / 100) * 100 / total : 0);
            const label = state === 'waiting' || state === 'paused' ? settings[state] :
                percent === 99 ? settings.finishing : settings.sending;
            if (state === 'sending' && !started) { started = Date.now(); initial = bar.value; }
            const elapsed = Date.now() - started;
            const minutes = Math.ceil(elapsed * (100 - bar.value) / (bar.value - initial) / 60000);
            const eta = elapsed > 5000 && bar.value > initial && minutes > 0 ? ' · ' + settings.minutes.replace('%s', minutes) : '';
            const count = data.batch ? ' ' + (data.position + 1) + '/' + data.total : '';
            status.textContent = label + count + ' · ' + bar.value + '%' + eta;
            document.title = status.textContent;
        }, () => false);
        jobs.set(data.key, {manager, job: manager.adopt(data, file)});
    }
    port.onmessage = ({data}) => {
        if (data === 'stop') current?.command('cancel');
        if (data?.action === 'cancel') jobs.get(data.key)?.job.command('cancel');
    };
    button.disabled = false;
    button.onclick = () => {
        for (const {job} of jobs.values()) if (job.state !== 'complete') job.command('cancel');
    };
    for (const {manager, job} of jobs.values()) {
        if (job.cancelled) continue;
        current = job;
        root.querySelector('strong').textContent = job.data.name;
        await manager.run(job);
        if (job.state === 'complete') {
            finished++;
            bytes += job.data.size;
        }
    }
    filemanUploadCenter.release?.([...jobs.values()].map(item => item.job));
    if ([...jobs.values()].some(item => item.job.cancelled)) return 'cancelled';
    return finished === jobs.size;
}


// Този код работи изцяло в отделния таб. Изчезването на родителя не прекъсва транспорта.
function filemanTransferPage(settings) {
    const root = document.querySelector('.fileman-transfer');
    const status = root.querySelector('[role=status]');
    const bar = root.querySelector('progress');
    const button = root.querySelector('button');
    const key = location.hash.slice(1);
    let port;
    const leaving = event => {
        event.preventDefault();
        event.returnValue = '';
    };
    function finish(ok) {
        window.removeEventListener('beforeunload', leaving);
        port?.close();
        status.textContent = ok === 'cancelled' ? settings.cancelled : ok ? settings.done : settings.error;
        if (ok === true) bar.value = 100;
        button.textContent = settings.close;
        button.disabled = false;
        button.onclick = () => window.close();
    }
    if (!window.opener || !window.MessageChannel || !navigator.locks || !/^[a-f0-9]{32}$/.test(key)) return finish(false);
    const channel = new MessageChannel();
    port = channel.port1;
    const timeout = setTimeout(() => finish(false), 25000);
    port.onmessage = async ({data}) => {
        clearTimeout(timeout);
        port.onmessage = null;
        let done = false;
        try {
            if (data.owner !== settings.owner || !/^[a-f0-9]{32}$/.test(data.id)) return;
            if (!Array.isArray(data.batch) || !data.batch.length ||
                !data.batch.every(item => item.options.owner === settings.owner && item.data.owner === settings.owner &&
                    item.options.app === settings.app && item.file instanceof File &&
                    item.data.size === item.file.size && /^[a-f0-9]{32}$/.test(item.data.key) &&
                    (item.data.batch ? item.data.batch === key && key === data.id :
                        data.batch.length === 1 && item.data.key === key && item.data.uploadId === data.id) &&
                    new URL(item.options.url).origin === location.origin)) return;
            await navigator.locks.request(filemanTransferLock(data.id), {ifAvailable: true}, async lock => {
                if (!lock) return;
                const start = await new Promise(resolve => {
                    const timer = setTimeout(() => resolve(false), 25000);
                    port.onmessage = event => {
                        clearTimeout(timer);
                        resolve(event.data === 'start');
                    };
                    port.postMessage('accepted');
                });
                if (!start) return;
                window.addEventListener('beforeunload', leaving);
                done = await filemanReceiveBatch(data.batch, port, root, settings);
            });
        } catch (error) {
            done = false;
        } finally {
            if (!done) port.postMessage('failed');
            finish(done);
            document.title = status.textContent;
        }
    };
    window.opener.postMessage({type: 'fileman-transfer', key, owner: settings.owner}, location.origin, [channel.port2]);
}
