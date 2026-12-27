// node --test fileman/tests/uploadManager.mjs
import assert from 'node:assert/strict';
import {test} from 'node:test';
import {readFile} from 'node:fs/promises';
import {createHash, webcrypto} from 'node:crypto';
import vm from 'node:vm';

const scripts = await Promise.all(['sha256', 'chunkedUpload', 'uploadManager', 'uploadCenter'].map(name =>
    readFile(new URL('../js/' + name + '.js', import.meta.url), 'utf8')));
const hash = text => createHash('sha256').update(text).digest('hex');
const file = text => Object.assign(new Blob([text]), {name: 'file.txt'});
const original = file('abcdefghij');
const remote = {name: original.name, size: original.size, sha256: hash('abcdefghij'), uploadId: 'existing'};
const result = {ok: true, fh: 'handle', fileName: 'saved.txt'};
const interrupted = {ok: false, interrupted: true};

function environment() {
    const context = vm.createContext({crypto: webcrypto, self: {crypto: webcrypto}, navigator: {}, setTimeout, AbortController});
    for (const script of scripts) vm.runInContext(script, context);
    return context;
}

function fixture() {
    const context = environment();
    const records = new Map(), copies = new Map(), calls = [], attached = [];
    const storage = {
        list: async () => structuredClone([...records.values()]),
        save: async data => { records.set(data.key, structuredClone(data)); return data.key; },
        copy: async (key, file) => { copies.set(key, file); return true; },
        read: async key => copies.get(key),
        removeCopy: async key => copies.delete(key),
        remove: async key => { copies.delete(key); records.delete(key); }
    };
    const server = {
        pending: [],
        status: {ok: true, fileHash: remote.sha256, received: 4, nextChunkIndex: 1},
        send: () => result
    };
    context.filemanUploadStore = () => storage;
    context.filemanUploadClient = () => ({
        init: async data => {
            calls.push('init:' + data.name);
            server.pending = [{...remote, clientId: data.clientId}];
            return {ok: true, uploadId: remote.uploadId, nextChunkIndex: 0, ...server.receipt};
        },
        control: async (action, uploadId) => {
            calls.push(action);
            if (action === 'pending') return {ok: true, jobs: server.pending};
            assert.ok(uploadId === remote.uploadId || server.ids?.includes(uploadId));
            return action === 'status' ? server.status : {ok: true};
        },
        send: async (file, state) => {
            calls.push('send:' + state.nextChunkIndex);
            return server.send();
        },
        cancel() {}
    });
    function open(page = 'dialog', owner = 'owner', large, onlyPage = false) {
        const jobs = new Set();
        const manager = context.filemanUploadManager({app: 'test', page, owner, bucket: 8, large, onlyPage},
            (job, state) => state === 'removed' ? jobs.delete(job) : jobs.add(job),
            (job, receipt) => { attached.push(receipt.fh); return true; });
        return {...manager, jobs, first: () => [...jobs][0]};
    }
    return {open, server, calls, attached, records, copies, storage, context};
}


// Истинските мениджър и опашка с отделни страници на един и същ таб.
function navigationTest() {
    const f = fixture();
    const {context, storage, calls} = f;
    context.self.crypto = null; // Хеширането да приключи в същата итерация на цикъла.
    const session = new Map(), jobs = new Map(), requests = [], options = new Map();
    const text = {app:'test', owner:'owner', resumeUrl:'/resume', resumeToken:'test-session'};
    context.sessionStorage = {
        getItem: key => session.get(key) || null, setItem: (key, value) => session.set(key, value),
        removeItem: key => session.delete(key)
    };
    context.document = {readyState:'loading'};
    context.fetch = async (url, request) => {
        assert.equal(url, '/resume');
        assert.equal(request.headers['X-Fileman-Resume'], text.resumeToken);
        const {continuation} = JSON.parse(request.body);
        requests.push(continuation);
        return {ok:true, json:async () => options.get(continuation)};
    };
    const client = context.filemanUploadClient;
    context.filemanUploadClient = () => {
        const transport = client();
        const {control} = transport;
        transport.control = async (action, uploadId) => {
            if (action !== 'continuation') return control(action, uploadId);
            calls.push(action);
            return {ok:true, continuation:'id'};
        };
        return transport;
    };
    const center = context.filemanUploadCenter;
    center.changed = job => job.cancelled ? jobs.delete(job.data.key) : jobs.set(job.data.key, job);
    center.release = released => released.forEach(job => jobs.delete(job.data.key));
    function page(owner = text.owner) {
        const events = {};
        context.window = {addEventListener: (key,fn) => events[key] = fn, removeEventListener() {}};
        jobs.clear();
        center.navigation = context.filemanUploadNavigation({...text,owner}, storage, jobs, key => jobs.has(key));
        return events;
    }
    options.set('id', {ok:true, bucket:8, url:'/new-protected'});
    return {...f, page, jobs, requests, session, options};
}

const tick = () => new Promise(resolve => setImmediate(resolve));

test('navigation resumes at the first missing byte in another page, without attachment or credentials in storage', async () => {
    const {page, open, server, calls, requests, records, attached, jobs, session} = navigationTest();
    const previous = page();
    server.send = () => interrupted;
    await open().add([original], true);
    const [active] = jobs.values();
    assert.ok(active.canLeave());
    assert.equal(session.size, 0);
    previous.pagehide({persisted:true});
    assert.ok(active.suspended);
    assert.deepEqual(JSON.parse([...session.values()][0]), {owner:'owner',entries:[[active.data.key,'id']]});
    server.send = () => result;
    await page().load();
    await tick();
    assert.deepEqual(requests,['id']);
    assert.deepEqual(calls,['continuation','pending','init:file.txt','send:0','status','send:1']);
    assert.equal(records.get(active.data.key).complete,true);
    assert.equal(jobs.size,0);
    assert.deepEqual(attached,[]);
    assert.equal(session.size,0);
});

