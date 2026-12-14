/**
 * Подреждане на параметрите и снимката на артикула в задания и договори.
 *
 * @package cat
 * @author Stefan Arsov <stefan.arsof@gmail.com> with Codex
 * @copyright 2026 Experta EOOD
 * @license GPL 3
 */
function render_fitDealProductDescriptions() {
    document.querySelectorAll('.dealProductDescription').forEach(function (description) {
        prepareProductParams(description);
        observeProductPreview(description);
    });
}

function prepareProductParams(description) {
    // В запазените описания името и мострата могат да са отделни, включително с интервал помежду им.
    description.querySelectorAll(':not(.nowrap) > .colorName + .colorBox').forEach(function (box) {
        var pair = document.createRange();
        pair.setStartBefore(box.previousElementSibling);
        pair.setEndAfter(box);
        var wrapper = document.createElement('span');
        wrapper.className = 'nowrap';
        pair.surroundContents(wrapper);
    });

    // Мерките се срещат и в запазени описания, понякога числото и единицата са в отделни HTML елементи.
    description.querySelectorAll('.groupList .small-padding td:nth-child(3), .groupList .small-padding td[colspan="2"]').forEach(function (cell) {
        var text = cell.textContent;
        // Единична величина, включително съставна мярка като „кв. м“ или „cm (W)“.
        if (/^[+−–-]?\d[\d.,\s]*(?:(?:\p{L}+\.|°)\s+)?[%‰°\p{L}\p{Sc}]\S*(?:\s+\([^()]+\))?$/u.test(text.trim())) {
            cell.classList.add('productParamQuantity', 'nowrap');
            return;
        }
        // При текстова стойност пазим само връзката с числото, а останалите думи могат да се пренасят.
        var joined = text.replace(/\d[ \t\u00a0\u202f]*(?=[%‰°\p{L}\p{Sc}])/gu, function (quantity) {
            cell.classList.add('productParamQuantity');
            return quantity.replace(/[ \t]/g, '\u00a0');
        });
        if (joined === text) return;

        var nodes = document.createTreeWalker(cell, NodeFilter.SHOW_TEXT);
        var offset = 0;
        while (nodes.nextNode()) {
            var node = nodes.currentNode;
            var part = joined.slice(offset, offset + node.length);
            if (part !== node.data) node.data = part;
            offset += node.length;
        }
    });
}

function observeProductPreview(description) {
    if (!window.ResizeObserver || description.productPreviewObserver) return;
    var image = description.querySelector('img.productPreview, .productImage img');
    var preview = image && (image.closest('.productPreviewHolder, .productImage') || image.parentElement);
    var isDeal = description.classList.contains('dealProductDescription');
    if (!preview && !isDeal) return;
    var tables = (preview ? preview.parentElement : description).querySelectorAll('.groupList table.small-padding');
    if (!tables.length) return;

    function fit() { fitJobParamsAroundPreview(tables, preview, isDeal); }
    if (image) reserveProductPreview(image, fit);
    fit();
    // Разделянето на редовете може да промени размера и на наблюдаваната клетка.
    description.productPreviewObserver = new ResizeObserver(function () { requestAnimationFrame(fit); });
    if (preview) description.productPreviewObserver.observe(preview);
    description.productPreviewObserver.observe(description);
}

// Запазените описания може да съдържат снимка без размери. При рефреш резервираме
// предишните ѝ пропорции, докато браузърът получи същата снимка отново.
function reserveProductPreview(image, fit) {
    var canStoreSizes = typeof getSessionStorageItem === 'function' && typeof setSessionStorageItem === 'function';
    var previewPending = !image.complete;
    var canReserve = !image.style.width && !image.style.aspectRatio;
    var source = canReserve && (image.currentSrc || image.src);
    var sizeKey;
    if (source && canStoreSizes && /^https?:/.test(source) && !image.matches('[width], [height]')) {
        sizeKey = 'productPreview:' + source;
    }
    var reserved = false;
    if (previewPending && canReserve) {
        // При рефреш Firefox може да знае naturalWidth, а снимката още да заема 0 × 0 px.
        var saved = [Number(image.getAttribute('width')), Number(image.getAttribute('height'))];
        if (!(saved[0] > 0 && saved[1] > 0)) saved = [image.naturalWidth, image.naturalHeight];
        if (!saved[0] && sizeKey) saved = (getSessionStorageItem(sizeKey) || '').split('/').map(Number);
        if (saved[0] > 0 && saved[1] > 0) {
            var maxHeight = parseFloat(getComputedStyle(image).maxHeight) || Infinity;
            image.style.width = Math.min(saved[0], maxHeight * saved[0] / saved[1]) + 'px';
            image.style.aspectRatio = saved[0] + ' / ' + saved[1];
            reserved = true;
        }
    }

    function rememberSize() {
        if (sizeKey && image.naturalWidth) setSessionStorageItem(sizeKey, image.naturalWidth + '/' + image.naturalHeight);
    }

    function onPreviewReady() {
        image.removeEventListener('load', onPreviewReady);
        image.removeEventListener('error', onPreviewReady);
        if (reserved) {
            image.style.width = '';
            image.style.aspectRatio = '';
        }
        rememberSize();
        fit();
    }

    if (previewPending) {
        image.addEventListener('load', onPreviewReady);
        image.addEventListener('error', onPreviewReady);
    } else {
        rememberSize();
    }
    return reserved;
}

function fitJobParamsAroundPreview(tables, preview, compactSingleTable) {
    var bottom = preview && preview.getBoundingClientRect().bottom;
    tables.forEach(function (params) {
        var bodies = params.tBodies;
        if (!bodies.length || !bodies[0].rows.length || (bodies[1] && !bodies[1].classList.contains('jobParamsBelowPreview')) ||
            params.tHead || params.tFoot || params.querySelector(':scope > tbody > tr > [rowspan]')) return;

        params.classList.add('jobPreviewParams');
        params.style.removeProperty('--jobParamCaptionWidth');
        if (preview) splitJobParamsAtHeight(params, bottom);
        if (!bodies[1] && !compactSingleTable) return;

        // Двете части използват обща широчина за надписите, дори когато снимката разделя група.
        var captions = $(params).children('tbody').children('tr').children('td:nth-child(2):not([colspan])').filter(':visible');
        var captionWidth = getMaxCaptionWidth(captions);
        if (bodies[1]) params.style.setProperty('--jobParamCaptionWidth', captionWidth + 'px');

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
        if (bodies[1]) {
            splitJobParamsAtHeight(params, bottom);
            // След подравняване може и първият ред да слезе под снимката.
            if (!bodies[1] && !compactSingleTable) params.style.removeProperty('--jobParamCaptionWidth');
        }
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
    }
}

function getMaxCaptionWidth(captions) {
    var width = 0;
    captions.each(function () {
        width = Math.max(width, this.getBoundingClientRect().width);
    });

    return Math.ceil(width);
}
