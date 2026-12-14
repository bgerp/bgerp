/**
 * Зарежда Euro-Office в страницата; „Запазване като“ създава нов файл в bgERP
 */
function euroofficeInit() {
    var holder = document.getElementById('eurooffice-holder');
    if (typeof DocsAPI === 'undefined') {
        holder.innerHTML = '<div id="eurooffice-error"></div>';
        holder.firstChild.textContent = holder.getAttribute('data-error');
        return;
    }

    var cfg = JSON.parse(holder.getAttribute('data-config'));
    var saveAsUrl = holder.getAttribute('data-save-as');
    if (saveAsUrl) {
        cfg.events = {onRequestSaveAs: euroofficeSaveAs(saveAsUrl)};
    }

    window.docEditor = new DocsAPI.DocEditor(holder.getAttribute('data-frame'), cfg);
}


/**
 * Обработвачът на „Запазване на копието като“: пита за име и изпраща адреса на копието към bgERP
 */
function euroofficeSaveAs(saveAsUrl) {
    var dlg = document.getElementById('eurooffice-saveas');
    var input = dlg.querySelector('input');
    var ext = dlg.querySelector('.ext');
    var msg = dlg.querySelector('.msg');
    var ok = dlg.querySelector('.ok');
    var req = null;

    dlg.querySelector('.cancel').onclick = function () {
        dlg.style.display = 'none';
    };

    ok.onclick = function () {
        ok.disabled = true;
        var body = new URLSearchParams();
        body.append('url', req.url);
        body.append('name', input.value);
        body.append('ext', req.fileType);
        msg.textContent = dlg.getAttribute('data-saving');

        fetch(saveAsUrl, {method: 'POST', credentials: 'same-origin', body: body})
            .then(function (response) {
                return response.json();
            })
            .then(function (res) {
                if (!res.url) {
                    ok.disabled = false;
                    msg.textContent = res.error || 'Error';
                    return;
                }
                var link = document.createElement('a');
                link.href = res.url;
                link.target = '_blank';
                link.textContent = dlg.getAttribute('data-open');
                msg.textContent = dlg.getAttribute('data-saved') + ' ' + res.name + ' · ';
                msg.appendChild(link);
            })
            .catch(function (e) {
                ok.disabled = false;
                msg.textContent = String(e);
            });
    };

    return function (event) {
        req = event.data;
        input.value = (req.title || '').replace(/\.[^.]+$/, '');
        ext.textContent = '.' + req.fileType + ' ';
        msg.textContent = '';
        ok.disabled = false;
        dlg.style.display = 'flex';
        input.select();
    };
}
