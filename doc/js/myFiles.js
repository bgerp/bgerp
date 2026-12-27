// „Моите файлове“ се обновява и когато диалогът вече е затворен.
// Не презареждаме страницата с останалите качвания и отворените панели.
(function () {
    let timer, loading = false, pending = false, retry;

    function schedule() {
        pending = true;
        if (!loading && !timer) timer = setTimeout(refresh, 400);
        return true;
    }

    async function refresh() {
        timer = null;
        const list = document.querySelector('.listBlock.doc_Files');
        const rows = list?.querySelector('.listRows');
        if (!rows) return;
        pending = false;
        loading = true;
        try {
            // Филтрите и номерът на страницата остават в URL. Служебните флагове
            // се подават отделно, за да не попаднат във връзките на странирането.
            const response = await fetch(location.href, {
                method: 'POST', mode: 'same-origin', redirect: 'error',
                body: new URLSearchParams({ajax_mode: '1', refreshMyFiles: '1'})
            });
            if (!response.ok) throw Error();
            const {table, pager} = await response.json();
            const template = document.createElement('template');
            template.innerHTML = table;
            const next = template.content.querySelector('.listRows');
            if (!next || typeof pager !== 'string') throw Error();
            if (!rows.isConnected) return;
            rows.replaceWith(next);
            for (const bar of list.querySelectorAll('.top-pager, .bottom-pager')) bar.innerHTML = pager;
            retry?.remove();
            retry = null;
            if (next.querySelector('.ajaxContext')) getContextMenuFromAjax();
            smartCenter();
            scrollLongListTable();
        } catch (error) {
            // Качването е успешно дори ако списъкът временно не е достъпен.
            const button = document.querySelector('[data-file-refresh]');
            if (button && !retry) {
                retry = document.createElement('button');
                retry.type = 'button';
                retry.textContent = button.dataset.fileRefresh;
                retry.addEventListener('click', schedule);
                rows.before(retry);
            }
        } finally {
            loading = false;
            if (pending) schedule();
        }
    }

    window.myFiles_placeFile_ = schedule;
}());
