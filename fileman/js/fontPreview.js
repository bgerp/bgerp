async function showFontPreview() {
    const preview = document.getElementById('fontPreview');
    const loading = document.getElementById('fontPreviewLoading');
    const error = document.getElementById('fontPreviewError');
    const picker = document.getElementById('fontFace');
    const input = document.getElementById('fontSample');
    const headline = document.getElementById('fontHeadline');
    const glyphs = document.getElementById('fontGlyphs');
    const noSample = document.getElementById('fontNoSample');
    const missing = document.getElementById('fontMissing');
    const measure = document.createElement('canvas').getContext('2d');
    let ranges;
    let edited = false;
    let faces, active, revision = 0;

    // Measure the actual ink, including overhangs and unusually tall font metrics.
    function drawLine(container, value, size) {
        if (!value) return;
        const ns = 'http://www.w3.org/2000/svg';
        const svg = document.createElementNS(ns, 'svg');
        const text = document.createElementNS(ns, 'text');
        text.setAttribute('font-family', 'FilemanSpecimen');
        text.setAttribute('font-size', size);
        text.setAttribute('direction', 'inherit');
        text.textContent = value;
        svg.appendChild(text);
        container.appendChild(svg);
        const box = text.getBBox();
        let left = box.x, top = box.y, right = box.x + box.width, bottom = box.y + box.height;
        if (measure) {
            measure.font = size + 'px FilemanSpecimen';
            const ink = measure.measureText(value);
            if (Number.isFinite(ink.actualBoundingBoxAscent)) {
                left = Math.min(left, -ink.actualBoundingBoxLeft);
                top = Math.min(top, -ink.actualBoundingBoxAscent);
                right = Math.max(right, ink.actualBoundingBoxRight);
                bottom = Math.max(bottom, ink.actualBoundingBoxDescent);
            }
        }
        const padding = Math.ceil(size * 0.12);
        const width = Math.ceil(right - left) + 2 * padding;
        const height = Math.ceil(bottom - top) + 2 * padding;
        svg.setAttribute('width', width);
        svg.setAttribute('height', height);
        svg.setAttribute('viewBox', [left - padding, top - padding, width, height].join(' '));
    }

    function drawHeadline() {
        headline.textContent = '';
        const chars = Array.from(input.value);
        const mapped = edited && ranges ? chars.filter(ch => {
            const code = ch.codePointAt(0);
            return /\s/.test(ch) || code === 0x200d || (code >= 0xfe00 && code <= 0xfe0f) ||
                ranges.some(([first, last]) => code >= first && code <= last);
        }) : chars;
        missing.hidden = mapped.length === chars.length;
        drawLine(headline, mapped.join(''), 76);
    }
    input.addEventListener('input', () => { edited = true; drawHeadline(); });

    async function showFace() {
        const request = ++revision;
        preview.hidden = true;
        error.hidden = true;
        loading.hidden = false;
        try {
            const source = faces ? faces[picker.selectedIndex].extract() : 'url(' + JSON.stringify(preview.dataset.url) + ')';
            const url = new URL(preview.dataset.sampleUrl, document.baseURI);
            url.searchParams.set('face', faces ? picker.selectedIndex : 0);
            const getSample = fetch(url).then(res => res.ok ? res.json() : null).catch(() => null);
            const [font, sample] = await Promise.all([new FontFace('FilemanSpecimen', source).load(), getSample]);
            if (request !== revision) return;
            if (active) document.fonts.delete(active);
            document.fonts.add(font);
            active = font;
            preview.hidden = false;
            ranges = sample && sample.charset ? sample.charset.split(/\s+/).map(range => {
                const [first, last] = range.split('-').map(n => parseInt(n, 16));
                return [first, last === undefined ? first : last];
            }) : null;
            if (!edited || !input.value) input.value = sample ? sample.text : '';
            drawHeadline();
            glyphs.textContent = '';
            if (sample) sample.lines.forEach(line => drawLine(glyphs, line, 30));
            glyphs.hidden = !sample;
            noSample.hidden = !!sample;
        } catch (e) {
            if (request === revision) error.hidden = false;
        } finally {
            if (request === revision) loading.hidden = true;
        }
    }

    try {
        if (preview.dataset.collection === '1') {
            const response = await fetch(preview.dataset.url);
            if (!response.ok || response.redirected) throw new Error('Collection unavailable');
            faces = readFontCollection(await response.arrayBuffer());
            faces.forEach(face => picker.add(new Option(face.name)));
            picker.parentElement.hidden = false;
            picker.onchange = showFace;
        }
        await showFace();
    } catch (e) {
        loading.hidden = true;
        error.hidden = false;
    }
}
