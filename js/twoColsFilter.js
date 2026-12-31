/**
 * Адаптивен двуколонен изглед на стандартните листови филтри.
 */
var twoColsFilterResizeFrame = null;
var twoColsFilterMeasureFrame = null;
var twoColsFilterResizeBound = false;
var twoColsFilterEventsBound = false;
var twoColsFilterViewportKey = null;
var twoColsFilterDebugEnabled = false;
var twoColsFilterFreezeLayout = false;
var twoColsFilterDebugRecords = [];
try {
    twoColsFilterDebugEnabled = window.localStorage.getItem('debugFilters') === '1' ||
        /[?&]debugFilters=1(?:&|$)/.test(window.location.search);
    twoColsFilterFreezeLayout = window.localStorage.getItem('freezeFilterLayout') === '1' ||
        /[?&]freezeFilterLayout=1(?:&|$)/.test(window.location.search);
} catch (e) {
    // Забраненото localStorage не трябва да спира филтрите.
}

// Записваме само събития и геометрия, без стойности от полетата.
function logTwoColsFilter(event, details) {
    if (!twoColsFilterDebugEnabled) return;
    var record = {time: Math.round(performance.now()), event: event, details: details};
    twoColsFilterDebugRecords.push(record);
    if (twoColsFilterDebugRecords.length > 500) twoColsFilterDebugRecords.shift();
    console.log('[twoColsFilter] ' + JSON.stringify(record));
}

logTwoColsFilter('init', {
    userAgent: navigator.userAgent,
    width: window.innerWidth,
    height: window.innerHeight,
    dpr: window.devicePixelRatio,
    freezeLayout: twoColsFilterFreezeLayout
});

if (document.readyState === 'loading' && typeof window.jQuery === 'function') {
    document.documentElement.classList.add('twoColsFilterPreparing');

    // Ако измерването е пропуснато, списъкът остава достъпен след началните обработчици.
    window.jQuery(function () {
        window.setTimeout(function () {
            document.documentElement.classList.remove('twoColsFilterPreparing');
        }, 0);
    });
}


/**
 * Избира броя колони по запазените размери, без клониране на полетата.
 */
function scheduleTwoColsFilterModeUpdate() {
    if (twoColsFilterResizeFrame !== null) {
        return;
    }

    var refresh = function () {
        twoColsFilterResizeFrame = null;
        updateTwoColsFilterModes();
    };

    twoColsFilterResizeFrame = window.requestAnimationFrame ?
        window.requestAnimationFrame(refresh) : window.setTimeout(refresh, 16);
}


/**
 * Преизмерва филтрите след промяна на поле, което може да промени широчината си.
 */
function scheduleTwoColsFilterWidthUpdate(reason) {
    logTwoColsFilter('measure:request', {
        reason: typeof reason === 'string' ? reason : (reason && reason.type) || 'refresh',
        pending: twoColsFilterMeasureFrame !== null
    });
    // Първото измерване изчаква инициализацията на полетата в шаблона.
    if (twoColsFilterMeasureFrame !== null ||
        document.documentElement.classList.contains('twoColsFilterPreparing')) {
        return;
    }

    var refresh = function () {
        twoColsFilterMeasureFrame = null;
        render_setTwoColsFilterWidth();
        // Select2 възстановява размера на полето за търсене в края на своето
        // събитие. Връщаме компактния размер след него, без ново измерване.
        window.setTimeout(resizeTwoColsFilterCompactSelects, 0);
    };

    twoColsFilterMeasureFrame = window.requestAnimationFrame ?
        window.requestAnimationFrame(refresh) : window.setTimeout(refresh, 16);
}


// Височината и появата на скролбар не са промяна на ширината на прозореца.
function resizeTwoColsFilterViewport(event) {
    var key = [window.innerWidth, window.devicePixelRatio,
        window.visualViewport ? window.visualViewport.scale : 1].join(':');
    if (key === twoColsFilterViewportKey) return;
    twoColsFilterViewportKey = key;
    scheduleTwoColsFilterWidthUpdate(event);
}


/**
 * Връща свободната видима ширина вдясно от началото на филтъра.
 */