test('leaving is guarded while any file is still being copied, even before its first request', async () => {
    const {page, open, storage, server, jobs} = navigationTest();
    const current = page(), manager = open();
    const copy = storage.copy;
    let finishCopy;
    storage.copy = (key, file) => new Promise(resolve => { finishCopy = () => resolve(copy(key, file)); });
    server.send = () => interrupted;
    const upload = manager.add([original], true);
    await tick();
    const [active] = jobs.values();
    function guarded() {
        let warned = false;
        current.beforeunload({preventDefault: () => { warned = true; }});
        return warned;
    }
    assert.equal(active.state, 'copying');
    assert.ok(guarded());
    finishCopy();
    await upload;
    assert.equal(active.state, 'interrupted');
    assert.equal(guarded(), false);
    await manager.cancel(active);
});

test('a quick second navigation hands off pending work without starting a second transfer', async () => {
    const {page, session, context, calls, records, jobs} = navigationTest();
    session.set('fileman-next-test', JSON.stringify({owner:'owner', entries:[['one','id']]}));
    records.set('one', {...remote, key:'one', owner:'owner', bucket:8, page:'form'});
    const next = page(), fetch = context.fetch;
    let reply;
    context.fetch = (...args) => new Promise(resolve => { reply = () => resolve(fetch(...args)); });
    const first = next.load();
    await tick();
    next.pagehide({});
    reply();
    await first;
    assert.equal(jobs.size, 0);
    context.fetch = fetch;
    await page().load();
    await tick();
    assert.deepEqual(calls, ['status']);
    assert.equal(jobs.get('one').state, 'select');
});

test('blocked tab storage keeps the original form in charge', async () => {
    const {context, page, open, server, calls, jobs} = navigationTest();
    context.sessionStorage.getItem = () => { throw Error('unavailable'); };
    page();
    server.send = () => interrupted;
    const manager = open();
    await manager.add([original], true);
    const [active] = jobs.values();
    assert.equal(active.canLeave(), false);
    assert.deepEqual(calls, ['pending','init:file.txt','send:0']);
    await manager.cancel(active);
});

test('retry on reconnect drops jobs cancelled while requesting the destination', async () => {
    const {page, session, context, calls, records} = navigationTest();
    session.set('fileman-next-test', JSON.stringify({owner:'owner', entries:[['a','id'],['b','id']]}));
    for (const key of ['a','b']) records.set(key, {...remote, key, owner:'owner', bucket:8, page:'form'});
    const next = page(), fetch = context.fetch;
    context.fetch = async () => { throw Error('offline'); };
    await next.load();
    assert.deepEqual(calls, []);
    context.fetch = (...args) => {
        records.delete('a');
        return fetch(...args);
    };
    await next.online();
    await tick();
    assert.deepEqual(calls, ['status']);
    next.pagehide({});
    assert.deepEqual(JSON.parse([...session.values()][0]).entries, [['b','id']]);
});

test('navigation preserves the queue, pause, original selection and cancellation across two pages', async () => {
    const {page, records, jobs, copies, calls, requests, session} = navigationTest();
    const entries = [];
    for (const key of ['paused','copy','missing','cancelled','done','settled']) {
        entries.push([key,'id']);
        records.set(key, {key, page:'form', bucket:8, owner:'owner', name:key, size:original.size,
            copied:key==='copy', paused:key==='paused', cleanup:key==='cancelled'?'discard':undefined,
            complete:key==='done', delivered:key==='settled'});
    }
    copies.set('copy',original);
    session.set('fileman-next-test', JSON.stringify({owner:'owner',entries}));
    const second = page();
    await second.load();
    await tick();
    assert.deepEqual(calls,['init:copy','send:0']);
    assert.equal(jobs.get('paused').state,'paused');
    assert.equal(jobs.get('missing').state,'select');
    assert.deepEqual(requests,['id']);
    await jobs.get('missing').command('cancel');
    second.pagehide({});
    await page().load();
    await tick();
    assert.deepEqual([...jobs.keys()],['paused']);
    assert.equal(jobs.get('paused').state,'paused');
    assert.equal(records.has('missing'),false);
    assert.deepEqual(calls,['init:copy','send:0']);
});

test('same form, other profile, denied destination and wrong bucket cannot take over a task', async () => {
    for (const reason of ['form','other','denied','bucket']) {
        const {page, session, context, jobs, records, calls, requests, options} = navigationTest();
        session.set('fileman-next-test', JSON.stringify({owner:'owner',entries:[['one','id']]}));
        records.set('one', {...remote, key:'one', owner:'owner', bucket:8, page:'form'});
        const next = page(reason === 'other' ? 'someone' : 'owner');
        if (reason === 'form') context.filemanUploadCenter.navigation.claim('form');
        if (reason === 'denied') options.set('id',{ok:false});
        if (reason === 'bucket') options.set('id',{ok:true,bucket:7});
        await next.load();
        await tick();
        assert.equal(jobs.size,0);
        assert.deepEqual(calls,[]);
        assert.equal(requests.length, ['form','other'].includes(reason) ? 0 : 1);
    }
});

test('gallery upload lost its final reply, continues only with its target and never resends', async () => {
    const {page, session, records, server, options, calls, attached} = navigationTest();
    session.set('fileman-next-test', JSON.stringify({owner:'owner',entries:[['one','id']]}));
    records.set('one', {...remote, key:'one', owner:'owner', bucket:'richtext|field', page:'field'});
    options.set('id',{ok:true, target:'field', image:true, token:'paste', sharedGroup:12, url:'/paste'});
    server.status = {...server.status,title:'gallery'};
    await page().load();
    await tick();
    assert.equal(records.get('one').complete,true);
    assert.deepEqual(calls,['status']);
    assert.deepEqual(attached,[]);
});

test('an immediate receipt attaches once and releases the local copy without a binary request', async () => {
    const {open, server, calls, attached, copies, records} = fixture();
    server.receipt = result;
    await open().add([original], true);
    assert.deepEqual(calls, ['pending', 'init:file.txt', 'ack']);
    assert.deepEqual(attached, ['handle']);
    assert.equal(copies.size + records.size, 0);
});

