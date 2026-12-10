/**
 * Адаптивни колони и подравняване на полетата в заданието.
 *
 * @package planning
 * @author Stefan Arsov <stefan.arsof@gmail.com> with Codex
 * @copyright 2026 Experta EOOD
 * @license GPL 3
 */
function render_alignJobHeaderFields(jobTable) {
    var scope = jobTable instanceof HTMLTableElement ? jobTable : document;
    // В запазените описания името и мострата могат да са отделни, включително с интервал помежду им.
    if (!jobTable || scope !== document) {
        scope.querySelectorAll('.jobTable :not(.nowrap) > .colorName + .colorBox').forEach(function (box) {
            var pair = document.createRange();
            pair.setStartBefore(box.previousElementSibling);
            pair.setEndAfter(box);
            var wrapper = document.createElement('span');
            wrapper.className = 'nowrap';
            pair.surroundContents(wrapper);
        });
    }
    if (scope !== document && !scope.parentElement.style.maxWidth && scope.closest('.doc_Containers')
        && typeof setThreadElemWidth === 'function') {
        setThreadElemWidth();
    }
    scope.querySelectorAll('.jobProductDescription').forEach(function (description) {
        if (!window.ResizeObserver || description.jobPreviewObserver) return;
        var image = description.querySelector('img.productPreview, .productImage img');
        var preview = image && (image.closest('.productPreviewHolder, .productImage') || image.parentElement);
        var tables = preview && preview.parentElement.querySelectorAll('.groupList table.small-padding');
        if (!tables || !tables.length) return;

        function fit() { fitJobParamsAroundPreview(tables, preview); }
        fit();
        description.jobPreviewObserver = new ResizeObserver(fit);
        description.jobPreviewObserver.observe(preview);
        description.jobPreviewObserver.observe(description);
    });
    $('.jobHeaderColumns:visible', scope).each(function () {
        var header = $(this);
        var columns = header.children('div');
        var isDeal = header.hasClass('jobDealColumns');
        var tables = columns.first().children('table').add(header.next('.jobHeaderDetails'));
        var captions = tables.children('tbody').children('tr').children('td:first-child').filter(':visible');
        var secondaryCaptions = columns.eq(1).children('table').children('tbody').children('tr').children('td:first-child').filter(':visible');

        header[0].style.removeProperty('--jobHeaderSecondaryOffset');
        captions.add(secondaryCaptions).css({'width': '', 'min-width': ''});
        var captionWidth = getJobHeaderCaptionWidth(captions);
        captions.css('min-width', captionWidth + 'px');

        if (isDeal) {
            // Колоните се събират само ако данните се побират без пренасяне.
            columns.css('min-width', '');
            var availableWidth = header[0].getBoundingClientRect().width;
            var values = columns.children('table').children('tbody').children('tr').children('td + td');
            values.css('white-space', 'nowrap');
            columns.each(function () {
                var tableWidth = $(this).children('table')[0].getBoundingClientRect().width;
                $(this).css('min-width', Math.min(tableWidth, availableWidth) + 'px');
            });
            values.css('white-space', '');
        }

        var paired = secondaryCaptions.length > 0
            && Math.abs(columns[0].getBoundingClientRect().top - columns[1].getBoundingClientRect().top) < 1;
        if (!paired) {
            captionWidth = Math.max(captionWidth, getJobHeaderCaptionWidth(secondaryCaptions));
            captions = captions.add(secondaryCaptions);
        }
        captions.css({
            'width': captionWidth + 'px',
            'min-width': captionWidth + 'px'
        });
        header.toggleClass('jobHeaderPaired', paired);
        if (paired) {
            var primaryTableRect = columns.first().children('table')[0].getBoundingClientRect();
            var secondaryTableRect = columns.eq(1).children('table')[0].getBoundingClientRect();
            var secondaryColumnRect = columns[1].getBoundingClientRect();
            var dividerWidth = parseFloat(window.getComputedStyle(columns[1], '::before').borderLeftWidth) || 1;
            if (!isDeal) {
                var secondaryCaptionWidth = secondaryCaptions[0].getBoundingClientRect().right - secondaryTableRect.left;

                // Стойностите започват в средата между чертата и десния край,
                // а чертата остава в средата на празното между таблиците.
                var secondaryTableLeft = (primaryTableRect.right + 2 * header[0].getBoundingClientRect().right
                    + dividerWidth - 4 * secondaryCaptionWidth) / 3;
                var secondaryOffset = Math.max(0, Math.min(secondaryColumnRect.width - secondaryTableRect.width,
                    secondaryTableLeft - secondaryColumnRect.left));
                header[0].style.setProperty('--jobHeaderSecondaryOffset', secondaryOffset + 'px');
            }

            secondaryTableRect = columns.eq(1).children('table')[0].getBoundingClientRect();
            var dividerOffset = (primaryTableRect.right + secondaryTableRect.left - dividerWidth) / 2 - secondaryColumnRect.left;
            header[0].style.setProperty('--jobHeaderDividerOffset', dividerOffset + 'px');
        }
    });
    if (scope === document) alignJobWasteSummary();
}

