/** Гласов вход към обичайната форма; платено аудио само при включен говорител. */
function aiVoiceInit(config) {
    if (document.getElementById('aiVoiceControls')) return;
    var heading = document.querySelector('.aiChat h2, .aiChat-startCaption');
    if (!heading) return;
    var labels = config.labels;
    var controls = document.createElement('span');
    controls.id = 'aiVoiceControls';
    controls.className = 'aiVoice-controls';
    var icons = {
        mic: '<rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10v2a7 7 0 0 0 14 0v-2M12 19v3m-4 0h8"/>',
        stop: '<rect x="5" y="5" width="14" height="14" rx="2" fill="currentColor"/>',
        speaker: '<path d="M11 4 5 9H2v6h3l6 5zM15 8a6 6 0 0 1 0 8m3-11a10 10 0 0 1 0 14"/>',
        pause: '<path d="M8 5v14M16 5v14" stroke-width="4"/>'
    };
    function setIcon(element, name) {
        element.innerHTML = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + icons[name] + '</svg>';
    }
    function button(label, icon) {
        var element = document.createElement('button');
        element.type = 'button';
        element.title = label;
        element.setAttribute('aria-label', label);
        element.setAttribute('aria-pressed', 'false');
        setIcon(element, icon);
        element.className = 'aiVoice-button';
        return element;
    }
    var mic = button(labels.mic, 'mic');
    if (config.canListen) controls.appendChild(mic);
    var activeTurn = 0;
    var paused = false;
    var speakers = new Map();
    var status = document.createElement('span');
    status.className = 'aiVoice-status';
    status.setAttribute('role', 'status');
    var composer = document.querySelector('.aiChat-composer');
    if (composer) {
        composer.classList.add('aiVoice-composer');
        composer.appendChild(controls);
        composer.insertAdjacentElement('afterend', status);
    } else heading.insertAdjacentElement('afterend', status);
    var storageKey = 'aiVoice:' + config.userId;
    var saved = {};
    try { saved = JSON.parse(sessionStorage.getItem(storageKey) || '{}'); } catch (ignore) {}
    var sameDialog = saved.dialogId === config.dialogId || saved.newDialog === true;
    var enabled = config.canSpeak && sameDialog && saved.enabled === true;
    var lastTurn = sameDialog ? (saved.lastTurn || 0) : 0;
    var audio = new Audio();
    var playbackUrl = null;
    var playbackVersion = 0;
    var blocked = false;
    var recorder = null;
    var stream = null;
    var recordingTimer = null;
    var silenceTimer = null;
    var inputContext = null;
    var acquiring = false;
    var transcribing = false;
    var leaving = false;
    var submitting = false;
    var snapshotSignature = null;
    // Не презареждаме вече показан отговор или активен запис/плейър.
    window.aiVoiceCanRefresh = function (signature) {
        return !submitting && !activeTurn && !acquiring && !transcribing && !recorder
            && signature !== snapshotSignature;
    };
    var pollTimer = null;
    var recover = document.createElement('button');
    recover.type = 'button';
    recover.className = 'button';
    recover.textContent = labels.recover;
    recover.hidden = true;
    status.insertAdjacentElement('afterend', recover);
    var requests = new Map();
    var blobs = new Map();
    function message(text) { status.textContent = text || ''; }
    function persist(newDialog) {
        try { sessionStorage.setItem(storageKey, JSON.stringify({dialogId: config.dialogId,
            enabled: enabled, lastTurn: lastTurn, newDialog: !!newDialog})); } catch (ignore) {}
    }
    function updateSpeaker() {
        speakers.forEach(function (speaker, turnId) {
            var playing = turnId === activeTurn && !paused;
            var title = playing ? labels.pause : (turnId === activeTurn && paused ? labels.resume : labels.speaker);
            // Avoid mutations when polling replaces neither the button nor its state.
            if (speaker.title !== title) {
                setIcon(speaker, playing ? 'pause' : 'speaker');
                speaker.title = title;
                speaker.setAttribute('aria-label', title);
                speaker.setAttribute('aria-pressed', String(playing));
            }
        });
        persist(false);
    }
    function stopAudio() {
        playbackVersion++;
        blocked = false;
        audio.pause();
        audio.removeAttribute('src');
        audio.load();
        if (playbackUrl) URL.revokeObjectURL(playbackUrl);
        playbackUrl = null;
        activeTurn = 0;
        paused = false;
        updateSpeaker();
    }
    function tryPlay(version) {
        if (!enabled || paused || version !== playbackVersion || leaving) return;
        audio.play().then(function () {
            if (version === playbackVersion && !paused) { blocked = false; message(labels.playing); }
        }).catch(function () {
            if (version === playbackVersion && enabled) { blocked = true; message(labels.blocked); }
        });
    }
    audio.addEventListener('ended', function () { if (!activeTurn) return; activeTurn = 0; paused = false; updateSpeaker(); message(''); });
    function payload(operation) {
        var data = new URLSearchParams();
        data.append('operation', operation);
        data.append('voiceToken', config.token);
        return data;
    }
    async function fetchResponse(data) {
        var response = await fetch(config.url, {method: 'POST', credentials: 'same-origin', body: data});
        if (!response.ok || !(response.headers.get('content-type') || '').includes('application/x-ndjson')) {
            var result;
            try { result = await response.json(); } catch (ignore) {}
            throw new Error(result && result.error ? result.error : labels.failed);
        }
        return response;
    }
    async function speak(turnId) {
        if (!enabled || !turnId || acquiring || transcribing || (recorder && recorder.state === 'recording')) return;
        stopAudio();
        activeTurn = turnId;
        updateSpeaker();
        var version = playbackVersion;
        message(labels.loading);
        try {
            if (blobs.has(turnId)) {
                playbackUrl = URL.createObjectURL(blobs.get(turnId));
                audio.src = playbackUrl;
                tryPlay(version);
                return;
            }
            if (requests.has(turnId)) {
                await requests.get(turnId);
                if (version === playbackVersion && enabled && blobs.has(turnId)) speak(turnId);
                return;
            }
            var data = payload('speak');
            data.append('turnId', turnId);
            var work = (async function () {
                var response = await fetchResponse(data);
                var parts = [];
                var source = null;
                var buffer = null;
                var queue = [];
                var complete = false;
                var size = 0;
                function append() {
                    if (!source || !buffer || buffer.updating || source.readyState !== 'open') return;
                    try {
                        if (queue.length) buffer.appendBuffer(queue.shift());
                        else if (complete) source.endOfStream();
                    } catch (ignore) { source = null; buffer = null; queue = []; }
                }
                if (enabled && version === playbackVersion && window.MediaSource
                    && MediaSource.isTypeSupported('audio/mpeg') && response.body) {
                    source = new MediaSource();
                    playbackUrl = URL.createObjectURL(source);
                    audio.src = playbackUrl;
                    source.addEventListener('sourceopen', function () {
                        if (!source || version !== playbackVersion) return;
                        try {
                            buffer = source.addSourceBuffer('audio/mpeg');
                            buffer.addEventListener('updateend', append);
                            append();
                            tryPlay(version);
                        } catch (ignore) { source = null; }
                    }, {once: true});
                }
                var finished = false;
                function frame(line) {
                    if (!line.trim()) return;
                    var event = JSON.parse(line);
                    if (event.error) throw new Error(event.error);
                    if (event.done) { finished = true; return; }
                    if (typeof event.audio !== 'string' || finished) throw new Error(labels.failed);
                    var binary = atob(event.audio);
                    var chunk = Uint8Array.from(binary, function (char) { return char.charCodeAt(0); });
                    size += chunk.byteLength;
                    if (size > config.maxBytes) throw new Error(labels.failed);
                    parts.push(chunk);
                    if (source && version === playbackVersion) { queue.push(chunk); append(); }
                }
                if (response.body) {
                    var reader = response.body.getReader();
                    var decoder = new TextDecoder();
                    var pending = '';
                    try {
                        while (true) {
                            var item = await reader.read();
                            pending += item.done ? decoder.decode() : decoder.decode(item.value, {stream: true});
                            var lines = pending.split('\n');
                            pending = lines.pop();
                            lines.forEach(frame);
                            if (pending.length > config.maxBytes * 2) throw new Error(labels.failed);
                            if (item.done) break;
                        }
                        if (pending.trim()) frame(pending);
                    } finally { reader.cancel().catch(function () {}); }
                } else {
                    (await response.text()).split('\n').forEach(frame);
                }
                if (!finished) throw new Error(labels.failed);
                var blob = new Blob(parts, {type: 'audio/mpeg'});
                if (!blob.size) throw new Error(labels.failed);
                blobs.set(turnId, blob);
                // Пазим последните няколко отговора в паметта, останалите са в сървърния кеш.
                if (blobs.size > 5) blobs.delete(blobs.keys().next().value);
                complete = true;
                append();
                if (version === playbackVersion && !source) {
                    if (playbackUrl) URL.revokeObjectURL(playbackUrl);
                    playbackUrl = URL.createObjectURL(blob);
                    audio.src = playbackUrl;
                    tryPlay(version);
                }
            })();
            requests.set(turnId, work);
            try { await work; } finally { requests.delete(turnId); }
        } catch (error) {
            if (version === playbackVersion) {
                stopAudio();
                message(error.message || labels.failed);
            }
        }
    }
    function latestTurn() {
        var elements = document.querySelectorAll('[data-voice-turn]');
        for (var i = elements.length - 1; i >= 0; i--) {
            var id = Number(elements[i].getAttribute('data-voice-turn'));
            if (id) return id;
        }
        return 0;
    }
    function toggleTurn(turnId) {
        if (acquiring || transcribing || (recorder && recorder.state === 'recording')) return;
        if (activeTurn === turnId && !paused && !blocked) {
            paused = true;
            enabled = false;
            audio.pause();
            message(labels.paused);
            updateSpeaker();
            return;
        }
        enabled = true;
        if (activeTurn === turnId) {
            paused = false;
            updateSpeaker();
            if (playbackUrl) tryPlay(playbackVersion);
        } else speak(turnId);
    }
    function attachSpeakers() {
        speakers.clear();
        if (!config.canSpeak) return;
        document.querySelectorAll('[data-voice-turn]').forEach(function (bubble) {
            var turnId = Number(bubble.getAttribute('data-voice-turn'));
            if (!turnId) return;
            var speaker = bubble.querySelector('.aiVoice-speaker');
            if (!speaker) {
                speaker = button(labels.speaker, 'speaker');
                speaker.classList.add('aiVoice-speaker');
                speaker.addEventListener('click', function () { toggleTurn(turnId); });
                var head = bubble.querySelector('.aiChat-head');
                if (!head) return;
                head.classList.add('aiVoice-messageHead');
                head.appendChild(speaker);
            }
            speakers.set(turnId, speaker);
        });
        updateSpeaker();
    }
    function releaseMic() {
        clearTimeout(recordingTimer);
        clearInterval(silenceTimer);
        silenceTimer = null;
        if (inputContext) inputContext.close().catch(function () {});
        inputContext = null;
        if (stream) stream.getTracks().forEach(function (track) { track.stop(); });
        stream = null;
        recorder = null;
        setIcon(mic, 'mic');
        mic.title = labels.mic;
        mic.setAttribute('aria-label', labels.mic);
        mic.setAttribute('aria-pressed', 'false');
    }
    mic.addEventListener('click', async function () {
        if (recorder && recorder.state === 'recording') { recorder.stop(); return; }
        if (acquiring || transcribing || submitting) return;
        var field = document.querySelector('textarea[name="question"]');
        var form = field && field.closest('form');
        if (!form || !config.canAsk) return;
        if (window.isSecureContext === false) {
            message(labels.insecure + ' ' + window.location.origin); return;
        }
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            message(labels.noMedia); return;
        }
        if (!window.MediaRecorder) {
            message(labels.noRecorder); return;
        }
        stopAudio();
        acquiring = true;
        if (config.inlineSubmit) {
            var unlockVersion = playbackVersion;
            audio.src = 'data:audio/wav;base64,UklGRiYAAABXQVZFZm10IBAAAAABAAEARKwAAIhYAQACABAAZGF0YQIAAAAAAA==';
            audio.play().then(function () {
                if (unlockVersion === playbackVersion) audio.pause();
            }).catch(function () {});
        }
        var previousText = field.value;
        var chunks = [];
        var bytes = 0;
        var tooLarge = false;
        var detector = null;
        var analysisReady = false;
        // Resume during the user's click, before asking for the microphone (Safari).
        var Context = window.AudioContext || window.webkitAudioContext;
        if (Context) {
            try {
                inputContext = new Context();
                inputContext.resume().catch(function () {});
            } catch (ignore) { inputContext = null; }
        }
        try {
            stream = await navigator.mediaDevices.getUserMedia({audio: {echoCancellation: true, noiseSuppression: true}});
            if (leaving) { releaseMic(); return; }
            var mime = ['audio/webm;codecs=opus', 'audio/ogg;codecs=opus', 'audio/mp4'].find(function (type) {
                return MediaRecorder.isTypeSupported(type);
            });
            recorder = new MediaRecorder(stream, mime ? {mimeType: mime} : undefined);
            var recordedType = recorder.mimeType;
            recorder.addEventListener('dataavailable', function (event) {
                bytes += event.data.size;
                if (bytes > config.maxBytes) {
                    tooLarge = true;
                    if (recorder && recorder.state === 'recording') recorder.stop();
                } else chunks.push(event.data);
            });
            recorder.addEventListener('error', function () { tooLarge = true; releaseMic(); message(labels.failed); });
            recorder.addEventListener('stop', async function () {
                releaseMic();
                if (leaving) return;
                if (tooLarge) { message(labels.tooLarge); return; }
                if (analysisReady && detector && !detector.heardSpeech) { message(labels.empty); return; }
                var blob = new Blob(chunks, {type: recordedType});
                if (!blob.size) { message(labels.empty); return; }
                transcribing = true;
                mic.disabled = true;
                message(labels.transcribing);
                try {
                    var response = await fetch(config.url, {method: 'POST', credentials: 'same-origin',
                        headers: {'Content-Type': 'application/octet-stream', 'X-AI-Voice-Token': config.token,
                            'X-AI-Voice-Operation': 'transcribe'}, body: blob});
                    var result;
                    try { result = await response.json(); } catch (ignore) { throw new Error(labels.failed); }
                    if (!response.ok || result.error) throw new Error(result.error || labels.failed);
                    if (typeof result.text !== 'string' || !result.text.trim()) throw new Error(labels.empty);
                    if (!document.contains(form)) throw new Error(labels.failed);
                    var inputMode = form.querySelector('[name="inputMode"]');
                    if (inputMode) inputMode.value = 'voice';
                    if (Number.isSafeInteger(result.voiceSessionId) && result.voiceSessionId > 0) {
                        var voiceSessions = form.querySelector('[name="voiceSessionIds"]');
                        if (!voiceSessions) {
                            voiceSessions = document.createElement('input');
                            voiceSessions.type = 'hidden';
                            voiceSessions.name = 'voiceSessionIds';
                            form.appendChild(voiceSessions);
                        }
                        var sessionIds = voiceSessions.value ? voiceSessions.value.split(',') : [];
                        if (sessionIds.indexOf(String(result.voiceSessionId)) === -1) sessionIds.push(String(result.voiceSessionId));
                        voiceSessions.value = sessionIds.join(',');
                    }
                    var hasDraft = previousText.trim() !== '' || field.value !== previousText;
                    field.value = field.value + (field.value.trim() ? '\n' : '') + result.text;
                    field.dispatchEvent(new Event('input', {bubbles: true}));
                    field.dispatchEvent(new Event('change', {bubbles: true}));
                    if (hasDraft) { message(labels.draft); return; }
                    var submit = form.querySelector('input[name="Cmd[save]"], button[name="Cmd[save]"]');
                    if (submit) submit.click();
                    else message(labels.draft);
                } catch (error) { message(error.message || labels.failed); }
                finally { transcribing = false; refresh(); }
            }, {once: true});
            lastTurn = latestTurn();
            enabled = config.canSpeak;
            updateSpeaker();
            recorder.start(1000);
            if (inputContext) {
                try {
                    var source = inputContext.createMediaStreamSource(stream);
                    var filter = inputContext.createBiquadFilter();
                    filter.type = 'highpass';
                    filter.frequency.value = 100;
                    var analyser = inputContext.createAnalyser();
                    analyser.fftSize = 2048;
                    source.connect(filter);
                    filter.connect(analyser);
                    var samples = new Float32Array(analyser.fftSize);
                    detector = new aiVoiceSilenceDetector();
                    silenceTimer = setInterval(function () {
                        if (!recorder || recorder.state !== 'recording' || !inputContext) return;
                        if (inputContext.state !== 'running') {
                            detector.resetPause();
                            return;
                        }
                        analysisReady = true;
                        analyser.getFloatTimeDomainData(samples);
                        var sum = 0;
                        for (var i = 0; i < samples.length; i++) sum += samples[i] * samples[i];
                        if (detector.update(Math.sqrt(sum / samples.length), performance.now())) recorder.stop();
                    }, 100);
                } catch (ignore) { detector = null; }
            }
            recordingTimer = setTimeout(function () { if (recorder && recorder.state === 'recording') recorder.stop(); }, 120000);
            setIcon(mic, 'stop');
            mic.title = labels.stop;
            mic.setAttribute('aria-label', labels.stop);
            mic.setAttribute('aria-pressed', 'true');
            message(detector ? labels.recording : labels.recordingManual);
        } catch (error) { releaseMic(); message(labels.denied); }
        finally { acquiring = false; }
    });
    async function voiceJson(url, data) {
        var response = await fetch(url, {method: 'POST', credentials: 'same-origin', body: data});
        var result;
        try { result = await response.json(); } catch (ignore) { throw new Error(labels.submitFailed); }
        if (!response.ok || result.error || !result.voiceUrl || typeof result.html !== 'string') {
            throw new Error(result && result.error ? result.error : labels.submitFailed);
        }
        return result;
    }
    function textInput(form) {
        var inputMode = form.querySelector('[name="inputMode"]');
        if (inputMode) inputMode.value = 'text';
        var voiceSessions = form.querySelector('[name="voiceSessionIds"]');
        if (voiceSessions) voiceSessions.value = '';
    }
    // Изтритата диктовка не прави следващия писмен въпрос гласов.
    document.addEventListener('input', function (event) {
        var field = event.target;
        if (!field || field.name !== 'question' || field.value.trim() !== '') return;
        var form = field.closest('form');
        if (form) textInput(form);
    });
    function applySnapshot(result, form) {
        snapshotSignature = result.signature || null;
        config.dialogId = result.dialogId;
        config.url = result.voiceUrl;
        config.canAsk = result.canAsk;
        form.action = result.askUrl;
        window.history.replaceState(null, '', result.singleUrl);
        var turns = document.getElementById('aiChatTurns');
        if (!turns) {
            turns = document.createElement('div');
            turns.id = 'aiChatTurns';
            form.insertAdjacentElement('beforebegin', turns);
            new MutationObserver(refresh).observe(turns, {childList: true, subtree: true});
        }
        turns.innerHTML = result.html;
        var stop = document.getElementById('aiVoiceStopAgent');
        if (!stop) {
            stop = document.createElement('a');
            stop.id = 'aiVoiceStopAgent';
            stop.textContent = labels.stopAgent;
            status.insertAdjacentElement('afterend', stop);
        }
        stop.hidden = !result.stopUrl;
        if (result.stopUrl) stop.href = result.stopUrl;
        if (!result.working) {
            var field = form.querySelector('textarea[name="question"]');
            field.value = '';
            form.querySelector('[name="clientKey"]').value = result.clientKey;
            form.querySelector('[name="answerTo"]').value = result.answerTo;
            textInput(form);
        }
        message(result.status);
        if (window.aiChatInitMessages) window.aiChatInitMessages();
        if (window.aiChatInitLive) window.aiChatInitLive();
        refresh();
    }
    async function submitVoice(form, submitter) {
        submitting = true;
        window.aiVoiceInlineActive = true;
        recover.hidden = true;
        var pollFailures = 0;
        var data = new URLSearchParams(new FormData(form));
        data.set('voiceAjax', '1');
        data.set('voiceToken', config.token);
        data.set(submitter && submitter.name ? submitter.name : 'Cmd[save]', submitter ? submitter.value : '1');
        var inputs = Array.from(form.querySelectorAll('input, textarea, button, select')).filter(function (input) { return input !== recover; });
        var disabled = inputs.map(function (input) { return input.disabled; });
        inputs.forEach(function (input) { input.disabled = true; });
        message(labels.working);
        function restore() {
            submitting = false;
            window.aiVoiceInlineActive = false;
            inputs.forEach(function (input, index) { input.disabled = disabled[index] || !config.canAsk; });
            mic.disabled = !config.canAsk;
        }
        async function poll() {
            if (leaving) return;
            try {
                var result = await voiceJson(config.url, payload('poll'));
                pollFailures = 0;
                recover.hidden = true;
                applySnapshot(result, form);
                if (result.working) pollTimer = setTimeout(poll, 2000);
                else { restore(); refresh(); }
            } catch (error) {
                pollFailures++;
                if (pollFailures <= 3) {
                    message(labels.reconnecting);
                    pollTimer = setTimeout(poll, 2000 * Math.pow(2, pollFailures - 1));
                } else {
                    restore();
                    window.aiVoiceInlineActive = false;
                    message(labels.pollFailed);
                    recover.hidden = false;
                }
            }
        }
        recover.onclick = function () {
            recover.hidden = true;
            pollFailures = 0;
            submitting = true;
            window.aiVoiceInlineActive = true;
            inputs.forEach(function (input) { input.disabled = true; });
            mic.disabled = true;
            message(labels.reconnecting);
            poll();
        };
        try {
            var result = await voiceJson(form.action, data);
            applySnapshot(result, form);
            if (result.working) pollTimer = setTimeout(poll, 2000);
            else { restore(); refresh(); }
        } catch (error) {
            window.aiVoiceInlineActive = false;
            restore();
            message(error.message || labels.submitFailed);
        }
    }
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form.querySelector('textarea[name="question"]')) return;
        persist(!config.dialogId);
        // Текст за слушане се иска от Аида само когато отговорът ще бъде прочетен.
        var reply = form.querySelector('[name="speechReply"]');
        if (reply) reply.value = enabled ? 'yes' : 'no';
        var mode = form.querySelector('[name="inputMode"]');
        if (config.inlineSubmit && mode && mode.value === 'voice') {
            event.preventDefault();
            if (!submitting) submitVoice(form, event.submitter);
        }
    });
    window.addEventListener('pagehide', function () {
        leaving = true;
        clearTimeout(pollTimer);
        if (recorder && recorder.state === 'recording') recorder.stop();
        releaseMic();
        stopAudio();
    });
    function refresh() {
        attachSpeakers();
        mic.disabled = !config.canAsk || !document.querySelector('textarea[name="question"]') || transcribing || submitting;
        var turn = latestTurn();
        if (turn && turn !== lastTurn) {
            if (enabled && !document.hidden && !acquiring && !transcribing && !recorder) {
                lastTurn = turn;
                persist(false);
                speak(turn);
            } else if (!enabled) { lastTurn = turn; persist(false); }
        }
    }
    if (!sameDialog) lastTurn = latestTurn();
    updateSpeaker();
    refresh();
    var turns = document.getElementById('aiChatTurns');
    if (turns) new MutationObserver(refresh).observe(turns, {childList: true, subtree: true});
    document.addEventListener('visibilitychange', function () { if (!document.hidden) refresh(); });
}

/** Local sound-activity gate; no audio is sent while measuring the pause.
 * A short sustained signal starts detection; isolated clicks do not start a turn.
 * This is energy-based, not a semantic speech classifier: loud background noise
 * can extend recording, so manual stop and the recording limit remain available.
 */
function aiVoiceSilenceDetector() {
    this.heardSpeech = false;
    var activeSince = null;
    var quietSince = null;
    this.resetPause = function () { activeSince = null; quietSince = null; };
    this.update = function (level, now) {
        if (level >= 0.012) {
            quietSince = null;
            if (activeSince === null) activeSince = now;
            if (now - activeSince >= 150) this.heardSpeech = true;
        } else {
            activeSince = null;
            if (quietSince === null) quietSince = now;
        }
        return this.heardSpeech && quietSince !== null && now - quietSince >= 2000;
    };
}