test('a gallery receipt without a target remains ready to attach without resending', async () => {
    const {context, server, calls, copies, records} = fixture();
    server.receipt = {title:'gallery'};
    const manager = context.filemanUploadManager({app:'test', page:'field', owner:'owner', bucket:7,
        token:'paste', target:'field', image:true, hasTarget:() => false}, null, () => assert.fail());
    await manager.add([original], true);
    assert.deepEqual(calls, ['pending', 'init:file.txt']);
    assert.equal([...records.values()][0].complete, true);
    assert.equal(copies.size, 0);
});

test('a deleted attachment is never restored or uploaded again', async () => {
    const {open, server, calls, attached, copies, records} = fixture();
    server.send = () => interrupted;
    await open().add([original], true);
    server.status = {ok:false, undone:true};
    const dialog = open();
    await dialog.ready;
    await dialog.online();
    assert.equal(dialog.jobs.size, 0);
    assert.equal(copies.size + records.size, 0);
    assert.deepEqual(attached, []);
    assert.equal(calls.filter(action => action.startsWith('send:')).length, 1);
    assert.equal(calls.at(-1), 'status');
});

function recentFixture() {
    const context = environment();
    const marker = '[file=handle]saved.txt[/file]';
    const form = new EventTarget();
    const field = {tagName:'TEXTAREA', form, isConnected:true, value:marker,
        setRangeText(value, start, end) { this.value = this.value.slice(0,start) + value + this.value.slice(end); },
        dispatchEvent(event) { assert.equal(event.type, 'input'); }};
    const fields = [field], calls = [], removed = [], timers = new Set();
    const win = Object.assign(new EventTarget(), {confirm:() => true});
    Object.assign(context, {window:win, document:{querySelectorAll:() => fields, getElementById:() => field},
        Event, setTimeout:fn => { timers.add(fn); return fn; }, clearTimeout:fn => timers.delete(fn),
        fetch:async (url, opts) => {
            calls.push({url, opts, guarded:!!form.deferRichtextRefresh});
            return {ok:true, json:async () => ({ok:true})};
        }});
    const recent = context.filemanRecentUploads({undoUrl:'/undo', owner:'owner', undoBlocked:'blocked', undoUnknown:'retry'},
        () => {}, data => removed.push(data));
    const data = {key:'key', owner:'owner', batch:'batch', uploadId:'id'};
    const receipt = {...result, undo:{token:'token', seconds:300}};
    const offer = (reply = receipt, previous = '', callback = null) => {
        recent.offer(field, data, reply, previous, callback);
        return recent.items.get('key');
    };
    return {offer, recent, win, fields, field, marker, form, calls, removed, context, receipt, timers};
}

test('undo removes just the moved marker after confirmation and never stores the token with the job', async () => {
    const {offer, recent, field, marker, form, calls, removed, timers} = recentFixture();
    const item = offer();
    field.value = 'changed before ' + marker + ' [file=another]saved.txt[/file] after';
    const request = recent.undo(item);
    assert.ok(field.value.includes(marker));
    assert.ok(form.deferRichtextRefresh);
    await recent.undo(item);
    await request;
    assert.equal(calls.length, 1);
    assert.equal(calls[0].guarded, true);
    assert.equal(calls[0].url, '/undo');
    assert.equal(calls[0].opts.headers['X-Fileman-Undo'], 'token');
    assert.deepEqual(JSON.parse(calls[0].opts.body), {uploadId:'id'});
    assert.deepEqual({...removed[0]}, {key:'key', batch:'batch', owner:'owner'});
    assert.equal(field.value, 'changed before  [file=another]saved.txt[/file] after');
    assert.ok(!form.deferRichtextRefresh && !recent.items.size && !timers.size);
});

test('copied or edited marker, second field, cancelled confirmation and stale form all block deletion', async () => {
    const {offer, recent, field, fields, marker, calls, win} = recentFixture();
    const item = offer();
    field.value += marker;
    await recent.undo(item);
    assert.equal(item.error, 'blocked');
    field.value = marker.replace('saved', 'updated');
    await recent.undo(item);
    field.value = marker;
    fields.push({tagName:'INPUT', value:'other,handle'});
    await recent.undo(item);
    fields.pop();
    win.confirm = () => false;
    await recent.undo(item);
    win.confirm = () => true;
    field.form = null;
    await recent.undo(item);
    assert.equal(calls.length, 0);
    assert.equal(field.value, marker);
});

test('a file referenced by both the page and its panel cannot be deleted from either editor', async () => {
    for (const inPanel of [true, false]) {
        const {offer, recent, field, marker, calls, context} = recentFixture();
        const copy = {tagName:'TEXTAREA', value:marker};
        const panel = {contentDocument:{querySelectorAll:() => [inPanel ? field : copy]}};
        context.document.querySelectorAll = selector => selector.startsWith('iframe') ? [panel] : [inPanel ? copy : field];
        const item = offer();
        await recent.undo(item);
        assert.equal(item.error, 'blocked');
        assert.equal(calls.length, 0);
        copy.value = '';
        await recent.undo(item);
        assert.equal(calls.length, 1);
        assert.equal(field.value, '');
    }
});

test('a lost response permits retry, refusal preserves the file and only leaves detach', async () => {
    const {offer, recent, field, marker, context, removed} = recentFixture();
    const item = offer();
    context.fetch = async () => { throw Error('offline'); };
    await recent.undo(item);
    assert.equal(item.error, 'retry');
    assert.ok(item.undo && !item.busy);
    context.fetch = async () => ({ok:true, json:async () => ({ok:false})});
    await recent.undo(item);
    assert.equal(item.error, 'blocked');
    assert.ok(!item.undo && !item.busy);
    assert.equal(field.value, marker);
    recent.detach(item);
    assert.equal(field.value, '');
    assert.equal(removed.length, 1);
    assert.equal(removed[0].key, 'key');
});

