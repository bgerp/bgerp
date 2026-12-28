// Състоянието е само за текущия таб. Изборът на тема се споделя с останалите табове на v2.
window.filemanEditor = (function () {
    'use strict';
    const icon = document.getElementById('fileman-editor-icon');
    const source = icon.href;
    const root = document.documentElement;
    const image = new Image();
    const variants = {edit: source};
    let state = 'edit';

    function setState(readOnly, dirty) {
        const key = (readOnly ? 'view' : 'edit') + (dirty ? 'Dirty' : '');
        if (state === key) return;
        state = key;
        icon.href = variants[state] || source;
    }

    // Подготвяме иконите извън обработката на запис. Забранен canvas не спира редактора.
    image.onload = function () {
        try {
            const canvas = document.createElement('canvas');
            canvas.width = canvas.height = 32;
            const ctx = canvas.getContext('2d');
            if (!ctx) return;
            function withDot() {
                ctx.beginPath();
                ctx.arc(24, 24, 6, 0, Math.PI * 2);
                ctx.fillStyle = '#e11b22';
                ctx.fill();
                ctx.strokeStyle = '#fff';
                ctx.lineWidth = 2;
                ctx.stroke();
                return canvas.toDataURL();
            }
            ctx.drawImage(image, 0, 0, 32, 32);
            const pixels = ctx.getImageData(0, 0, 32, 32);
            variants.editDirty = withDot();
            const rgb = pixels.data;
            for (let i = 0; i < rgb.length; i += 4) {
                rgb[i] = rgb[i + 1] = rgb[i + 2] = .3 * rgb[i] + .59 * rgb[i + 1] + .11 * rgb[i + 2];
            }
            ctx.putImageData(pixels, 0, 0);
            variants.view = canvas.toDataURL();
            variants.viewDirty = withDot();
            if (state !== 'edit') icon.href = variants[state];
        } catch (e) {
            icon.href = source;
        }
    };
    image.src = source;

    function syncTheme() {
        let dark = false;
        try { dark = localStorage.getItem('v2DarkMode') === '1'; } catch (e) {}
        if (root.classList.contains('v2-dark') === dark) return;
        root.classList.toggle('v2-dark', dark);
        window.dispatchEvent(new CustomEvent('filemanThemeChange', {detail: dark}));
    }

    if (icon.dataset.v2 === '1') {
        syncTheme();
        window.addEventListener('storage', e => {
            if (e.key === 'v2DarkMode' || e.key === null) syncTheme();
        });
        window.addEventListener('pageshow', e => { if (e.persisted) syncTheme(); });
    }

    return {setState, get dark() { return root.classList.contains('v2-dark'); }};
}());
