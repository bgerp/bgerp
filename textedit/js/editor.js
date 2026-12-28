/* global bgCodeMirror, filemanEditor */
function texteditInit() {
    'use strict';
    var root = document.getElementById('textedit');
    var config = JSON.parse(root.dataset.config);
    var message = root.querySelector('.textedit-status');
    var save = root.querySelector('.textedit-save');
    var editor, token, timer, heartbeat, busy = false, queued = false;
    var revision = 0, saved = 0, failed = false;

    function status(code, error, value) {
        var text = message.dataset[code] || message.dataset.unavailable;
        message.textContent = value == null ? text : text.replace('%s', function () { return value; });
        message.classList.toggle('error', !!error);
        save.disabled = busy || revision === saved;
        filemanEditor.setState(!token, revision !== saved);
    }

    async function request(data) {
        var controller = new AbortController();
        var timeout = setTimeout(function () { controller.abort(); }, 30000);
        try {
            var response = await fetch(config.url, {
                method: 'POST', credentials: 'same-origin', signal: controller.signal,
                headers: {'Content-Type': 'application/json'}, body: JSON.stringify(data)
            });
            if (response.redirected || response.status === 401 || response.status === 403) {
                return {status: 'denied'};
            }
            if (!response.ok) throw new Error('HTTP ' + response.status);
            return await response.json();
        } finally {
            clearTimeout(timeout);
        }
    }

    function release() {
        if (!token) return;
        var body = JSON.stringify({action: 'close', token: token});
        token = null;
        clearInterval(heartbeat);
        clearTimeout(timer);
        navigator.sendBeacon(config.url, new Blob([body], {type: 'application/json'}));
    }

    function schedule(delay) {
        clearTimeout(timer);
        timer = setTimeout(write, delay);
    }

    function changed() {
        revision++;
        failed = false;
        status('dirty');
        schedule(2000);
    }

    function write() {
        if (!token || revision === saved) return;
        clearTimeout(timer);
        if (busy) {
            queued = true;
        } else {
            sync(true);
        }
    }

    // Only one request in flight. A save confirms exactly the snapshot it sent.
    async function sync(writing) {
        if (!token || busy) return;
        busy = true;
        var seq = revision;
        var data = {action: writing ? 'save' : 'ping', token: token};
        if (writing) {
            data.seq = seq;
            data.text = editor.getText();
            status('saving');
        }
        try {
            var result = await request(data);
            if (!token) return;
            switch (result.status) {
                case 'saved':
                    saved = seq;
                    failed = false;
                    status(saved === revision ? 'saved' : 'dirty');
                    break;
                case 'active':
                    if (revision === saved) status('active');
                    break;
                case 'encoding':
                case 'size':
                    failed = revision === seq;
                    if (failed) status(result.status, true);
                    break;
                case 'denied':
                case 'expired':
                case 'stale':
                case 'changed':
                    release();
                    editor.setReadOnly(true);
                    save.hidden = true;
                    status(result.status === 'stale' ? 'changed' : result.status, true);
                    break;
                default:
                    throw new Error('No confirmation');
            }
        } catch (error) {
            status('retry', true);
            if (writing) schedule(5000);
        } finally {
            busy = false;
            save.disabled = revision === saved;
            if (queued) {
                queued = false;
                write();
            }
        }
    }

    function check() {
        if (!failed && revision !== saved) write();
        else sync(false);
    }

    // A waiting tab only observes the lock. A reload obtains the latest bytes first.
    function watchLock(initial) {
        var reload = root.querySelector('.textedit-reload');
        reload.href = window.location.href;
        function show(result) {
            reload.hidden = result.status !== 'available';
            if (result.status === 'locked' && result.editor) status('by', false, result.editor);
            else if (result.status === 'locked' && result.ownTab) status('own');
            else status(result.status, result.status === 'denied');
        }
        async function refresh() {
            if (busy || document.hidden) return;
            busy = true;
            try {
                var result = await request({action: 'check'});
                if (result.status !== 'busy') show(result);
                if (result.status === 'denied' || result.status === 'readonly') stop();
            } catch (error) {
                reload.hidden = true;
                status('retry', true);
            } finally {
                busy = false;
            }
        }
        function stop() {
            clearInterval(heartbeat);
            window.removeEventListener('focus', refresh);
            document.removeEventListener('visibilitychange', refresh);
        }
        show(initial);
        heartbeat = setInterval(refresh, 10000);
        window.addEventListener('focus', refresh);
        document.addEventListener('visibilitychange', refresh);
    }

    function init(result) {
        if (typeof result.text !== 'string') {
            status(result.status, true);
            return;
        }
        token = result.token;
        root.querySelector('.textedit-encoding').textContent = result.encoding;
        config.text = result.text;
        config.mixedEol = result.mixedEol;
        config.lineNumbers = true;
        config.readOnly = !token;
        config.dark = filemanEditor.dark;
        config.label = root.querySelector('.textedit-name').textContent;
        config.onSave = write;
        config.onChange = changed;
        editor = bgCodeMirror.create(root.querySelector('.textedit-content'), config);
        window.addEventListener('filemanThemeChange', function (event) {
            editor.setDark(event.detail);
        });
        if (result.status === 'locked') {
            watchLock(result);
            return;
        }
        status(result.status, false, result.version);
        if (result.status === 'historical' && config.current) {
            var current = root.querySelector('.textedit-current');
            current.href = config.current;
            current.hidden = false;
        }
        if (!token) return;
        save.hidden = false;
        save.addEventListener('click', write);
        window.addEventListener('keydown', function (event) {
            if (!event.defaultPrevented && (event.ctrlKey || event.metaKey) && event.code === 'KeyS') {
                event.preventDefault();
                write();
            }
        });
        heartbeat = setInterval(check, config.heartbeat);
        window.addEventListener('online', check);
        document.addEventListener('visibilitychange', function () {
            if (document.hidden) write();
            else check();
        });
        window.addEventListener('beforeunload', function (event) {
            if (revision !== saved) {
                event.preventDefault();
                event.returnValue = '';
            }
        });
        window.addEventListener('pagehide', release);
        window.addEventListener('pageshow', function (event) {
            if (event.persisted) {
                if (revision === saved) window.location.reload();
                else {
                    editor.setReadOnly(true);
                    save.hidden = true;
                    status('expired', true);
                }
            }
        });
    }

    request({action: 'open'}).then(init).catch(function () {
        release();
        status('unavailable', true);
    });
}