test('reused file, previously attached file, expired receipt, submit and dismissal never delete', async () => {
    const {offer, recent, field, marker, form, calls, timers} = recentFixture();
    assert.equal(offer(result, marker), undefined);
    assert.equal(offer({...result, undo:{token:'old', seconds:0}}), undefined);
    const reused = offer(result);
    await recent.undo(reused);
    recent.dismiss(reused);
    assert.equal(field.value, marker);
    const item = offer();
    form.dispatchEvent(new Event('submit'));
    await recent.undo(item);
    assert.ok(!recent.items.size && !timers.size && !calls.length);
    assert.equal(field.value, marker);
});

test('picker deletion checks the exact editor, the receipt and the current selection on execution', async () => {
    const {offer, recent, field, marker, calls, fields, win} = recentFixture();
    const item = offer();
    assert.equal(recent.deletion({...field}, [marker]), undefined);
    assert.equal(recent.deletion(field, [marker, marker]), undefined);
    assert.equal(recent.deletion(field, [marker, '[file=other]old.txt[/file]']), undefined);
    const command = recent.deletion(field, [marker]);
    assert.ok(command && !JSON.stringify(command).includes('token'));
    assert.equal(await command.run(() => false), 'blocked');
    fields.push({tagName:'TEXTAREA', value:marker});
    assert.equal(await command.run(() => true), 'blocked');
    fields.pop();
    win.confirm = () => false;
    await command.run(() => true);
    assert.equal(calls.length, 0);
    item.expires = Date.now() - 1;
    win.confirm = () => true;
    assert.equal(await command.run(() => true), 'blocked');
    assert.equal(calls.length, 0);
    assert.equal(field.value, marker);
});

test('picker deletes only confirmed rows, stops at refusal and ignores the autosize measuring copy', async () => {
    const {offer, recent, field, marker, calls, fields, context, receipt, win} = recentFixture();
    offer();
    const markers = [marker, '[file=other]other.txt[/file]', '[file=after]after.txt[/file]'];
    for (const [index, fh] of ['other', 'after'].entries()) {
        const previous = field.value;
        field.value += '\n' + markers[index + 1];
        recent.offer(field, {key:fh, owner:'owner', uploadId:fh}, {...receipt, fh, fileName:fh + '.txt'}, previous);
    }
    const mirror = {tagName:'TEXTAREA', value:field.value, matches:selector => selector.includes('.autosizejs')};
    fields.push(mirror);
    let prompts = 0;
    win.confirm = message => {
        prompts++;
        assert.ok(message.includes('other.txt') && message.includes('after.txt'));
        return true;
    };
    context.fetch = async (url, opts) => {
        calls.push(JSON.parse(opts.body).uploadId);
        return {ok:true, json:async () => ({ok:calls.length === 1})};
    };
    const applied = [];
    const error = await recent.deletion(field, markers).run(() => true, (index, remove) => {
        applied.push(index);
        remove();
    });
    assert.equal(prompts, 1);
    assert.deepEqual(calls, ['id', 'other']);
    assert.deepEqual(applied, [0]);
    assert.match(error, /other\.txt.*blocked/);
    assert.equal(field.value, '\n' + markers.slice(1).join('\n'));
    assert.equal(recent.deletion(field, [markers[1]]), undefined);
    assert.ok(recent.deletion(field, [markers[2]]));
});

test('gallery permission expires independently and never submits a file undo token', async () => {
    const {recent, field, calls, fields} = recentFixture();
    const marker = field.value = '[img=#photo]';
    let active = true, attempts = 0;
    const gallery = {expires:Date.now() + 30000, available:() => active, remove:async () => { attempts++; return true; }};
    recent.offer(field, {key:'img', owner:'owner', uploadId:'img'}, {title:'photo'}, '', null, null, gallery);
    const cmd = recent.deletion(field, [marker]);
    assert.equal(cmd.expires, gallery.expires);
    active = false;
    assert.equal(recent.deletion(field, [marker]), undefined);
    assert.equal(await cmd.run(() => true), 'blocked');
    active = true;
    fields.push({tagName:'TEXTAREA', value:marker});
    assert.equal(await cmd.run(() => true), 'blocked');
    assert.equal(attempts, 0);
    fields.pop();
    await cmd.run(() => true, (index, remove) => remove());
    assert.equal(attempts, 1);
    assert.equal(field.value, '');
    assert.equal(calls.length, 0);
});

test('single and multiple file fields use the existing removal callbacks, preserving siblings', async () => {
    for (const multi of [true, false]) {
        const {offer, recent, field, win, receipt} = recentFixture();
        Object.assign(field, {tagName:'INPUT', id:'docs_id', value:multi ? 'other,handle' : 'handle'});
        win.unsetOneFile = (name, fh) => { assert.equal(name, 'docs'); field.value = field.value.replace(',' + fh, ''); };
        win.unsetInputFile = name => { assert.equal(name, 'docs'); field.value = ''; };
        const item = offer(receipt, multi ? 'other' : '', (multi ? 'placeFile_' : '') + 'setInputFiledocs');
        await recent.undo(item);
        assert.equal(field.value, multi ? 'other' : '');
    }
});

test('closed picker only recovers its own field and ignores unrelated server receipts in the same bucket', async () => {
    const {open, server, calls, attached, records, copies} = fixture();
    const recover = page => open(page, 'owner', null, true);
    records.set('other', {...remote, key:'other', page:'other-field', uploadId:'other-id'});
    server.pending = [{...remote, uploadId:'other-id', complete:true}, {...remote, uploadId:'unknown', complete:true}];
    await recover('my-field').ready;
    assert.deepEqual(calls, []);
    records.set('mine', {...remote, key:'mine', page:'my-field', copied:true});
    copies.set('mine', original);
    server.pending.push(remote);
    const manager = recover('my-field');
    await manager.ready;
    await manager.online();
    assert.deepEqual(calls, ['pending','status','send:1']);
    assert.deepEqual(attached, []);
    assert.equal(manager.jobs.size, 1);
    assert.equal(manager.first().state, 'complete');
    server.status = {...server.status, ...result};
    await manager.first().command('attach');
    assert.deepEqual(attached, ['handle']);
    assert.deepEqual([...records.keys()], ['other']);
});

