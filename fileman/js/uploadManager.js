// Използва се и от файловия диалог, когато полето е в отварящия прозорец.
function filemanGuardForm(form, job, messages) {
    if (!form) return () => {};
    if (!form.deferRichtextRefresh) {
        const win = form.ownerDocument?.defaultView || window;
        const jobs = new Set(), removed = new Set();
        let refresh = false;
        const defer = fields => {
            refresh = true;
            for (const name of fields || []) removed.add(name);
            for (const current of jobs) current.wait();
        };
        function submit(event) {
            if (![...jobs].some(current => current.busy) && (win.confirm || confirm).call(win, messages.incomplete)) {
                for (const current of jobs) current.skip();
                if (!refresh) return;
            }
            event.preventDefault();
            event.stopImmediatePropagation();
            for (const current of jobs) current.wait();
        }
        function leaving(event) {
            if ([...jobs].every(current => current.remote || current.hosted || current.canLeave)) return;
            event.preventDefault();
            event.returnValue = '';
        }
        form.addEventListener('submit', submit, {capture: true});
        win.addEventListener('beforeunload', leaving);
        form.deferRichtextRefresh = defer;
        defer.jobs = jobs;
        defer.finish = current => {
            if (!jobs.delete(current) || jobs.size) return;
            form.removeEventListener('submit', submit, {capture: true});
            win.removeEventListener('beforeunload', leaving);
            delete form.deferRichtextRefresh;
            if (refresh && form.isConnected) (win.refreshForm || refreshForm).call(win, form, Array.from(removed));
        };
    }
    const guard = form.deferRichtextRefresh;
    guard.jobs.add(job);
    return () => guard.finish(job);
}


function filemanAttachmentMarker(field, fh) {
    const start = field.value.indexOf('[file=' + fh + ']');
    if (start < 0) return;
    const end = field.value.indexOf('[/file]', start);
    if (end > start) return field.value.slice(start, end + 7);
}


// Търсим маркера на новото му място, без да връщаме предишна версия на целия текст.
function filemanRemoveMarker(field, marker, inserted) {
    const value = field.value;
    const index = value.indexOf(marker);
    if (index < 0) return;
    let start = index, end = index + marker.length;
    const opening = /\[media=(auto|grid|stack|slider|gallery|audio|video|files)\]\s*$/i.exec(value.slice(0, index));
    const closing = /^\s*\[\/media\]/i.exec(value.slice(end));
    if (opening && closing) {
        start = opening.index;
        end += closing[0].length;
    } else if (opening) {
        end += value.slice(end).match(/^\s*/)[0].length;
    } else if (closing) {
        start = value.slice(0, index).trimEnd().length;
    } else if (inserted && value.length === inserted.length && value.startsWith(inserted.text, inserted.start)) {
        start = inserted.start;
        end = start + inserted.text.length;
    } else if (value[index - 1] === '\n' && inserted?.text.endsWith('\n\n') && value.startsWith('\n\n', end)) {
        // При поредица оставяме само един разделител между останалите блокове.
        end += 2;
    }
    field.setRangeText('', start, end, 'preserve');
    field.dispatchEvent(new Event('input', {bubbles: true}));
}


// Оставяме 10 MiB резерв и използваме най-много половината от останалата квота.
// estimate() е ориентир. Успех има само след затваряне и проверка на записаното копие.
async function filemanCopyLimit() {
    try {
        if (!navigator.storage.getDirectory) return 0;
        const {quota, usage} = await navigator.storage.estimate();
        if (!Number.isFinite(quota) || !Number.isFinite(usage) || usage < 0) return 0;
        return Math.max(0, Math.floor((quota - usage - 10 * 1048576) / 2));
    } catch (error) {
        return 0;
    }
}

/**
 * В локалната опашка няма защитени адреси, изпълним код, резултати
 * или указатели към чужда форма.
 */
