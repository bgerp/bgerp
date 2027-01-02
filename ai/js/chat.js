/** Някои команди на редактора попълват полето директно и само му връщат фокуса. */
function aiChatInitSubmit(field, buttons) {
    function update() {
        var disabled = field.disabled || !field.value.trim();
        buttons.forEach(function (button) { button.disabled = disabled; });
    }
    field.addEventListener('input', update);
    field.addEventListener('change', update);
    field.addEventListener('focus', update);
    field.form.querySelector('.aiChat-askFields').addEventListener('click', update);
    window.addEventListener('pageshow', update);
    // След гласов отговор формата се отключва с изчистено поле, без ново зареждане.
    new MutationObserver(update).observe(field, {attributes: true, attributeFilter: ['disabled']});
    update();
}

/** Свързва плъзгачите с постоянните идентификатори на настройките в разговора. */
function aiChatInitSettings() {
    document.querySelectorAll('.aiChat-settings').forEach(function (settings) {
        if (settings.aiChatBound) return;
        settings.aiChatBound = true;
        var button = settings.querySelector('.aiChat-settingsButton');
        var panel = settings.querySelector('.aiChat-settingsPanel');
        var form = settings.closest('form');
        var submit = form.querySelector('input[name="Cmd[save]"]');
        if (submit) {
            submit.insertAdjacentElement('afterend', settings);
            submit.parentElement.classList.add('aiChat-settingsToolbar');
            var buttons = form.querySelectorAll('[data-require-question]');
            if (buttons.length) aiChatInitSubmit(form.elements.question, buttons);
        }
        var close = function () {
            panel.hidden = true;
            button.setAttribute('aria-expanded', 'false');
        };
        button.addEventListener('click', function () {
            var opening = panel.hidden;
            panel.hidden = !opening;
            button.setAttribute('aria-expanded', String(opening));
            if (opening) panel.querySelector('input').focus();
        });
        settings.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !panel.hidden) {
                close();
                button.focus();
                event.preventDefault();
            }
        });
        document.addEventListener('click', function (event) {
            if (!settings.contains(event.target)) close();
        });
        settings.addEventListener('focusout', function (event) {
            if (event.relatedTarget && !settings.contains(event.relatedTarget)) close();
        });
        panel.querySelectorAll('input[type="range"]').forEach(function (slider) {
            var labels = JSON.parse(slider.getAttribute('data-labels'));
            var values = JSON.parse(slider.getAttribute('data-values'));
            var field = form.elements[slider.getAttribute('data-field')];
            var output = slider.closest('.aiChat-setting').querySelector('output');
            var update = function () {
                field.value = values[slider.value];
                output.textContent = labels[slider.value];
                slider.setAttribute('aria-valuetext', labels[slider.value]);
                button.classList.toggle('aiChat-settingsChanged',
                    Array.from(panel.querySelectorAll('input[type="range"]')).some(function (control) {
                        return form.elements[control.getAttribute('data-field')].value !== control.getAttribute('data-default');
                    }));
            };
            slider.addEventListener('input', update);
            slider.addEventListener('change', update);
            update();
        });
    });
}

/**
 * Разговори с Аида: докато страницата чака отговор (изпълняван ход или въпрос на Аида със срок),
 * efae не бива да разрежда запитванията. Иначе интервалът расте с 0.6 s за всяка секунда без
 * мишка и клавиатура (до 15 минути) и отговорът се появява с голямо закъснение - човек, който
 * чака, обикновено не пипа мишката. Интервалът се връща на началния на всеки 3 секунди, докато
 * бездействието е под 5 минути; след това важи обичайното разреждане.
 * Скрит таб не е „пред разговора“: бездействието се вдига до awayIdleSecs, за да се известява
 * веднага за въпрос на Аида (виж ai_Dialogs::isWatching()).
 */
function aiChatKeepPolling(awayIdleSecs) {
    if (window.aiChatKeepPollingTimer) {
        return;
    }
    // efCommon брои бездействието само по мишка и клавиатура - на мобилен докосването и
    // превъртането не го нулират и готовият отговор не презарежда страницата с формата
    var active = function () {
        if (typeof getEO === 'function' && typeof getEfae === 'function' && !document.hidden) {
            getEO().resetIdleTimer();
            getEfae().resetTimeout();
        }
    };
    window.addEventListener('touchstart', active, {passive: true});
    // В страничния панел се превърта body, а scroll не се разпространява нагоре.
    window.addEventListener('scroll', active, {passive: true, capture: true});
    var away = function () {
        // Преди runIdleTimer() на efCommon idleTime е undefined - записът би спрял стартирането му
        var idle = typeof getEO === 'function' ? getEO().getIdleTime() : undefined;
        if (awayIdleSecs && typeof idle !== 'undefined' && idle < awayIdleSecs) {
            getEO().idleTime = awayIdleSecs;
        }
    };
    document.addEventListener('visibilitychange', function () {
        if (document.hidden) {
            away();
        } else {
            active();
        }
    });
    if (document.hidden) {
        setTimeout(function () {
            if (document.hidden) {
                away();
            }
        }, 2000);
    }
    window.aiChatKeepPollingTimer = setInterval(function () {
        if (typeof getEfae !== 'function' || typeof getEO !== 'function') {
            return;
        }
        var idle = getEO().getIdleTime();
        if (typeof idle === 'undefined' || idle < 300) {
            getEfae().resetTimeout();
        }
    }, 3000);
    aiChatInitEarlyChecks();
}

