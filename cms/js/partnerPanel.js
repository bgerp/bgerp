/** Левият панел на партньорския портал (cms_ExternalWrapper): на тесен екран се отваря с бутон. */
function partnerPanelInit() {
    var body = document.body;
    var panel = document.getElementById('partnerPanel');
    var burger = document.querySelector('.partner-burger');
    if (!panel || !burger || panel.dataset.ready) return;
    panel.dataset.ready = '1';

    function toggle(open) {
        body.classList.toggle('partner-panel-open', open);
        burger.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) panel.querySelector('.partner-close').focus();
        else if (panel.contains(document.activeElement)) burger.focus();
    }

    burger.addEventListener('click', function () { toggle(true); });
    panel.querySelector('.partner-close').addEventListener('click', function () { toggle(false); });
    document.querySelector('.partner-backdrop').addEventListener('click', function () { toggle(false); });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && body.classList.contains('partner-panel-open')) toggle(false);
    });
    // Върнатата с „Назад“ страница не остава с отворен панел
    window.addEventListener('pageshow', function (e) { if (e.persisted) toggle(false); });

    var selected = panel.querySelector('.partner-list .selected');
    if (selected) {
        var box = panel.querySelector('.partner-list');
        box.scrollTop = Math.max(0, selected.offsetTop - box.offsetTop - box.clientHeight / 2);
    }
}