function filemanUploadStore(app) {
    const stores = filemanUploadStore.instances || (filemanUploadStore.instances = new Map());
    if (stores.has(app)) return stores.get(app);
    let db;
    async function open() {
        try {
            db = await new Promise((resolve, reject) => {
                const request = indexedDB.open('fileman-uploads-' + app, 1);
                request.onupgradeneeded = () => request.result.createObjectStore('jobs', {keyPath: 'key'});
                request.onsuccess = () => resolve(request.result);
                request.onerror = request.onblocked = reject;
            });
            db.onversionchange = () => {
                db.close();
                stores.delete(app);
            };
        } catch (error) {
            // При забранено локално хранилище остават сървърната справка и повторният избор.
        }
    }

    async function transaction(method, value) {
        if (!db) return;
        try {
            return await new Promise((resolve, reject) => {
                const tx = db.transaction('jobs', method === 'getAll' ? 'readonly' : 'readwrite');
                const request = tx.objectStore('jobs')[method](value);
                tx.oncomplete = () => resolve(request.result);
                tx.onabort = tx.onerror = reject;
            });
        } catch (error) {
            return undefined;
        }
    }

    function fileName(key) {
        if (!/^[a-f0-9]{32}$/.test(key)) throw new Error('Invalid upload key');
        return 'fileman-' + key;
    }

    async function removeCopy(key) {
        try {
            const dir = await navigator.storage.getDirectory();
            await dir.removeEntry(fileName(key));
        } catch (error) {
            // Липсва копие или браузърът няма OPFS.
        }
    }

    async function writeCopy(key, file, signal) {
        try {
            if (file.size > await filemanCopyLimit() || signal?.aborted) return false;
            const dir = await navigator.storage.getDirectory();
            const handle = await dir.getFileHandle(fileName(key), {create: true});
            await file.stream().pipeTo(await handle.createWritable(), {signal});
            if ((await handle.getFile()).size === file.size) return true;
        } catch (error) {
            // Например недостатъчно място. Избраният файл все още може да се качи.
        }
        await removeCopy(key);
        return false;
    }

    // Провери квотата след предходния запис, включително при качване от няколко полета.
    let copying = Promise.resolve();
    function copy(key, file, signal) {
        const write = () => writeCopy(key, file, signal);
        if (navigator.locks) return navigator.locks.request('fileman-copy-' + app, {signal}, write).catch(() => false);
        return copying = copying.then(write);
    }

    async function read(key) {
        try {
            const dir = await navigator.storage.getDirectory();
            const handle = await dir.getFileHandle(fileName(key));
            return await handle.getFile();
        } catch (error) {
            return null;
        }
    }

    async function remove(key) {
        await removeCopy(key);
        await transaction('delete', key);
    }

    async function list(owner, bucket) {
        await ready;
        const jobs = [];
        for (const data of await transaction('getAll') || []) {
            if (data.until < Date.now() || (bucket !== undefined && data.owner !== owner)) {
                await remove(data.key);
            } else if (data.owner === owner && (bucket === undefined || data.bucket === bucket)) {
                jobs.push(data);
            }
        }
        return jobs.sort(filemanUploadOrder);
    }

    // Потвърдените файлове остават достъпни за възстановяване до края на групата.
    // Пазим само номера за справка в сървъра, без резултата или адреса му.
    async function settle(data, attached) {
        if (!data.batch) return remove(data.key);
        if (attached) {
            delete data.cleanup;
            data.delivered = true;
            await transaction('put', data);
        } else {
            await remove(data.key);
        }
        const group = (await transaction('getAll') || []).filter(item => item.batch === data.batch && item.owner === data.owner);
        if (group.every(item => item.delivered)) {
            await Promise.all(group.map(item => transaction('delete', item.key)));
        }
    }

    const ready = open();
    const store = {list, save: data => transaction('put', data), copy, read, removeCopy, remove, settle};
    stores.set(app, store);
    return store;
}


function filemanUploadKey() {
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    return Array.from(bytes, b => b.toString(16).padStart(2, '0')).join('');
}


function filemanUploadSize(bytes) {
    if (bytes < 1024) return Math.floor(bytes) + ' B';
    if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KiB';
    return (bytes / 1048576).toFixed(1) + ' MiB';
}


function filemanUploadOrder(a, b) {
    return a.created - b.created || (a.batch || '').localeCompare(b.batch || '') || (a.position || 0) - (b.position || 0);
}