/**
 * Две еднократни проверки, на 2-рата и 5-ата секунда от въпроса, за бърз отказ или кратък отговор.
 * Не чакат общото за разделите заключване на efae, което може да ги забави с до 30 секунди.
 * Не се пускат при скрит раздел или докато предишна заявка още чака отговор.
 */
function aiChatInitEarlyChecks() {
    var clocks = document.querySelectorAll('.aiChat-elapsed');
    if (!clocks.length) {
        return;
    }
    var elapsed = Number(clocks[clocks.length - 1].dataset.elapsed);
    var check = function () {
        if (document.hidden || typeof getEfae !== 'function') {
            return;
        }
        var efae = getEfae();
        if (efae.isWaitingResponse || efae.preventRequest > 0 || efae.waitPeriodicAjaxCall > 0) {
            return;
        }
        // Само опресняването на разговора, без другите абонаменти на страницата
        var subscribed = {};
        Object.keys(efae.subscribedArr || {}).forEach(function (name) {
            if (name.indexOf('aiDialogRefresh') === 0) {
                subscribed[name] = efae.subscribedArr[name].url;
            }
        });
        efae.process(subscribed);
    };
    [2, 5].forEach(function (second) {
        if (second > elapsed) {
            setTimeout(check, (second - elapsed) * 1000);
        }
    });
}

var aiChatLiveTimer = null;

function aiChatInitLive() {
    var clocks = document.querySelectorAll('.aiChat-elapsed');
    if (!clocks.length) {
        clearInterval(aiChatLiveTimer);
        aiChatLiveTimer = null;
        return;
    }
    var now = performance.now();
    clocks.forEach(function (element) {
        if (element.aiChatObservedAt === undefined) {
            element.aiChatObservedAt = now;
        }
        var elapsed = Number(element.dataset.elapsed) + Math.floor((now - element.aiChatObservedAt) / 1000);
        var minutes = elapsed >= 60 ? Math.floor(elapsed / 60) + ' ' + element.dataset.min + ' ' : '';
        element.textContent = minutes + (elapsed % 60) + ' ' + element.dataset.sec;
    });
    if (!aiChatLiveTimer) {
        aiChatLiveTimer = setInterval(aiChatInitLive, 1000);
    }
}

function aiChatSetWorkingStatus(status) {
    var texts = document.querySelectorAll('.aiChat-workingText');
    if (texts.length) {
        texts[texts.length - 1].textContent = status;
    }
}

/** Get plain text with the original library tags in place, keeping the live frames attached. */
function aiChatTextWithMediaTags(body) {
    var markers = [];
    try {
        body.querySelectorAll('iframe[data-elm-tag]').forEach(function (frame) {
            var marker = document.createTextNode(frame.getAttribute('data-elm-tag'));
            frame.before(marker);
            markers.push(marker);
        });
        return markers.length ? body.innerText : null;
    } finally {
        markers.forEach(function (marker) { marker.remove(); });
    }
}

/** Copy a bubble with its formatting for documents and e-mails, and as plain text for text fields. */
function aiChatCopyMessage(button) {
    var message = button.closest('.aiChat-msg');
    var body = message ? message.querySelector('.aiChat-body') : null;
    if (!body) {
        return;
    }
    var feedback = message.querySelector('.aiChat-actions .toolbar-btn') || button;
    var copied = function () {
        feedback.classList.add('is-copied');
        clearTimeout(feedback.copyFeedbackTimer);
        feedback.copyFeedbackTimer = setTimeout(function () {
            feedback.classList.remove('is-copied');
        }, 1500);
    };
    var mediaText = aiChatTextWithMediaTags(body);
    if (window.ClipboardItem && navigator.clipboard && navigator.clipboard.write) {
        var item = new ClipboardItem({
            'text/html': new Blob([body.innerHTML], {type: 'text/html'}),
            'text/plain': new Blob([mediaText === null ? body.innerText : mediaText], {type: 'text/plain'})
        });
        navigator.clipboard.write([item]).then(copied, function () {
            if (aiChatCopyBySelection(body, mediaText)) {
                copied();
            }
        });
        return;
    }
    // The Clipboard API exists only in secure contexts; plain HTTP uses the native copy.
    if (aiChatCopyBySelection(body, mediaText)) {
        copied();
    }
}

