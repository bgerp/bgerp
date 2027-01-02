/**
 * Поведение на вътрешната тема v2 (core_page_InternalV2):
 * сгъваем ляв панел, падащи менюта в горната лента, търсене.
 * Акордеонът на навигацията и отметките се ползват от modernTheme.js.
 */
function v2Init(comboLabels, cellLabels, editorCss, uiLabels) {
    v2InitDarkMode(editorCss);
    v2InitIcons();
    v2InitReadHints();
    v2InitUserAvatars();
    v2InitComboSuggestions(comboLabels);
    v2InitCellPreviews(cellLabels);
    document.addEventListener('pointerdown', v2StartDragScroll);

    // След Escape полето запазва фокуса и следващият клик не предизвиква focus.
    $(document).on('click', 'input.is-datepick:not(.combo), input.hasDatepick:not(.combo)', function () {
        if (!this.disabled && !this.readOnly) $(this).datepick('show');
    });

    // Партньорите ползват навигацията и търсенето на сайта.
    if (document.body.classList.contains('v2-partner')) {
        v2InitForms(uiLabels);
        if (document.body.classList.contains('narrow')) v2InitTabRows();
        return;
    }
    var $app = $('#main-container');
    var isNarrow = function () {
        return $('body').hasClass('narrow') || $(window).width() < 900;
    };

    // Запомнено състояние на панела (само в десктоп)
    try {
        if (!isNarrow() && localStorage.getItem('v2SidebarCollapsed') == '1') {
            $app.addClass('v2-sidebar-collapsed');
        }
    } catch (e) {}

    // След първото рендиране включваме анимациите
    setTimeout(function () {
        $app.addClass('v2-ready');
    }, 50);

    $('.v2-sidebar-toggle').on('click', function (e) {
        e.preventDefault();
        if (isNarrow()) {
            $app.toggleClass('v2-sidebar-open');
        } else {
            $app.toggleClass('v2-sidebar-collapsed');
            try {
                localStorage.setItem('v2SidebarCollapsed', $app.hasClass('v2-sidebar-collapsed') ? '1' : '0');
            } catch (e) {}
            setMaxWidth();
        }
    });

    $('.v2-backdrop').on('click', function () {
        $app.removeClass('v2-sidebar-open');
    });

    // Падащи менюта
    v2InitNotifications();
    $(document).on('click', '.v2-dropdown > .v2-dropdown-toggle', function (e) {
        e.preventDefault();
        var $dd = $(this).parent();
        var open = $dd.hasClass('open');
        v2CloseDropdowns();
        if (!open) {
            $dd.addClass('open').trigger('v2open');
        }
    });

    $(document).on('click', function (e) {
        // Контекстното меню на известие от списъка не затваря списъка.
        if (!$(e.target).closest('.v2-dropdown, .iw-contextMenu').length) {
            v2CloseDropdowns();
        }
        if (!$(e.target).closest('.v2-search').length) {
            $('.v2-search').removeClass('open');
        }
    });

    // Търсене: подсказка в полето и видовете търсене при фокус
    var $search = $('.v2-search');
    if ($search.data('placeholder')) {
        $search.find('input').attr('placeholder', $search.data('placeholder'));
    }

    // Подсказките на браузъра (autocomplete и datalist) скриват падащото меню - последните
    // търсения от datalist-а се показват като част от менюто
    var $searchInput = $search.find('input');
    var $dataList = $('#' + $searchInput.attr('list'));
    $searchInput.attr('autocomplete', 'off').removeAttr('list');
    if ($dataList.find('option').length) {
        var $types = $search.find('.v2-search-types');
        var $recent = $('<div class="v2-search-recent"></div>');
        if ($types.data('recent-title')) {
            $recent.append($('<div class="v2-search-recent-title"></div>').text($types.data('recent-title')));
        }
        $dataList.find('option').slice(0, 6).each(function () {
            $recent.append($('<a href="#"></a>').text($(this).attr('value')));
        });
        $types.append($recent);
        $recent.on('click', 'a', function (e) {
            e.preventDefault();
            $searchInput.val($(this).text());
            var docLink = document.getElementById('modern-doc-search');
            if (docLink) {
                searchInLink(docLink, 'search-input-modern', 'search', false);
            }
        });
    }

    $('.v2-search input').on('focus click', function () {
        var marked = (typeof getMarkedForSearch == 'function') ? getMarkedForSearch() : '';
        if (marked && !$(this).val()) {
            searchMarked($(this), marked);
        }
        $(this).closest('.v2-search').addClass('open');
    });

    $(document).on('keydown', function (e) {
        if (e.key == 'Escape') {
            $('.v2-search').removeClass('open');
            $('.v2-notify.open > .v2-dropdown-toggle').trigger('focus');
            v2CloseDropdowns();
            $app.removeClass('v2-sidebar-open');
        }
        // "/" фокусира търсенето
        if (e.key == '/' && !$(e.target).is('input, textarea, select, [contenteditable]')) {
            e.preventDefault();
            $('.v2-search input').focus();
        }
    });

    // Навигация и отметки (функции от modernTheme.js)
    if (typeof openSubmenus == 'function') openSubmenus();
    if (typeof sidebarAccordeonActions == 'function') sidebarAccordeonActions();
    if (typeof openBookmarkSubmenus == 'function') openBookmarkSubmenus();
    if (typeof sidebarBookmarkActions == 'function') sidebarBookmarkActions();

    $('#nav-panel li a').on('click', function () {
        if (typeof setMenuCookie == 'function') setMenuCookie();
    });

    $(window).focus(function () {
        if (typeof currentMenuInfo != 'undefined' && currentMenuInfo) {
            setCookie('menuInfo', currentMenuInfo);
        }
    });

    // Избраният елемент от менюто да се вижда
    var $selected = $('#nav-panel li.selected > a').first();
    if ($selected.length) {
        var panel = $('#nav-panel')[0];
        var top = $selected.position().top;
        if (top > $(window).height() - 120) {
            panel.scrollTop = top - 120;
        }
    }

    var isEmbed = document.documentElement.classList.contains('v2-embed');
    if (!isEmbed && cellLabels) v2InitMenuDialogs(cellLabels.close);
    if (!isEmbed) v2InitSidePanel($app, isNarrow);

    // В панела остават действията по разговора и другите диалози (виж openDialogLink). Списъците се четат на цял екран.
    if (isEmbed) {
        if (document.body.classList.contains('narrow')) v2InitMobileQuestion();
        $(document).on('click', 'a[href]', function () {
            var href = $(this).attr('href') || '';
            if (this.target || href.charAt(0) == '#' || href.indexOf('javascript:') === 0) return;
            if (this.matches('.aiChat-fork, .aiChat-retry a, #aiVoiceStopAgent, #aiChatTurns a.pager, [download]')) return;
            this.target = '_top';
        });
    }

    // Бързо търсене (от modernTheme.js), без вградения режим - там търсенето би се отворило в панела
    if (!isEmbed && typeof quickMenuActions == 'function') quickMenuActions();

    $(window).smartresize(function () {
        setMaxWidth();
    });

    setMaxWidth();

    if (uiLabels && !isEmbed) {
        v2InitForms(uiLabels);
        v2InitPortal(uiLabels);
    }
    if ($('body').hasClass('narrow')) {
        v2InitTabRows();
        if (cellLabels) {
            $('<button type="button" class="v2-search-close"></button>').attr('aria-label', cellLabels.close)
                .appendTo($search).on('click', function () { $search.removeClass('open'); });
        }
    }
}


/** В "За системата" преместваме съществуващите възли, за да останат връзките и AJAX статусите. */
function v2InitAbout() {
    var list = document.querySelector('.modern-v2 .center-content > .detail-info > .scrollable > ul.list-group');
    if (!list) return false;
    var box = list.parentElement;
    var page = box.closest('.center-content');
    if (page.classList.contains('v2-about')) return true;
    page.classList.add('v2-about');

    var headings = box.querySelectorAll(':scope > h1, :scope > h3, :scope > h4');
    if (headings.length) {
        var head = document.createElement('div');
        head.className = 'v2-about-heading';
        box.insertBefore(head, headings[0]);
        headings.forEach(function (heading) { head.appendChild(heading); });
    }

    Array.from(list.children).forEach(function (item) {
        var first = item.firstElementChild;
        if (!first) return;
        // Данните са "надпис: <b>стойност</b>". Произволното съдържание остава на цял ред.
        if (first.matches('b') && first === item.lastElementChild) {
            item.classList.add('v2-about-value');
            return;
        }
        if (!first.matches('div') || first.children.length || !first.nextElementSibling) return;
        var section = document.createElement('details');
        var title = document.createElement('summary');
        title.textContent = first.textContent.trim().replace(/:$/, '');
        first.remove();
        section.open = !item.firstElementChild.matches('table') || !document.body.classList.contains('narrow');
        section.appendChild(title);
        while (item.firstChild) section.appendChild(item.firstChild);
        item.appendChild(section);
        item.classList.add('v2-about-section');
    });
    return true;
}