function fitJobParamsAroundPreview(tables, preview) {
    var bottom = preview.getBoundingClientRect().bottom;
    tables.forEach(function (params) {
        var bodies = params.tBodies;
        if (!bodies.length || !bodies[0].rows.length || (bodies[1] && !bodies[1].classList.contains('jobParamsBelowPreview')) ||
            params.tHead || params.tFoot || params.querySelector(':scope > tbody > tr > [rowspan]')) return;

        params.classList.add('jobPreviewParams');
        params.style.removeProperty('--jobParamCaptionWidth');
        splitJobParamsAtHeight(params, bottom);
        if (!bodies[1]) return;

        // Двете части използват обща широчина за надписите, дори когато снимката разделя група.
        var captions = $(params).children('tbody').children('tr').children('td:nth-child(2):not([colspan])').filter(':visible');
        var captionWidth = getJobHeaderCaptionWidth(captions);
        params.style.setProperty('--jobParamCaptionWidth', captionWidth + 'px');

        // Махаме само мястото, което остава свободно при всички надписи след пренасянето им.
        var textRange = document.createRange();
        var unusedWidth = captionWidth;
        captions.each(function () {
            textRange.selectNodeContents(this);
            unusedWidth = Math.min(unusedWidth, $(this).width() - textRange.getBoundingClientRect().width);
        });
        if (unusedWidth >= 1) {
            params.style.setProperty('--jobParamCaptionWidth', (captionWidth - Math.floor(unusedWidth)) + 'px');
        }
        splitJobParamsAtHeight(params, bottom);
    });
}

function splitJobParamsAtHeight(params, bottom) {
    var body = params.tBodies[0];
    var below = params.tBodies[1];
    if (!below && params.parentElement.getBoundingClientRect().top >= bottom) return;
    var last = body.rows[body.rows.length - 1].getBoundingClientRect();
    if (last.top < bottom && (!below || last.bottom >= bottom)) return;

    var rows = Array.from(params.rows);
    function divide(at) {
        var previous = body.rows.length;
        if (at === previous) return;
        if (!below) {
            below = params.createTBody();
            below.className = 'jobParamsBelowPreview';
        }
        if (at < previous) below.prepend(...rows.slice(at, previous));
        else body.append(...rows.slice(previous, at));
    }

    // Дълга стойност в последните редове може да избута под снимката дори първия ред.
    // Търсим най-дългата горна част, чийто последен ред още започва до снимката.
    params.classList.add('jobParamsAroundPreview');
    var low = 0, high = rows.length;
    if (params.getBoundingClientRect().top < bottom) {
        while (low < high) {
            var middle = Math.ceil((low + high) / 2);
            divide(middle);
            if (rows[middle - 1].getBoundingClientRect().top < bottom) low = middle;
            else high = middle - 1;
        }
    }
    // Заглавието на групата върви с първия ѝ параметър.
    if (low && low < rows.length && rows[low - 1].querySelector(':scope > .productGroupInfo')) low--;
    divide(low || rows.length);
    if (!low || low === rows.length) {
        if (below) below.remove();
        params.classList.remove('jobParamsAroundPreview');
        params.style.removeProperty('--jobParamCaptionWidth');
    }
}

function alignJobWasteSummary() {
    $('.jobByproductSummary:visible').each(function () {
        var summary = $(this);
        var total = summary.find('.jobWasteTotal');
        if (!total.length) return;

        total.removeClass('jobWasteTotalStacked');
        var products = summary.find('.wasteBlockInThread');
        var cell = products.parent()[0];
        var cellStyle = window.getComputedStyle(cell);
        var availableWidth = cell.clientWidth - parseFloat(cellStyle.paddingLeft) - parseFloat(cellStyle.paddingRight);

        // Първо освобождаваме място от общия процент, преди да се пренасят имената.
        summary.addClass('jobWasteMeasure');
        var requiredWidth = products[0].getBoundingClientRect().width;
        summary.removeClass('jobWasteMeasure');
        total.toggleClass('jobWasteTotalStacked', requiredWidth > availableWidth + 1);
    });
}

function getJobHeaderCaptionWidth(captions) {
    var width = 0;
    captions.each(function () {
        width = Math.max(width, this.getBoundingClientRect().width);
    });

    return Math.ceil(width);
}

$(window).off('resize.jobHeaderFields beforeprint.jobHeaderFields')
    .on('resize.jobHeaderFields beforeprint.jobHeaderFields', render_alignJobHeaderFields);

// Уеб шрифтът може да се зареди след първоначалното измерване.
if (document.fonts) {
    document.fonts.addEventListener('loadingdone', render_alignJobHeaderFields);
}
