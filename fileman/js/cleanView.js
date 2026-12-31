// „Назад“ връща на мястото, от което е отворен файлът. Между самите файлове води към документа.
document.addEventListener('click', function (e) {
    var back = e.target.closest && e.target.closest('.fileClean-back');
    if (!back || e.ctrlKey || e.metaKey || e.shiftKey || history.length < 2 || !document.referrer) return;
    var from = new URL(document.referrer);
    if (from.origin !== location.origin || /\/(fileman_|core_Users)|\/viewfile\//i.test(from.pathname)) return;
    e.preventDefault();
    history.back();
});