/** Маркировката на основното действие и грешките следва подмените на формата при refreshForm. */
function v2InitForms(labels) {
    var narrow = document.body.classList.contains('narrow');
    var initial = new WeakMap();
    var errorId = 0;
    var undo, activeSelect2;

    function recordId(form) {
        var id = form.elements.namedItem('id');
        return id && id.value || '';
    }

    function prepare(form, previous) {
        if (narrow && form.closest('.listFilter')) return;
        if (form.method !== 'post' || !form.querySelector('.vertical .formTable')) return;
        var buttons = form.querySelectorAll('.formToolbar input[type="submit"]:not(:disabled):not(.btn-disabled)');
        var main = Array.from(buttons).find(function (b) { return b.name === 'Cmd[save]'; }) || buttons[0];
        buttons.forEach(function (b) { b.classList.toggle('v2-secondary', b !== main); });

        form.querySelectorAll('.formError li[data-error-for]').forEach(function (item) {
            var field = form.elements.namedItem(item.dataset.errorFor);
            if (!field) return;
            var controls = field instanceof RadioNodeList ? Array.from(field) : [field];
            // Служебната празна стойност не е отделно поле с грешка.
            controls = controls.filter(function (el) { return !el.classList.contains('emptyRadioValue'); });
            if (!controls.length) return;
            var cell = controls[0].closest('.formElement, .formCell');
            if (!cell || controls.some(function (el) { return el.type === 'hidden' || !cell.contains(el); })) return;

            // Разгъваме само секцията с грешка. Ако полето още е скрито, оставяме съобщението горе.
            var row = cell.closest('tr.hiddenFormRow');
            var group = row && row.className.match(/(?:^|\s)fs(\d+)(?:\s|$)/);
            if (group && !row.getClientRects().length && form.querySelector('.fs-toggle' + group[1] + ':not(.openToggleRow)')) {
                toggleFormGroup(group[1], form);
            }
            if (!cell.getClientRects().length) return;
            var summary = item.closest('.formError');
            var message = document.createElement('div');
            message.id = 'v2-field-error-' + (++errorId);
            message.className = 'v2-field-error';
            message.setAttribute('role', 'alert');
            while (item.firstChild) message.appendChild(item.firstChild);
            cell.appendChild(message);
            controls.forEach(function (el) {
                el.setAttribute('aria-invalid', 'true');
                el.setAttribute('aria-describedby', ((el.getAttribute('aria-describedby') || '') + ' ' + message.id).trim());
            });
            item.remove();
            if (!summary.querySelector('li')) summary.hidden = true;
        });

        if (form.closest('.listFilter, #login-form')) return;
        // И новите записи, и настройките имат начални стойности. Без ID ги пренасяме
        // само при refreshForm, за да не ги наследи следващият нов запис.
        var formId = form.getAttribute('id');
        var id = recordId(form);
        var sameRecord = formId && previous instanceof HTMLFormElement && previous.getAttribute('id') === formId &&
            id === recordId(previous) && (id || previous.elements.namedItem('Cmd[refresh]'));
        var fields = form.querySelectorAll('.vFormField input, .vFormField textarea, .vFormField select');
        fields.forEach(function (field) {
            if (initial.has(field) || !field.name || field.readOnly || field.multiple ||
                !/^(text|search|email|tel|url|number|date|time|textarea|select-one|checkbox)$/.test(field.type) ||
                field.matches(':disabled, select.combo, .inputError, [autocomplete="one-time-code"]') || field.closest('.richEdit') ||
                !field.closest('.formElement, .formCell')) return;

            var before = sameRecord && previous.elements.namedItem(field.name);
            var old = before && before.name === field.name && before.type === field.type && initial.get(before);
            if (field.type === 'checkbox') {
                // Всички отметки на едно поле имат обща маркировка и действие.
                var group = field.closest('table.keylist');
                if (!group) return;
                if (!initial.has(group)) initial.set(group, {items: []});
                initial.get(group).items.push(field);
                initial.set(field, {group: group, checked: old ? old.checked : field.checked});
                if (old && old.checked !== field.checked) group.classList.add('v2-changed');
                return;
            }
            if (old) {
                initial.set(field, old);
                updateUndo(field);
                return;
            }
            var option = field.selectedOptions && field.selectedOptions[0];
            initial.set(field, {value: field.value, text: option ? option.text : field.value});
        });
    }

    function canRestore(field, value) {
        if (field.matches(':disabled') || field.readOnly) return false;
        return !field.options || Array.from(field.options).some(function (option) {
            return option.value === value && !option.matches(':disabled');
        });
    }

    function changedItem(item) {
        return item.isConnected && item.checked !== initial.get(item).checked && canRestore(item);
    }

    function updateUndo(field, control) {
        var old = initial.get(field);
        if (!old) return;
        if (old.group) {
            field = old.group;
            old = initial.get(field);
        }
        var changed = old.items ? old.items.some(changedItem) : field.value !== old.value && canRestore(field, old.value);
        if (undo && undo.field === field && (!old.items || !changed)) hideUndo();
        field.classList.toggle('v2-changed', changed);
        if (changed && control) showUndo(field, control, old);
    }

    function hideUndo() {
        if (!undo) return;
        if (undo.resize) undo.resize.disconnect();
        var popup = undo.popup;
        undo = null;
        popup.remove();
        document.removeEventListener('scroll', positionUndo, true);
        $(window).off('resize', positionUndo);
        $(window.visualViewport).off('resize scroll', positionUndo);
    }

    // При тесен екран или много редове отделяме текста, за да се превърта без връщане.
    function prepareUndoPreview() {
        var old = initial.get(undo.field);
        if (!old.value) return;
        var popup = undo.popup;
        var button = undo.button;
        var text = button.firstElementChild;
        // При завъртане на телефона измерваме без старото ограничение от positionAdditionalInfo.
        popup.style.maxWidth = '';
        if (text.scrollWidth <= text.clientWidth && old.text.indexOf('\n') === -1) return;

        undo.preview = text;
        popup.classList.add('v2-undo-long');
        popup.appendChild(text);
        text.id = 'v2-undo-value';
        text.textContent = old.text;
        button.textContent = labels.undo;
        button.setAttribute('aria-describedby', text.id);
        if (narrow || window.matchMedia('(hover: none)').matches) {
            popup.classList.add('expanded');
        } else {
            popup.onpointerenter = button.onfocus = function () {
                popup.classList.add('expanded');
                positionUndo();
            };
            popup.onpointerleave = function () {
                if (popup.contains(document.activeElement)) return;
                popup.classList.remove('expanded');
                positionUndo();
            };
        }
    }

    function positionUndo(e) {
        if (!undo || (e && undo.preview && e.target === undo.preview)) return;
        var popup = undo.popup;
        var cell = popup.parentElement;
        var rect = undo.control.getBoundingClientRect();
        var bar = document.querySelector('#framecontentTop.v2-topbar');
        var view = window.visualViewport;
        var top = Math.max(view ? view.offsetTop : 0, bar ? bar.getBoundingClientRect().bottom : 0);
        var bottom = view ? view.offsetTop + view.height : window.innerHeight;
        if (!cell || !rect.width || rect.bottom <= top || rect.top >= bottom) return hideUndo();
        // В дълъг Combobox редът за изчистване може да е извън видимата част.
        var clear = undo.comboClear;
        var scroll = clear && undo.dropdown.scrollTop;
        popup.hidden = !!(clear && clear.isConnected && clear.offsetTop >= scroll &&
            clear.offsetTop + clear.offsetHeight <= scroll + undo.dropdown.clientHeight);
        if (popup.hidden) return;
        if (!undo.preview && (!e || e.type === 'resize')) prepareUndoPreview();
        var alignTo = cell.classList.contains('inlineTo') ? undo.control : cell;
        var anchor = undo.control;
        var above = rect.top > top + popup.offsetHeight + 6;
        if (undo.dropdown && undo.dropdown.isConnected) {
            // От свободната страна на полето, а до ръба на екрана – отвъд списъка.
            above = undo.dropdown.getBoundingClientRect().top >= rect.top;
            var space = above ? rect.top - top : bottom - rect.bottom;
            if (space < undo.minHeight + 16) {
                anchor = undo.dropdown;
                above = !above;
            }
        } else if (undo.preview) {
            // Избираме страната преди hover, за да не преместим бутона под мишката.
            above = rect.top - top >= Math.min(3 * undo.minHeight, bottom - rect.bottom);
        }
        if (undo.preview) {
            // На телефон надписът на полето стои точно над контролата.
            if (narrow && above && anchor === undo.control && cell.getBoundingClientRect().top - top >= undo.minHeight + 16) {
                anchor = cell;
            }
            var bounds = anchor.getBoundingClientRect();
            var available = above ? bounds.top - top : bottom - bounds.bottom;
            popup.style.setProperty('--undo-space', Math.max(undo.minHeight, available - 18) + 'px');
            undo.preview.tabIndex = undo.preview.scrollHeight > undo.preview.clientHeight ? 0 : -1;
        }
        positionAdditionalInfo(popup, anchor, above, alignTo);

        // До късо поле ползваме свободното място след него и мерната единица.
        var spaceEnd = popup.getBoundingClientRect().left;
        if (!undo.preview && spaceEnd > rect.right && rect.top >= top && rect.bottom <= bottom) {
            var range = document.createRange();
            range.setStartBefore(undo.control);
            range.setEndBefore(popup);
            var left = range.getBoundingClientRect().right + 10;
            if (left <= spaceEnd) {
                popup.style.left = left + 'px';
                popup.style.top = rect.top + (rect.height - popup.offsetHeight) / 2 + 'px';
            }
        }
    }

    // Балонът се появява при връщане в промененото поле и изчезва при писане.
    function showUndo(field, control, old) {
        hideUndo();
        if (old.items) {
            old.text = old.items.filter(function (item) { return initial.get(item).checked; }).map(function (item) {
                var label = item.labels[0];
                return label ? label.title || label.textContent.trim() : item.value;
            }).join(', ');
            old.value = old.text;
        }
        // При празна начална стойност кръстчето на Select2 вече върши същото.
        if (!old.value && control !== field && $(control).find('.select2-selection__clear:visible:not(:disabled)').length) return;

        var popup = document.createElement('div');
        popup.className = 'v2-undo-popup';
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'v2-undo';
        var text = document.createElement('span');
        text.textContent = old.value ? labels.undo + ' "' + old.text + '"' : labels.empty;
        button.appendChild(text);
        popup.appendChild(button);
        // Запазваме фокуса до click, включително в браузърите, които не фокусират бутони.
        popup.onmousedown = function (e) {
            e.preventDefault();
            // Select2 затваря списъка на mousedown извън него и би преместил бутона преди click.
            if (control.closest('.select2-container--open')) e.stopPropagation();
        };
        var focusTarget = old.items ? document.activeElement : control;
        button.onclick = function () {
            hideUndo();
            var target = field;
            if (old.items) {
                var changed = old.items.filter(changedItem);
                if (!changed.length) return updateUndo(field);
                changed.forEach(function (item) { item.checked = initial.get(item).checked; });
                // Един change за цялото поле, включително когато то обновява формата.
                target = changed[0];
            } else {
                if (!canRestore(field, old.value)) return updateUndo(field);
                if (control.closest('.select2-container--open')) $(field).select2('close');
                field.value = old.value;
            }
            focusTarget.focus();
            // Изборът в Combobox също изпраща само change. input би започнал ново търсене.
            if (!target.matches('input.combo')) target.dispatchEvent(new Event('input', {bubbles:true}));
            target.dispatchEvent(new Event('change', {bubbles:true}));
        };
        field.closest('.formElement, .formCell').appendChild(popup);
        undo = {field: field, control: control, focusTarget: focusTarget, button: button, popup: popup, minHeight: popup.offsetHeight};
        document.addEventListener('scroll', positionUndo, true);
        $(window).on('resize', positionUndo);
        $(window.visualViewport).on('resize scroll', positionUndo);
        positionUndo();
    }

    // Select2 мести фокуса в търсачката и го връща при затваряне. Това е едно посещение.
    function enterSelect2(control) {
        if (!control || control === activeSelect2) return;
        activeSelect2 = control;
        if (!undo || undo.control !== control) updateUndo(control.closest('.select2').previousElementSibling, control);
    }

    $(document).on('input.v2Undo change.v2Undo datepick:select.v2Undo', 'form .vFormField :input', function () {
        updateUndo(this);
    }).on('mousedown.v2Undo', 'form .vFormField table.keylist.v2-changed label', function (e) {
        // Клик върху надпис първо мести фокуса извън групата, после върху отметката.
        if (this.closest('table.keylist').contains(document.activeElement)) e.preventDefault();
    }).on('click.v2Undo', 'form .vFormField .invert-checkbox', function () {
        updateUndo(this.closest('table.keylist'));
    }).on('focusin.v2Undo', 'form .vFormField .v2-changed:not(.select2-hidden-accessible)', function (e) {
        if (this.contains(e.relatedTarget)) return;
        if (!undo || undo.control !== this) updateUndo(this, this);
    }).on('combo:open.v2Undo', 'form .vFormField input.combo', function (e, list, clear) {
        if (!undo || undo.field !== this) return;
        if (!initial.get(this).value) undo.comboClear = clear;
        undo.dropdown = list;
        positionUndo();
    }).on('datepick:show.v2Undo', 'form .vFormField input.jqDateInput', function (e, picker) {
        var field = this;
        // Datepick добавя календара и избира посоката му след onShow.
        requestAnimationFrame(function () {
            if (!undo || undo.field !== field || !picker.isConnected) return;
            if (!initial.get(field).value && $(picker).find('.datepick-cmd-clear:visible:not(.datepick-disabled)').length) {
                return hideUndo();
            }
            undo.dropdown = picker.closest('.datepick-popup');
            positionUndo();
        });
    }).on('focusin.v2Undo', 'form .vFormField select + .select2 .select2-selection--single', function () {
        enterSelect2(this);
    }).on('select2:open.v2Undo select2:unselecting.v2Undo', 'form .vFormField select', function (e) {
        if (!initial.has(this)) return;
        var control = this.nextElementSibling.querySelector('.select2-selection--single');
        if (!control) return;
        // Кръстчето за изчистване променя стойността преди полето да получи фокуса.
        if (e.type === 'select2:unselecting') {
            activeSelect2 = control;
            return;
        }
        enterSelect2(control);
        if (!undo || undo.field !== this) return;
        // Резултатите от AJAX могат да обърнат посоката на вече отворения списък.
        var results = document.getElementById(control.getAttribute('aria-owns'));
        undo.dropdown = results && results.closest('.select2-dropdown');
        if (undo.dropdown) {
            if (!undo.resize) undo.resize = new ResizeObserver(positionUndo);
            undo.resize.observe(undo.dropdown);
        }
        positionUndo();
    }).on('focusout.v2Undo', function (e) {
        if (e.target === activeSelect2) {
            if (activeSelect2.closest('.select2-container--open')) return;
            activeSelect2 = null;
        }
        if (!undo || (!undo.control.contains(e.target) && !undo.popup.contains(e.target))) return;
        if (!undo.control.contains(e.relatedTarget) && !undo.popup.contains(e.relatedTarget)) hideUndo();
    }).on('keydown.v2Undo', function (e) {
        if (undo && e.key === 'Escape') {
            e.preventDefault();
            if (undo.popup.contains(e.target)) undo.focusTarget.focus();
            hideUndo();
        }
    });

    var content = document.querySelector('.v2-content');
    if (!content) return;
    content.querySelectorAll('form').forEach(prepare);
    new MutationObserver(function (changes) {
        if (activeSelect2 && !activeSelect2.isConnected) activeSelect2 = null;
        if (undo && (!undo.control.isConnected || !undo.button.isConnected)) hideUndo();
        changes.forEach(function (change) {
            change.addedNodes.forEach(function (node) {
                if (node.nodeType !== 1 || !node.isConnected) return;
                if (node.matches('form')) prepare(node, change.removedNodes[0]);
                else if (node.childElementCount) node.querySelectorAll('form').forEach(prepare);
            });
        });
    }).observe(content, {childList:true, subtree:true});
}


/** Сгъването е лично за този браузър. На телефон блоковете са отделни табове. */
function v2InitPortal(labels) {
    var narrow = document.body.classList.contains('narrow');
    var portal = document.querySelector('[data-portal-user]');
    document.querySelectorAll('[id^="blockPortal_"]').forEach(function (block) {
        var notices = block.classList.contains('bgerp_drivers_Notifications');
        var key = !narrow && portal && 'v2PortalFolded:' + portal.dataset.portalUser + ':' + block.id;
        var folded = false;
        if (key) {
            try { folded = localStorage.getItem(key) === '1'; } catch (e) {}
            // Резултатите от търсене се виждат, без да променяме запомнения изглед.
            var search = block.querySelector('.portal-filter .hFormField input');
            if (search && search.defaultValue.trim()) folded = false;
        }
        var headSize = new ResizeObserver(function () {
            v2PortalIcon(block.querySelector('.portal > .legend'));
        });
        function prepare() {
            var head = block.querySelector('.portal > .legend');
            headSize.disconnect();
            if (!head) return;
            var panel = head.parentElement;
            // Полето за търсене се отваря, без да променя размера на заглавната лента
            [head].concat(Array.from(head.querySelectorAll(':scope > *, .hFormField'))).forEach(function (el) { headSize.observe(el); });
            if (notices) {
                var place = narrow ? document.getElementById('tab_' + block.id) : head.firstElementChild;
                if (place) {
                    var count = panel.querySelectorAll('a.notification-active').length;
                    var badge = place.querySelector('.v2-notice-count');
                    if (!badge) {
                        badge = document.createElement('span');
                        badge.className = 'v2-notice-count';
                        badge.title = labels.active;
                        place.appendChild(badge);
                    }
                    badge.textContent = count;
                    badge.hidden = !count;
                }
            }
            if (narrow) {
                // Заглавието и броячът са в таба, а тук остава само търсенето.
                if (notices || block.classList.contains('bgerp_drivers_Recently')) {
                    head.hidden = !head.querySelector('.portal-filter');
                }
                return;
            }
            if (head.querySelector('.v2-block-toggle')) return;
            var button = document.createElement('button');
            button.className = 'v2-block-toggle';
            button.type = 'button';
            function sync() {
                panel.classList.toggle('v2-block-folded', folded);
                button.setAttribute('aria-expanded', String(!folded));
                button.title = folded ? labels.expand : labels.collapse;
                button.setAttribute('aria-label', button.title);
            }
            button.onclick = function () {
                folded = !folded;
                if (key) {
                    try {
                        if (folded) localStorage.setItem(key, '1');
                        else localStorage.removeItem(key);
                    } catch (e) {}
                }
                sync();
                if (!folded) window.dispatchEvent(new Event('resize'));
            };
            head.appendChild(button);
            sync();
        }
        prepare();
        new MutationObserver(prepare).observe(block, {childList:true});
    });
}