test('restart with copy resumes bytes and requires attachment to the current field', async () => {
    const {open, server, calls, attached, copies, records} = fixture();
    server.send = () => interrupted;
    await open().add([original], true);
    assert.equal(copies.size, 1);
    assert.equal([...records.values()][0].uploadId, remote.uploadId);
    server.send = () => result;
    const dialog = open();
    await dialog.ready;
    await dialog.online();
    assert.equal(dialog.first().state, 'complete');
    assert.deepEqual(attached, []);
    assert.equal(copies.size, 0);
    server.status = {...server.status, ...result};
    await dialog.resume(dialog.first());
    assert.deepEqual(attached, ['handle']);
    assert.equal(records.size, 0);
    assert.deepEqual(calls, ['pending', 'init:file.txt', 'send:0', 'pending', 'status', 'send:1', 'status', 'ack']);
});

test('missing copy, different dialog, wrong bytes and cancelled receipt', async () => {
    const {open, server, calls, attached, storage, records} = fixture();
    server.send = () => interrupted;
    storage.copy = async () => false;
    await open().add([original], true);
    server.send = () => result;
    const dialog = open('another');
    await dialog.ready;
    const job = dialog.first();
    assert.equal(job.state, 'paused');
    await dialog.resume(job);
    assert.equal(job.state, 'select');
    await dialog.resume(job, file('Abcdefghij'));
    assert.equal(job.state, 'mismatch');
    await dialog.resume(job, original);
    assert.equal(job.state, 'complete');
    assert.deepEqual(calls.filter(s => s.startsWith('send')), ['send:0', 'send:1']);
    await dialog.cancel(job);
    assert.equal(records.size, 0);
    assert.equal(calls.at(-1), 'discard');
    assert.deepEqual(attached, []);
});

test('lost final response without local records needs neither bytes nor a second init', async () => {
    const {open, server, calls, attached} = fixture();
    server.pending = [{...remote, complete: true}];
    server.status = {...server.status, ...result};
    const dialog = open();
    await dialog.ready;
    await dialog.online();
    assert.equal(dialog.first().state, 'complete');
    await dialog.resume(dialog.first());
    assert.deepEqual(calls, ['pending', 'status', 'status', 'ack']);
    assert.deepEqual(attached, ['handle']);
});

test('reload between init and its response recovers the original session only once', async () => {
    const {open, server, calls, records} = fixture();
    const key = 'a'.repeat(32);
    records.set(key, {key, page: 'dialog', name: remote.name, size: remote.size});
    server.pending = [{...remote, clientId: key}];
    const dialog = open();
    await dialog.ready;
    await dialog.online();
    assert.equal(dialog.jobs.size, 1);
    assert.equal(dialog.first().state, 'select');
    await dialog.resume(dialog.first(), original);
    assert.deepEqual(calls, ['pending', 'status', 'status', 'send:1']);
});

test('network returns while live, duplicate selections attach only once', async () => {
    const {open, server, calls, attached} = fixture();
    const dialog = open();
    server.send = () => interrupted;
    await dialog.add([original], false);
    assert.equal(dialog.first().state, 'interrupted');
    server.status = {...server.status, ...result};
    await dialog.online();
    await dialog.add([original], false);
    assert.deepEqual(calls, ['pending', 'init:file.txt', 'send:0', 'status', 'ack']);
    assert.deepEqual(attached, ['handle']);
});

test('public dialog keeps no persistent queue or copy', async () => {
    const {open, calls, copies, records} = fixture();
    await open('guest', null).add([original], true);
    assert.deepEqual(calls, ['init:file.txt', 'send:0']);
    assert.equal(copies.size + records.size, 0);
});

test('a second form leaves live jobs with the original form and distinguishes two filenames with equal bytes', async () => {
    const {open, server, records, attached, context} = fixture();
    server.send = () => interrupted;
    const first = open();
    await first.add([original], true);
    context.filemanUploadCenter.inUse = key => records.has(key);
    const second = open('another');
    await second.ready;
    assert.equal(second.jobs.size, 0);
    server.send = () => result;
    await first.online();
    await first.add([original, Object.assign(file('abcdefghij'), {name:'other.txt'})], false);
    assert.equal(attached.length, 2);
});

test('reselection starts with accepted bytes and retires only an abandoned upload in the same field on success', async () => {
    for (const kind of ['interrupted','failed','other field','unknown field','renamed','paused','busy']) {
        const {open, server, calls, context, records, attached} = fixture();
        const client = context.filemanUploadClient;
        server.ids = ['new-upload'];
        server.send = () => interrupted;
        let reuse = false;
        context.filemanUploadClient = () => {
            const transport = client();
            if (reuse) transport.init = async () => ({...server.status, uploadId:'new-upload', reusedFrom:remote.uploadId});
            return transport;
        };
        let queue = open();
        await queue.add([original], true);
        if (kind === 'other field') {
            queue = open('another');
            await queue.ready;
        }
        const old = queue.first();
        if (kind === 'unknown field') old.data.page = null;
        if (kind === 'paused') await old.command('pause');
        if (kind === 'busy') old.busy = true;
        const next = kind === 'renamed' ? Object.assign(file('abcdefghij'), {name:'alias.txt'}) : original;
        reuse = true;
        const job = queue.prepare(next, true);
        let progress;
        server.send = () => {
            progress = job.percent;
            return kind === 'failed' ? interrupted : result;
        };
        await queue.run(job);
        assert.equal(progress, 40);
        assert.ok(calls.includes('send:1'));
        assert.equal(calls.includes('discard'), kind === 'interrupted', kind);
        assert.equal(records.has(old.data.key), kind !== 'interrupted', kind);
        assert.equal(attached.length, kind === 'failed' ? 0 : 1);
    }
});

test('Stop releases the local copy, while cancelling a single file always discards its parts', async () => {
    for (const action of ['stop', 'cancel']) {
        const {open, server, calls, records, copies} = fixture();
        server.send = () => interrupted;
        const queue = open();
        await queue.add([original], true);
        await queue.first().command(action);
        assert.equal(calls.at(-1), action === 'stop' ? 'stop' : 'discard');
        assert.equal(records.size + copies.size + queue.jobs.size, 0);
    }
});