// Един избор, включително смесени снимки и файлове от един редактор.
function filemanUploadBatch(jobs) {
    if (jobs.length < 2) return;
    const host = filemanUploadHost(jobs[0].options);
    if (host) return host.filemanUploadBatch(jobs);
    const batch = filemanUploadKey(), created = jobs[0].data.created;
    const bytes = jobs.reduce((sum, job) => sum + job.data.size, 0);
    for (const [position, job] of jobs.entries()) {
        Object.assign(job.data, {batch, created, position, total: jobs.length, bytes});
        job.notify();
    }
}


// До init размерът е подсказка. При продължаване важат условията на съществуващата сесия.
// Пазим само хешове при живата задача, извън данните за IndexedDB.
async function filemanHashUpload(file, cancelled, managed, server) {
    const hint = managed && typeof filemanUploadCenter === 'function' && filemanUploadCenter.partHashing;
    const chunkSize = server ? server.chunkSize : hint?.chunkSize;
    let parts = null;
    if (hint && (!server || server.matchParts > 0) && Number.isSafeInteger(chunkSize) && chunkSize > 0 &&
        file.size > chunkSize && file.size <= hint.maxParts * chunkSize) {
        parts = {chunkSize, missing: server?.missing, hashes: []};
    }
    const sha256 = await sha256File(file, cancelled, parts);
    return {file, sha256, parts};
}


// При еднакво име и размер сверяваме съдържанието, ако вече сме го прочели.
async function filemanMatchOriginals(jobs, files) {
    const remaining = Array.from(files);
    const hashes = new Map(), matches = [];
    const cancelled = () => jobs.every(job => job.cancelled);
    for (const job of jobs) {
        if (job.cancelled) continue;
        const {name, size, sha256, modified} = job.data;
        for (const file of remaining) {
            if (file.size !== size || file.name !== name) continue;
            if (sha256) {
                if (!hashes.has(file)) hashes.set(file, await filemanHashUpload(file, cancelled, true));
                if (job.cancelled) break;
                if (hashes.get(file).sha256 !== sha256) continue;
                job.verified = hashes.get(file);
            } else if (modified && file.lastModified !== modified) continue;
            matches.push([job, file]);
            remaining.splice(remaining.indexOf(file), 1);
            break;
        }
    }
    return matches;
}


// Възстановяването изчаква прехвърлянията, стартирани от по-стари версии.
function filemanTransferLock(id) {
    return 'fileman-transfer-' + id;
}

async function filemanWaitForTab(job, onWaiting) {
    const name = filemanTransferLock(job.data.uploadId);
    if (await navigator.locks.request(name, {ifAvailable: true}, lock => !!lock)) return false;
    if (job.cancelled) return false;
    const controller = new AbortController();
    job.stopTransfer = () => controller.abort();
    try {
        onWaiting();
        await navigator.locks.request(name, {mode: 'shared', signal: controller.signal}, () => {});
    } finally {
        job.stopTransfer = null;
    }
    return true;
}


// При смяна на разговора браузърът унищожава рамката, включително нейните XHR.
// Файловете, опашката и заявките трябва да са в основната страница още от началото.
function filemanUploadHost(options) {
    if (typeof window === 'undefined' || window.frameElement?.dataset.dialogHost !== 'parent') return;
    const host = window.parent;
    if (host.filemanUploadClient && host.filemanUploadCenter?.scope === 'fileman-' + options.app + '-' + options.owner) return host;
}

function filemanFormUploadManager(options, onChange, onComplete) {
    const host = filemanUploadHost(options);
    if (!host) return filemanUploadManager(options, onChange, onComplete);
    const settings = {...options, url: new URL(options.url, document.baseURI).href, panelTitle: window.frameElement.title};
    return host.filemanUploadManager(settings, onChange, onComplete, window);
}


/**
 * Един транспорт за файл. Преди продължаване сървърът решава какво липсва.
 * onComplete връща true, когато полето или списъкът е приел файла.
 */