/** Бледата икона на блока се показва само ако не застъпва заглавието и бутоните до него. */
function v2PortalIcon(head) {
    if (!head) return;
    var icon = getComputedStyle(head, '::after');
    var right = head.getBoundingClientRect().right - parseFloat(icon.right);
    // Наклонената икона излиза извън мястото си, затова остават 8px до заглавието
    var left = right - parseFloat(icon.width) - 8;
    var range = document.createRange();
    var hidden = Array.from(head.childNodes).some(function (node) {
        if (node.nodeType === 1 && node.matches('.v2-block-toggle, .clearfix21')) return false;
        // Формата за търсене е на целия ред, затова гледаме самите ѝ полета
        var items = node.nodeType === 1 && node.matches('form') ? Array.from(node.querySelectorAll('input:not([type="hidden"])')) : [node];
        return items.some(function (item) {
            range.selectNodeContents(item);
            var rects = item.nodeType === 1 ? [item.getBoundingClientRect()] : Array.from(range.getClientRects());
            return rects.some(function (r) { return r.width && r.left < right && r.right > left; });
        });
    });
    head.classList.toggle('v2-no-icon', hidden);
}


function v2CloseDropdowns() {
    $('.v2-dropdown.open').removeClass('open').trigger('v2close');
}


/** Камбанката води към портала. Зареждаме списъка само при отваряне от стрелката. */
function v2InitNotifications() {
    var $menu = $('.v2-notify');
    var $bell = $menu.children('#nCntLink[data-bell-url]');
    if (!$bell.length) return;

    var labels = $bell[0].dataset;
    var count = Number($bell.text());
    var $toggle = $menu.children('.v2-dropdown-toggle');
    var $title = $menu.find('#v2-notifications-title');
    var $new = $menu.find('.v2-notify-new');
    var $newCount = $('<span>').appendTo($new);
    var $list = $menu.find('.v2-notify-list');
    var $items = $list.find('.v2-notify-items');
    var $status = $list.find('.v2-notify-status');
    var $more = $list.find('.v2-notify-more');
    var moreText = $more.text();
    // Вече заредените редове остават само в тази страница. Проверяваме версията при всяко отваряне.
    var request, version = '', hasMore = false, retryOffset = null, renderedCount = count;
    var currentItems = [], itemsAtTop = currentItems;

    function updateNewButton(newCount) {
        if (!newCount) itemsAtTop = currentItems;
        $newCount.text(newCount ? ' (' + newCount + ')' : '');
        $new.prop('hidden', !newCount);
    }

    function removeRows() {
        // Менютата са в body, извън редовете, които подменяме.
        $items.find('a.iw-mTrigger').each(function () {
            var $context = $('#' + this.dataset.id);
            if ($context.is(':visible')) $(this).contextMenu('close');
            $context.remove();
        });
        $items.empty();
    }

    function clearList() {
        currentItems = [];
        updateNewButton(0);
        removeRows();
    }

    // Измерваме при получаване на отговора, защото потребителят може да е продължил да превърта.
    function scrollAnchor(items) {
        var anchor = {index: -1, missing: false, newCount: 0};
        if ($list.scrollTop() <= 0) return anchor;
        var indexes = new Map();
        items.forEach(function (item, i) { indexes.set(item.id, i); });
        // Новите редове са преди първото непроменено известие от предишния списък.
        var known = itemsAtTop.find(function (item) {
            var current = items[indexes.get(item.id)];
            return current && current.msg === item.msg && current.time === item.time;
        });
        var box = $list[0].getBoundingClientRect();
        $items.find('a').each(function (i) {
            var rect = this.getBoundingClientRect();
            if (rect.top >= box.bottom) return false;
            if (rect.bottom <= box.top) return;
            var index = indexes.get(this.dataset.notificationId);
            if (index === undefined) {
                anchor.missing = true;
            } else if (anchor.index < 0 && (index > 0 || i === 0)) {
                // Ако самото известие е преместено най-горе, пазим позицията на следващото.
                anchor.index = index;
                anchor.top = rect.top;
            }
        });
        if (known) {
            anchor.newCount = indexes.get(known.id);
        } else if (anchor.index >= 0) {
            anchor.newCount = items.length;
        } else {
            // При изцяло сменен списък няма запазен ред, спрямо който да броим.
            anchor.reset = true;
        }
        return anchor;
    }

    function load(offset, pending) {
        if (request) request.abort();
        if (!offset && !version) {
            clearList();
            $list.scrollTop(0);
            $title.text(count ? labels.pending : labels.recent);
        }
        if (offset || !version || retryOffset !== null) {
            $status.text(labels.loading);
            $more.prop('hidden', true);
        }
        retryOffset = null;

        function failed(xhr, status) {
            if (status === 'abort') return;
            if (xhr && (xhr.status === 401 || xhr.status === 403 || status === 'parsererror')) {
                version = '';
                clearList();
                offset = 0;
            }
            retryOffset = offset;
            $status.text(status === 'timeout' ? labels.timeout : labels.error);
            $more.text(labels.retry).prop('hidden', false);
        }

        var data = pending ? {offset: pending.items.length, version: pending.version} : {offset: offset, version: version};
        request = $.ajax({url: labels.bellUrl, data: data, dataType: 'json', timeout: 15000});
        request.always(function () { request = null; })
            .done(function (result) {
                if (!result || (!result.unchanged && !Array.isArray(result.items))) return failed();
                var anchor;
                if (!result.unchanged) {
                    if (pending && result.offset) {
                        result.items = pending.items.concat(result.items);
                        result.offset = 0;
                    }
                    if (!result.offset) {
                        anchor = scrollAnchor(result.items);
                        // Събираме порциите до видимите редове. Ако вече липсват, не четем целия списък.
                        var limit = currentItems.length + Math.max(0, count - renderedCount);
                        if (anchor.missing && result.more && result.items.length <= limit) {
                            return load(0, result);
                        }
                        if (anchor.reset) $list.scrollTop(0);
                        currentItems = result.items;
                        updateNewButton(result.recent ? 0 : anchor.newCount);
                        renderedCount = count;
                        removeRows();
                    } else {
                        // При отпадане на цяла порция разпознаваме и по-старите заредени редове.
                        currentItems.push.apply(currentItems, result.items);
                    }
                    version = result.version;
                    hasMore = result.more;
                    $title.text(result.recent ? labels.recent : labels.pending);
                    // Датата може да продължава от предишната порция.
                    var group = $items[0].lastElementChild;
                    var previous = currentItems[result.offset - 1];
                    result.items.forEach(function (item) {
                        if (!previous || item.day !== previous.day) {
                            group = document.createElement('section');
                            group.appendChild($('<h3>').text(item.day)[0]);
                            $items[0].appendChild(group);
                        }
                        previous = item;
                        var $link = $('<a>').attr('href', item.url).addClass(result.recent ? 'v2-notify-recent' : 'v2-notify-' + item.priority);
                        $link[0].dataset.notificationId = item.id;
                        if (item.context) $link.attr(item.context);
                        $link.append($('<time>').attr('title', item.time).text(item.hour), $('<span>').text(item.msg));
                        group.appendChild($link[0]);
                    });
                }
                $status.text(currentItems.length ? '' : labels.empty);
                $more.text(moreText).prop('hidden', !hasMore);
                if (anchor && anchor.index >= 0) {
                    var row = $items.find('a')[anchor.index];
                    $list[0].scrollTop += row.getBoundingClientRect().top - anchor.top;
                }
            })
            .fail(failed);
    }

    function modifiedClick(e) {
        return e.ctrlKey || e.metaKey || e.shiftKey || e.altKey;
    }

    $bell.on('notificationsCnt', function (e, value, bellVersion) {
        if (value === count) {
            // Оставяме старите редове видими до получаване на новата версия.
            if (bellVersion && version && bellVersion !== version && !request && $menu.hasClass('open')) {
                load(0);
            }
            return;
        }
        // При преминаване между неразгледани и последни известия започваме отгоре.
        if (!count || !value || !$menu.hasClass('open')) version = '';
        count = value;
        // render_html пропуска числова нула.
        if (!count) this.textContent = '0';
        this.title = count ? labels.pending : labels.none;
        this.setAttribute('aria-label', count ? this.title + ' (' + count + ')' : this.title);
        if ($menu.hasClass('open')) load(0);
    });
    $menu.on('v2open', function () {
        // Запазваме място за редовете, за да не се измества "Към портала" при зареждане.
        $list.css('height', 7 * Math.min(count || 10, 10) + 'em');
        $toggle.attr('aria-expanded', 'true');
        load(0);
    });
    $menu.on('v2close', function () {
        if (request) request.abort();
        $toggle.attr('aria-expanded', 'false');
    });
    $menu.on('click', '.v2-notify-close', function () {
        v2CloseDropdowns();
        $toggle.trigger('focus');
    });
    // Създаваме меню само за поисканото известие, включително след дозареждане.
    $items.on('contextmenu', 'a[data-url]', function (e) {
        if (typeof $.fn.contextMenu !== 'function') return;
        var $link = $(this);
        if (!$link.hasClass('iw-mTrigger')) {
            prepareContextHtmlFromAjax($link);
            // Без top и left плагинът заменя мястото на мишката с 'auto'.
            $link.contextMenu('open', {event: e, top: e.clientY, left: e.clientX});
        }
        var $context = $('#' + this.dataset.id);
        if ($context.is(':visible')) {
            $context.empty();
            openAjaxMenu(this);
        }
    });
    $menu.on('click', 'a', function (e) {
        if (count && $items[0].contains(this)) {
            version = '';
            render_forceReloadAfterBack();
        } else if ((this === $bell[0] || $(this).hasClass('v2-notify-portal')) && !modifiedClick(e)) {
            // На самия мобилен портал промяната само на # не презарежда разделите.
            var $tab = $('.swipe-tabs .swipe-tab.bgerp_drivers_Notifications').first();
            if ($tab.length && this.pathname === location.pathname && this.search === location.search) {
                e.preventDefault();
                $tab.trigger('click');
            }
        }
        v2CloseDropdowns();
    });
    $more.on('click', function () {
        if (!request) load(retryOffset === null ? currentItems.length : retryOffset);
    });
    $new.on('click', function () {
        $list.scrollTop(0);
        updateNewButton(0);
        $items[0].querySelector('a').focus({preventScroll: true});
    });
    $list.on('scroll', function () {
        if (this.scrollTop <= 0) updateNewButton(0);
        if (!request && retryOffset === null && hasMore && $menu.hasClass('open') && this.scrollTop + this.clientHeight >= this.scrollHeight - 80) {
            load(currentItems.length);
        }
    });
    $(window).on('pagehide', function () {
        v2CloseDropdowns();
        version = '';
        clearList();
    });
}


/** Изборът важи за всички раздели на системата и за вградения панел на Аида. */
function v2InitDarkMode(editorCss) {
    var root = document.documentElement;
    var toggle = document.querySelector('.v2-theme-toggle');
    var key = 'v2DarkMode';
    var editorFrames = '.mce-edit-area iframe, iframe.tox-edit-area__iframe, .mce-window iframe[src*="/codemirror/source.html"]';

    function editorStylesheet(doc, id, url) {
        var dark = root.classList.contains('v2-dark');
        var link = doc.head.querySelector('link#' + id);
        if (link) {
            link.media = dark ? 'screen' : 'not all';
        } else if (dark) {
            link = doc.createElement('link');
            link.id = id;
            link.rel = 'stylesheet';
            link.media = 'screen';
            link.href = url;
            doc.head.appendChild(link);
        }
    }

    // TinyMCE 4 и 8 редактират в отделен документ. Не променяме HTML на полето или историята му.
    function themeEditor(frame) {
        var doc = frame.contentDocument;
        if (!editorCss || !doc || !doc.head) return;
        if (frame.classList.contains('tox-edit-area__iframe') && window.tinymce) {
            editorStylesheet(document, 'v2-tiny-skin', tinymce.baseURL + '/skins/ui/oxide-dark/skin.min.css');
        }
        editorStylesheet(document, 'v2-editor-css', editorCss);
        editorStylesheet(doc, 'v2-editor-css', editorCss);
    }

    document.addEventListener('load', function (e) {
        if (e.target.tagName === 'IFRAME' && e.target.matches(editorFrames)) themeEditor(e.target);
    }, true);

    function apply(dark) {
        root.classList.toggle('v2-dark', dark);
        document.querySelectorAll(editorFrames).forEach(themeEditor);
        if (toggle) {
            toggle.title = dark ? toggle.dataset.light : toggle.dataset.dark;
            toggle.setAttribute('aria-label', toggle.title);
        }
    }

    if (toggle) {
        toggle.addEventListener('click', function (e) {
            var dark = !root.classList.contains('v2-dark');
            apply(dark);
            var $menu = $(this).closest('.v2-dropdown').removeClass('open');
            if (e.detail === 0) $menu.children('.v2-dropdown-toggle').trigger('focus');
            try { localStorage.setItem(key, dark ? '1' : '0'); } catch (e) {}
        });
    }
    window.addEventListener('storage', function (e) {
        if (e.key === key || e.key === null) apply(e.newValue === '1');
    });
    window.addEventListener('pageshow', function (e) {
        if (e.persisted) {
            try { apply(localStorage.getItem(key) === '1'); } catch (err) {}
        }
    });
    apply(root.classList.contains('v2-dark'));
}