/** Use native selection copying, supplying both formats when a library frame needs a text tag. */
function aiChatCopyBySelection(element, mediaText) {
    var selection = window.getSelection();
    var saved = [];
    for (var i = 0; i < selection.rangeCount; i++) {
        saved.push(selection.getRangeAt(i));
    }
    var range = document.createRange();
    range.selectNodeContents(element);
    selection.removeAllRanges();
    selection.addRange(range);
    function copyMedia(event) {
        if (event.clipboardData) {
            event.clipboardData.setData('text/plain', mediaText);
            event.clipboardData.setData('text/html', element.innerHTML);
            event.preventDefault();
        }
    }
    var copied;
    if (typeof mediaText === 'string') {
        document.addEventListener('copy', copyMedia);
    }
    try {
        copied = document.execCommand('copy');
    } catch (error) {
        copied = false;
    } finally {
        document.removeEventListener('copy', copyMedia);
        selection.removeAllRanges();
        saved.forEach(function (savedRange) {
            selection.addRange(savedRange);
        });
    }

    return copied;
}

// Measure rendered lines, including wrapping on narrow screens. Keep choices during AJAX updates.
var aiChatExpandedMessages = {};
var aiChatMessagesBound = false;

/** Менюто може да се появи след AJAX или гласов въпрос без презареждане на страницата. */
function aiChatInitActions() {
    var menu = document.querySelector('.aiChat-actions');
    if (!menu || menu.aiChatBound) return;
    var toggle = menu.querySelector('.toolbar-btn');
    var list = menu.querySelector('.rowtoolsGroup');
    if (!toggle.classList.contains('iw-mTrigger')) prepareContextMenu();
    menu.aiChatBound = true;
    toggle.tabIndex = 0;
    toggle.setAttribute('role', 'button');
    toggle.setAttribute('aria-label', menu.dataset.label);
    toggle.setAttribute('aria-expanded', 'false');
    new MutationObserver(function () {
        toggle.setAttribute('aria-expanded', String(list.classList.contains('iw-dropdown-open')));
    }).observe(list, {attributes: true, attributeFilter: ['class']});

    menu.addEventListener('keydown', function (event) {
        if (event.target === toggle && (event.key === 'Enter' || event.key === ' ')) {
            event.preventDefault();
            toggle.click();
            if (list.classList.contains('iw-dropdown-open')) list.querySelector('a').focus();
        } else if (list.classList.contains('iw-dropdown-open')) {
            if (event.key === 'Escape') {
                event.preventDefault();
                $(toggle).contextMenu('close');
                toggle.focus({preventScroll: true});
            } else if (event.key === 'Tab') {
                event.stopPropagation();
            }
        }
    });
    menu.addEventListener('focusout', function (event) {
        if (event.relatedTarget && !menu.contains(event.relatedTarget) && list.classList.contains('iw-dropdown-open')) {
            $(toggle).contextMenu('close');
        }
    });
}

function aiChatInitMessages() {
    aiChatInitActions();
    aiChatInitSuggestion();
    var answers = document.querySelectorAll('.aiChat-answer');
    var latestAnswer = answers[answers.length - 1];
    document.querySelectorAll('.aiChat-collapsible').forEach(function (body) {
        var button = body.nextElementSibling;
        if (!button || !button.classList.contains('aiChat-messageToggle') || !body.offsetWidth) {
            return;
        }
        body.classList.remove('aiChat-messageCollapsed');
        var lineHeight = parseFloat(window.getComputedStyle(body).lineHeight);
        var collapsible = body !== latestAnswer && body.scrollHeight > lineHeight * 30 + 1;
        var expanded = body === latestAnswer || !!aiChatExpandedMessages[body.id];
        body.classList.toggle('aiChat-messageCollapsed', collapsible && !expanded);
        button.hidden = !collapsible;
        button.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        button.textContent = button.getAttribute(expanded ? 'data-less' : 'data-more');
        button.onclick = function () {
            var collapsing = !!aiChatExpandedMessages[body.id];
            aiChatExpandedMessages[body.id] = !collapsing;
            aiChatInitMessages();
            // Keep the control in view when collapsing a message taller than the viewport.
            if (collapsing && button.getBoundingClientRect().top < 0) {
                button.scrollIntoView({block: 'center'});
            }
        };
    });
    if (!aiChatMessagesBound) {
        aiChatMessagesBound = true;
        var resizeTimer;
        window.addEventListener('resize', function () {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(aiChatInitMessages, 100);
        });
        // Rich text may contain images whose height is only known after loading.
        document.addEventListener('load', function (event) {
            if (event.target instanceof Element && event.target.closest('.aiChat-collapsible')) {
                aiChatInitMessages();
            }
        }, true);
    }
}