function getTwoColsFilterVisibleWidth(filter) {
    var visibleLeft = window.visualViewport ? window.visualViewport.offsetLeft : 0;
    var visibleRight = window.visualViewport ?
        Math.min(document.documentElement.clientWidth, visibleLeft + window.visualViewport.width) :
        document.documentElement.clientWidth;
    var metrics = filter.twoColsFilterMetrics;

    if (metrics && metrics.content) {
        visibleRight = Math.min(visibleRight, metrics.content.getBoundingClientRect().right);
    }

    return visibleRight - Math.max(visibleLeft, filter.getBoundingClientRect().left);
}


/**
 * Възстановява размера на вече видимите комбобоксове.
 */
function refreshTwoColsFilterCombos(filter) {
    $(filter).find('.listFilter input.combo:visible').each(function () {
        var $input = $(this);
        var $select = $input.siblings('select.combo');
        var select = $select.get(0);

        // comboBoxInit() намалява текущата широчина на INPUT-а. Преди ново
        // инициализиране възстановяваме зададения от типа размер, за да не се
        // натрупва намаляване при всяко превключване между един и два стълба.
        $input.css({width: '', height: '', marginRight: '', paddingRight: ''});
        $select.css({width: '', height: '', clip: '', visibility: 'hidden'});

        if (this.id && select && select.id && this.offsetWidth > 0) {
            comboBoxInit(this.id, select.id);
            comboBoxInited[this.id] = true;
        }
    });
}


/**
 * Възстановява стандартната широчина на select2 полетата зад „Още филтри“.
 */
function refreshTwoColsFilterSelects(filter) {
    $(filter).find('.listFilter tr.toggable .select2-container').css('width', '100%');
}


/**
 * Освобождава мястото за търсене в компактния select2 след направен избор.
 */
function resizeTwoColsFilterCompactSelects() {
    $('select.twoColsFilterCompactSelect').each(function () {
        var values = $(this).val();
        var $search = $(this).next('.select2-container').find('.select2-search__field');

        $search.css('width', values && values.length ? '1em' : '9em');
    });
}


/**
 * Подравнява бутоните спрямо реално видимата лява колона.
 */
function alignTwoColsFilterButtons(filter) {
    var $filter = $(filter);
    var $buttonHolder = $filter.find('.form-filter-btn, .listFilter form.simpleForm .formToolbar').first();
    var $caption = $filter.find('.formFieldCaption:visible').first();

    if (!$buttonHolder.length) {
        return;
    }

    $buttonHolder.css('margin-left', $('body').hasClass('narrow') || !$caption.length ?
        0 : $caption.outerWidth() + 3);
}


/**
 * Превключва една/две колони без повторно клониране и измерване на формата.
 */
function updateTwoColsFilterModes(measured) {
    var filters = document.querySelectorAll('.wide .twoColsFilter');

    for (var i = 0; i < filters.length; i++) {
        var filter = filters[i];
        var metrics = filter.twoColsFilterMetrics;

        if (!metrics || (twoColsFilterFreezeLayout && filter.classList.contains('twoColsFilterReady'))) {
            continue;
        }

        var visibleWidth = Math.floor(getTwoColsFilterVisibleWidth(filter));
        var useTwoColumns = metrics.twoColumnsMinWidth <= visibleWidth;
        var putSummaryBelow = !useTwoColumns &&
            metrics.singleColumnMinWidth > visibleWidth;
        var modeChanged = filter.classList.contains('twoColsFilterActive') !== useTwoColumns;

        filter.classList.toggle('twoColsFilterActive', useTwoColumns);
        filter.classList.toggle('twoColsFilterSummaryBelow', putSummaryBelow);

        // Измерването вече е решило дали разгъването се побира и по височина.
        // Не започваме ново измерване от собствения му краен layout.
        if (!measured && metrics.measuredVisibleWidth !== visibleWidth &&
            (metrics.autoExpandMinWidth <= visibleWidth) !==
            filter.classList.contains('twoColsFilterAutoExpanded')) {
            scheduleTwoColsFilterWidthUpdate('auto-expand');
        }
        logTwoColsFilter('mode', {
            filter: i, visibleWidth: visibleWidth,
            twoColumnsMinWidth: isFinite(metrics.twoColumnsMinWidth) ? metrics.twoColumnsMinWidth : 'Infinity',
            autoExpandMinWidth: isFinite(metrics.autoExpandMinWidth) ? metrics.autoExpandMinWidth : 'Infinity',
            twoColumns: useTwoColumns, changed: modeChanged,
            autoExpanded: filter.classList.contains('twoColsFilterAutoExpanded'),
            measured: !!measured
        });

        if (modeChanged) {
            refreshTwoColsFilterCombos(filter);
            refreshTwoColsFilterSelects(filter);
        }
        alignTwoColsFilterButtons(filter);
    }
}