/** При липсваща снимка опитваме обикновения src преди да покажем инициалите. */
function v2InitUserAvatars() {
    var selector = 'img[data-avatar-initials]';

    function checkImage(img) {
        // thumb_Img може да върне прозрачен пиксел вместо снимка.
        if (!img.complete || img.naturalWidth > 1) return;
        if (img.hasAttribute('srcset') && img.currentSrc !== img.src) {
            img.removeAttribute('srcset');
            return;
        }
        var initials = document.createElement('span');
        initials.className = 'v2-avatar-initial';
        initials.textContent = img.dataset.avatarInitials;
        if (img.style.width) initials.style.setProperty('--avatar-width', img.style.width);
        (img.closest('a.fancybox') || img).replaceWith(initials);
    }

    // Събитията на изображенията не се разпространяват нагоре. Слушаме и за добавени с AJAX аватари.
    function onImage(event) {
        if (event.target.tagName === 'IMG' && event.target.matches(selector)) checkImage(event.target);
    }

    document.addEventListener('load', onImage, true);
    document.addEventListener('error', onImage, true);
    document.querySelectorAll(selector).forEach(checkImage);
}


/** Местим само реда на отрязания таб, без вертикално превъртане на страницата. */
function v2InitTabRows() {
    function revealSelected(root) {
        $(root).find('.tab-row .tab.selected').each(function () {
            // При основните табове се превърта .tab-row, при вътрешните – .row-holder.
            var row = this.closest('.tab-row');
            var scroller = this.closest('.ef-drag-scroll, .row-holder');
            if (!scroller || scroller.scrollWidth <= scroller.clientWidth) scroller = row;
            var width = scroller.clientWidth;
            if (!width || scroller.scrollWidth <= width) return;

            var tab = this.getBoundingClientRect();
            var left = tab.left - scroller.getBoundingClientRect().left - scroller.clientLeft;
            if (left < 0 || left + tab.width > width) {
                scroller.scrollLeft += left - Math.max(0, (width - tab.width) / 2);
            }
        });
    }

    var viewportWidth = window.innerWidth;
    revealSelected(document);
    $(window).on('pageshow', function () {
        revealSelected(document);
    });
    $(window).smartresize(function () {
        // Показването на клавиатурата или адресната лента не отменя ръчното плъзгане.
        if (viewportWidth === window.innerWidth) return;
        viewportWidth = window.innerWidth;
        revealSelected(document);
    });
    // updateTab() подменя заглавията и съдържанието без нова страница.
    $(document).on('ajaxSuccess', function (event, xhr, settings) {
        var id = settings.headers && settings.headers['Html-Part-Id'];
        var page = id && document.getElementById(id);
        if (page) revealSelected(page.closest('.tab-control'));
    });
}


/**
 * Фокусът остава в INPUT, а съседният SELECT запазва предложенията и обработката на избора.
 */
function v2InitComboSuggestions(labels) {
    var fields = 'select.combo + input.combo';
    var list = $('<div id="v2-combo-options" role="listbox"></div>');
    var input, select, active, filtering;

    function close() {
        if (!input) return;
        $(input).attr('aria-expanded', 'false').removeAttr('aria-controls aria-activedescendant');
        list.detach().empty();
        input = select = active = null;
        document.removeEventListener('scroll', position, true);
        $(window).off('resize', position);
        $(window.visualViewport).off('resize scroll', position);
    }

    function position(e) {
        if (!input || (e && e.target === list[0])) return;
        if (!input.isConnected || !input.offsetWidth) return close();
        var rect = input.getBoundingClientRect();
        var view = window.visualViewport;
        var left = view ? view.offsetLeft : 0;
        var top = view ? view.offsetTop : 0;
        var right = left + (view ? view.width : document.documentElement.clientWidth);
        var bottom = top + (view ? view.height : window.innerHeight);
        if (rect.bottom <= top || rect.top >= bottom || rect.right <= left || rect.left >= right) return close();

        var above = rect.top - top - 12;
        var below = bottom - rect.bottom - 12;
        // До седем цели реда, с избраната стойност по средата.
        var height = Math.min(list[0].scrollHeight + 2, 7 * list[0].firstElementChild.offsetHeight + 10);
        var up = below < height && above > below;
        list.css({
            maxHeight: Math.max(0, Math.min(height, up ? above : below)),
            top: up ? 'auto' : rect.bottom + 5,
            bottom: up ? window.innerHeight - rect.top + 5 : 'auto',
            left: Math.max(left + 6, Math.min(rect.left, right - list.outerWidth() - 6))
        });
    }

    function highlight(row) {
        if (active) active.classList.remove('active');
        active = row;
        row.classList.add('active');
        input.setAttribute('aria-activedescendant', row.id);
        var panel = list[0];
        if (row.offsetTop < panel.scrollTop) panel.scrollTop = row.offsetTop;
        if (row.offsetTop + row.offsetHeight > panel.scrollTop + panel.clientHeight) {
            panel.scrollTop = row.offsetTop + row.offsetHeight - panel.clientHeight;
        }
    }

    function render(searchFinished) {
        if (!input) return;
        var query = filtering ? comboSearchText(input) : '';
        // Сървърът вече е филтрирал резултатите, включително по транслитерация.
        var fromServer = query && input.savedValue === query;
        var words = query.toLowerCase().trim().split(/\s+/).filter(Boolean);
        var previous = searchFinished && active ? active.option.value : null;
        var selected, highlighted, clear, rows = document.createDocumentFragment();
        active = null;
        input.removeAttribute('aria-activedescendant');
        $.each(select.options, function (index, option) {
            if (option.hidden || option.parentElement.hidden || option.matches(':disabled')) return;
            var label = option.label.trim() || option.value;
            if (!label && (!input.value || words.length || input.dataset.role === 'list')) return;
            var group = option.parentElement.label || '';
            var text = (group + ' ' + label + ' ' + option.value).toLowerCase();
            if (!fromServer && !words.every(function (word) { return text.indexOf(word) !== -1; })) return;

            var current = input.dataset.role !== 'list' && option.value === input.value;
            var row = document.createElement('div');
            row.id = 'v2-combo-option-' + index;
            row.setAttribute('role', 'option');
            row.setAttribute('aria-selected', String(current));
            row.textContent = (group ? group + ' › ' : '') + (label || labels.clear);
            row.option = option;
            rows.appendChild(row);
            if (!label) clear = row;
            if (current && option.value) selected = row;
            if (option.value === previous) highlighted = row;
        });
        list.empty().append(rows);
        if (!list[0].childElementCount) {
            var searching = query && input.comboSearchOptions && !fromServer && !searchFinished;
            $('<div role="status"></div>').text(searching ? labels.searching : labels.empty).appendTo(list);
        }
        list.css({minWidth: Math.min(Math.max(108, input.offsetWidth), document.documentElement.clientWidth - 12), maxHeight: ''});
        position();
        if (!input) return;
        list[0].scrollTop = selected ? selected.offsetTop - (list[0].clientHeight - selected.offsetHeight) / 2 : 0;
        if (highlighted) highlight(highlighted);
        else if (selected && !filtering) highlight(selected);
        if (!filtering) $(input).trigger('combo:open', [list[0], clear]);
    }

    function open(field, filter) {
        if (field.readOnly || field.disabled || !field.previousElementSibling.matches('select.combo:enabled')) return;
        if (input !== field) {
            close();
            input = field;
            select = field.previousElementSibling;
            $(field).attr({'aria-expanded': 'true', 'aria-controls': list[0].id});
            list.appendTo(document.body);
            document.addEventListener('scroll', position, true);
            $(window).on('resize', position);
            $(window.visualViewport).on('resize scroll', position);
        }
        filtering = filter;
        render();
    }

    function choose(row) {
        var source = select;
        if (!source.contains(row.option)) return;
        // comboSelectOnChange добавя избора след вече въведените получатели или кодове.
        if (filtering && input.dataset.role === 'list') {
            input.value = input.value.replace(/(?:^|[,;])[^,;]*$/, '').trimEnd();
        }
        source.selectedIndex = row.option.index;
        close();
        $(source).trigger('change');
    }

    list.on('mousedown', function (e) {
        e.preventDefault();
    }).on('click', '[role="option"]', function () {
        choose(this);
    });

    $(document).on('focusin', fields, function () {
        $(this).removeAttr('list').attr({role: 'combobox', 'aria-autocomplete': 'list', 'aria-expanded': 'false'});
    }).on('click', fields, function (e) {
        if (this.classList.contains('jqDateInput')) {
            var fromRight = this.getBoundingClientRect().right - e.clientX;
            if (fromRight >= 28 && fromRight <= 48) {
                close();
                if (!this.readOnly && !this.disabled) $(this).datepick('show');
                return;
            }
            $(this).datepick('hide');
        }
        if (input !== this) open(this, false);
    }).on('input', fields, function () {
        if (this.classList.contains('jqDateInput')) $(this).datepick('hide');
        if (this.comboSearchOptions) {
            var field = this;
            clearTimeout(field.proc);
            field.proc = setTimeout(function () {
                if (!field.isConnected) return;
                ajaxAutoRefreshOptions(field.id, field.previousElementSibling.id, field, field.comboSearchOptions);
            }, comboSearchText(field) ? 250 : 0);
        }
        open(this, true);
    }).on('comboOptionsUpdated', fields, function () {
        if (input === this) render(true);
    }).on('focusout change', fields, function () {
        if (input === this) close();
    }).on('keydown', fields, function (e) {
        if (e.originalEvent && e.originalEvent.isComposing) return;
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            if (input !== this) open(this, false);
            if (input !== this || !list[0].querySelector('[role="option"]')) return;
            e.preventDefault();
            var down = e.key === 'ArrowDown';
            var next = active && (down ? active.nextElementSibling : active.previousElementSibling);
            highlight(next || (down ? list[0].firstElementChild : list[0].lastElementChild));
        } else if (input === this && e.key === 'Enter') {
            if (active) {
                e.preventDefault();
                choose(active);
            } else {
                close();
            }
        } else if (input === this && e.key === 'Escape') {
            e.preventDefault();
            e.stopPropagation();
            close();
        }
    });
}


/** При писане показваме и бутоните под въпроса, без да местим разговора при четене. */
function v2InitMobileQuestion() {
    var input = document.querySelector('.aiChat-askFields textarea[name="question"]');
    var composer = input && input.closest('.aiChat-composer');
    if (!composer) return;

    function revealComposer() {
        if (document.activeElement !== input) return;
        var rect = composer.getBoundingClientRect();
        if (rect.bottom > window.innerHeight && rect.top > 0) {
            window.scrollBy(0, Math.min(rect.top, rect.bottom - window.innerHeight));
        }
    }

    input.addEventListener('focus', revealComposer);
    window.addEventListener('resize', function () {
        // При отваряне на клавиатурата браузърът може да остави последния ред под видимата част.
        if (document.activeElement === input && input.selectionStart === input.value.length) {
            input.scrollTop = input.scrollHeight;
        }
        revealComposer();
    });
    if (window.ResizeObserver) new ResizeObserver(revealComposer).observe(composer);
}


/**
 * Вдясно има един панел. Запомняме отделно предпочитанията за чата и отметките.
 */
