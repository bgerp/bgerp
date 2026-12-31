// Цветовете на писмото се преценяват след пречистването на HTML или преобразуването в richtext.
(function () {
    const tag = 'bgerp-email-body';

    function rgb(value) {
        return /^rgba?\(/.test(value) ? value.match(/[\d.]+/g).map(Number) : null;
    }

    function over(color, background) {
        if (!color || color[3] === 0) return background;
        if (color.length === 3) return color;
        return background.map((channel, i) => channel + (color[i] - channel) * color[3]);
    }

    function backdrop(element) {
        if (!element) return [255, 255, 255];
        const color = rgb(getComputedStyle(element).backgroundColor);
        return color && color.length === 3 ? color : over(color, backdrop(element.parentElement));
    }

    function luminance(color) {
        const linear = color.map(channel => {
            const c = channel / 255;
            return c <= 0.04045 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
        });
        return 0.2126 * linear[0] + 0.7152 * linear[1] + 0.0722 * linear[2];
    }

    function readableColor(text, background) {
        if (!text || text[3] === 0) return;
        const bg = luminance(background) + 0.05;
        function readable(color) {
            const fg = luminance(color) + 0.05;
            return Math.max(fg / bg, bg / fg) >= 4.5;
        }

        if (readable(over(text, background))) return;

        // Запазваме оттенъка, като примесваме бяло или черно само до достатъчен контраст.
        const target = 1.05 / bg > bg / 0.05 ? 255 : 0;
        for (let step = 0; step <= 10; step++) {
            const color = text.slice(0, 3).map(c => Math.round(c + (target - c) * step / 10));
            if (readable(color)) return 'rgb(' + color.join(',') + ')';
        }
    }

    function adjust(root, background, changes) {
        const colors = new Map();

        function visit(element, behind, changedParentColor) {
            if (!element.hasChildNodes() || element.matches('script, style, noscript')) return;
            const style = getComputedStyle(element);
            const bg = over(rgb(style.backgroundColor), behind);
            const original = style.color;
            let inherited = changedParentColor === original;
            if (Array.from(element.childNodes).some(node => node.nodeType === 3 && /\S/.test(node.data))) {
                const key = original + '/' + bg;
                if (!colors.has(key)) colors.set(key, readableColor(rgb(original), bg));
                const color = colors.get(key);
                // Вложен текст на собствен фон може да се нуждае точно от стария цвят на родителя.
                if (color || inherited) changes.push([element.style, color || original]);
                inherited = !!color;
            }
            for (const child of element.children) visit(child, bg, inherited ? original : null);
        }
        visit(root, background, null);
    }

    class EmailBody extends HTMLElement {
        constructor() {
            super();
            this.restore = [];
            // Пречистеният HTML може да пристигне след първоначалното показване на писмото.
            this.addEventListener('load', event => {
                if (event.target.matches('iframe.webdrvIframe')) this.refresh();
            }, true);
        }

        connectedCallback() {
            this.refresh();
        }

        reset() {
            this.restore.forEach(undo => undo());
            this.restore = [];
        }

        refresh() {
            this.reset();
            const changes = [];
            const frame = this.querySelector('iframe.webdrvIframe');
            if (frame) {
                const doc = frame.contentDocument;
                if (!doc || !doc.body) return;
                // При различни color-scheme браузърът рисува бяло вместо прозрачен фон.
                const style = doc.documentElement.style;
                const previous = style.colorScheme;
                style.colorScheme = getComputedStyle(frame).colorScheme;
                this.restore.push(() => { style.colorScheme = previous; });
                adjust(doc.body, backdrop(frame), changes);
            } else {
                const richtext = this.querySelector('.richtext');
                if (richtext) adjust(richtext, backdrop(richtext.parentElement), changes);
            }

            // Прочитаме всички наследени цветове преди да променим първия от тях.
            for (const [style, color] of changes) {
                const original = style.color;
                const priority = style.getPropertyPriority('color');
                this.restore.push(() => style.setProperty('color', original, priority));
                style.setProperty('color', color, 'important');
            }
        }
    }

    function register() {
        if (!window.customElements || customElements.get(tag)) return;
        customElements.define(tag, EmailBody);
        const refresh = () => document.querySelectorAll(tag).forEach(body => body.refresh());
        const root = document.documentElement;
        let scheme = getComputedStyle(root).colorScheme;
        new MutationObserver(() => {
            const current = getComputedStyle(root).colorScheme;
            if (current === scheme) return;
            scheme = current;
            refresh();
        }).observe(root, {attributeFilter: ['class']});
        window.addEventListener('beforeprint', () => document.querySelectorAll(tag).forEach(body => body.reset()));
        window.addEventListener('afterprint', refresh);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', register, {once: true});
    else register();
})();
