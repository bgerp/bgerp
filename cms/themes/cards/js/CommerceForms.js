/** Use the uploaded image itself to fill the space beside the partner banner. */
function initPartnerBanner() {
    var image = document.querySelector('body.commerce-theme.partner-portal .externalPage > header .headerImg:not(.commerce-default-banner)');
    if (!image) return;

    function extendEdges() {
        if (!image.naturalHeight) return;
        image.style.setProperty('--partner-banner-ratio', image.naturalWidth / image.naturalHeight);
        image.style.borderImageSource = 'url("' + image.currentSrc + '")';
    }

    if (image.complete) extendEdges();
    else image.addEventListener('load', extendEdges, { once: true });
}

/** Resume the header rotation in this tab, including pages restored by Back. */
function initCommerceBanner() {
    var banner = document.querySelector('body.commerce-theme .externalPage > header .fadein');
    if (!banner) return initPartnerBanner();
    if (banner.childElementCount < 2 || banner.dataset.commerceBanner) return;
    banner.dataset.commerceBanner = 'true';
    var key = 'cms.banner.' + document.documentElement.lang;

    function restore() {
        var src;
        try { src = sessionStorage.getItem(key); } catch (e) { return; }
        if (!src || banner.firstElementChild.src === src) return;

        var images = Array.from(banner.children);
        var index = images.findIndex(function (image) { return image.src === src; });
        if (index < 0) return;

        // fadeImages rotates the DOM order and keeps the current slide first.
        if (window.jQuery) window.jQuery(images).stop(true, true);
        images.forEach(function (image, i) {
            image.style.display = i === index ? '' : 'none';
            image.style.position = 'relative';
            if (i < index) banner.appendChild(image);
        });
    }

    function remember() {
        // During the crossfade the outgoing image is already last.
        var current = banner.firstElementChild;
        if (parseFloat(current.style.opacity) < 0.5) current = banner.lastElementChild;
        try { sessionStorage.setItem(key, current.src); } catch (e) {}
    }

    restore();
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) restore();
    });
    // Capture the slide before waiting for the next page to load.
    if (window.navigation) {
        window.navigation.addEventListener('navigate', function (event) {
            if (!event.destination.sameDocument) remember();
        });
    } else {
        window.addEventListener('pagehide', remember);
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initCommerceBanner);
} else {
    initCommerceBanner();
}

/** Password visibility control for the commerce login form. */
function initCommerceLogin(showLabel, hideLabel) {
    var input = document.querySelector('body.commerce-theme #login-form input[name="pass"]');
    if (!input || input.parentNode.classList.contains('commerce-password')) return;

    var holder = document.createElement('div');
    holder.className = 'commerce-password';
    input.parentNode.insertBefore(holder, input);
    holder.appendChild(input);

    var toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.className = 'commerce-password-toggle';
    toggle.setAttribute('aria-label', showLabel);
    toggle.setAttribute('aria-pressed', 'false');
    toggle.title = showLabel;
    toggle.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/><path class="commerce-eye-slash" d="m4 4 16 16"/></svg>';
    toggle.addEventListener('click', function () {
        var visible = input.type === 'password';
        input.type = visible ? 'text' : 'password';
        toggle.setAttribute('aria-pressed', visible ? 'true' : 'false');
        toggle.setAttribute('aria-label', visible ? hideLabel : showLabel);
        toggle.title = visible ? hideLabel : showLabel;
    });
    holder.appendChild(toggle);
}

/** An empty search does not reload the page; the field gets focus instead. On a results page it clears the search. */
function initCommerceSearch(clearLabel) {
    if (document.body.dataset.commerceSearch) return;
    document.body.dataset.commerceSearch = 'true';

    // The × button empties the field; on a results page it also drops the search
    document.querySelectorAll('#cmsNavigation #searchInput, .eshop-top-search #searchInput, .cms-menu-search #searchInput').forEach(function (input) {
        var clear = document.createElement('button');
        clear.type = 'button';
        clear.className = 'commerce-search-clear';
        clear.title = clearLabel || '';
        clear.setAttribute('aria-label', clearLabel || '');
        clear.textContent = '\u00d7';
        clear.hidden = !input.value.length;
        input.parentNode.insertBefore(clear, input.nextSibling);
        input.addEventListener('input', function () {
            clear.hidden = !input.value.length;
        });
        clear.addEventListener('click', function () {
            input.value = '';
            clear.hidden = true;
            input.focus();
            if (input.form && (new URLSearchParams(window.location.search).get('q') || '').trim()) {
                input.form.requestSubmit ? input.form.requestSubmit() : input.form.submit();
            }
        });
    });

    document.addEventListener('submit', function (event) {
        var input = event.target.querySelector('#simpleSearch input[name="q"]');
        var searched = window.URLSearchParams && (new URLSearchParams(window.location.search).get('q') || '').trim();
        if (input && !input.value.trim() && !searched) {
            event.preventDefault();
            input.focus();
        }
    }, true);
}