function v2InitSidePanel($app, isNarrow) {
    var $panel = $app.children('.v2-side-panel');
    if (!$panel.length) return;

    var frame = $panel.find('.v2-aida-frame')[0];
    var $title = $panel.find('.v2-aida-title');
    var subjectText = $title.children('span')[0];
    var subjectToggle = $title.children('button')[0];
    var defaultTitle = subjectText && subjectText.textContent;
    var newDialog = $panel.find('.v2-aida-new')[0];
    var dialogList = $panel.hasClass('v2-aida-list');
    // При дълга тема прегледът на клетката обвива съдържанието в .v2-cell-value.
    var subjectCell = '.ai_Dialogs .listRows :is(td, .v2-cell-value)';
    var unreadSubjects = subjectCell + ' > strong > a[href]';
    var subjectLinks = subjectCell + ' > a[href], ' + unreadSubjects;
    var activeDialog;
    var $expand = $panel.find('.v2-aida-expand');
    var expanded = false;
    var storageKey = frame ? 'v2AidaOpen' : 'v2BookmarksOpen';
    var chatKey = frame && 'v2Aida:' + frame.dataset.session;
    var emptyKey = frame && frame.dataset.emptyKey;
    var singlePath = frame && new URL(frame.dataset.single, document.baseURI).pathname;
    var initialChat = frame && readChat();
    var hasTarget = hasChatTarget(initialChat);
    var resume;
    var pendingEmpty = false;
    var chatLoad = 0;
    var clickedRow;
    var activeDocument;
    var $toggle = $('#framecontentTop > .v2-panel-toggle');
    var focusOnLoad = false;
    var opener;

    function canAutoOpen() {
        return window.innerWidth >= 1300 && (!frame || !isNarrow());
    }

    function openPreference() {
        try { return localStorage.getItem(storageKey); } catch (e) { return null; }
    }

    function hasChatTarget(state) {
        return !!(state && (state.dialog || state.containerId || state.folderId));
    }

    // Сървърът не вижда localStorage и ширината на прозореца. Подсказваме му
    // само кога да вгради празната форма, без идентификатори и текст от чата.
    function syncAidaPanel() {
        if (document.hidden) return;
        var saved = openPreference();
        var hint = !canAutoOpen() || hasTarget || saved === '0' ? 'lazy' : (saved === '1' ? 'open' : 'auto');
        try { setCookie('v2AidaPanel', hint); } catch (e) {}
    }

    function field() {
        return frame && frame.contentDocument && frame.contentDocument.querySelector('textarea[name="question"]');
    }

    function focusQuestion() {
        var input = field();
        if (input && $app.hasClass('v2-panel-open')) {
            input.focus({preventScroll: true});
            input.scrollIntoView({block: 'nearest'});
        }
    }

    function setOpen(open, remember) {
        $app.toggleClass('v2-panel-open', open);
        document.documentElement.classList.toggle('v2-panel-visible', open);
        $toggle.attr('aria-expanded', open ? 'true' : 'false');
        if (open) {
            $app.removeClass('v2-sidebar-open');
            v2CloseDropdowns();
        } else {
            focusOnLoad = false;
            if (subjectToggle) subjectToggle.setAttribute('aria-expanded', 'false');
            if (expanded) setExpanded(false);
        }
        if (remember) {
            try { localStorage.setItem(storageKey, open ? '1' : '0'); } catch (e) {}
            if (frame) syncAidaPanel();
        }
        setMaxWidth();
    }

    // Ширината на самия iframe не различава страничен панел от телефон.
    function syncChatLayout() {
        if (!activeDocument || !activeDocument.body) return;
        var root = activeDocument.documentElement;
        var side = !expanded && !isNarrow();
        if (root.classList.contains('v2-aida-side') === side) return;

        // Между двата изгледа се сменя елементът, който превърта разговора.
        var from = side ? root : activeDocument.body;
        var to = side ? activeDocument.body : root;
        var top = from.scrollTop;
        var atEnd = top > 0 && top + from.clientHeight >= from.scrollHeight - 1;
        root.classList.toggle('v2-aida-side', side);
        // Изчакваме текста да се пренесе според новата ширина на рамката.
        if (top > 0) requestAnimationFrame(function () {
            to.scrollTop = atEnd ? to.scrollHeight : top;
        });
    }

    // Променяме размера на същия iframe, за да запазим разговора и редактора.
    function setExpanded(value) {
        expanded = value;
        var title = $expand.attr(value ? 'data-shrink' : 'data-expand');
        $expand.attr({'aria-pressed': String(value), 'aria-label': title, title: title});
        syncChatLayout();
        document.documentElement.classList.toggle('v2-aida-expanded', value);
        $app.children('.v2-main, .v2-sidebar').prop('inert', value);
        fitSubject();
    }

    function shrinkOnEscape(e) {
        if (e.key !== 'Escape' || e.defaultPrevented) return false;
        if (subjectToggle && subjectToggle.getAttribute('aria-expanded') === 'true') {
            e.preventDefault();
            subjectToggle.setAttribute('aria-expanded', 'false');
            return true;
        }
        if (!expanded) return false;
        e.preventDefault();
        setExpanded(false);
        return true;
    }

    // В раздела пазим защитеното id, не произволен адрес или съдържанието на разговора.
    function chatUrl(state) {
        if (state && /^\d[a-zA-Z0-9]*$/.test(state.dialog || '')) {
            return new URL(singlePath + state.dialog + '?aidaPanel=1#aiChatEnd', document.baseURI).href;
        }
        var url = new URL(frame.getAttribute('data-src'), document.baseURI);
        ['containerId', 'folderId'].forEach(function (key) {
            if (state && /^\d+$/.test(state[key])) url.searchParams.set(key, state[key]);
        });
        return url.href;
    }

    // Филтрите и страницирането в списъка не го правят друга страница.
    function pageKey() {
        try {
            var hint = JSON.parse(frame.dataset.pageHint);
            delete hint.selection;
            return JSON.stringify(hint);
        } catch (e) {}
        return location.pathname + location.search;
    }

    // Редът на документа в нишката, който съдържа елемента.
    function documentRow(node) {
        var element = node && (node.nodeType === 1 ? node : node.parentElement);
        return element && element.closest('tr[data-document-handle]');
    }

    // Към страницата на нишка добавяме документа, който потребителят най-вероятно гледа:
    // маркиран текст, после последното щракване, после най-видимите. Сървърът проверява избора.
    function currentPage() {
        var hint = frame.dataset.pageHint;
        try {
            var page = JSON.parse(hint);
            if (!page.threadId) return hint;

            var selection = window.getSelection();
            var text = selection.toString().trim();
            var row = text && documentRow(selection.anchorNode);
            if (row) {
                page.marked = text.slice(0, 1500);
                page.markedIn = row.dataset.documentHandle;
                return JSON.stringify(page);
            }

            var rows = [];
            $app.find('tr[data-document-handle]').each(function () {
                if (this.querySelector('.hidden-document')) return;
                var box = this.getBoundingClientRect();
                var height = Math.min(box.bottom, window.innerHeight) - Math.max(box.top, 0);
                if (height > 0) rows.push({row: this, height: height});
            });
            rows.sort(function (a, b) { return b.height - a.height; });
            var seen = function (share) {
                return rows.filter(function (item) { return item.height >= rows[0].height * share; });
            };
            if (seen(0.5).some(function (item) { return item.row === clickedRow; })) {
                page.clicked = clickedRow.dataset.documentHandle;
            } else if (rows.length) {
                page.visible = seen(0.7).slice(0, 3).map(function (item) { return item.row.dataset.documentHandle; });
            }
            return JSON.stringify(page);
        } catch (e) { return hint; }
    }

    // Документът или папката от бутона „Аида“ важат за страницата, на която са избрани.
    // На друга страница остават само заедно с неизпратения въпрос за тях.
    function readChat() {
        try {
            var state = JSON.parse(sessionStorage.getItem(chatKey));
            if (state && (state.containerId || state.folderId) && !state.draft && state.page !== pageKey()) {
                sessionStorage.removeItem(chatKey);
                return null;
            }
            return state;
        } catch (e) { return null; }
    }

    // При Назад браузърът може да възстанови документа в рамката без атрибут src.
    function hasChatFrame() {
        return !!activeDocument || frame.hasAttribute('src');
    }

    // Пазим останалите данни за страницата, напр. от избора на файлове.
    function setPanelHistory(panel) {
        var entry = Object.assign({}, history.state);
        if (panel) entry.v2AidaReturn = panel;
        else delete entry.v2AidaReturn;
        try { history.replaceState(entry, ''); } catch (e) {}
    }

    // След обработчиците на документа връзките към други екрани вече имат
    // target="_top" или "_parent". Запомняме изгледа само за тази стъпка от историята.
    function rememberChatView(e) {
        if (e.defaultPrevented || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
        var link = e.target.closest('a[href]');
        if (!link || link.hasAttribute('download') || !/^https?:$/.test(link.protocol)) return;
        if (!/^_(top|parent)$/i.test(link.target)) return;
        var state = currentChat();
        if (!state || !state.dialog) return;
        setPanelHistory({key: chatKey, dialog: state.dialog, expanded: expanded});
    }

    function restoreChatView(stored) {
        var panel = history.state && history.state.v2AidaReturn;
        if (!panel || panel.key !== chatKey) return null;

        // Черновата е само в текущия раздел. Не връщаме изпратен въпрос от
        // историята и не изтриваме нова чернова за друг разговор.
        if (openPreference() === '0' || (stored && stored.draft && stored.dialog !== panel.dialog)) {
            if ($app.hasClass('v2-panel-open')) setOpen(false, false);
            return null;
        }
        if (!$app.hasClass('v2-panel-open')) {
            setOpen(true, false);
            setExpanded(panel.expanded);
        }
        return stored && stored.dialog === panel.dialog ? stored : {dialog: panel.dialog};
    }

    function loadChat(url, replace) {
        // Започнатите разговори и въпросите за документ или папка изискват проверка на сървъра.
        chatLoad++;
        pendingEmpty = url === chatUrl(null) && (!!emptyKey || (!!frame.dataset.empty && canAutoOpen()));
        if (pendingEmpty) url = 'about:blank';
        // При повторен опит след грешка навигацията само до #aiChatEnd не зарежда разговора.
        var target = url.split('#')[0];
        if (replace || (target !== url && frame.contentDocument && frame.contentDocument.URL.split('#')[0] === target)) {
            frame.contentWindow.location.replace(target);
        } else {
            frame.src = url;
        }
    }

    // Пазим единствено първоначалния HTML от сървъра. Никога не копираме DOM на попълнена форма.
    async function emptyTemplate() {
        var html = canAutoOpen() && frame.dataset.empty;
        if (!emptyKey) return html;
        var ttl = Number(frame.dataset.emptyTtl);
        var name = 'v2AidaTemplate';
        if (!html) {
            try {
                var cached = JSON.parse(sessionStorage.getItem(name));
                if (cached && cached.key === emptyKey && cached.until > Date.now() && getCookie(name) === emptyKey
                    && typeof cached.html === 'string' && cached.html) return cached.html;
                if (cached) sessionStorage.removeItem(name);
            } catch (e) {}

            var url = new URL(chatUrl(null));
            url.searchParams.set('emptyPanel', emptyKey);
            var response = await fetch(url);
            if (!response.ok || response.redirected) return '';
            var result = await response.json();
            if (result.key !== emptyKey || typeof result.html !== 'string') return '';
            html = result.html;
            ttl = Number(result.ttl);
        }
        if (html && ttl > 0) {
            try {
                sessionStorage.setItem(name, JSON.stringify({key: emptyKey, until: Date.now() + ttl * 1000, html: html}));
                setCookie(name, emptyKey);
                frame.removeAttribute('data-empty');
            } catch (e) {}
        }
        return html;
    }

    function dialogId(link) {
        if (link.origin !== location.origin || link.pathname.indexOf(singlePath) !== 0) return null;
        var id = link.pathname.slice(singlePath.length).replace(/\/$/, '');
        return /^\d[a-zA-Z0-9]*$/.test(id) ? id : null;
    }

    // Връзка или бутон на ht::createBtn към разговор. Бутоните с въпрос преди отварянето не се пипат.
    function dialogLink(element) {
        var link = element.closest('a[href], [onclick*="/ai_Dialogs/single/"]');
        if (!link || link.target || link.disabled) return null;
        var href = link.getAttribute('href');
        if (href === null) {
            var click = /^\s*document\.location='([^']+)'/.exec(link.getAttribute('onclick'));
            href = click && click[1];
        }
        if (!href || href.charAt(0) === '#') return null;
        try { var url = new URL(href, document.baseURI); } catch (e) { return null; }
        var id = dialogId(url);
        return id && {source: link, dialog: id, url: url};
    }

    // Разговорите се отварят в панела от всяко място, за да остане страницата пред потребителя.
    function openDialogLink(e) {
        if (e.defaultPrevented || e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
        var link = dialogLink(e.target);
        // Връзките към отворения разговор в самия него са страниците и ходовете му.
        if (!link || (this !== document && link.dialog === dialogId(this.location))) return;
        var context = {dialog: link.dialog};
        if (/^#aiChatQuestion\d+$/.test(link.url.hash)) {
            // Към определен въпрос: пазим страницата на разговора и мястото в нея.
            link.url.searchParams.delete('ret_url');
            link.url.searchParams.set('aidaPanel', '1');
            context.place = link.url.href;
        }
        e.preventDefault();
        // Пропускаме onclick за презареждане на портала при Назад. Менюто на реда трябва да се затвори.
        if (!link.source.closest('.rowtoolsGroup')) e.stopPropagation();
        showPanel(link.source, context);
    }

    function markActiveDialog() {
        $app.find(subjectLinks).each(function () {
            var id = dialogId(this);
            if (!id) return;
            if (id === activeDialog) this.setAttribute('aria-current', 'true');
            else this.removeAttribute('aria-current');
        });
    }

    // ai_DialogVisits вече е записал отварянето. При следващо обновяване на
    // таблицата нова активност може отново да направи същата тема непрочетена.
    function markDialogRead(id) {
        $app.find(unreadSubjects + ', .aiPortal td > strong > a[href]').each(function () {
            if (dialogId(this) === id) $(this).unwrap();
        });
    }

    function saveChat(state) {
        var id = state && state.dialog;
        var panel = history.state && history.state.v2AidaReturn;
        if (panel && panel.dialog !== id) setPanelHistory(null);
        if (dialogList && id !== activeDialog) {
            activeDialog = id;
            markActiveDialog();
        }
        newDialog.hidden = !id;
        if (state) state.page = pageKey();
        try {
            if (state) sessionStorage.setItem(chatKey, JSON.stringify(state));
            else sessionStorage.removeItem(chatKey);
        } catch (e) {}
        var target = hasChatTarget(state);
        if (hasTarget !== target) {
            hasTarget = target;
            syncAidaPanel();
        }
    }

    function currentChat() {
        var doc = frame.contentDocument;
        if (!doc) return null;
        var id = dialogId(doc.location);
        if (id && doc.getElementById('aiChatTurns')) return {dialog: id};
        var form = doc.querySelector('form.aiChat-newDialog');
        if (!form) return null;
        var container = form.elements.containerId;
        var folder = form.elements.folderId;
        if (container) return {containerId: container.value};
        return folder ? {folderId: folder.value} : {};
    }

    // Мерим в свито състояние. Бутонът покрива заглавието, без да отнема място от текста.
    function fitSubject() {
        subjectToggle.setAttribute('aria-expanded', 'false');
        // При някои шрифтове scrollHeight включва още 1-2 px дори за напълно видим ред.
        var halfLine = parseFloat(getComputedStyle(subjectText).lineHeight) / 2;
        subjectToggle.hidden = !$title.attr('title') || subjectText.scrollHeight - subjectText.clientHeight < halfLine;
    }

    function setSubject(subject) {
        subject = (subject || '').trim();
        if (($title.attr('title') || '') === subject) return;
        $title.attr('title', subject || null);
        subjectText.textContent = subject || defaultTitle;
        fitSubject();
    }

    // Вземаме пълната тема от разговора, тъй като в списъка тя е съкратена.
    function watchSubject(doc) {
        var turns = doc.getElementById('aiChatTurns');
        if (!turns) return;
        var heading = doc.querySelector('.aiChat > h2');
        function update() {
            var messages = turns.querySelector('.aiChat-turns');
            setSubject((messages && messages.dataset.subject) || (heading && heading.textContent));
        }
        update();
        new MutationObserver(update).observe(turns, {childList: true});
    }

    function showPanel(source, context) {
        var input = field();
        var fresh = source && source.hasAttribute('data-aida-new');
        var url = frame && chatUrl(context);
        var unloaded = frame && !hasChatFrame();
        var place = context && context.place;
        var stored = (unloaded || place) && readChat();
        var reload = frame && (fresh || unloaded || place ||
            (context && (!input || chatUrl(currentChat()) !== url)));
        var restore = !fresh && stored && (!context || chatUrl(stored) === url);
        if (reload && !restore && ((input && input.value.trim()) || (stored && stored.draft))
            && !window.confirm($panel.attr('data-discard'))) return;

        if (source !== newDialog) opener = source || $toggle[0];
        setOpen(true, !!source);
        // При скриване на натиснатия бутон фокусът остава в панела, докато се зареди формата.
        if (fresh || source === $toggle[0]) $panel.find('.v2-panel-close')[0].focus({preventScroll: true});
        if (!frame) return;
        focusOnLoad = !!source;
        // На мобилен отваряме съществуващия разговор за четене, без да извикваме клавиатурата.
        if (context && context.dialog && isNarrow()) {
            setExpanded(true);
            $expand[0].focus({preventScroll: true});
            focusOnLoad = false;
        }
        if (reload) {
            resume = restore ? stored : null;
            if (!resume) {
                saveChat(null);
                setSubject('');
            }
            // Повторно избраното място е в същия документ: само превъртаме до него.
            if (place && !unloaded && frame.contentDocument.URL.split('#')[0] === place.split('#')[0]) {
                resume = null;
                frame.contentWindow.location.replace(place);
            } else {
                loadChat(place || (resume ? chatUrl(resume) : url));
            }
        } else if (focusOnLoad && input) {
            focusOnLoad = false;
            focusQuestion();
        }
    }

    function closePanel() {
        if (frame && history.state && history.state.v2AidaReturn) setPanelHistory(null);
        setOpen(false, true);
        if (opener && $(opener).is(':visible')) opener.focus({preventScroll: true});
    }

    $toggle.on('click', function (e) {
        e.preventDefault();
        showPanel(this);
    });
    $panel.on('click', '.v2-panel-close', function (e) {
        e.preventDefault();
        closePanel();
    });
    $expand.on('click', function () { setExpanded(!expanded); });
    $(document).on('keydown', function (e) {
        if (shrinkOnEscape(e)) return;
        if (e.key === 'Escape' && $app.hasClass('v2-panel-open') && (isNarrow() || $panel[0].contains(e.target))) closePanel();
    });

    function saveDraft() {
        if (activeDocument !== frame.contentDocument) return;
        var state = currentChat();
        if (!state) return;
        var input = field();
        if (input && !input.disabled && input.value.trim() && input.form.elements.answerTo) {
            state.draft = input.value;
            state.answerTo = input.form.elements.answerTo.value;
        }
        saveChat(state);
    }

    if (frame) {
        // На телефон панелът с клавиатурата закрива цялата страница. Щом се пише в поле на самата страница,
        // напр. търсенето, той се прибира. Разговорът и черновата остават в рамката.
        $app.children('.v2-main').on('focusin', 'input, textarea, [contenteditable="true"]', function () {
            if (!$app.hasClass('v2-panel-open') || !window.matchMedia('(max-width: 600px)').matches
                || $(this).is(':checkbox, :radio, :button, :submit, :file')) return;
            if (history.state && history.state.v2AidaReturn) setPanelHistory(null);
            setOpen(false, false);
        });
        // На телефон клавиатурата може да намали само видимата част на страницата, не и iframe-а.
        var viewport = window.visualViewport;
        if (viewport && document.body.classList.contains('narrow')) {
            var fitKeyboard = function () {
                var covered = window.innerHeight - viewport.height;
                var adjust = viewport.scale === 1 && covered > 1;
                $panel.css({
                    top: adjust ? viewport.offsetTop : '',
                    bottom: adjust ? Math.max(0, covered - viewport.offsetTop) : ''
                });
            };
            $(viewport).on('resize scroll', fitKeyboard);
            fitKeyboard();
        }
        syncAidaPanel();
        window.addEventListener('focus', syncAidaPanel);
        subjectToggle.addEventListener('click', function () {
            this.setAttribute('aria-expanded', this.getAttribute('aria-expanded') !== 'true');
        });
        var viewportWidth = window.innerWidth;
        $(window).smartresize(function () {
            if (viewportWidth === window.innerWidth) return;
            viewportWidth = window.innerWidth;
            syncAidaPanel();
            syncChatLayout();
            fitSubject();
        });
        if (dialogList) {
            // plg_RefreshRows подменя таблицата след ново съобщение.
            var rows = $app.find('.ai_Dialogs .rowsContainerClass')[0];
            if (rows) new MutationObserver(markActiveDialog).observe(rows, {childList: true});
            $panel.on('click', '.v2-aida-all', function (e) {
                if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
                e.preventDefault();
                if (expanded) setExpanded(false);
                if (window.innerWidth < 1300) closePanel();
            });
        }
        document.addEventListener('click', openDialogLink, true);
        $app[0].addEventListener('mousedown', function (e) {
            clickedRow = documentRow(e.target) || clickedRow;
        }, true);
        window.addEventListener('pagehide', saveDraft);
        // При Назад/Напред браузърът може да върне цялата стара страница заедно
        // с предишното съдържание на iframe-а, дори след вече изпратен въпрос.
        window.addEventListener('pageshow', function (e) {
            if (!e.persisted) return;
            var stored = readChat();
            stored = restoreChatView(stored) || stored;
            hasTarget = hasChatTarget(stored);
            syncAidaPanel();
            if (!hasChatFrame()) return;
            if (!$app.hasClass('v2-panel-open')) {
                pendingEmpty = false;
                activeDocument = null;
                if (frame.hasAttribute('src')) frame.removeAttribute('src');
                else frame.contentWindow.location.replace('about:blank');
                return;
            }
            resume = stored;
            loadChat(chatUrl(resume), true);
        });
        $(frame).on('load', async function () {
            // Скрита рамка от историята не трябва да подменя по-нова чернова.
            if (!hasChatFrame() && !resume) return;
            var doc = frame.contentDocument;
            if (!doc) return;
            if (doc.location.href !== 'about:blank') return bindChat(doc, false);
            if (!pendingEmpty) return;
            pendingEmpty = false;
            var load = chatLoad;
            // При srcdoc изборът на файлове и replaceState след гласов въпрос не работят.
            // Всеки нов разговор започва в чист документ със същия адрес като при GET.
            try {
                var html = await emptyTemplate();
                if (load !== chatLoad || doc !== frame.contentDocument) return;
                if (!html) {
                    frame.src = chatUrl(null);
                    return;
                }
                doc.open();
                frame.contentWindow.history.replaceState(null, '', chatUrl(null));
                doc.addEventListener('DOMContentLoaded', function () { bindChat(doc, true); }, {once: true});
                doc.write(html);
                doc.close();
            } catch (e) {
                if (load === chatLoad && doc === frame.contentDocument) frame.src = chatUrl(null);
            }
        });

        function bindChat(doc, inline) {
            // Някои браузъри изпращат и второ load след document.close().
            if (doc !== frame.contentDocument || doc === activeDocument) return;
            activeDocument = doc;
            syncChatLayout();
            doc.addEventListener('keydown', shrinkOnEscape);
            doc.addEventListener('click', openDialogLink, true);
            doc.defaultView.addEventListener('click', rememberChatView);
            var state = currentChat();
            var input = field();
            // Обичайният „Отказ“ зарежда списъка с диалози. Тук прибираме само панела.
            var cancel = doc.querySelector('[data-aida-cancel]');
            if (cancel) cancel.onclick = function () {
                closePanel();
                return false;
            };
            // Историята на браузъра пази отделна, по-стара чернова за всяка страница.
            if (input) {
                input.autocomplete = 'off';
                // Два раздела могат да получат еднаква кеширана форма. Ключът е за
                // едно зареждане на формата и остава същият при повторно изпращане.
                var clientKey = input.form.elements.clientKey;
                if (clientKey && (inline || (state && state.dialog && /[?&]aidaPanel=1(&|$)/.test(doc.location.search)))) {
                    var bytes = window.crypto.getRandomValues(new Uint8Array(16));
                    clientKey.value = Array.from(bytes, function (n) { return n.toString(16).padStart(2, '0'); }).join('');
                }
                input.addEventListener('input', saveDraft);
            }
            saveChat(state);
            if (state && state.dialog) {
                markDialogRead(state.dialog);
                watchSubject(doc);
            } else {
                setSubject('');
                // Старите записи от документните форми се четат тук, но не се продължават.
                if (dialogId(doc.location)) newDialog.hidden = false;
            }
            // При първия гласов въпрос диалогът се появява без презареждане на iframe.
            var startForm = doc.querySelector('form.aiChat-newDialog');
            if (startForm && !doc.getElementById('aiChatTurns')) {
                var started = new MutationObserver(function () {
                    if (!doc.getElementById('aiChatTurns')) return;
                    started.disconnect();
                    saveChat(currentChat());
                    watchSubject(doc);
                });
                started.observe(startForm.parentNode, {childList: true});
            }
            if (input && !input.value && state && resume && resume.draft && chatUrl(state) === chatUrl(resume)
                && input.form.elements.answerTo && input.form.elements.answerTo.value === resume.answerTo) {
                input.value = resume.draft;
                input.dispatchEvent(new Event('input', {bubbles: true}));
            }
            resume = null;
            // Също при гласов въпрос (FormData). Не променяме URL, заглавието или началния обект.
            doc.addEventListener('formdata', function (e) {
                if (!e.target.querySelector('.aiChat-askFields textarea[name="question"]')) return;
                var data = e.formData;
                // Гласовият режим използва повторно първата форма, след като вече има разговор.
                if (e.target.matches('.aiChat-newDialog') && doc.getElementById('aiChatTurns')) {
                    ['containerId', 'threadId', 'folderId'].forEach(function (key) { data.delete(key); });
                }
                if (frame.dataset.pageHint && !data.has('containerId') && !data.has('folderId')) {
                    data.set('aidaPage', currentPage());
                }
            });
            if (input && !input.placeholder) input.placeholder = frame.getAttribute('data-placeholder');
            if (focusOnLoad) focusQuestion();
            focusOnLoad = false;
        }
        // Преди вградения onclick на ht::createBtn. Без панел остава обичайното отваряне.
        document.addEventListener('click', function (e) {
            var button = e.target.closest('[data-aida-new], [data-aida-container], [data-aida-folder]');
            if (!button || button.disabled) return;
            var container = button.getAttribute('data-aida-container');
            var folder = button.getAttribute('data-aida-folder');
            var context = container ? {containerId: container} : folder ? {folderId: folder} : null;
            e.preventDefault();
            e.stopPropagation();
            showPanel(button, context);
        }, true);

        resume = restoreChatView(initialChat);
        if (resume) {
            // Изчакваме браузъра, за да не изпратим втора заявка за същия разговор.
            var finishReturn = function () {
                if (hasChatFrame() || !$app.hasClass('v2-panel-open')) return;
                var doc = frame.contentDocument;
                if (doc && doc.URL !== 'about:blank') bindChat(doc, false);
                else loadChat(chatUrl(resume));
            };
            if (document.readyState === 'complete') finishReturn();
            else window.addEventListener('load', finishReturn, {once: true});
            return;
        }
    }

    var bookmarks = $panel.find('.v2-bookmarks')[0];
    if (bookmarks) {
        // Във Firefox колелцето може да превърти страницата въпреки overscroll-behavior.
        $panel[0].addEventListener('wheel', function (e) {
            if (!e.deltaY || e.ctrlKey || e.shiftKey) return;
            var remaining = bookmarks.scrollHeight - bookmarks.clientHeight - bookmarks.scrollTop;
            if (e.deltaY < 0 ? bookmarks.scrollTop <= 0 : remaining < 1) e.preventDefault();
        }, {passive: false});
    }

    var saved = openPreference();
    var hasBookmarks = bookmarks && bookmarks.querySelector('.bookmark-links li');
    if (canAutoOpen() && (saved === '1' || ((dialogList || hasBookmarks) && saved === null))) {
        showPanel(null);
    } else {
        $toggle.attr('aria-expanded', 'false');
    }
}


