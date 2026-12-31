/**
 * Зарежда Euro-Office в страницата; „Запазване като“ създава нов файл в bgERP
 */
function euroofficeInit() {
    var holder = document.getElementById('eurooffice-holder');
    if (typeof DocsAPI === 'undefined') {
        filemanEditor.setState(true, false);
        holder.innerHTML = '<div id="eurooffice-error"></div>';
        holder.firstChild.textContent = holder.getAttribute('data-error');
        var link = document.createElement('a');
        link.href = holder.dataset.download;
        link.textContent = holder.dataset.downloadTitle;
        holder.firstChild.append(document.createElement('br'), link);
        return;
    }

    var cfg = JSON.parse(holder.getAttribute('data-config'));
    if (filemanEditor.dark && holder.dataset.darkToken) {
        cfg.editorConfig.customization.uiTheme = 'theme-dark';
        cfg.token = holder.dataset.darkToken;
    }
    holder.removeAttribute('data-dark-token');
    var saveAsUrl = holder.getAttribute('data-save-as');
    var readOnly = cfg.editorConfig.mode !== 'edit';
    var dirty = false;
    filemanEditor.setState(readOnly, dirty);
    cfg.events = {
        onInfo: function (event) {
            readOnly = event.data.mode !== 'edit';
            filemanEditor.setState(readOnly, dirty);
        },
        onDocumentStateChange: function (event) {
            dirty = event.data === true;
            filemanEditor.setState(readOnly, dirty);
        }
    };
    if (saveAsUrl) {
        cfg.events.onRequestSaveAs = euroofficeSaveAs(saveAsUrl, cfg.document.key);
    }
    if (holder.dataset.images && window.filemanPicker) {
        cfg.events.onRequestInsertImage = euroofficeImages(holder, cfg.document.key);
    }
    euroofficeWatch(holder, cfg);
    window.docEditor = new DocsAPI.DocEditor(holder.getAttribute('data-frame'), cfg);
}


/**
 * Отделна проверка на входа в bgERP за редакция и преглед. Кратко прекъсване не затваря документа.
 */
function euroofficeWatch(holder, cfg) {
    var last = Date.now(), busy = false, ended = false;
    var timeout = Number(holder.dataset.timeout) * 1000;
    var timer = setInterval(check, 25000);

    function end() {
        ended = true;
        clearInterval(timer);
        document.getElementById('eurooffice-saveas').style.display = 'none';
        if (window.docEditor) window.docEditor.destroyEditor();
        filemanEditor.setState(true, false);
        holder.innerHTML = '<div id="eurooffice-error"></div>';
        holder.firstChild.textContent = holder.dataset.ended;
        holder.removeAttribute('data-config');
    }

    function check() {
        if (ended) return;
        if (Date.now() - last >= timeout) return end();
        if (busy) return;
        busy = true;
        var body = new URLSearchParams();
        body.set('key', cfg.document.key);
        body.set('actor', cfg.editorConfig.user.id);
        var controller = new AbortController();
        var deadline = setTimeout(function () { controller.abort(); }, 12000);
        fetch(holder.dataset.check, {method: 'POST', credentials: 'same-origin', body: body, signal: controller.signal})
            .then(function (response) {
                if (response.redirected || response.status === 401 || response.status === 403) return {ok: false};
                if (!response.ok) return {};
                return response.json();
            })
            .then(function (result) {
                if (result.ok === false) return end();
                if (result.ok === true) last = Date.now();
            })
            .catch(function () { /* Повторен опит при следващата проверка. */ })
            .finally(function () {
                clearTimeout(deadline);
                busy = false;
            });
    }

    document.addEventListener('visibilitychange', function () { if (!document.hidden) check(); });
    window.addEventListener('pageshow', function (event) { if (event.persisted) check(); });
}


/**
 * „Изображение от хранилище“: изборът е в прозореца на bgERP, а редакторът получава подписан адрес
 */
function euroofficeImages(holder, key) {
    var command = 'add';

    function fail(message) {
        window.docEditor.showMessage(message || holder.dataset.imagesError);
    }

    // Името се подава и от сървъра (IMAGE_CALLBACK). Без върнато true прозорецът се затваря след избора.
    window.euroofficeImage = function (fh) {
        var body = new URLSearchParams();
        body.set('key', key);
        body.set('image', fh);
        body.set('c', command);
        fetch(holder.dataset.image, {method: 'POST', credentials: 'same-origin', body: body})
            .then(function (response) {
                return response.json();
            })
            .then(function (res) {
                if (!res.images) return fail(res.error);
                window.docEditor.insertImage(res);
            })
            .catch(function () { fail(); });
    };

    return function (event) {
        command = event.data && event.data.c || 'add';
        // След затваряне фокусът се връща в рамката на редактора, иначе Ctrl+S не стига до него
        filemanPicker.open(holder.querySelector('iframe') || holder, {
            filePicker: holder.dataset.images, fileCallback: 'euroofficeImage',
            dialogTitle: holder.dataset.imagesTitle, dialogClose: holder.dataset.imagesClose
        });
    };
}


/**
 * Обработвачът на „Запазване на копието като“: пита за име и изпраща адреса на копието към bgERP
 */
function euroofficeSaveAs(saveAsUrl, key) {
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
        body.append('key', key);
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