test('transport skips received ranges and does not retry an aborted request', async () => {
    const context = environment(), chunks = [], progress = [];
    let abort = false;
    context.XMLHttpRequest = class {
        upload = {};
        open() {}
        setRequestHeader(key, value) { if (key === 'X-Chunk-Index') this.index = Number(value); }
        async send(bytes) {
            chunks.push([this.index, await bytes.text()]);
            this.upload.onprogress({lengthComputable: true, loaded: bytes.size});
            this.status = abort ? 0 : 200;
            if (abort) this.onabort();
            this.responseText = JSON.stringify(this.index === 2 ? result : {ok: true, received: 8});
            this.onloadend();
        }
    };
    const state = {uploadId: remote.uploadId, chunkSize: 4, received: 4, missing: [[0, 0], [2, 2]]};
    const send = () => context.filemanUploadClient('/upload', 'error').send(original, state, p => progress.push(p));
    assert.equal((await send()).fh, result.fh);
    assert.deepEqual(chunks, [[0, 'abcd'], [2, 'ij']]);
    assert.deepEqual(progress, [80, 99]);
    abort = true;
    assert.equal((await send()).interrupted, true);
    assert.equal(chunks.length, 3);
});

function measureReads(context) {
    const read = context.readBlobBuffer, sizes = [];
    context.readBlobBuffer = blob => { sizes.push(blob.size); return read(blob); };
    return sizes;
}

test('whole and part hashes share a read with native, failed and unavailable Web Crypto', async () => {
    const MiB = 1048576;
    const bytes = Buffer.alloc(17 * MiB + 57);
    for (let i = 0; i < bytes.length; i++) bytes[i] = i % 251;
    for (const [crypto, size, chunkSize] of [
        [webcrypto, 129, 63], [webcrypto, bytes.length, 2 * MiB],
        [webcrypto, bytes.length, 2 * MiB + 3], [undefined, 213, 7],
        [undefined, 3 * MiB + 55, MiB + 19], [{subtle:{digest() { throw Error('disabled'); }}}, MiB + 56, 1001]
    ]) {
        const context = environment();
        context.self.crypto = crypto;
        context.matchMedia = () => ({matches:true});
        context.filemanUploadCenter.partHashing = {chunkSize, maxParts:8192};
        const reads = measureReads(context), source = bytes.subarray(0, size);
        const verified = await context.filemanHashUpload(file(source), () => false, true);
        assert.equal(verified.sha256, hash(source));
        assert.equal(reads.reduce((sum, n) => sum + n, 0), size);
        if (size > 16 * MiB || !crypto) assert.ok(Math.max(...reads) <= MiB);
        assert.equal(verified.parts.hashes.length, Math.ceil(size / chunkSize));
        for (const [i, digest] of verified.parts.hashes.entries()) {
            assert.equal(digest, hash(source.subarray(i * chunkSize, (i + 1) * chunkSize)));
        }
    }
});

test('only managed multi-part uploads within the index limit precompute part hashes', async () => {
    const context = environment();
    const check = (managed, server) => context.filemanHashUpload(original, () => false, managed, server);
    assert.equal((await check(true)).parts, null);
    context.filemanUploadCenter.partHashing = {chunkSize:4, maxParts:3};
    assert.equal((await check(false)).parts, null);
    assert.equal((await check(true, {chunkSize:4})).parts, null);
    for (const chunkSize of [0, 3, 10, 11]) {
        context.filemanUploadCenter.partHashing.chunkSize = chunkSize;
        assert.equal((await check(true)).parts, null);
    }
    const {parts} = await check(true, {chunkSize:4, matchParts:32, missing:[[0,0],[2,2]]});
    assert.equal(parts.chunkSize, 4);
    assert.deepEqual(Array.from(parts.hashes), [hash('abcd'), undefined, hash('ij')]);
});

test('the negotiated chunk size wins and the transport reads only absent hashes', async () => {
    for (const chunkSize of [4, 3]) {
        const context = environment(), reads = measureReads(context), probes = [];
        context.filemanUploadCenter.partHashing = {chunkSize:4, maxParts:8192};
        context.filemanUploadStore = () => ({list:async () => [], save:async () => true, remove:async () => {}});
        context.XMLHttpRequest = class {
            open() {}
            setRequestHeader() {}
            send(body) {
                const request = JSON.parse(body);
                let reply = {ok:true};
                if (request.init) {
                    assert.equal(request.sha256, remote.sha256);
                    assert.equal(request.parts, undefined);
                    Object.assign(reply, {uploadId:remote.uploadId, chunkSize, matchParts:2});
                } else if (request.action === 'parts') {
                    probes.push(...request.parts);
                    const received = Math.min(original.size, probes.length * chunkSize);
                    Object.assign(reply, {matched:request.parts.map(([i]) => i), received});
                    if (received === original.size) Object.assign(reply, result);
                }
                this.status = 200;
                this.responseText = JSON.stringify(reply);
                this.onloadend();
            }
        };
        let attached;
        const manager = context.filemanUploadManager({app:'test', owner:'owner', restore:false},
            null, (job, receipt) => { attached = receipt.fh; return true; });
        await manager.add([original], false);
        assert.equal(attached, result.fh);
        assert.deepEqual(reads, chunkSize === 4 ? [10] : [10, 3, 3, 3, 1]);
        const text = await original.text();
        assert.equal(probes.length, Math.ceil(text.length / chunkSize));
        for (const [i, digest] of probes) assert.equal(digest, hash(text.slice(i * chunkSize, (i + 1) * chunkSize)));
    }
});