/**
 * Извличаме името веднъж при промяна на иконата. Така при всяко преизчисляване
 * на стиловете не се претърсва целият style/src за всяка от стотиците икони.
 */
function v2InitIcons() {
    if (typeof v2IconGroups === 'undefined' || document.getElementById('v2-icon-styles')) return;

    var styles = document.createElement('style');
    styles.id = 'v2-icon-styles';
    document.head.appendChild(styles);
    var byName = Object.create(null);
    var used = [];
    // Изсветляваме само щрихите на SVG иконите, без да засягаме снимки и файлове.
    var darkStrokes = {
        '#1f2937': '#e2e8f0', '#4b5563': '#c1cddd', '#64748b': '#a0afc4',
        '#2563eb': '#77b5ff', '#7c3aed': '#b69afe', '#16a34a': '#5cdb92',
        '#0d9488': '#4bd4c8', '#d97706': '#fbbf55', '#ea580c': '#ff955f',
        '#dc2626': '#ff8181', '#db2777': '#ff82b7'
    };
    var groups = v2IconGroups.concat(window.v2CustomIconGroups || []);
    groups.forEach(function (group, id) {
        group.names.forEach(function (name) { byName[name] = id; });
    });

    // В страницата влизат само правилата за действително срещнатите икони.
    function addRules(id, cssSelector) {
        if (id === undefined) return;
        var group = groups[id];
        var name = group.names[0];
        var size = name.indexOf('img/24/') === 0 ? 24 : 16;
        var sizeRule = name.indexOf('img/') === 0 ? 'background-size:' + size + 'px ' + size + 'px !important;' : '';
        function image(color, shapes) {
            var svg = "<svg xmlns='http://www.w3.org/2000/svg' width='" + size + "' height='" + size +
                "' viewBox='0 0 24 24' fill='none' stroke='" + color +
                "' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' >" + shapes + "</svg>";
            return 'url("data:image/svg+xml,' + svg.replace(/</g, '%3C').replace(/>/g, '%3E').replace(/#/g, '%23') + '")';
        }
        var bg = '[data-v2-bg="' + id + '"]';
        function addIcon(prefix, url, media) {
            var rules = prefix + bg + '{background-image:' + url + ' !important;' + sizeRule + '}' +
                prefix + 'img[data-v2-src="' + id + '"]{content:' + url + '}';
            if (cssSelector) {
                rules += prefix + cssSelector + '{background-image:' + url + ' !important;}';
            }
            styles.sheet.insertRule('@media ' + media + '{' + rules + '}');
        }
        addIcon('.modern-v2 ', image(group.color, group.shapes), 'all');
        var shapes = group.shapes.replace(/#[0-9a-f]{6}/g, function (color) { return darkStrokes[color] || color; });
        addIcon('html.v2-dark .modern-v2 ', image(darkStrokes[group.color] || group.color, shapes), 'screen');
        if (name.indexOf('img/16/') === 0) {
            var white = image('#ffffff', group.shapes.replace(/ stroke='[^']*'/g, ''));
            styles.sheet.insertRule('.modern-v2 form[method="post"] input[type="submit"]:not(.v2-secondary)' + bg +
                ', .modern-v2 .core-pack-state-draft .btns a' + bg + '{background-image:' + white + ' !important;}');
        }
        used[id] = true;
    }

    var pattern = /(?:^|\/)((?:img\/(?:16|24|32)|fileman\/icons\/16|[\w-]+\/icon)\/[\w.-]+?)(?:_\d{10})?\.png(?=$|[?#"')])/;

    function mark(el, attr, url) {
        var match = url && url.match(pattern);
        // На Retina ядрото използва img/32 за същата икона от img/16.
        var key = match ? match[1].replace(/^img\/32\//, 'img/16/') : null;
        // down16 е и посока. Само действието за сваляне получава икона с тава.
        if (el.id === 'btn-download') key = 'img/16/download';
        // jqcolorpicker добавя собствен GIF след полето за цвят.
        if (!key && url && /\/jquery\.colourPicker(?:_\d{10})?\.gif(?:[?#]|$)/.test(url)) key = 'img/16/palette';
        // Някои контроли нямат URL на икона.
        if (!key && el.matches('.wide .btn-settings')) key = 'img/16/settings';
        if (!key && el.tagName === 'A') {
            if (el.dataset.rtIcon) key = 'richtext/' + el.dataset.rtIcon;
            else if (el.classList.contains('datepick-cmd-prev')) key = 'img/16/arrow_left';
            else if (el.classList.contains('datepick-cmd-next')) key = 'img/16/arrow_right';
            else if (el.id && el.matches('.elem-holder .btns a')) {
                if (el.id.endsWith('-config')) key = 'img/16/settings';
                else if (el.id.endsWith('-install')) {
                    var pack = el.closest('.elem-holder');
                    if (pack.classList.contains('core-pack-state-draft')) key = 'img/16/download';
                    else if (pack.classList.contains('core-pack-state-closed')) key = 'img/16/control_play';
                    else key = 'img/16/arrow_refresh';
                }
            }
        }
        if (!key && el.tagName === 'INPUT') {
            if (el.dataset.navArrow) key = 'img/16/arrow_' + el.dataset.navArrow;
            else if (el.classList.contains('timeOfDay')) key = 'img/16/clock';
        }
        // Запазваме съвпаденията по префикс, напр. folder_user използва folder.
        var id = byName[key];
        while (key && key.indexOf('_') !== -1) {
            key = key.slice(0, key.lastIndexOf('_'));
            // При няколко съвпадения последната група има предимство, както в CSS.
            if (id === undefined || byName[key] > id) id = byName[key];
        }
        if (id === undefined) {
            if (el.hasAttribute(attr)) el.removeAttribute(attr);
            return;
        }
        if (!used[id]) addRules(id);
        if (el.getAttribute(attr) !== String(id)) el.setAttribute(attr, id);
    }

    function update(el) {
        if (el.hasAttribute('data-read-at') && el.closest('.sharing-history .share-recipient')) {
            var eye = document.createElement('button');
            eye.type = 'button';
            eye.className = 'v2-read-receipt';
            eye.setAttribute('aria-label', el.dataset.readAt);
            var time = el.querySelector('.timeSpan, .timespan');
            if (time) eye.style.color = time.style.color;
            // Само окото има по-отчетливи нюанси между 1, 10 и 60 минути. Подсказката запазва цвета на датата.
            var minutes = Math.max(1, (Date.now() / 1000 - Number(el.dataset.readTs)) / 60);
            if (minutes < 60) {
                var firstTen = minutes < 10;
                var progress = firstTen ? (minutes - 1) / 9 : (minutes - 10) / 50;
                eye.classList.add(firstTen ? 'v2-read-fresh' : 'v2-read-recent');
                eye.style.setProperty('--read-progress', progress * 100 + '%');
            }
            el.replaceWith(eye);
            return;
        }
        if (el.tagName === 'IMG') mark(el, 'data-v2-src', el.getAttribute('src'));
        if (el.style) mark(el, 'data-v2-bg', el.style.backgroundImage);
    }

    function scan(root) {
        if (root.nodeType !== 1) return;
        update(root);
        root.querySelectorAll('img, [style], [data-v2-bg], [data-rt-icon], [data-nav-arrow], [data-read-at], #btn-download, .btn-settings, .datepick-cmd-prev, .datepick-cmd-next, .elem-holder .btns a').forEach(update);
    }

    // Тези икони идват от CSS. Смяната на класа при избор на ред сменя и иконата.
    addRules(byName['img/16/rowtools-btn'], '.toolbar-first input.more-btn.arrowDown:not(.textBtn)');
    if (document.body.classList.contains('wide')) {
        addRules(byName['img/16/checked'], 'input.btn-with-selected');
        addRules(byName['img/16/unchecked'], 'input.btn-with-selected-disabled');
    }
    scan(document.body);
    // AJAX може да замени както целия ред, така и само иконата му.
    if (!window.MutationObserver) return;
    new MutationObserver(function (changes) {
        changes.forEach(function (change) {
            if (change.type === 'attributes') update(change.target);
            else change.addedNodes.forEach(scan);
        });
    }).observe(document.body, {subtree: true, childList: true, attributeFilter: ['src', 'style']});
}


/** Датата на първото прочитане се показва и при докосване, извън скролиращата таблица. */
function v2InitReadHints() {
    var active, hint;
    function hide() {
        if (hint) hint.remove();
        active = hint = null;
    }

    function show(eye) {
        if (active === eye) return;
        hide();
        active = eye;
        hint = document.createElement('div');
        hint.className = 'v2-read-hint';
        var label = document.createElement('span');
        label.className = 'timeSpan';
        label.style.color = eye.style.color;
        label.textContent = eye.getAttribute('aria-label');
        hint.appendChild(label);
        document.body.appendChild(hint);
        var rect = eye.getBoundingClientRect();
        var left = rect.left + (rect.width - hint.offsetWidth) / 2;
        var top = rect.top - hint.offsetHeight - 6;
        hint.style.left = Math.max(8, Math.min(left, document.documentElement.clientWidth - hint.offsetWidth - 8)) + 'px';
        hint.style.top = (top < 8 ? rect.bottom + 6 : top) + 'px';
    }

    document.addEventListener('pointerover', function (e) {
        if (e.pointerType === 'mouse' && e.target.matches('.v2-read-receipt')) show(e.target);
    });
    document.addEventListener('pointerout', function (e) {
        if (e.pointerType === 'mouse' && active === e.target) hide();
    });
    document.addEventListener('focusin', function (e) {
        if (e.target.matches('.v2-read-receipt:focus-visible')) show(e.target);
        else if (active !== e.target) hide();
    });
    document.addEventListener('click', function (e) {
        if (e.target.matches('.v2-read-receipt') && active !== e.target) show(e.target);
        else hide();
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') hide(); });
    document.addEventListener('scroll', hide, true);
    window.addEventListener('resize', hide);
}


/** Текстовите колони на основния списък се свиват само при действително преливане. */
function v2InitCellPreviews(labels) {
    var root = document.querySelector('.v2-content');
    if (!root || !root.querySelector('table.listAction') || !labels || !window.ResizeObserver || !window.HTMLDialogElement ||
        !HTMLDialogElement.prototype.showModal) return;

    var selector = 'table.listAction[data-preview-list]';
    var pending = new Set();
    var widths = new WeakMap();
    var sizes = new ResizeObserver(function (entries) {
        entries.forEach(function (entry) {
            // Свиването на самия ред променя височината, но не и ширината на колоната.
            if (widths.get(entry.target) === entry.contentRect.width) return;
            widths.set(entry.target, entry.contentRect.width);
            schedule(entry.target.closest(selector));
        });
    });

    function schedule(table) {
        if (!table || !table.isConnected) return;
        if (!pending.size) requestAnimationFrame(function () {
            pending.forEach(measure);
            pending.clear();
            // Обвиването и връщането на кратките стойности не е AJAX промяна.
            mutations.takeRecords();
        });
        pending.add(table);
    }

    function measure(table) {
        if (!table.isConnected) return;
        var cells = table.querySelectorAll(':scope > tbody > tr > td[data-preview-rows]');
        var range = document.createRange();
        var changes = [];
        cells.forEach(function (td) {
            if (!widths.has(td)) sizes.observe(td);
            var box = td.querySelector(':scope > .v2-cell');
            if (box) box.classList.remove('v2-cell-cut');
            // Само колони с дълъг текст имат нужда от минимална ширина за четене.
            td.classList.toggle('v2-cell-long', (box ? box.firstChild : td).textContent.trim().length > 40);
        });

        // Предварителна проверка, за да не обвиваме всяка кратка стойност в списъка.
        cells.forEach(function (td) {
            var box = td.querySelector(':scope > .v2-cell');
            var value = box ? box.firstChild : td;
            var dump = value.querySelector(':scope > .dump:only-child');
            if (!box) {
                var limit = Number(td.dataset.previewRows) * parseFloat(getComputedStyle(dump || td).lineHeight) + 2;
                if (td.offsetHeight <= limit) return;
                if (td.matches('.td-clamp, .truncate') || td.closest('[contenteditable], [onclick]') || td.querySelector(
                    'input, select, textarea, button, [contenteditable], [onclick], [role="button"], table, iframe, script, form, video, audio, canvas, object, details, .rowtools, .toolbar, .state, .td-clamp'
                )) return;
                range.selectNodeContents(dump || td);
                if (range.getBoundingClientRect().height <= limit) return;
            }
            changes.push({td: td, box: box, dump: dump});
        });

        changes.forEach(function (cell) {
            var box = cell.box;
            var td = cell.td;
            if (!box) {
                box = document.createElement('div');
                cell.box = box;
                box.className = 'v2-cell';
                var value = document.createElement('div');
                value.className = 'v2-cell-value';
                while (td.firstChild) value.appendChild(td.firstChild);
                box.appendChild(value);
                td.appendChild(box);
                box.style.setProperty('--cell-lines', td.dataset.previewRows);
                if (!value.querySelector('a')) {
                    box.tabIndex = 0;
                    box.setAttribute('role', 'button');
                    box.setAttribute('aria-haspopup', 'dialog');
                } else {
                    // Връзката запазва действието си. Отделен бутон отваря прегледа.
                    var more = document.createElement('button');
                    more.type = 'button';
                    more.className = 'v2-cell-more';
                    more.title = labels.show;
                    more.setAttribute('aria-label', labels.show + ' · ' + td.dataset.previewLabel);
                    more.setAttribute('aria-haspopup', 'dialog');
                    box.appendChild(more);
                }
            }
        });

        // Мерим след line-clamp на цялата ширина, преди да запазим място за бутона.
        changes.forEach(function (cell) {
            var value = cell.dump && cell.box.hasAttribute('role') ? cell.dump : cell.box.firstChild;
            cell.clipped = value.scrollHeight > value.clientHeight + 1;
        });
        changes.forEach(function (cell) {
            var box = cell.box;
            if (cell.clipped) box.classList.add('v2-cell-cut');
            else box.replaceWith.apply(box, Array.from(box.firstChild.childNodes));
        });
    }

    root.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.target.closest('a, [onclick]') || !window.getSelection().isCollapsed) return;
        var box = e.target.closest('.v2-cell-cut');
        if (box) v2ShowCellPreview(box, labels);
    });
    root.addEventListener('keydown', function (e) {
        if (!e.target.matches('.v2-cell-cut[role="button"]') || (e.key !== 'Enter' && e.key !== ' ')) return;
        e.preventDefault();
        v2ShowCellPreview(e.target, labels);
    });

    root.querySelectorAll(selector).forEach(schedule);
    if (document.fonts) document.fonts.ready.then(function () { root.querySelectorAll(selector).forEach(schedule); });
    // При AJAX може да се подменят както цялата таблица, така и отделни редове.
    var mutations = new MutationObserver(function (changes) {
        changes.forEach(function (change) {
            if (change.target.closest('.v2-cell')) return;
            if (change.target.matches('table, tbody, tr, td')) {
                schedule(change.target.closest(selector));
                return;
            }
            change.addedNodes.forEach(function (node) {
                if (node.nodeType !== 1) return;
                if (node.matches(selector)) schedule(node);
                else node.querySelectorAll(selector).forEach(schedule);
            });
        });
    });
    mutations.observe(root, {childList: true, subtree: true});
}


/** Прегледът е извън скролиращата таблица и не променя височината на реда. */
function v2ShowCellPreview(box, labels) {
    var dialog = document.createElement('dialog');
    dialog.className = 'v2-cell-dialog';
    dialog.setAttribute('aria-labelledby', 'v2-cell-title');
    dialog.innerHTML = '<header><strong id="v2-cell-title"></strong><button type="button" autofocus>×</button></header>' +
        '<div class="v2-cell-content" tabindex="0"></div><footer><button type="button" aria-live="polite"></button></footer>';
    var close = dialog.querySelector('header button');
    var content = dialog.querySelector('.v2-cell-content');
    var copy = dialog.querySelector('footer button');
    dialog.querySelector('strong').textContent = box.parentNode.dataset.previewLabel;
    close.setAttribute('aria-label', labels.close);
    close.onclick = function () { dialog.close(); };
    copy.textContent = labels.copy;

    // Използваме вече форматираната стойност с нейните връзки, без повторни идентификатори.
    // Вложените обекти имат jQuery обработчици за разгъване от ht::wrapMixedToHtml().
    var copyEvents = window.jQuery && box.firstChild.querySelector('.dump .trigger');
    var value = copyEvents ? window.jQuery(box.firstChild).clone(true)[0] : box.firstChild.cloneNode(true);
    value.querySelectorAll('[id]').forEach(function (el) { el.removeAttribute('id'); });
    content.appendChild(value);
    copy.onclick = async function () {
        try {
            await navigator.clipboard.writeText(content.innerText);
            copy.textContent = labels.copied;
        } catch (e) {
            window.getSelection().selectAllChildren(content);
            copy.textContent = labels.selected;
        }
    };
    dialog.onkeydown = function (e) { e.stopPropagation(); };
    dialog.onclick = function (e) {
        if (e.target !== dialog) return;
        var r = dialog.getBoundingClientRect();
        if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) dialog.close();
    };
    function place() {
        if (window.innerWidth <= 680 || document.body.classList.contains('narrow')) return;
        var rect = box.getBoundingClientRect();
        var top = rect.bottom + 8;
        if (top + dialog.offsetHeight > innerHeight - 12 && rect.top > innerHeight - rect.bottom) {
            top = rect.top - dialog.offsetHeight - 8;
        }
        dialog.style.left = Math.max(12, Math.min(rect.left, innerWidth - dialog.offsetWidth - 12)) + 'px';
        dialog.style.top = Math.max(12, Math.min(top, innerHeight - dialog.offsetHeight - 12)) + 'px';
    }
    dialog.onclose = function () {
        window.removeEventListener('resize', place);
        if (copyEvents) window.jQuery(dialog).remove();
        else dialog.remove();
        if (box.isConnected) (box.querySelector('.v2-cell-more') || box).focus({preventScroll: true});
    };
    document.body.appendChild(dialog);
    dialog.showModal();
    place();
    window.addEventListener('resize', place);
}


/** Бутоните "Нов..." в папка, "Добави..." в нишка и "С избраните ..." отварят менютата си в прозорец. При проблем остава обикновената страница. */
function v2InitMenuDialogs(closeLabel) {
    if (!window.HTMLDialogElement || !HTMLDialogElement.prototype.showModal) return;
    var loading = false;

    async function open(address, className) {
        if (loading) return;
        loading = true;
        try {
            var url = new URL(address, document.baseURI);
            url.searchParams.set('ajax_mode', '1');
            // Отказ от формата на новия документ връща в папката или нишката, а не в менюто
            var parentUrl = typeof getEfae == 'function' && getEfae().getParentUrl();
            if (parentUrl) url.searchParams.set('parentUrl', parentUrl);
            var response = await fetch(url);
            var result = response.ok && await response.json();
            // Сървърът може да върне пренасочване със съобщение, напр. когато няма достъпни действия
            var redirect = Array.isArray(result) && result.find(function (cmd) { return cmd.func === 'redirect'; });
            if (redirect) {
                document.location = redirect.arg.url;
                return;
            }
            if (!result || !result.html) throw new Error('No menu');
            v2ShowMenuDialog(result.html, closeLabel, className);
        } catch (err) {
            document.location = address;
        } finally {
            loading = false;
        }
    }

    // Прихващаме преди вградения onclick на бутона, който сменя страницата
    document.addEventListener('click', function (e) {
        var btn = e.target.closest && e.target.closest('[onclick*="/ShowDocMenu/"]');
        var match = btn && btn.getAttribute('onclick').match(/document\.location\s*=\s*'([^']+)'/);
        if (!match || btn.disabled) return;
        e.preventDefault();
        e.stopPropagation();
        open(match[1]);
    }, true);

    document.addEventListener('submit', function (e) {
        var btn = e.submitter;
        if (!btn || btn.name !== 'Cmd[with_selected]') return;
        e.preventDefault();
        e.stopPropagation();
        // Същият адрес, който би отворил браузърът при изпращане на формата
        var url = new URL(e.target.getAttribute('action'), document.baseURI);
        url.search = new URLSearchParams(new FormData(e.target)).toString();
        url.searchParams.append(btn.name, btn.value);
        open(url.href, 'v2-menu-dialog-small');
    }, true);
}


function v2ShowMenuDialog(html, closeLabel, className) {
    var dialog = document.createElement('dialog');
    dialog.className = 'v2-menu-dialog' + (className ? ' ' + className : '');
    dialog.setAttribute('aria-labelledby', 'v2-menu-title');
    dialog.innerHTML = '<header><strong id="v2-menu-title"></strong><button type="button">×</button></header>' +
        '<div class="v2-menu-content"></div>';
    var close = dialog.querySelector('header button');
    var content = dialog.querySelector('.v2-menu-content');
    close.setAttribute('aria-label', closeLabel);
    close.onclick = function () { dialog.close(); };
    content.innerHTML = html;
    var title = content.querySelector('.listTitle');
    if (title) {
        dialog.querySelector('strong').append(...title.childNodes);
        title.remove();
    }

    // Отворена е само една група, както в страницата с менюто
    var groups = content.querySelectorAll('.btns-title');
    function openGroup(group) {
        groups.forEach(function (el) {
            el.classList.toggle('active', el === group);
            el.setAttribute('aria-expanded', el === group);
        });
    }
    groups.forEach(function (group) {
        group.tabIndex = 0;
        group.setAttribute('role', 'button');
        group.onclick = function () { openGroup(group); };
        group.onkeydown = function (e) {
            if (e.key !== 'Enter' && e.key !== ' ') return;
            e.preventDefault();
            openGroup(group);
        };
    });
    if (groups.length) openGroup(groups[0]);

    dialog.onkeydown = function (e) { e.stopPropagation(); };
    dialog.onclick = function (e) {
        if (e.target !== dialog) return;
        var r = dialog.getBoundingClientRect();
        if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) dialog.close();
    };
    dialog.onclose = function () { dialog.remove(); };
    document.body.appendChild(dialog);
    dialog.showModal();
}


/** Хоризонтално влачене с мишка на широки таблици и редове с табове. На сензорен екран браузърът управлява и двете посоки. */
function v2StartDragScroll(start) {
    if (start.pointerType !== 'mouse' || start.button !== 0 || start.defaultPrevented ||
        start.ctrlKey || start.metaKey || start.shiftKey || start.altKey) return;

    // Ред с табове в клетка на таблица се влачи сам, не с таблицата.
    var tabs = start.target.closest('.tab-row');
    var source = tabs ? start.target : start.target.closest('table');
    if (!source || !source.closest('.v2-content') || start.target.closest(
        'input, textarea, select, button, label, [contenteditable], [draggable="true"], .ui-sortable, .ui-draggable, .toolbar-btn, .ef-drag-scroll'
    )) return;

    // Вложените детайли може да имат собствен скрол или да ползват този на документа.
    var holder = tabs ? source : source.parentElement;
    while (holder && !holder.classList.contains('v2-content')) {
        if (holder.scrollWidth > holder.clientWidth && /^(auto|scroll)$/.test(getComputedStyle(holder).overflowX)) break;
        holder = holder.parentElement;
    }
    if (!holder || holder.classList.contains('v2-content')) return;

    var left = holder.scrollLeft;
    var dragging = false;
    var listeners = new AbortController();
    var options = {capture: true, signal: listeners.signal};

    function stop() {
        holder.classList.remove('v2-dragging');
        listeners.abort();
    }

    function blockClick(e) {
        e.preventDefault();
        e.stopImmediatePropagation();
    }

    document.addEventListener('pointermove', function (e) {
        if (e.pointerId !== start.pointerId) return;
        if (!(e.buttons & 1)) return stop();
        var dx = e.clientX - start.clientX;
        if (!dragging) {
            // Задържането преди движение оставя възможност за маркиране на текст.
            if (!tabs && e.timeStamp - start.timeStamp > 500) return stop();
            var dy = e.clientY - start.clientY;
            if (Math.max(Math.abs(dx), Math.abs(dy)) < 5) return;
            if (Math.abs(dx) <= Math.abs(dy)) return stop();

            dragging = true;
            holder.setPointerCapture(start.pointerId);
            holder.classList.add('v2-dragging');
            var selection = window.getSelection();
            if (selection && holder.contains(selection.anchorNode)) selection.removeAllRanges();
            holder.addEventListener('click', blockClick, options);
            holder.addEventListener('dblclick', blockClick, options);
        }
        e.preventDefault();
        holder.scrollLeft = left - dx;
    }, options);

    // Връзките и картинките иначе започват собствено влачене.
    holder.addEventListener('dragstart', function (e) { e.preventDefault(); }, options);
    document.addEventListener('pointerup', function (e) {
        if (e.pointerId !== start.pointerId) return;
        if (dragging) setTimeout(stop, 0); // click се изпраща веднага след pointerup
        else stop();
    }, options);
    document.addEventListener('pointercancel', stop, options);
    window.addEventListener('blur', stop, {signal: listeners.signal});
}


/** Ширината на таблиците следва контейнера им, включително докато се движат панелите. */
function setMaxWidth() {
    if ($('body').hasClass('narrow')) {
        $('.folder-cover .scrolling-holder').css('max-width', $('.v2-main').width() - 45);
    }

    if (typeof scheduleTwoColsFilterModeUpdate == 'function') {
        scheduleTwoColsFilterModeUpdate();
    }
}
