/* Run: node cms/tests/commerceBanner.js */
'use strict';
const assert = require('assert');
const vm = require('vm');
const fs = require('fs');
const source = fs.readFileSync(require('path').join(__dirname, '../themes/cards/js/CommerceForms.js'), 'utf8');
const stored = new Map();
const storage = { getItem: key => stored.get(key), setItem: (key, value) => stored.set(key, value) };

function page(sources, lang = 'bg', sessionStorage = storage, withNavigation = true) {
    const children = sources.map((src, i) => ({ src, style: { display: i ? 'none' : '' } }));
    const banner = {
        children, dataset: {}, childElementCount: children.length,
        get firstElementChild() { return children[0]; },
        get lastElementChild() { return children[children.length - 1]; },
        appendChild(image) { children.push(...children.splice(children.indexOf(image), 1)); }
    };
    const events = {};
    const window = { addEventListener(name, fn) { events[name] = fn; } };
    if (withNavigation) window.navigation = { addEventListener: window.addEventListener };
    const document = { readyState: 'interactive', documentElement: { lang }, querySelector: () => banner };
    vm.runInNewContext(source, { window, document, sessionStorage });
    return { children, events, order: () => children.map(image => image.src).join('') };
}

const group = page(['a', 'b', 'c'], 'bg', storage, false);
group.children.push(group.children.shift());
group.events.pagehide();
const inquiry = page(['a', 'b', 'c']);
assert.strictEqual(inquiry.order(), 'bca');
assert.deepStrictEqual(inquiry.children.map(image => image.style.display), ['', 'none', 'none']);
assert.strictEqual(page(['a', 'b', 'c'], 'en').order(), 'abc');
assert.strictEqual(page(['a', 'c']).order(), 'ac');
assert.deepStrictEqual(page(['a']).events, {});

inquiry.children.push(inquiry.children.shift());
inquiry.children[0].style.opacity = '0.2';
inquiry.events.navigate({ destination: { sameDocument: false } });
assert.strictEqual(page(['a', 'b', 'c']).order(), 'bca');
inquiry.children[0].style.opacity = '0.8';
inquiry.events.navigate({ destination: { sameDocument: true } });
assert.strictEqual(page(['a', 'b', 'c']).order(), 'bca');
inquiry.events.navigate({ destination: { sameDocument: false } });
group.events.pageshow({ persisted: true });
assert.strictEqual(group.order(), 'cab');

function blocked() { throw new Error('Storage unavailable'); }
const privatePage = page(['a', 'b'], 'bg', { getItem: blocked, setItem: blocked });
assert.strictEqual(privatePage.order(), 'ab');
privatePage.events.navigate({ destination: { sameDocument: false } });

function partnerImage(complete, height = 120) {
    const image = {
        complete, naturalWidth: 600, naturalHeight: height, currentSrc: '/mobile.png',
        style: { setProperty(key, value) { this[key] = value; } },
        addEventListener(event, callback) { this[event] = callback; }
    };
    const document = {
        readyState: 'interactive',
        querySelector: selector => selector.includes('.partner-portal') ? image : null
    };
    vm.runInNewContext(source, { document });
    return image;
}

for (const complete of [true, false]) {
    const image = partnerImage(complete);
    if (!complete) {
        assert.strictEqual(image.style.borderImageSource, undefined);
        image.load();
    }
    assert.strictEqual(image.style['--partner-banner-ratio'], 5);
    assert.strictEqual(image.style.borderImageSource, 'url("/mobile.png")');
}
assert.strictEqual(partnerImage(true, 0).style.borderImageSource, undefined);
console.log('Commerce banner: partner edges, rotation, crossfade, Back, language and storage fallback passed');