/** Close the language picker without changing the selected language. */
function initCommerceLanguages() {
    var picker = document.querySelector('body.commerce-theme .commerce-languages');
    if (!picker || picker.dataset.initialized) return;
    picker.dataset.initialized = 'true';
    document.addEventListener('click', function (event) {
        if (!picker.contains(event.target)) picker.open = false;
    });
    picker.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && picker.open) {
            picker.open = false;
            picker.querySelector('summary').focus();
        }
    });
}

/** Progressive mobile navigation; the original links and search forms are retained. */
function initCommerceNavigation(menuLabel, categoriesLabel, categoryLabel) {
    var body = document.body;
    if (!body.classList.contains('commerce-theme') || body.dataset.commerceNavigation) return;
    body.dataset.commerceNavigation = 'true';
    var media = window.matchMedia('(max-width: 900px)');
    var menus = [];
    var header = document.querySelector('#cmsMenu .centerContent');
    if (header) {
        var menu = document.createElement('details');
        menu.className = 'commerce-primary-menu';
        var summary = document.createElement('summary');
        summary.textContent = menuLabel;
        menu.appendChild(summary);
        var links = document.createElement('nav');
        links.className = 'commerce-primary-links';
        links.setAttribute('aria-label', menuLabel);
        Array.prototype.slice.call(header.children).forEach(function (child) {
            if (child.tagName === 'A' && !child.classList.contains('loginIcon') && !child.classList.contains('langIcon')) links.appendChild(child);
        });
        menu.appendChild(links);
        header.insertBefore(menu, header.firstChild);
        menus.push(menu);
        menu.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && body.classList.contains('commerce-compact')) {
                menu.open = false;
                summary.focus();
            }
        });
    }
    var sidebar = document.querySelector('#cmsNavigation');
    if (sidebar) {
        var categories = document.createElement('details');
        categories.className = 'commerce-category-menu';
        var caption = document.createElement('summary');
        caption.textContent = body.classList.contains('eshop-public') ? categoriesLabel : categoryLabel;
        categories.appendChild(caption);
        var content = document.createElement('div');
        content.className = 'commerce-category-links';
        Array.prototype.slice.call(sidebar.children).forEach(function (child) {
            if (child.matches('form, .articles-navigation, .blogm-search-form')) return;
            content.appendChild(child);
        });
        categories.appendChild(content);
        sidebar.appendChild(categories);
        // Keep the current selection readable even while the mobile filters are closed.
        var activeFilters = document.createElement('dl');
        activeFilters.className = 'commerce-active-filters';
        content.querySelectorAll('.eshop-param-filter-param').forEach(function (group) {
            var selected = group.querySelectorAll('.eshop-param-filter-value.checked');
            if (!selected.length) return;
            var title = document.createElement('dt');
            title.textContent = group.querySelector('summary').textContent.trim();
            var values = document.createElement('dd');
            selected.forEach(function (item) {
                var value = item.cloneNode(true);
                value.querySelectorAll('.eshop-param-check, .eshop-param-count').forEach(function (extra) { extra.remove(); });
                var label = document.createElement('span');
                label.textContent = value.textContent.trim();
                values.appendChild(label);
            });
            activeFilters.appendChild(title);
            activeFilters.appendChild(values);
        });
        if (activeFilters.children.length) {
            var resultsTitle = document.querySelector('.eshop-content .eshop-group .eshop-name');
            if (resultsTitle) {
                resultsTitle.parentNode.insertBefore(activeFilters, resultsTitle.nextSibling);
            } else {
                sidebar.insertBefore(activeFilters, categories);
            }
            var clearFilters = content.querySelector('a.eshop-param-filter-clear');
            if (clearFilters) {
                var clearButton = clearFilters.cloneNode(true);
                clearButton.className = 'commerce-filter-reset';
                activeFilters.parentNode.insertBefore(clearButton, activeFilters.nextSibling);
            }
        }
        menus.push(categories);
    }
    var eventTags = document.querySelector('.eventHub > .tags, .eventHub .searchBox > .flexBox.menu');
    if (eventTags) {
        var eventMenu = document.createElement('details');
        eventMenu.className = 'commerce-category-menu commerce-event-menu';
        var eventCaption = document.createElement('summary');
        eventCaption.textContent = categoryLabel;
        eventMenu.appendChild(eventCaption);
        eventTags.parentNode.insertBefore(eventMenu, eventTags);
        eventMenu.appendChild(eventTags);
        menus.push(eventMenu);
    }
    function updateLayout() {
        var compact = body.classList.contains('narrow') || media.matches;
        body.classList.toggle('commerce-compact', compact);
        menus.forEach(function (menu) { menu.open = !compact; });
    }
    updateLayout();
    // Safari под 14 има само остарялото addListener
    if (media.addEventListener) {
        media.addEventListener('change', updateLayout);
    } else if (media.addListener) {
        media.addListener(updateLayout);
    }
}