test('pause during hashing drops incomplete results, pause during transfer preserves them', async () => {
    const {context, open, server, calls, records} = fixture();
    context.filemanUploadCenter.partHashing = {chunkSize:4, maxParts:8192};
    context.self.crypto = null;
    const dialog = open(), job = dialog.prepare(original, false);
    const read = context.readBlobBuffer, sizes = [];
    context.readBlobBuffer = async blob => {
        sizes.push(blob.size);
        if (sizes.length === 1) await job.command('pause');
        return read(blob);
    };
    server.send = () => interrupted;
    const running = dialog.run(job);
    await tick();
    assert.equal(job.state, 'paused');
    assert.ok(!job.verified);
    assert.deepEqual(calls, ['pending']);
    await job.command('resume');
    await running;
    assert.equal(job.state, 'interrupted');
    assert.deepEqual(sizes, [4, 4, 4, 2]);
    assert.equal(job.verified.parts.hashes[1], hash('efgh'));
    assert.equal(JSON.stringify([...records.values()]).includes(hash('efgh')), false);
    await job.command('pause');
    server.send = () => result;
    await job.command('resume');
    assert.deepEqual(sizes, [4, 4, 4, 2]);
    assert.equal(job.verified, null);
});

test('recovery uses the original session size and hashes only missing parts after reload', async () => {
    const {context, open, server, records, copies} = fixture();
    const reads = measureReads(context), key = 'a'.repeat(32);
    context.filemanUploadCenter.partHashing = {chunkSize:3, maxParts:8192};
    records.set(key, {...remote, key, page:'dialog', copied:true});
    copies.set(key, original);
    Object.assign(server.status, {chunkSize:4, matchParts:32, missing:[[1,2]]});
    server.send = () => interrupted;
    const dialog = open();
    await dialog.ready;
    await dialog.online();
    const job = dialog.first();
    assert.deepEqual(Array.from(job.verified.parts.hashes), [undefined, hash('efgh'), hash('ij')]);
    assert.deepEqual(reads, [10]);
    await dialog.cancel(job);
    assert.equal(job.verified, null);
});

test('selecting originals shares verification with resume but never with a replacement file', async () => {
    const {context, open, server} = fixture();
    const reads = measureReads(context);
    context.filemanUploadCenter.partHashing = {chunkSize:4, maxParts:8192};
    server.pending = [remote];
    server.send = () => interrupted;
    const dialog = open();
    await dialog.ready;
    const job = dialog.first();
    await dialog.resume(job);
    assert.equal(job.state, 'select');
    const [[matched, selected]] = await context.filemanMatchOriginals([job], [original]);
    await matched.command('select', selected);
    assert.equal(job.state, 'interrupted');
    assert.equal(job.verified.parts.hashes[0], hash('abcd'));
    assert.deepEqual(reads, [10]);
    await dialog.resume(job, file('Abcdefghij'));
    assert.equal(job.state, 'mismatch');
    assert.equal(job.verified, null);
    assert.deepEqual(reads, [10, 10]);
});

test('OPFS copy above 128 MiB uses the current quota and cleans up incomplete writes', async () => {
    const context = environment();
    const MiB = 1048576, key = 'a'.repeat(32);
    let writes = 0, removed = 0, available = 400, actual = 150;
    const directory = {
        removeEntry: async () => removed++,
        getFileHandle: async () => ({
            createWritable: async () => ({}),
            getFile: async () => ({size: actual * MiB})
        })
    };
    context.navigator.storage = {
        getDirectory: async () => directory,
        estimate: async () => ({quota: 600 * MiB, usage: (600 - available) * MiB})
    };
    const storage = context.filemanUploadStore('test');
    const largeFile = {size: 150 * MiB, stream: () => ({pipeTo: async () => { writes++; }})};
    assert.equal(await context.filemanCopyLimit(), 195 * MiB);
    assert.ok(await storage.copy(key, largeFile));
    available = 309;
    assert.equal(await storage.copy(key, largeFile), false);
    assert.equal(writes, 1);
    available = 400;
    actual--;
    assert.equal(await storage.copy(key, largeFile), false);
    assert.equal(removed, 1);
    for (available of [9, -5, NaN]) assert.equal(await context.filemanCopyLimit(), 0);
    context.navigator.storage.estimate = async () => { throw Error('private mode'); };
    assert.equal(await context.filemanCopyLimit(), 0);
});

const large = {threshold: original.size, interrupted: 'Interrupted'};
test('one large file starts directly with or without space for a recovery copy', async () => {
    for (const available of [true, false]) {
        const {open, server, storage, calls, attached, copies, records} = fixture();
        if (!available) storage.copy = async () => false;
        let copied;
        server.send = () => { copied = copies.size; return result; };
        await open('dialog', 'user', large).add([original], true);
        assert.equal(copied, Number(available));
        assert.deepEqual(calls, ['pending', 'init:file.txt', 'send:0', 'ack']);
        assert.deepEqual(attached, ['handle']);
        assert.equal(copies.size + records.size, 0);
    }
});

for (const [count, threshold] of [[2, 1000], [2, 2], [20, 1000]]) {
    test(count + ' files with threshold ' + threshold + ' start together without any further choice', async () => {
        const {open, calls, attached, copies, records} = fixture();
        const files = Array.from({length:count}, (_, index) => Object.assign(file('a'), {name:index + '.txt'}));
        const dialog = open('dialog', 'user', {threshold});
        await dialog.add(files, true);
        assert.deepEqual(calls, ['pending', ...files.flatMap(item => ['init:' + item.name, 'send:0', 'ack'])]);
        assert.equal(attached.length, count);
        assert.equal(copies.size + records.size, 0);
    });
}

test('recovery never attaches an incomplete or mismatched legacy transfer', async () => {
    for (const state of ['incomplete', 'changed']) {
        const {open, context, calls, attached, server, records} = fixture();
        const key = 'b'.repeat(32);
        records.set(key, {...remote, key, page:'dialog'});
        server.pending = [remote];
        context.navigator.locks = {request: async (name, opts, run) =>
            run(name === 'fileman-transfer-existing' && opts.ifAvailable ? null : {})};
        if (state === 'changed') Object.assign(server.status, result, {fileHash:'different'});
        const dialog = open('dialog', 'user', large);
        await dialog.ready;
        await dialog.online();
        assert.deepEqual(calls, ['pending', 'status']);
        assert.deepEqual(attached, []);
        assert.equal(dialog.first().state, state === 'incomplete' ? 'interrupted' : 'error');
    }
});

