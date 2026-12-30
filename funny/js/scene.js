(function (window, document) {
    'use strict';
    if (window.funnyScene) return;
    var focused = document.hasFocus();
    var initialFocus = true;
    var listeners = [], pausedUntil = 0, pauseTimer = 0, controls = null, status = null;
    var quality = 1, previous = 0, measured = 0, slow = 0, stable = 0;
    var cueUntil = 0, cuePriority = -1, cancelCue = null;
    var quietUntil = 0, recentCues = [], lastCues = {};
    var reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
    var labels = {pause:'Временна пауза на ефектите',paused:'На пауза',pause15:'Пауза за 15 минути',pauseReload:'Пауза до презареждане',resume:'Продължи',
        mute:'Без звук в този таб',gentle:'Деликатни ефекти',minute:'мин.',forecast:'Прогноза',caught:'Уцелени',escaped:'Избягали',best:'Рекорд'};

    var app, content, header, side, panel, stage, area = null, layoutListeners = [];
    var skyMood = '', wolf = false, smileTimer = 0;
    var busy = false, dragging = false, panelHover = false, pendingCheck = 0;
    var menu, caption, score, record, countdown = 0, muted = false, gentle = false, muteKey, forecast;

    /** Measure the visible workspace once per layout change, never for every visitor. */
    function layout() {
        var bar = header.getBoundingClientRect(), left = Math.max(0, bar.left), right = bar.right;
        var panelOpen = panel && app.classList.contains('v2-panel-open');
        var viewport = document.documentElement.clientWidth;
        right = Math.min(right, viewport);
        if (side) left = Math.max(left, side.getBoundingClientRect().right);
        if (panelOpen) right = Math.min(right, viewport - panel.getBoundingClientRect().width);
        var top = Math.max(0, bar.bottom), previous = area;
        area = {left:left, right:right, top:top, width:right-left, height:window.innerHeight-top,
            dark:document.documentElement.classList.contains('v2-dark'),
            aida:!!(panelOpen && panel.classList.contains('v2-aida'))};
        stage.style.clipPath = 'inset(' + top + 'px ' + Math.max(0,viewport-right) + 'px 0px ' + left + 'px)';
        stage.style.setProperty('--funny-left', left + 'px');
        stage.style.setProperty('--funny-width', area.width + 'px');
        stage.style.setProperty('--funny-top', top + 'px');
        if (previous && (previous.left !== left || previous.right !== right || previous.top !== top || previous.aida !== area.aida || previous.dark !== area.dark)) {
            layoutListeners.forEach(function (fn) { fn(area, previous); });
        }
    }

    /** Hidden picker templates and closed dialogs must not suspend an otherwise idle page. */
    function checkWorkspace() {
        pendingCheck = 0;
        // Aida focuses the close button automatically, before the user enters the chat.
        var inChat = area.aida && (panelHover || (panel.contains(document.activeElement) && !document.activeElement.closest('.v2-panel-close')));
        var open = dragging || inChat || (controls && controls.open) || area.width < 220 || area.height < 210 ||
            app.classList.contains('v2-sidebar-open') || document.documentElement.classList.contains('v2-aida-expanded') ||
            !!document.querySelector('.v2-dropdown.open, .v2-search.open, dialog[open], .select2-container--open, .ui-sortable-helper, .ui-draggable-dragging');
        if (!open) {
            var popups = document.querySelectorAll('.datepick-popup, #ui-datepicker-div, #v2-combo-options, .iw-contextMenu, .select2-drop-active, [role="dialog"], [role="alertdialog"], [role="menu"]');
            open = Array.prototype.some.call(popups, function (node) {
                return node.getClientRects().length && window.getComputedStyle(node).visibility === 'visible';
            });
        }
        if (busy === open) return;
        busy = open;
        sync({type: open ? 'focusin' : 'focusout', themeMenu:open && !!header.querySelector('.v2-user.open .v2-theme-toggle')});
    }

    /** Wait for bgERP's click/key handlers to finish before looking for newly opened pickers. */
    function queueCheck() {
        if (!pendingCheck) pendingCheck = window.requestAnimationFrame(checkWorkspace);
    }

    /** The panel can push the main column or cover it. Both transitions use viewport coordinates. */
    function initWorkspace() {
        app = document.querySelector('.v2-app');
        if (!app) return;
        header = app.querySelector('.v2-topbar');
        content = app.querySelector('.v2-content');
        if (!header || !content) return;
        side = app.querySelector('.v2-sidebar');
        panel = app.querySelector('.v2-side-panel');
        stage = document.createElement('div');
        stage.className = 'funny-stage';
        stage.setAttribute('aria-hidden', 'true');
        document.body.appendChild(stage);
        function changed() { layout(); checkWorkspace(); }
        changed();
        window.addEventListener('resize', changed);
        app.addEventListener('transitionend', function (event) {
            if (event.target === side || event.target === panel || event.target === header.parentNode) changed();
        });
        if (panel) {
            var chat = panel.querySelector('.v2-aida-frame') || panel;
            chat.addEventListener('pointerenter', function () { panelHover = true; queueCheck(); });
            chat.addEventListener('pointerleave', function () { panelHover = false; queueCheck(); });
        }
        if (window.MutationObserver) {
            var layoutObserver = new window.MutationObserver(changed);
            layoutObserver.observe(app, {attributes:true, attributeFilter:['class']});
            layoutObserver.observe(document.documentElement, {attributes:true, attributeFilter:['class']});
            // Only observe popup hosts, never animation frames or character attributes.
            var popupObserver = new window.MutationObserver(queueCheck);
            popupObserver.observe(document.body, {childList:true});
            popupObserver.observe(content, {subtree:true, attributes:true, attributeFilter:['open','aria-expanded']});
            popupObserver.observe(header, {subtree:true, attributes:true, attributeFilter:['class','aria-expanded']});
        }
        ['click','pointerup','focusin','focusout','toggle','close','cancel'].forEach(function (name) {
            document.addEventListener(name, queueCheck, true);
        });
        document.addEventListener('keyup', function (event) {
            if (event.key === 'Escape' || event.key === 'Enter' || event.key === ' ') queueCheck();
        }, true);
        function startDrag(type) { dragging = type; checkWorkspace(); }
        document.addEventListener('dragstart', function () { startDrag('native'); }, true);
        document.addEventListener('pointermove', function (event) {
            if (!dragging && event.buttons === 1 && event.pointerType !== 'touch') startDrag('pointer');
        }, {passive:true, capture:true});
        ['dragend','drop','pointerup','pointercancel'].forEach(function (name) {
            document.addEventListener(name, function () {
                // A native drag itself fires pointercancel before the drop.
                if (dragging === 'native' && name.indexOf('pointer') === 0) return;
                if (dragging) { dragging = false; queueCheck(); }
            }, true);
        });
    }

    function foreground() { return focused && document.visibilityState === 'visible' && document.hasFocus(); }
    function paused() { return busy || pausedUntil > performance.now() || editing(); }

    /** bgERP may focus a list filter on load. Forced scanner fields still need uninterrupted focus. */
    function automaticFilter(field) {
        return initialFocus && field && field.matches &&
            field.matches('.listFilter input:read-write:not([data-focus="forceFocus"])');
    }

    /** Clicking or typing in an already focused filter does not dispatch another focusin. */
    function engage(event) {
        if (!initialFocus) return;
        var inFilter = event.target === document.activeElement && automaticFilter(event.target);
        initialFocus = false;
        if (inFilter) sync({type: 'focusin'});
    }

    /** A caret keeps both controllers idle, even across a tab switch or a long pause in typing. */
    function editing() {
        var field = document.activeElement;
        if (!field || field.readOnly || automaticFilter(field)) return false;
        if (field.isContentEditable || field.tagName === 'TEXTAREA') return true;
        return field !== document.body && !!field.matches &&
            field.matches('input:read-write,[role="textbox"]:not([aria-readonly="true"]),[role="searchbox"]:not([aria-readonly="true"])');
    }

    /** A pause belongs to this page; returning to it never resumes an almost-expired idle timer. */
    function sync(event) {
        if (event && (event.type === 'blur' || event.type === 'pagehide')) {
            focused = dragging = panelHover = false;
        }
        if (event && (event.type === 'focus' || event.type === 'pageshow')) focused = document.hasFocus();
        window.clearTimeout(pauseTimer); pauseTimer = 0;
        // Only a pause chosen from the menu owns a timer and a status label.
        if (pausedUntil <= performance.now()) pausedUntil = 0;
        window.clearTimeout(countdown); countdown = 0;
        if (controls) {
            controls.style.display = foreground() && !reduced.matches ? '' : 'none';
            if (!foreground() || reduced.matches) controls.open = false;
            refreshCountdown();
            controls.classList[pausedUntil ? 'add' : 'remove']('funny-paused');
        }
        previous = measured = slow = stable = 0;
        if (!foreground() || paused()) {
            window.clearTimeout(smileTimer); smileTimer = 0;
            if (cancelCue) cancelCue();
            cancelCue = null; cueUntil = 0; cuePriority = -1;
        }
        updateFace();
        listeners.forEach(function (fn) { fn(event); });
        if (foreground() && pausedUntil && Number.isFinite(pausedUntil)) pauseTimer = window.setTimeout(sync, pausedUntil - performance.now());
    }

    /** Refresh the label only when the number of remaining minutes changes. */
    function refreshCountdown() {
        var left = pausedUntil - performance.now();
        updateCaption();
        if (menu && foreground() && Number.isFinite(left) && left > 60000) {
            countdown = window.setTimeout(refreshCountdown, Math.ceil(left % 60000 || 60000));
        }
    }

    /** Show the same forecast snapshot that drives the scene, without fetching or replaying it. */
    function updateCaption() {
        var title = 'Funny';
        if (pausedUntil) {
            title += ' - ' + labels.paused;
            if (menu && Number.isFinite(pausedUntil)) title = 'Funny · ' + Math.max(1,Math.ceil((pausedUntil-performance.now()) / 60000)) + ' ' + labels.minute;
        }
        (caption || status).textContent = title;
        status.title = title + ' - ' + labels.pause;
        if (!menu || !forecast || !forecast.icon || !(forecast.expires > Date.now())) return;
        var kind = forecast.icon.split('-')[0];
        if (kind === 'showers') kind = 'rain';
        if (/^rain-snow/.test(forecast.icon)) kind = 'sleet';
        var info = labels[kind] || forecast.icon;
        if (Number.isFinite(forecast.temperature)) info += ' · ' + Math.round(forecast.temperature) + ' °C';
        status.title += '\n' + labels.forecast + ' - ' + info;
    }

    /** Tab-local switches never change personal preferences or enable a disabled sound. */
    function quickSwitch(label, checked, apply) {
        var button = document.createElement('button');
        button.type = 'button'; button.textContent = label; button.setAttribute('aria-label', label);
        button.setAttribute('aria-pressed', String(checked));
        button.addEventListener('click', function () {
            checked = !checked;
            button.setAttribute('aria-pressed', String(checked));
            apply(checked);
        });
        menu.appendChild(button);
    }

    /** Keep one icon and its original hit area, even when several expressions apply. */
    function updateFace() {
        if (!menu) return;
        var mood = pausedUntil ? 'sleep' : smileTimer ? 'smile' : wolf ? 'fear' : skyMood;
        controls.setAttribute('data-mood', mood);
    }

    /** Only the compact counts belong in the top bar. The record stays inside the menu. */
    function showScore(caught, escaped, best, newRecord) {
        if (!menu) return false;
        if (!caught) {
            if (score) { score.remove(); record.remove(); score = record = null; }
            return true;
        }
        if (newRecord) {
            window.clearTimeout(smileTimer);
            smileTimer = window.setTimeout(function () { smileTimer = 0; updateFace(); }, 1700);
            updateFace();
        }
        if (!score) {
            score = document.createElement('span'); score.className = 'funny-counts';
            ['caught','escaped'].forEach(function (name) {
                var item = document.createElement('span');
                item.className = 'funny-stats-' + name;
                score.appendChild(item);
            });
            status.appendChild(score);
            record = document.createElement('div'); record.className = 'funny-record';
            menu.appendChild(record);
        }
        [caught,escaped].forEach(function (count, index) {
            var item = score.children[index], text = (index ? labels.escaped : labels.caught) + ': ' + count;
            item.textContent = String(count); item.title = text; item.setAttribute('aria-label', text);
        });
        record.textContent = labels.best + ': ' + best;
        return true;
    }

    /** The small menu appears with the first scene and remains available for an explicit resume. */
    function reveal() {
        if (controls || !foreground() || reduced.matches) return;
        controls = document.createElement('details'); controls.className = 'funny-controls';
        status = document.createElement('summary'); status.textContent = 'Funny'; status.title = 'Funny - ' + labels.pause; controls.appendChild(status);
        var bell = document.querySelector('.v2-topbar > .v2-notify'), actions = controls;
        if (bell) {
            status.textContent = '';
            caption = document.createElement('span'); caption.className = 'funny-caption';
            status.appendChild(caption);
            menu = actions = document.createElement('div');
            actions.className = 'funny-actions';
            controls.appendChild(actions);
            bell.parentNode.insertBefore(controls, bell);
            updateCaption();
            status.addEventListener('pointerenter', updateCaption);
            status.addEventListener('focus', updateCaption);
            function closeOutside(event) {
                if (controls.open && !controls.contains(event.target)) controls.open = false;
            }
            document.addEventListener('pointerdown', closeOutside, true);
            document.addEventListener('focusin', closeOutside, true);
            controls.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && controls.open) { controls.open = false; status.focus(); }
            });
        } else {
            document.body.appendChild(controls);
        }
        [[labels.pause15,900000],[labels.pauseReload,Infinity],[labels.resume,0]].forEach(function (choice) {
            var button = document.createElement('button'); button.type = 'button'; button.textContent = choice[0];
            button.addEventListener('click', function () {
                controls.open = false;
                pausedUntil = choice[1] ? performance.now() + choice[1] : 0;
                sync({type:'focusin'});
            });
            actions.appendChild(button);
        });
        if (menu) {
            quickSwitch(labels.mute, muted, function (value) {
                muted = value;
                if (muted && cancelCue) cancelCue();
                try { if (muteKey) window.sessionStorage.setItem(muteKey, value ? '1' : '0'); } catch (ignore) {}
            });
            quickSwitch(labels.gentle, gentle, function (value) {
                gentle = value;
                listeners.forEach(function (fn) { fn({type:'strength'}); });
            });
        }
    }

    window.funnyScene = {
        init: function (options) {
            labels = Object.assign(labels, options.labels || {});
            forecast = options.forecast;
            gentle = options.strength === 'gentle';
            muteKey = options.scoreKey && options.scoreKey + '.muted';
            try { muted = !!muteKey && window.sessionStorage.getItem(muteKey) === '1'; } catch (ignore) {}
            initWorkspace();
        },
        stage: function () { return stage || document.body; },
        content: function () { return content || document.body; },
        area: function () { return area; },
        onLayout: function (fn) { layoutListeners.push(fn); },
        wolf: function (present) { wolf = present; updateFace(); },
        sky: function (kind) {
            skyMood = /rain/.test(kind) ? 'rain' : /snow|cold/.test(kind) ||
                (kind && forecast && Number.isFinite(forecast.temperature) && forecast.temperature <= 9) ? 'cold' : '';
            updateFace();
        },
        score: showScore,
        gentle: function () { return gentle; },
        paused: paused,
        reveal: reveal,
        subscribe: function (fn) { listeners.push(fn); },
        quality: function () { return quality; },
        /** Both RAF loops can sample the same frame; long inactive gaps do not count as overload. */
        sample: function (now) {
            if (!foreground() || paused()) { previous = 0; return; }
            if (!previous) { previous = now; return; }
            var delta = now - previous;
            if (delta <= 0) return;
            previous = now;
            if (delta > 250) { measured = slow = stable = 0; return; }
            measured += delta; if (delta > 40) slow += delta;
            if (measured < 2000) return;
            if (slow / measured > 0.3) { quality = Math.max(0.4, quality - 0.3); stable = 0; }
            else if (slow / measured < 0.05) {
                stable += measured;
                if (stable >= 8000) { quality = Math.min(1, quality + 0.15); stable = 0; }
            } else stable = 0;
            measured = slow = 0;
        },
        /** A short release avoids clicks; new cues start after this fade has finished. */
        fade: function (param, now) {
            if (param.cancelAndHoldAtTime) param.cancelAndHoldAtTime(now);
            else {
                var value = param.value;
                param.cancelScheduledValues(now); param.setValueAtTime(value, now);
            }
            param.linearRampToValueAtTime(0, now + 0.02);
        },
        /** One cue at a time, with quiet gaps and a shared rate limit; rejected cues are never queued. */
        cue: function (priority, duration, cancel, key) {
            if (muted || !foreground() || paused() || reduced.matches) return false;
            var now = performance.now();
            // Foreground sounds finish naturally. Only weather may yield to a character.
            var replaceWeather = now < cueUntil && cuePriority === 0 && priority > 0;
            if (now < cueUntil && !replaceWeather) return false;
            if (key && lastCues[key] !== undefined && now - lastCues[key] < (priority === 0 ? 12000 : 4000)) return false;
            recentCues = recentCues.filter(function (at) { return now - at < 15000; });
            if (!replaceWeather && (now < quietUntil || recentCues.length >= 4)) return false;
            if (replaceWeather && cancelCue) cancelCue();
            // A weather/character handover belongs to the same audible event.
            if (!replaceWeather) recentCues.push(now);
            if (key) lastCues[key] = now;
            cueUntil = now + duration; cuePriority = priority; cancelCue = cancel;
            quietUntil = cueUntil + 600;
            return true;
        }
    };
    ['pointerdown', 'keydown', 'beforeinput', 'input', 'compositionstart', 'paste', 'cut', 'drop'].forEach(function (name) {
        document.addEventListener(name, engage, {capture:true, passive:true});
    });
    // Cancel pending arrivals immediately. The controllers restart their idle clocks on focusout.
    document.addEventListener('focusin', function (event) { if (editing()) sync(event); }, true);
    document.addEventListener('visibilitychange', sync);
    window.addEventListener('focus', function () { if (area) checkWorkspace(); });
    window.addEventListener('blur', sync);
    window.addEventListener('focus', sync);
    window.addEventListener('pagehide', sync);
    window.addEventListener('pageshow', sync);
}(window, document));
