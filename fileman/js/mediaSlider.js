// Един и същ преглед за редактора и за записания ричтекст.
function filemanMediaSlider(root) {
    const doc = root.ownerDocument;
    const win = doc.defaultView;
    const track = root.querySelector('.fm-slides');
    if (!win.jQuery?.fn.slick || !track || track.classList.contains('slick-initialized')) return;
    const slides = Array.from(track.children);
    if (slides.length < 2) return;
    const $track = win.jQuery(track);
    function add(parent, tag, cls) {
        const node = doc.createElement(tag);
        if (cls) node.className = cls;
        if (tag === 'button') node.type = 'button';
        parent.append(node);
        return node;
    }

    const nav = add(root, 'div', 'fm-slide-nav');
    const prev = add(nav, 'button', 'fm-slide-prev');
    const count = add(nav, 'output');
    const next = add(nav, 'button', 'fm-slide-next');
    prev.setAttribute('aria-label', root.dataset.prev);
    next.setAttribute('aria-label', root.dataset.next);
    prev.onclick = () => $track.slick('slickPrev');
    next.onclick = () => $track.slick('slickNext');
    let rail;
    if (root.classList.contains('fm-media-gallery')) {
        rail = add(root, 'div', 'fm-slide-thumbs');
        slides.forEach((slide, i) => {
            const button = add(rail, 'button');
            const img = add(button, 'img');
            img.alt = (i + 1) + '. ' + slide.querySelector('img').alt;
            img.loading = 'lazy';
            img.src = slide.dataset.thumb;
            button.onclick = () => $track.slick('slickGoTo', i);
        });
    }

    function update(event, slick) {
        const index = slick.currentSlide;
        const focused = doc.activeElement;
        prev.disabled = index === 0;
        next.disabled = index === slides.length - 1;
        if (focused === prev && prev.disabled) next.focus({preventScroll: true});
        if (focused === next && next.disabled) prev.focus({preventScroll: true});
        count.textContent = (index + 1) + ' / ' + slides.length;
        if (!rail) return;
        rail.querySelector('[aria-current]')?.removeAttribute('aria-current');
        const active = rail.children[index];
        active.setAttribute('aria-current', 'true');
        // Превъртаме само миниатюрите, без да местим документа или диалога.
        const offset = active.offsetLeft - rail.scrollLeft;
        if (offset < 0) rail.scrollLeft = active.offsetLeft;
        else if (offset + active.offsetWidth > rail.clientWidth) {
            rail.scrollLeft += offset + active.offsetWidth - rail.clientWidth;
        }
    }
    // При фокус в самата снимка стрелките вече се обработват от Slick.
    function navigate(event) {
        if (track.contains(event.target) || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
        event.preventDefault();
        event.stopPropagation();
        $track.slick(event.key === 'ArrowLeft' ? 'slickPrev' : 'slickNext');
        if (rail?.contains(event.target)) rail.children[$track.slick('slickCurrentSlide')].focus({preventScroll: true});
    }
    root.addEventListener('keydown', navigate);
    $track.on('init.fmMedia afterChange.fmMedia', update);
    $track.slick({
        rows: 0, arrows: false, dots: false, autoplay: false,
        // Дублираните от Slick елементи биха повторили снимките и във Fancybox.
        infinite: false, waitForAnimate: false,
        speed: win.matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 240
    });
    // При подмяна на ричтекст през AJAX освобождаваме и слушателите на Slick върху window.
    const observer = new win.ResizeObserver(() => {
        if (!root.isConnected) return destroy();
        $track.slick('setPosition');
        if (rail) update(null, $track.slick('getSlick'));
    });
    observer.observe(root);
    function destroy() {
        observer.disconnect();
        root.removeEventListener('keydown', navigate);
        $track.off('.fmMedia').slick('unslick');
        nav.remove();
        rail?.remove();
    }
    return destroy;
}

function initFilemanMediaSliders() {
    document.querySelectorAll('.fm-media-player:not([data-preview])').forEach(filemanMediaSlider);
}