function filemanUploadManager(options, onChange, onComplete, panel) {
    const {app, owner, bucket, page, error} = options;
    const store = owner && filemanUploadStore(app);
    const navigation = store && !options.transfer && typeof filemanUploadCenter === 'function' &&
        filemanUploadCenter.navigation;
    if (navigation && page) navigation.claim(page);
    const client = job => filemanUploadClient(options.url, error, options.token, {
        timeout: 120000, timeoutText: options.timeoutText, sharedGroup: options.sharedGroup,
        getPartHashes: file => job?.verified?.file === file ? job.verified.parts : null,
        target: options.target, onRetry: options.token && job && (attempt => update(job, 'retrying', attempt))
    });
    const receipt = result => options.image ? result.title : result.fh;
    const identity = data => data.name + '|' + data.sha256;
    const jobs = new Set(), attached = new Set();
    const hosted = !!panel;
    const guardPage = hosted || options.uploadOnly || !!navigation;
    let queue = Promise.resolve();

    function hasTarget() {
        return !!onComplete && (!options.hasTarget || options.hasTarget());
    }

    // Предупреждението при напускане остава, докато не са готови и копието, и прехвърлянето.
    function leaving(event) {
        if (![...jobs].some(job => !job.canLeave() && (job.busy || job.state === 'queued' || job.state === 'copying'))) return;
        event.preventDefault();
        event.returnValue = '';
    }

    function detach(event) {
        if (event.persisted) return;
        panel.removeEventListener('pagehide', detach);
        panel = onChange = onComplete = null;
        options.hasTarget = options.cancelled = options.duplicate = null;
        for (const job of jobs) {
            job.context = null;
            if (job.state === 'complete') release(job);
            // В RichEdit следващият файл обикновено се стартира от самия редактор.
            else if (!job.busy && job.live && ['queued', 'copying', 'paused'].includes(job.state)) schedule(job, false);
        }
    }

    function unregister(job) {
        jobs.delete(job);
        if (jobs.size) return;
        panel?.removeEventListener('pagehide', detach);
        if (guardPage) window.removeEventListener('beforeunload', leaving);
    }

    function release(job) {
        unregister(job);
        if (typeof filemanUploadCenter === 'function') filemanUploadCenter.release?.([job]);
    }

    function original(file) {
        if (typeof File === 'undefined' || file instanceof File) return file;
        return new File([file], file.name, {type:file.type, lastModified:file.lastModified});
    }

    function newData(file) {
        const key = filemanUploadKey();
        const created = Date.now();
        return {key, owner, bucket, page, created, until: created + 12 * 3600000, name: file.name, size: file.size,
            modified: file.lastModified};
    }

    function register(job) {
        if (guardPage && !jobs.size) {
            panel?.addEventListener('pagehide', detach);
            window.addEventListener('beforeunload', leaving);
        }
        jobs.add(job);
        job.options = options;
        if (navigation && page && job.data.page === page && !job.data.cleanup && !job.data.complete && !job.data.delivered) {
            navigation.prepare(options, () => client().control('continuation'));
        }
        job.hasTarget = hasTarget;
        job.canLeave = () => job.state === 'remote' || !!(options.continuation && job.data.copied &&
            !job.copyController && job.state !== 'error');
        job.suspend = () => {
            // В кеша на браузъра старата страница не бива да довърши задачата повторно.
            job.suspended = job.cancelled = true;
            job.client?.cancel?.();
            job.copyController?.abort();
            job.wake?.();
            unregister(job);
            onChange?.(job, 'removed');
        };
        job.panelTitle = options.panelTitle;
        job.report = (state, detail) => update(job, state, detail);
        job.notify = () => {
            if (store && typeof filemanUploadCenter === 'function') filemanUploadCenter.changed?.(job);
        };
        job.command = (action, file) => {
            if (job.cancelled) return;
            if (action === 'cancel') return forget(job, 'discard');
            if (action === 'stop') return forget(job, 'stop');
            if (action === 'pause' && job.state !== 'complete') {
                job.data.paused = true;
                job.recheck = true;
                job.client?.cancel?.();
                job.wake?.();
                update(job, 'paused');
                return store?.save(job.data);
            }
            if (action === 'resume' && job.state !== 'paused') return;
            if (action === 'retry' && !['error', 'interrupted'].includes(job.state)) return;
            if (action === 'retry' && job.context?.retry && hasTarget()) return job.context.retry();
            if (job.state === 'complete' && action !== 'attach') return;
            return resume(job, file);
        };
        return job;
    }

    function update(job, state, detail) {
        if (job.cancelled) return;
        job.state = state;
        job.notify();
        onChange?.(job, state, detail);
    }

    async function forget(job, action) {
        if (job.cancelled) return;
        const {data} = job;
        job.cancelled = true;
        job.verified = null;
        job.acknowledged = action === 'ack';
        job.wake?.();
        unregister(job);
        job.copyController?.abort();
        job.stopTransfer?.();
        if (job.client) job.client.cancel?.();
        job.notify();
        onChange?.(job, 'removed');
        if (!job.acknowledged) job.context?.removed?.();
        if (!store) return;
        if (data.uploadId && action !== 'undone') {
            // Не възстановяваме отказан или вече прикачен файл при временно прекъснала връзка.
            data.cleanup = action === 'stop' ? 'discard' : action;
            await store.save(data);
            if (data.copied) await store.removeCopy(data.key);
            const reply = await client().control(action, data.uploadId);
            if (reply.undone) job.acknowledged = false;
            if (!reply.ok && !reply.expired && !reply.undone) return;
        }
        if (store.settle) await store.settle(data, job.acknowledged);
        else await store.remove(data.key);
    }

    async function complete(job, result, attach) {
        job.file = job.verified = null;
        if (store && job.data.copied) {
            await store.removeCopy(job.data.key);
            job.data.copied = false;
        }
        if (job.cancelled) return;
        if (result.acknowledged && !job.data.delivered) return forget(job, 'ack');
        // След успешен повторен избор махаме само изоставения ред от същото поле.
        // Отделните имена, изричната пауза и другите работещи опашки остават независими.
        if (job.reusedFrom && page && job.data.page === page) {
            for (const old of jobs) {
                if (old === job || old.busy || old.data.paused || old.data.uploadId !== job.reusedFrom ||
                    old.data.page !== page || identity(old.data) !== identity(job.data) ||
                    !['select','mismatch','interrupted','error','paused'].includes(old.state)) continue;
                await forget(old, 'discard');
            }
            if (job.cancelled) return;
        }
        // В „Моите файлове“ крайният резултат е самият файл, включително след F5.
        const uploadOnly = options.uploadOnly && job.data.page === page;
        if ((attach || uploadOnly) && hasTarget() && onComplete(job, result)) {
            if (!options.token) attached.add(identity(job.data));
            await forget(job, 'ack');
            if (job.close) onChange?.(job, 'close');
        } else {
            // Качването е завършено, но след презареждане полето може вече да е друго.
            job.data.complete = true;
            if (store) await store.save(job.data);
            update(job, 'complete', result);
            if (!hasTarget()) release(job);
        }
    }

    async function keepLocalCopy(job) {
        if (!store || !job.keepCopy || job.data.copied || job.cancelled) return;
        const {data} = job;
        if (!data.paused) update(job, 'copying');
        job.copyController = new AbortController();
        data.copied = await store.copy(data.key, job.file, job.copyController.signal);
        if (job.cancelled) return store.removeCopy(data.key);
        if (data.copied && !(await store.save(data))) {
            data.copied = false;
            await store.removeCopy(data.key);
        }
        job.copyController = null;
        if (!data.paused) update(job, 'queued');
    }

    async function transfer(job, attach) {
        const {data} = job;
        const transport = job.client = client(job);
        const cancelled = () => job.cancelled || job.recheck || (job.live && options.cancelled?.(job));
        let server = job.resume;
        function acceptedParts(reply) {
            job.reusedFrom = reply.reusedFrom;
            job.percent = data.size && reply.received ? Math.min(99, Math.floor(reply.received * 100 / data.size)) : 0;
        }
        function failed(reply) {
            if (reply && reply.ok) return false;
            if (reply?.undone) {
                forget(job, 'undone');
            } else if (reply && reply.expired) {
                job.file = job.verified = null;
                if (store) store.remove(data.key);
                update(job, 'expired');
            } else {
                if (!store && reply && reply.resume) job.resume = reply.resume;
                update(job, reply && reply.interrupted ? 'interrupted' : 'error', (reply && reply.error) || error);
            }
            return true;
        }
        if (data.uploadId && store) {
            const waiting = options.large && navigator.locks && await filemanWaitForTab(job, () => update(job, 'remote'));
            if (cancelled()) return;
            update(job, 'checking');
            server = await transport.control('status', data.uploadId);
            if (cancelled() || failed(server)) return;
            if (server.fileHash !== data.sha256) return update(job, 'error', error);
            acceptedParts(server);
            if (receipt(server)) return complete(job, server, attach);
            if (waiting) return update(job, 'interrupted', options.large.interrupted);
        }
        if (!job.file && data.copied) {
            job.file = await store.read(data.key);
            if (!job.file) {
                data.copied = false;
                await store.save(data);
            }
        }
        if (!job.file) return update(job, 'select');
        if (cancelled()) return;

        update(job, 'checking');
        const file = job.file;
        if (job.verified?.file !== file) {
            const verified = await filemanHashUpload(file, cancelled, !!store, server);
            if (cancelled()) return;
            if (file.size !== data.size || (data.sha256 && data.sha256 !== verified.sha256)) {
                job.file = job.verified = null;
                return update(job, 'mismatch');
            }
            data.sha256 = verified.sha256;
            job.verified = verified;
        }
        if (!server && !job.checkedDuplicate) {
            if (attached.has(identity(data)) || (job.live && options.duplicate?.(job))) return forget(job, 'discard');
            job.checkedDuplicate = true;
        }
        if (!server) {
            do {
                server = await transport.init({name: data.name, size: data.size, sha256: data.sha256,
                    clientId: store ? data.key : undefined});
                if (server?.ok || !options.token || !Number.isInteger(server?.retryAfter) ||
                    server.retryAfter < 1 || server.retryAfter > 60 || cancelled()) break;
                update(job, 'waiting', server.retryAfter);
                await new Promise(resolve => {
                    const timer = setTimeout(resolve, server.retryAfter * 1000);
                    job.wake = () => { clearTimeout(timer); resolve(); };
                });
                job.wake = null;
                if (cancelled()) return;
            } while (true);
            if (cancelled() && !server?.ok) return;
            if (failed(server)) return;
            data.uploadId = server.uploadId;
            acceptedParts(server);
            if (job.cancelled) {
                if (store && !job.suspended) await client().control('discard', data.uploadId);
                return;
            }
            // Записваме идентификатора преди изпращането на първия байт.
            if (store) await store.save(data);
            if (receipt(server)) return complete(job, server, attach);
        }
        if (cancelled()) return;
        update(job, 'sending');
        const result = await transport.send(file, server, percent => {
            job.percent = Math.floor(percent);
            update(job, 'sending');
        }, cancelled);
        if (cancelled() || failed(result)) return;
        if (!receipt(result)) return update(job, 'error', error);
        return complete(job, result, attach);
    }

    function schedule(job, attach) {
        if (job.busy || job.cancelled) return;
        job.busy = true;
        update(job, job.data.paused ? 'paused' : 'queued');
        queue = queue.then(async () => {
            try {
                await job.saved;
                if (job.cancelled) return;
                do {
                    while (job.data.paused && !job.cancelled) {
                        update(job, 'paused');
                        await new Promise(resolve => { job.wake = resolve; });
                        job.wake = null;
                    }
                    if (job.cancelled) return;
                    job.recheck = false;
                    if (store && navigator.locks && !options.transfer) {
                        const key = 'fileman-' + job.data.key;
                        await navigator.locks.request(key, {ifAvailable: true}, lock =>
                            lock ? transfer(job, attach) : update(job, 'busy'));
                    } else {
                        await transfer(job, attach);
                    }
                } while (job.recheck && !job.cancelled);
            } catch (e) {
                job.verified = null;
                update(job, 'error', error);
            } finally {
                job.busy = false;
            }
        });
        return queue;
    }

    async function restore() {
        if (!store) return;
        if (options.transfer || options.detached) return;
        if (options.restore === false) {
            // Почисти изтеклите копия и при първо поставяне в нова форма.
            await store.list(owner, bucket);
            return;
        }
        let local = await store.list(owner, bucket);
        if (options.onlyPage && !local.some(data => data.page === page)) return;
        const batches = new Set(local.filter(data => data.batch && data.page === page).map(data => data.batch));
        if (batches.size && navigator.locks) {
            // Табът може още да създава сесии за следващите файлове.
            await Promise.all([...batches].map(id =>
                navigator.locks.request(filemanTransferLock(id), {mode: 'shared'}, () => {})));
            local = await store.list(owner, bucket);
        }
        const pending = await client().control('pending');
        if (options.onlyPage) local = local.filter(data => data.page === page);
        const records = new Map(local.map(data => [data.uploadId || data.key, data]));
        const completed = new Set();
        for (const remote of pending.jobs || []) {
            if (options.onlyPage && !records.has(remote.uploadId) && !records.has(remote.clientId)) continue;
            if (remote.complete) completed.add(remote.uploadId);
            if (!records.has(remote.uploadId)) {
                const data = records.get(remote.clientId) || {...newData(remote), page: null};
                records.delete(data.key);
                data.uploadId = remote.uploadId;
                data.sha256 = remote.sha256;
                records.set(data.uploadId, data);
                await store.save(data);
            }
        }
        for (const data of [...records.values()].sort(filemanUploadOrder)) {
            if (data.delivered && data.page !== page) continue;
            // Друга жива форма управлява задачата. Не я представяме като спряна
            // и не предлагаме резултата за прикачване и на двете места.
            if (typeof filemanUploadCenter === 'function' && (filemanUploadCenter.owns?.(data.key) ||
                (data.page !== page && filemanUploadCenter.inUse?.(data.key)))) continue;
            const job = register({data});
            if (data.cleanup) {
                await forget(job, data.cleanup);
                continue;
            }
            if (data.paused) {
                update(job, 'paused');
            } else if (completed.has(data.uploadId) || (data.page && data.page === page) ||
                (pending.ok && data.uploadId && !pending.jobs.some(item => item.uploadId === data.uploadId))) {
                schedule(job, false);
            } else {
                update(job, 'paused');
            }
        }
    }

    if (panel) panel.addEventListener('pagehide', detach);
    const ready = restore().finally(() => {
        if (!jobs.size) panel?.removeEventListener('pagehide', detach);
    });

    function prepare(file, keepCopy, name = file.name, context) {
        file = original(file);
        const data = newData(file);
        data.name = name;
        const job = register({data, file, keepCopy, context, live: true});
        update(job, 'queued');
        // Започваме копирането и за чакащите файлове. Записите в OPFS са последователни.
        if (store) {
            job.saved = ready.then(() => !job.cancelled && store.save(data));
            if (keepCopy) {
                job.saved = job.saved.then(saved => saved && keepLocalCopy(job));
            }
        }
        return job;
    }

    async function add(files, keepCopy) {
        const batch = files.map(file => prepare(file, keepCopy));
        filemanUploadBatch(batch);
        await ready;
        for (const job of batch) schedule(job, true);
        return queue;
    }

    function resume(job, file) {
        if (job.state === 'complete') job.explicitAttach = true;
        if (job.data.paused) {
            delete job.data.paused;
            if (store) store.save(job.data);
            update(job, 'queued');
            job.wake?.();
            if (job.busy || (job.live && job.context)) return;
        }
        if (file) {
            if ((file.name !== job.data.name && !(options.token && job.data.sha256)) ||
                (!job.data.sha256 && job.data.modified && file.lastModified !== job.data.modified) ||
                file.size !== job.data.size) return update(job, 'mismatch');
            job.file = original(file);
        }
        return schedule(job, job.live || job.state === 'complete');
    }

    function online() {
        for (const job of jobs) {
            if (job.state === 'interrupted') resume(job);
        }
        return queue;
    }

    function adopt(data, file) {
        const job = register({data, file, local: true});
        update(job, data.paused ? 'paused' : 'queued');
        return job;
    }

    return {ready, hosted, add, prepare, adopt, resume, run: job => schedule(job, !!job.live), online,
        cancel: job => forget(job, 'discard')};
}