test('reload waits for the tab lock even without a file copy, then requires explicit attachment', async () => {
    const {open, context, server, calls, attached, records} = fixture();
    const key = 'b'.repeat(32);
    records.set(key, {...remote, key, page: 'dialog'});
    server.pending = [remote];
    let release;
    const lock = new Promise(resolve => { release = resolve; });
    context.navigator.locks = {request: async (name, opts, run) => {
        if (name !== 'fileman-transfer-existing') return run({});
        if (opts.ifAvailable) return run(null);
        await lock;
        return run({});
    }};
    const dialog = open('dialog', 'user', large);
    await dialog.ready;
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(dialog.first().state, 'remote');
    assert.deepEqual(calls, ['pending']);
    Object.assign(server.status, result);
    release();
    await dialog.online();
    assert.equal(dialog.first().state, 'complete');
    assert.deepEqual(attached, []);
    await dialog.resume(dialog.first());
    assert.deepEqual(attached, ['handle']);
    assert.deepEqual(calls, ['pending', 'status', 'status', 'ack']);
});

test('one ordered batch backs up queued files before the active upload finishes', async () => {
    const {open, server, records, attached, copies, calls} = fixture();
    const dialog = open();
    let unblock, signal;
    const started = new Promise(resolve => { signal = resolve; });
    server.send = () => new Promise(resolve => { unblock = resolve; signal(); });
    const files = Array.from({length: 50}, (_, i) => Object.assign(file('payload' + i), {name: i + '.txt'}));
    const running = dialog.add(files, true);
    await started;
    assert.equal(copies.size, 50);
    const saved = [...records.values()];
    assert.equal(new Set(saved.map(data => data.batch)).size, 1);
    assert.match(saved[0].batch, /^[a-f0-9]{32}$/);
    assert.deepEqual(saved.map(data => data.position), files.map((_, i) => i));
    assert.equal(calls.filter(action => action.startsWith('init:')).length, 1);
    server.send = () => result;
    unblock(result);
    await running;
    assert.deepEqual(calls.filter(action => action.startsWith('init:')), files.map(file => 'init:' + file.name));
    assert.equal(attached.length, 50);
    assert.equal(records.size + copies.size, 0);
});

test('pause aborts the request, resumes from server status and cancelling a queued item releases its copy', async () => {
    const {open, server, records, copies, calls, attached} = fixture();
    const dialog = open();
    let unblock, signal;
    const started = new Promise(resolve => { signal = resolve; });
    server.send = () => new Promise(resolve => { unblock = resolve; signal(); });
    const running = dialog.add([original, file('later')], true);
    await started;
    const [active, queued] = [...dialog.jobs];
    active.client.cancel = () => unblock(interrupted);
    await active.command('pause');
    await queued.command('cancel');
    assert.equal(copies.size, 1);
    assert.equal(records.get(active.data.key).paused, true);
    server.send = () => result;
    await active.command('resume');
    await running;
    assert.deepEqual(calls, ['pending', 'init:file.txt', 'send:0', 'status', 'send:1', 'ack']);
    assert.equal(attached.length, 1);
    assert.equal(records.size + copies.size, 0);
});

test('the server decides when to retry a quota reservation, cancellation wakes the timer', async () => {
    for (const cancel of [false, true]) {
        const {context} = fixture();
        let attempts = 0, uploaded = 0, wake, cleared, signal;
        const waiting = new Promise(resolve => { signal = resolve; });
        const ids = [], delays = [];
        context.setTimeout = (fn, delay) => { wake = fn; delays.push(delay); signal(); return 42; };
        context.clearTimeout = id => { cleared = id; };
        context.filemanUploadClient = () => ({
            init: async data => {
                ids.push(data.clientId);
                return ++attempts === 1 ? {ok:false, retryAfter:37} : {ok:true, uploadId:'active'};
            },
            send: async () => result, control: async () => ({ok:true})
        });
        const manager = context.filemanUploadManager({app:'test', owner:'owner', token:'token', restore:false},
            () => {}, () => { uploaded++; return true; });
        const job = manager.prepare(original, true);
        const running = manager.run(job);
        await waiting;
        assert.equal(job.state, 'waiting');
        assert.deepEqual(delays, [37000]);
        if (cancel) await manager.cancel(job);
        else wake();
        await running;
        assert.equal(attempts, cancel ? 1 : 2);
        assert.equal(uploaded, cancel ? 0 : 1);
        if (cancel) assert.equal(cleared, 42);
        else assert.equal(ids[0], ids[1]);
    }
});

test('reselection matches same-name originals by hash, preserves order and never reuses a file', async () => {
    const context = environment();
    const originals = [file('def'), file('abc'), file('bad')];
    const jobs = ['abc', 'def', 'abc'].map(text => ({data: {name:'file.txt', size:3, sha256:hash(text)}}));
    const matches = await context.filemanMatchOriginals(jobs, originals);
    assert.equal(matches.length, 2);
    assert.equal(matches[0][1], originals[1]);
    assert.equal(matches[1][1], originals[0]);
    const summary = context.filemanUploadSummary([{state:'complete',size:10}, {state:'sending',size:90,percent:50}]);
    assert.equal(summary.count, '1/2');
    assert.equal(summary.percent, 55);
});

test('reload sorts by the saved position and requires explicit attachment even for previous receipts', async () => {
    const {open, server, records, attached} = fixture();
    server.status = {...server.status, ...result, acknowledged:true};
    server.ids = ['id0','id1','id2'];
    for (const position of [2,0,1]) {
        records.set(position, {...remote, key:position, position, batch:'batch', delivered:true, page:'dialog',
            created:1, uploadId:'id' + position});
    }
    const restored = open();
    await restored.ready;
    const jobs = [...restored.jobs];
    assert.deepEqual(jobs.map(job => job.data.position), [0,1,2]);
    await restored.online();
    assert.deepEqual(attached, []);
    assert.ok(jobs.every(job => job.state === 'complete'));
    for (const job of jobs) await job.command('attach');
    assert.equal(attached.length, 3);
});
