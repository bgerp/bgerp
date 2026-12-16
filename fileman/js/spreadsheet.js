function showSpreadsheet() {
    const byId = id => document.getElementById(id);
    const root = byId('spreadsheet'), grid = byId('sheetGrid'), canvas = byId('sheetCanvas');
    const popup = byId('sheetPopup'), nav = byId('sheetNav'), select = nav.querySelector('select');
    const tabs = nav.querySelector('div'), statuses = root.querySelectorAll('p');
    const css = getComputedStyle(root);
    const height = parseInt(css.getPropertyValue('--row')), gutter = parseInt(css.getPropertyValue('--gutter'));
    const measure = document.createElement('canvas').getContext('2d');
    measure.font = css.font;
    const url = new URL(root.dataset.url, location.href);
    const clamp = (n, low, high) => Math.min(high, Math.max(low, n));
    let data, worker, request, ticket = 0, current = 0, row = 0, col = 0, nRows, nCols, left;
    let range, scheduled = false;
    const positions = new Map();

    function letters(c) {
        let s = '';
        for (c++; c; c = Math.floor((c - 1) / 26)) s = String.fromCharCode(65 + (c - 1) % 26) + s;
        return s;
    }

    // The server returns values only. Null marks an unavailable result.
    function formatted(value) {
        if (value === null) return root.dataset.uncached;
        if (typeof value === 'boolean') return value ? 'TRUE' : 'FALSE';
        if (!Array.isArray(value)) return value === undefined ? '' : String(value);
        const [raw, style] = value, n = Number(raw);
        if (!Number.isFinite(n)) return String(raw);
        const fmt = String(style).split(';')[0].replace(/"[^"]*"|\\.|\[[^\]]*\]/g, '');
        const date = (style >= 14 && style <= 17) || style === 22 || /[yd]/i.test(fmt);
        const time = (style >= 18 && style <= 22) || (style >= 45 && style <= 47) || /[hs]/i.test(fmt);
        if ((date || time) && n >= 0 && n < 2958466) {
            const days = data.date1904 ? n + 1462 : n < 60 ? n + 1 : n;
            const iso = new Date(Math.round(days * 86400) * 1000 - 2209161600000).toISOString();
            return [date && iso.slice(0, 10), time && iso.slice(11, 19)].filter(Boolean).join(' ');
        }
        if (style === 9 || style === 10 || fmt.includes('%')) {
            const places = style === 10 ? 2 : ((fmt.match(/\.([0#]+)/) || ['', ''])[1].length);
            return (n * 100).toFixed(Math.min(places, 12)) + '%';
        }
        const zeros = /^0+$/.test(fmt) && typeof style === 'string' ? fmt.length : 0;
        if (zeros && n >= 0 && Number.isInteger(n)) return String(n).padStart(Math.min(zeros, 64), '0');
        const fixed = fmt.match(/^[#,0]+\.(0+)$/);
        if (style === 2 || style === 4 || fixed) return n.toFixed(fixed ? Math.min(fixed[1].length, 12) : 2);
        return String(raw);
    }

    function valueAt(r, c) {
        return data.rows[r] && data.rows[r][c];
    }

    function sizeGrid() {
        const widths = [];
        nRows = nCols = 0;
        let sampled = 0;
        for (const r of Object.keys(data.rows)) {
            nRows = Math.max(nRows, +r + 1);
            const cells = data.rows[r];
            for (const c of Object.keys(cells)) {
                nCols = Math.max(nCols, +c + 1);
                if (sampled++ < 2500) {
                    const value = formatted(cells[c]).slice(0, 65);
                    widths[c] = Math.max(widths[c] || 0, Math.ceil(measure.measureText(value).width) + 32);
                }
            }
        }
        left = [gutter];
        const max = clamp(Math.floor(grid.clientWidth * 0.62), 152, 300);
        for (let c = 0; c < nCols; c++) left.push(left[c] + clamp(widths[c] || 122, 94, max));
        canvas.style.width = left[nCols] + 'px';
        canvas.style.height = (nRows + 1) * height + 'px';
        grid.setAttribute('aria-rowcount', nRows + 1);
        grid.setAttribute('aria-colcount', nCols + 1);
    }

    function cell(parent, role, c, text, cls) {
        const el = document.createElement('div');
        el.setAttribute('role', role);
        el.className = cls;
        el.textContent = text;
        if (c >= 0) {
            el.style.left = left[c] + 'px';
            el.style.width = left[c + 1] - left[c] + 'px';
            el.setAttribute('aria-colindex', c + 2);
        }
        parent.appendChild(el);
        return el;
    }

    function columnAt(x) {
        let a = 0, b = nCols;
        while (a < b) {
            const mid = (a + b) >> 1;
            if (left[mid + 1] <= x) a = mid + 1;
            else b = mid;
        }
        return a;
    }

    // A small margin on each side keeps native scrolling smooth without filling the DOM.
    function paint(force) {
        if (grid.hidden) return;
        const r0 = Math.floor(grid.scrollTop / height), r1 = Math.min(nRows, r0 + Math.ceil(grid.clientHeight / height));
        const c0 = columnAt(grid.scrollLeft + gutter), c1 = Math.min(nCols, columnAt(grid.scrollLeft + grid.clientWidth) + 1);
        if (!force && range && r0 >= range.top && r1 <= range.bottom && c0 >= range.start && c1 <= range.end) return;
        range = {top: Math.max(0, r0 - 8), bottom: Math.min(nRows, r1 + 8),
            start: Math.max(0, c0 - 3), end: Math.min(nCols, c1 + 3)};
        const fragment = document.createDocumentFragment();
        for (let r = range.top - 1; r < range.bottom; r++) {
            const title = r < range.top;
            const line = document.createElement('div');
            line.setAttribute('role', 'row');
            line.setAttribute('aria-rowindex', title ? 1 : r + 2);
            if (title) line.className = 'letters';
            else {
                line.style.top = (r + 1) * height + 'px';
                if (data.header && r === 0) line.className = 'headings';
            }
            cell(line, title ? 'columnheader' : 'rowheader', -1, title ? letters(col) + (row + 1) : r + 1,
                'label gutter' + (!title && r === row ? ' axis' : ''));
            for (let c = range.start; c < range.end; c++) {
                if (title) {
                    cell(line, 'columnheader', c, letters(c), 'label' + (c === col ? ' axis' : ''));
                    continue;
                }
                const value = valueAt(r, c), text = formatted(value);
                const number = Array.isArray(value) || /^[-+]?\d[\d .,]*%?$/.test(text);
                const preview = text.replace(/[\r\n][\s\S]*$/, '…');
                const el = cell(line, 'gridcell', c, preview, (r === row || c === col ? 'axis ' : '') +
                    (value === null ? 'missing' : number ? 'number' : ''));
                el.dataset.row = r;
                el.dataset.col = c;
                if (r === row && c === col) {
                    el.id = 'activeCell';
                    el.setAttribute('aria-selected', 'true');
                }
            }
            fragment.appendChild(line);
        }
        canvas.replaceChildren(fragment);
        if (byId('activeCell')) grid.setAttribute('aria-activedescendant', 'activeCell');
        else grid.removeAttribute('aria-activedescendant');
    }

    function hidePopup() {
        popup.hidden = true;
    }

    function reveal(explicit) {
        const el = byId('activeCell');
        const text = formatted(valueAt(row, col));
        if (!el || !text || (!explicit && valueAt(row, col) !== null &&
            el.scrollWidth <= el.clientWidth && text === el.textContent)) return;
        popup.querySelector('strong').textContent = letters(col) + (row + 1);
        const body = popup.querySelector('div');
        body.textContent = text;
        popup.hidden = false;
        body.scrollTop = 0;
        const box = el.getBoundingClientRect();
        const top = box.bottom + popup.offsetHeight + 8 <= root.clientHeight ? box.bottom + 3 : box.top - popup.offsetHeight - 3;
        popup.style.left = clamp(box.left, 6, root.clientWidth - popup.offsetWidth - 6) + 'px';
        popup.style.top = clamp(top, 6, root.clientHeight - popup.offsetHeight - 6) + 'px';
    }

    grid.addEventListener('click', event => {
        const el = event.target.closest('[role=gridcell]');
        if (!el) return;
        const close = !popup.hidden && el.id === 'activeCell';
        hidePopup();
        col = +el.dataset.col;
        row = +el.dataset.row;
        grid.focus({preventScroll: true});
        paint(true);
        if (!close) reveal(false);
    });
    document.addEventListener('pointerdown', e => {
        if (!popup.contains(e.target) && !e.target.closest('[role=gridcell]')) hidePopup();
    });
    popup.querySelector('button').onclick = () => { hidePopup(); grid.focus({preventScroll:true}); };
    document.addEventListener('keydown', e => { if (e.key === 'Escape') hidePopup(); });
    grid.addEventListener('keydown', e => {
        const jump = Math.max(1, Math.floor(grid.clientHeight / height) - 1);
        switch (e.key) {
            case 'ArrowDown': row++; break;
            case 'ArrowUp': row--; break;
            case 'ArrowLeft': col--; break;
            case 'ArrowRight': col++; break;
            case 'PageDown': row += jump; break;
            case 'PageUp': row -= jump; break;
            case 'Home': col = 0; if (e.ctrlKey) row = 0; break;
            case 'End': col = nCols - 1; if (e.ctrlKey) row = nRows - 1; break;
            case 'Enter': e.preventDefault(); if (popup.hidden) reveal(true); else hidePopup(); return;
            default: return;
        }
        e.preventDefault();
        hidePopup();
        col = clamp(col, 0, nCols - 1);
        row = clamp(row, 0, nRows - 1);
        grid.scrollLeft = Math.min(left[col] - gutter, Math.max(grid.scrollLeft, left[col + 1] - grid.clientWidth));
        grid.scrollTop = Math.min(row * height, Math.max(grid.scrollTop, (row + 2) * height - grid.clientHeight));
        paint(true);
    });
    grid.addEventListener('copy', e => {
        e.clipboardData.setData('text/plain', formatted(valueAt(row, col)));
        e.preventDefault();
    });
    function update() {
        hidePopup();
        if (scheduled) return;
        scheduled = true;
        requestAnimationFrame(() => { scheduled = false; paint(false); });
    }
    grid.addEventListener('scroll', update, {passive:true});
    new ResizeObserver(update).observe(grid);

    function navigation(names) {
        nav.hidden = names.length < 2;
        if (nav.hidden) return;
        if (!select.length) {
            names.forEach((name, i) => {
                select.add(new Option(name, i));
                const button = document.createElement('button');
                button.textContent = name;
                button.onclick = () => openSheet(i);
                tabs.appendChild(button);
            });
            select.onchange = () => openSheet(select.selectedIndex);
        }
        select.selectedIndex = current;
        tabs.querySelectorAll('button').forEach((btn, i) => btn.setAttribute('aria-current', i === current));
        select.hidden = names.length <= 4 && tabs.scrollWidth <= nav.clientWidth;
        const btn = tabs.children[current];
        tabs.scrollLeft += btn.getBoundingClientRect().left - tabs.getBoundingClientRect().left - (tabs.clientWidth - btn.offsetWidth) / 2;
    }

    async function read(index, signal) {
        if (root.dataset.worker && !url.searchParams.has('indexed')) {
            try {
                const sheet = await new Promise((resolve, reject) => {
                    if (!worker) worker = new Worker(root.dataset.worker);
                    const timer = setTimeout(reject, 15000);
                    signal.onabort = () => { clearTimeout(timer); reject(); };
                    worker.onmessage = e => {
                        if (e.data.index !== index) return;
                        clearTimeout(timer);
                        resolve(e.data.sheet);
                    };
                    worker.onerror = () => { clearTimeout(timer); reject(); };
                    worker.postMessage({url:url.href, cfb:new URL(root.dataset.cfb, location.href).href, index});
                });
                if (!sheet.error || sheet.error === 'size') return sheet;
            } catch (e) { /* Older or non-BIFF workbooks can still have an indexed preview. */ }
            if (signal.aborted) throw Error('Sheet changed');
            if (worker) worker.terminate();
            url.searchParams.set('indexed', 1);
        }
        url.searchParams.set('sheetIndex', index);
        for (let attempt = 0; attempt < 10; attempt++) {
            const response = await fetch(url, {signal, credentials:'same-origin', redirect:'error'});
            if (!response.ok) throw Error('Preview unavailable');
            const sheet = await response.json();
            if (!sheet.waiting) return sheet;
            await new Promise(done => setTimeout(done, 1500));
        }
        throw Error('Preview not ready');
    }

    async function openSheet(index) {
        if (current === index && !grid.hidden) return;
        if (!grid.hidden) positions.set(current, {row, col, x:grid.scrollLeft, y:grid.scrollTop});
        const generation = ++ticket;
        if (request) request.abort();
        request = new AbortController();
        current = index;
        hidePopup();
        statuses.forEach(el => el.hidden = el.id !== 'sheetLoading');
        grid.hidden = byId('sheetIndexed').hidden = byId('sheetCalculated').hidden = true;
        if (data) navigation(data.names);
        try {
            const result = await read(index, request.signal);
            if (generation !== ticket) return;
            if (result.error === 'size') { byId('sheetSize').hidden = false; return; }
            if (!result.rows || !result.names) throw Error('Invalid sheet');
            data = result;
            navigation(data.names);
            byId('sheetIndexed').hidden = !data.indexed;
            byId('sheetCalculated').hidden = !data.calculated;
            if (!Object.keys(data.rows).length) { byId('sheetEmpty').hidden = false; return; }
            grid.hidden = false;
            byId('sheetLoading').hidden = true;
            sizeGrid();
            const pos = positions.get(index) || {row:0, col:0, x:0, y:0};
            row = clamp(pos.row, 0, nRows - 1);
            col = clamp(pos.col, 0, nCols - 1);
            grid.scrollLeft = pos.x;
            grid.scrollTop = pos.y;
            paint(true);
        } catch (e) {
            if (generation === ticket) byId('sheetError').hidden = false;
        } finally {
            if (generation === ticket) byId('sheetLoading').hidden = true;
        }
    }
    openSheet(0);
}
