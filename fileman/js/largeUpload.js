// Приема качвания само от страници, отворени преди премахването на избора на таб.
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