/** Предложенията заменят само празно поле или предишното нередактирано предложение. */
function aiChatInitSuggestion() {
    var box = document.querySelector('.aiChat-suggestion');
    var field = document.querySelector('textarea[name="question"]');
    if (!box || !field) return;
    var form = field.closest('form');
    var buttons = box.querySelectorAll('button');
    if (!buttons.length) return;
    var turn = box.getAttribute('data-turn');
    var previous = field.aiChatSuggestion;
    var selection = previous && previous.turn === turn ? previous.selection : {index: -1, value: null};
    var dismissed = window.aiChatDismissedSuggestions || (window.aiChatDismissedSuggestions = {});
    var update = function () {
        if (selection.value !== null && field.value !== selection.value) {
            selection.index = -1;
            selection.value = null;
        }
        var answerTo = form.querySelector('[name="answerTo"]');
        box.hidden = !!dismissed[turn] || field.disabled || field.readOnly || !!(answerTo && Number(answerTo.value))
            || (field.value !== '' && field.value !== selection.value);
        buttons.forEach(function (button, index) {
            button.setAttribute('aria-pressed', index === selection.index ? 'true' : 'false');
        });
    };
    var hide = function () { dismissed[turn] = true; update(); };
    var accept = function (index, backwards) {
        update();
        if (box.hidden) return false;
        var step = backwards ? -1 : 1;
        var current = selection.index < 0 && backwards ? 0 : selection.index;
        selection.index = typeof index === 'number' ? index : (current + step + buttons.length) % buttons.length;
        selection.value = buttons[selection.index].textContent;
        field.value = selection.value;
        field.dispatchEvent(new Event('input', {bubbles: true}));
        field.dispatchEvent(new Event('change', {bubbles: true}));
        field.focus();
        field.setSelectionRange(field.value.length, field.value.length);
        return true;
    };
    if (!box.aiChatSuggestionBound) {
        box.aiChatSuggestionBound = true;
        buttons.forEach(function (button, index) {
            button.addEventListener('click', function () { accept(index); });
        });
    }
    // Обновяването на ходовете подменя бутоните, но запазва полето при гласов разговор.
    field.aiChatSuggestion = {update: update, accept: accept, hide: hide, box: box, turn: turn, selection: selection};
    if (!field.aiChatSuggestionBound) {
        field.aiChatSuggestionBound = true;
        field.addEventListener('input', function () { field.aiChatSuggestion.update(); });
        field.addEventListener('change', function () { field.aiChatSuggestion.update(); });
        field.addEventListener('focus', function () { field.aiChatSuggestion.update(); });
    }
    if (!window.aiChatSuggestionKeysBound) {
        window.aiChatSuggestionKeysBound = true;
        document.addEventListener('keydown', function (event) {
            var input = document.querySelector('textarea[name="question"]');
            var suggestion = input && input.aiChatSuggestion;
            if (!suggestion || !suggestion.box.isConnected || suggestion.box.hidden || event.defaultPrevented
                || event.isComposing || event.ctrlKey || event.altKey || event.metaKey) return;
            if (event.key === 'Tab' && event.target === input && suggestion.accept(null, event.shiftKey)) {
                event.preventDefault();
                event.stopPropagation();
            } else if (event.key === 'Escape' && (event.target === input || suggestion.box.contains(event.target))) {
                suggestion.hide();
                input.focus();
                event.preventDefault();
            }
        }, true);
    }
    update();
}

var aiChatEntryPositioned = false;

// A fresh navigation opens at the latest message; reload and history keep their position.
function aiChatScrollToLatestOnEntry() {
    if (aiChatEntryPositioned || window.location.hash) {
        return;
    }
    aiChatEntryPositioned = true;
    var navigation = window.performance && performance.getEntriesByType && performance.getEntriesByType('navigation')[0];
    if (navigation ? navigation.type !== 'navigate' :
        (window.performance && performance.navigation && performance.navigation.type !== 0)) {
        return;
    }
    window.requestAnimationFrame(function () {
        aiChatInitMessages();
        var messages = document.querySelectorAll('.aiChat-entry');
        var latest = messages[messages.length - 1];
        if (!latest) {
            return;
        }
        var header = document.getElementById('framecontentTop');
        var offset = 12;
        if (header && /^(fixed|sticky)$/.test(window.getComputedStyle(header).position)) {
            offset += Math.max(0, header.getBoundingClientRect().bottom);
        }
        // Закованият ред на портала за партньори
        var partnerHead = document.querySelector('.aiPartner-head');
        if (partnerHead) offset += partnerHead.offsetHeight;
        latest.style.scrollMarginTop = offset + 'px';
        latest.scrollIntoView({block: 'start', behavior: 'auto'});
    });
}