/**
 * Измерва филтъра след рендиране и запазва размерите за ресайз.
 */
function render_setTwoColsFilterWidth() {
    logTwoColsFilter('measure:start', {
        activeField: document.activeElement && document.activeElement.id
    });
    // Бутонът и надписът се пренасят заедно, без да се губят обработчиците им.
    $('.twoColsFilter .allowEmptyRadioHolder, .twoColsFilter .notAllowEmptyRadioHolder')
        .find('input.radiobutton').each(function () {
            var $radio = $(this);
            var $label = $radio.next('label');
            if ($label.length && !$radio.parent().hasClass('twoColsFilterRadioOption')) {
                $radio.add($label).wrapAll('<span class="twoColsFilterRadioOption"></span>');
            }
            var $cell = $radio.closest('td');
            if ($cell.closest('table').hasClass('keylist')) {
                var position = $cell.find('input.radiobutton').index(this);
                $radio.parent('.twoColsFilterRadioOption').css('order',
                    position * $cell.siblings().addBack().length + $cell.index());
            }
        });

    // Календарът и датата споделят широчината на едно поле, ако има бутон за избор.
    $('.twoColsFilter .listFilter').find('input[type=text]').each(function () {
        var $input = $(this);
        var $button = $input.next('a');

        if (this.id && $button.attr('id') === this.id + '_btn' &&
            !$input.parent().hasClass('twoColsFilterDateInput')) {
            $input.add($button).wrapAll('<span class="twoColsFilterDateInput"></span>');
        }

        // Абсолютният SELECT с предложения се ограничава до собственото поле.
        var $comboSelect = $input.siblings('select.combo');
        if ($input.hasClass('combo') && $comboSelect.length &&
            !$input.parent().hasClass('twoColsFilterComboInput')) {
            $comboSelect.add($input).wrapAll('<span class="twoColsFilterComboInput"></span>');
        }
    });

    // Датата и часът са едно поле: разтягаме цялата група, а часът остава компактен.
    $('.twoColsFilter .listFilter input[name$="[d]"]').each(function () {
        var name = this.name.slice(0, -3) + '[t]';
        var $cell = $(this).closest('.formElement');
        var $time = $cell.find('input').filter(function () { return this.name === name; });
        var $datePart = $(this).parent('.twoColsFilterDateInput');
        var $timePart = $time.parent('.twoColsFilterComboInput');

        // Календарите без отделен бутон и обикновените дати също участват в групата.
        if (!$datePart.length && $timePart.length) {
            $(this).wrap('<span class="twoColsFilterDateInput"></span>');
            $datePart = $(this).parent();
        }

        if ($datePart.length && $timePart.length &&
            !$datePart.parent().hasClass('twoColsFilterDateTimeInput')) {
            // Разделителят от type_Datetime иначе остава извън групата и
            // образува празен втори ред при широчина 100%.
            var separator = $datePart[0].nextSibling;
            if (separator && separator.nodeType === 3 && !separator.nodeValue.trim()) {
                separator.parentNode.removeChild(separator);
            }
            $timePart.css('width', $time[0].style.maxWidth || '6em');
            $datePart.add($timePart).wrapAll('<span class="twoColsFilterDateTimeInput"></span>');
        }
    });

    var $filters = $('.wide .twoColsFilter');
    if (!$filters.length) {
        return;
    }

    resizeTwoColsFilterCompactSelects();

    if (!twoColsFilterResizeBound) {
        twoColsFilterResizeBound = true;
        twoColsFilterViewportKey = [window.innerWidth, window.devicePixelRatio,
            window.visualViewport ? window.visualViewport.scale : 1].join(':');
        window.addEventListener('resize', resizeTwoColsFilterViewport);
        if (window.visualViewport) {
            window.visualViewport.addEventListener('resize', resizeTwoColsFilterViewport);
        }
    }

    if (!twoColsFilterEventsBound) {
        twoColsFilterEventsBound = true;
        if (twoColsFilterDebugEnabled) {
            $(document).on('select2:opening.twoColsFilterDebug select2:open.twoColsFilterDebug ' +
                'select2:closing.twoColsFilterDebug select2:close.twoColsFilterDebug',
                '.twoColsFilter select', function (event) {
                    logTwoColsFilter(event.type, {
                        field: this.id || this.name,
                        stack: event.type === 'select2:closing' ? new Error().stack : undefined
                    });
                });
            ['pointerdown', 'click', 'focusin', 'focusout', 'change'].forEach(function (type) {
                document.addEventListener(type, function (event) {
                    var target = event.target;
                    if (!$(target).closest('.twoColsFilter, .select2-dropdown').length) return;
                    logTwoColsFilter(type, {
                        tag: target.tagName, field: target.id || target.name || '',
                        classes: target.className,
                        relatedField: event.relatedTarget && event.relatedTarget.id
                    });
                }, true);
            });
        }
        $(document).on('click.twoColsFilter', '.twoColsFilter .toggleListFilterBtn', function () {
            var filter = $(this).closest('.twoColsFilter').get(0);
            var $rows = $(filter).find('.listFilter tr.toggable');

            // Стандартният обработчик прави това чак след fadeIn(). Изпълняваме
            // го веднага, за да няма кратко показване на тесни полета.
            refreshTwoColsFilterSelects(filter);

            // Показването преди преизмерването образува временна трета колона.
            if (filter.classList.contains('twoColsFilterActive')) {
                $rows.finish();
                render_setTwoColsFilterWidth();
                refreshTwoColsFilterCombos(filter);
                return;
            }

            $rows.promise().done(function () {
                refreshTwoColsFilterCombos(filter);
                scheduleTwoColsFilterWidthUpdate();
            });
        });
        $(document).on('change.twoColsFilter',
            '.twoColsFilter .listFilter select, ' +
            '.twoColsFilter .listFilter input[type=radio], ' +
            '.twoColsFilter .listFilter input[type=checkbox], ' +
            '.twoColsFilter .listFilter tr.toggable input[type=text]', function () {
                var $rows = $(this).closest('.twoColsFilter')
                    .find('.vFormField > tbody > tr');

                // Условните полета участват веднага и повторно след стандартната
                // анимация за показване/скриване на редовете.
                scheduleTwoColsFilterWidthUpdate();
                $rows.promise().done(scheduleTwoColsFilterWidthUpdate);
            });
    }

    $filters.each(function () {
        var filter = this;
        var $filter = $(filter);
        if (twoColsFilterFreezeLayout && $filter.hasClass('twoColsFilterReady')) {
            logTwoColsFilter('measure:skipped', {reason: 'debug-freeze'});
            return;
        }
        $filter.removeClass('twoColsFilterActive twoColsFilterSummaryBelow twoColsFilterAutoExpanded');
        filter.twoColsFilterMetrics = null;

        var $fieldTable = $filter.find('.listFilter .vFormField').first();

        if (!$fieldTable.length) {
            return;
        }

        var rowIndexes = [];
        var visibleRowIndexes = [];
        var $summary = $filter.children('.summary-block').first();
        var $allRows = $fieldTable.children('tbody').children('tr');
        $allRows.removeClass('twoColsFilterLeftRow twoColsFilterRightRow twoColsFilterSizedRow');
        $allRows.each(function (index) {
            if ($(this).css('display') != 'none') {
                visibleRowIndexes.push(index);
                rowIndexes.push(index);
            } else if ($(this).hasClass('toggable')) {
                rowIndexes.push(index);
            }
        });

        var $toggableRows = $allRows.filter('.toggable');
        var collapsedFieldCount = rowIndexes.length - getHideableListFilterRows($toggableRows).length;
        // В две колони допълнителното поле може да заеме свободното място на последния ред.
        var sameRowCount = Math.ceil(rowIndexes.length / 2) === Math.ceil(collapsedFieldCount / 2);
        var tryExpanded = $toggableRows.length && rowIndexes.length > 5 && (sameRowCount || $summary.length);
        if (!tryExpanded) {
            rowIndexes = visibleRowIndexes;
        }
        var measuredRowIndexes = rowIndexes;

        if (!rowIndexes.length) {
            return;
        }

        var $measure = $("<div class='listFilter vertical'><div class='formFields'></div></div>").css({
            position: 'absolute',
            visibility: 'hidden',
            left: '-10000px',
            top: 0,
            display: 'inline-block',
            width: 'max-content',
            maxWidth: 'none'
        }).appendTo('body');
        var $measureFields = $measure.children('.formFields');

        // Копията са извън двуколонния контейнер и запазват стандартните размери на полетата
        function getTableCopy(indexes, $source) {
            var $copy = ($source || $fieldTable).clone().css({
                display: 'table',
                width: 'auto',
                maxWidth: 'none',
                tableLayout: 'auto'
            });

            $copy.children('tbody').css({
                display: 'table-row-group',
                columnCount: 'auto',
                columnWidth: 'auto',
                columnGap: 'normal'
            }).children('tr').each(function (index) {
                if ($.inArray($source ? measuredRowIndexes[index] : index, indexes) == -1) {
                    $(this).remove();
                } else {
                    $(this).css({display: 'table-row', width: 'auto', transform: 'none'});
                }
            });

            $copy.find('.formFieldCaption').css({boxSizing: 'content-box', width: '1px'});
            $copy.find('input.combo').css({width: '', marginRight: '', paddingRight: ''});
            $copy.find('select.combo').css({width: '', clip: '', visibility: 'hidden'});
            $copy.find('[id]').removeAttr('id');
            $measureFields.append($copy);

            // Колоните използват вече измерените опции от общото копие.
            if ($source) {
                return $copy;
            }

            // Затвореният Select2 не показва широчината на неизбраните опции.
            $copy.find('select').not('.combo').each(function () {
                var $select = $(this);
                var $optionsCopy = $select.clone().removeAttr('multiple size').css({
                    position: 'absolute',
                    display: 'inline-block',
                    width: 'auto',
                    minWidth: 0,
                    maxWidth: '400px',
                    height: 'auto'
                }).removeClass('select2-hidden-accessible').appendTo($measureFields);
                var optionsWidth = Math.ceil($optionsCopy.outerWidth());
                $optionsCopy.remove();
                var $control = $select.next('.select2-container');
                if ($control.length && optionsWidth < 400) {
                    // Select2 добавя цветен маркер, отстъпи и скролбар към текста на опцията.
                    var $results = $('<ul class="select2-results__options"></ul>').css({
                        width: 'max-content', overflowY: 'scroll', maxHeight: '200px'
                    }).appendTo($measureFields);
                    // Създаваме всички етикети преди измерването, за да не
                    // преизчислява браузърът layout за всяка отделна опция.
                    var fragment = document.createDocumentFragment();
                    $select.find('option').each(function () {
                        var $option = $('<li class="select2-results__option"></li>').css({
                            width: 'max-content', whiteSpace: 'nowrap'
                        }).appendTo(fragment);
                        var $label = $('<span></span>').text(this.text).appendTo($option);
                        var color = $(this).attr('data-color');
                        if (color) {
                            $label.prepend(document.createTextNode('\u00a0'));
                            $('<div class="color-preview"></div>').css('background-color', color)
                                .prependTo($label);
                        }
                    });
                    $results.append(fragment);
                    var scrollbarWidth = $results[0].offsetWidth - $results[0].clientWidth;
                    $results.children().each(function () {
                        optionsWidth = Math.max(optionsWidth,
                            Math.ceil($(this).outerWidth()) + scrollbarWidth + 2);
                        return optionsWidth < 400;
                    });
                    $results.remove();
                }
                ($control.length ? $control : $select).css('min-width', Math.min(400, optionsWidth) + 'px');
            });

            return $copy;
        }

        function getCopySize($copy, excludeChoices) {
            if (excludeChoices) {
                // Радиогрупите участват само с изрично зададената им широчина.
                $copy.find('.formElement').has('input[type=radio], input[type=checkbox]')
                    .each(function () {
                        var width = $(this).find('.allowEmptyRadioHolder[data-width], .notAllowEmptyRadioHolder[data-width]')
                            .first().attr('data-width');
                        $(this).empty();
                        if (width) {
                            $('<span></span>').css({display: 'inline-block', width: width}).appendTo(this);
                        }
                    });
            }
            var captionWidth = Math.ceil($copy.find('.formFieldCaption').first().outerWidth());
            var radioSafety = !excludeChoices && $copy.find('input[type=radio], input.radiobutton').length ? 2 : 0;

            return {
                caption: captionWidth,
                field: Math.ceil($copy.find('.formElement').first().width()),
                // Минималният резерв компенсира субпикселното закръгляване само
                // в колона с реално изобразена радио-група.
                total: Math.ceil($copy.outerWidth()) + radioSafety
            };
        }

        var $singleColumnCopy = getTableCopy(measuredRowIndexes);
        var measuredSingleSize = getCopySize($singleColumnCopy, true);

        var summaryWidth = 0;
        if ($summary.length) {
            var $summaryCopy = $summary.clone().css({
                display: 'inline-block',
                float: 'none',
                width: 'max-content',
                maxWidth: 'none',
                margin: 0,
                transform: 'none'
            });
            $summaryCopy.find('[id]').removeAttr('id');
            $measure.append($summaryCopy);
            summaryWidth = Math.ceil($summaryCopy.outerWidth());
        }

        // Двата изгледа използват едни и същи вече измерени опции.
        function setLayout(indexes) {
            var singleSize = measuredSingleSize;
            if (indexes.length !== measuredRowIndexes.length) {
                var $visibleCopy = getTableCopy(indexes, $singleColumnCopy);
                singleSize = getCopySize($visibleCopy, true);
                $visibleCopy.remove();
            }

            var rowsInFirstColumn = Math.ceil(indexes.length / 2);
            var leftSize = singleSize;
            var rightSize = singleSize;
            if (indexes.length > 5) {
                var $leftColumnCopy = getTableCopy(indexes.slice(0, rowsInFirstColumn), $singleColumnCopy);
                leftSize = getCopySize($leftColumnCopy, true);
                $leftColumnCopy.remove();

                var $rightColumnCopy = getTableCopy(indexes.slice(rowsInFirstColumn), $singleColumnCopy);
                rightSize = getCopySize($rightColumnCopy, true);
                $rightColumnCopy.remove();
            }

            if (!singleSize.caption || !singleSize.total || !leftSize.caption || !rightSize.caption) {
                return false;
            }

            // Общата горна граница пази разширяващите се полета в стандартния размер.
            var singleFieldWidth = singleSize.field;
            var leftFieldWidth = leftSize.field;
            var rightFieldWidth = rightSize.field;
            var maxFieldWidth = Math.max(singleFieldWidth, leftFieldWidth, rightFieldWidth);
            var formHorizontalSpacing = 0;
            if ($filter.closest('.doc_Search').length) {
                var $formSection = $fieldTable.closest('.formSection');
                // Самостоятелната форма има и рамка с вътрешни отстъпи.
                formHorizontalSpacing = $formSection.outerWidth() - $formSection.width();
            }
            // Всяка колона използва само собствените си полета, включително допълнителните.
            var leftColumnWidth = leftSize.total;
            var rightColumnWidth = rightSize.total;
            var columnGap = Math.ceil(parseFloat($fieldTable.css('font-size')) || 16);
            var summaryGap = $summary.length ? (parseFloat($filter.css('column-gap')) || 0) : 0;
            var twoColumnsWidth = leftColumnWidth + columnGap + rightColumnWidth;
            var $content = $filter.closest('#packWrapper, #main-container');
            // Двата auto отстъпа и старото визуално изместване пазят статистиката в рамките на таблицата
            var summarySafetySpace = $summary.length ? 40 : 0;
            var singleColumnMinWidth = summaryWidth ?
                singleSize.total + summaryGap + summaryWidth + summarySafetySpace : 0;
            var twoColumnsMinWidth = indexes.length > 5 ?
                twoColumnsWidth + formHorizontalSpacing + summaryGap + summaryWidth + summarySafetySpace : Infinity;

            $allRows.removeClass('twoColsFilterLeftRow twoColsFilterRightRow twoColsFilterSizedRow');
            $.each(indexes, function (position, rowIndex) {
                var $row = $allRows.eq(rowIndex);
                $row.addClass(position < rowsInFirstColumn ?
                    'twoColsFilterLeftRow' : 'twoColsFilterRightRow');
                $row.toggleClass('twoColsFilterSizedRow',
                    !$row.find('input[type=radio], input[type=checkbox]').length);
            });

            filter.style.setProperty('--two-cols-filter-caption-offset', singleSize.caption + 3 + 'px');
            filter.style.setProperty('--two-cols-filter-left-caption-width', leftSize.caption + 'px');
            filter.style.setProperty('--two-cols-filter-right-caption-width', rightSize.caption + 'px');
            filter.style.setProperty('--two-cols-filter-left-caption-offset', leftSize.caption + 3 + 'px');
            filter.style.setProperty('--two-cols-filter-field-width', maxFieldWidth + 'px');
            filter.style.setProperty('--two-cols-filter-left-field-width', leftFieldWidth + 'px');
            filter.style.setProperty('--two-cols-filter-right-field-width', rightFieldWidth + 'px');
            filter.style.setProperty('--two-cols-filter-single-width', singleSize.total + 'px');
            filter.style.setProperty('--two-cols-filter-left-width', leftColumnWidth + 'px');
            filter.style.setProperty('--two-cols-filter-right-width', rightColumnWidth + 'px');
            filter.style.setProperty('--two-cols-filter-width', twoColumnsWidth + 'px');
            filter.style.setProperty('--two-cols-filter-row-count', rowsInFirstColumn);
            filter.style.setProperty('--two-cols-filter-summary-max-width',
                'calc(100% - ' + Math.ceil(singleSize.total + summaryGap) + 'px)');
            filter.twoColsFilterMetrics = {
                content: $content.length ? $content[0] : null,
                singleColumnMinWidth: singleColumnMinWidth,
                twoColumnsMinWidth: twoColumnsMinWidth
            };
            return true;
        }

        if (setLayout(measuredRowIndexes) && tryExpanded) {
            var wasReady = $filter.hasClass('twoColsFilterReady');
            $filter.addClass('twoColsFilterActive twoColsFilterAutoExpanded twoColsFilterReady');
            var fitsWidth = filter.twoColsFilterMetrics.twoColumnsMinWidth <=
                Math.floor(getTwoColsFilterVisibleWidth(filter));
            // Формата има собствена височина, а обвивката се разтяга по статистиката.
            // Отстъпите и на двата блока определят мястото за резултатите.
            var fitsHeight = sameRowCount ||
                $filter.find('.listFilter form').first().outerHeight(true) <= $summary.outerHeight(true);
            var autoExpandMinWidth = fitsHeight ? filter.twoColsFilterMetrics.twoColumnsMinWidth : Infinity;

            // Автоматичното разгъване не променя запомнените скрити редове.
            if (!fitsWidth || !fitsHeight) {
                $filter.removeClass('twoColsFilterAutoExpanded');
                if (visibleRowIndexes.length !== measuredRowIndexes.length) {
                    setLayout(visibleRowIndexes);
                }
            }
            filter.twoColsFilterMetrics.autoExpandMinWidth = autoExpandMinWidth;
            $filter.removeClass('twoColsFilterActive');
            if (!wasReady) {
                $filter.removeClass('twoColsFilterReady');
            }
        }

        $measure.remove();
    });

    updateTwoColsFilterModes(true);
    $filters.each(function () {
        if (this.twoColsFilterMetrics) {
            this.twoColsFilterMetrics.measuredVisibleWidth =
                Math.floor(getTwoColsFilterVisibleWidth(this));
        }
    });
    logTwoColsFilter('measure:end', {});

    // Известяваме чакащите обработчици, че окончателният изглед е приложен.
    var $pendingFilters = $filters.not('.twoColsFilterReady');
    $filters.addClass('twoColsFilterReady');
    document.documentElement.classList.remove('twoColsFilterPreparing');
    $pendingFilters.trigger('twoColsFilterReady');
}
