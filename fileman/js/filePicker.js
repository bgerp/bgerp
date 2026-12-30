// Мениджърът изпраща ack след потвърждение от същото поле или от списъка.
// В рамката няма произволен избор на функция в родителя.
(function () {
    if (window.filemanPicker) return;
    const embedded = window.efFrameDialog?.embedded;
    const host = embedded && window.frameElement.filemanPicker;

    function modernPage(doc) {
        return doc.body.classList.contains('modern-v2') || doc.documentElement.classList.contains('fm-modern');
    }

    // Задаваме фона преди showModal(). Рамката запазва размера си, докато получи палитрата.
    function prepareFrame(frame) {
        if (!modernPage(frame.ownerDocument)) return;
        frame.closest('dialog.ef-frame-dialog')?.classList.add('fm-picker');
        frame.style.visibility = 'hidden';
        // Показваме и отговор без filePicker.js (например изтекла сесия).
        frame.addEventListener('load', () => frame.style.removeProperty('visibility'), {once: true});
    }

    // Всяка от страниците в диалога е отделен документ, включително вложените източници.
    if (embedded) {
        const frame = window.frameElement;
        const parentDoc = frame.ownerDocument;
        if (modernPage(parentDoc)) {
            const root = document.documentElement;
            const theme = parentDoc.defaultView.getComputedStyle(parentDoc.body);
            root.classList.add('fm-modern');
            root.style.colorScheme = theme.colorScheme;
            root.classList.toggle('fm-dark', theme.colorScheme === 'dark');
            for (const key of ['surface', 'bg-soft', 'bg-muted', 'border', 'border-strong', 'heading', 'text', 'text-muted',
                'text-soft', 'accent-text', 'accent-soft', 'accent-strong', 'accent-dark', 'link', 'negative', 'error-bg']) {
                root.style.setProperty('--ui-' + key, theme.getPropertyValue('--ui-' + key));
            }
            frame.style.removeProperty('visibility');
        }
    }
    const queues = new WeakMap();
    const panels = new WeakMap();
    let settings;

    // Един изглед за обикновените прикачвания и смесените групи от RichEdit.
    // Тук остават само текущите задачи и имената на последно вмъкнатите файлове.
    function panelFor(owner) {
        if (panels.has(owner)) return panels.get(owner);
        const jobs = new Map(), results = [];
        let view, update, uploadingGroup, latest, lastValue;
        const editor = owner.tagName === 'TEXTAREA';
        const form = owner.form;
        function attached(item) {
            return !editor || item.marker && owner.value.includes(item.marker);
        }
        function detach(item) {
            if (!editor || !view?.valid() || owner.form !== form || !results.includes(item) || !attached(item)) return false;
            // Една и съща препратка може да има различни надписи в текста.
            const ref = item.marker.slice(0, item.marker.indexOf(']') + 1);
            if (owner.value.indexOf(ref) !== owner.value.lastIndexOf(ref)) return false;
            if (!window.filemanUploadCenter?.detach?.(owner, item.key)) {
                filemanRemoveMarker(owner, item.marker, item.inserted);
            }
            if (attached(item)) return false;
            forget(item.marker);
            return true;
        }

        function forget(marker) {
            const item = results.find(result => result.marker === marker);
            if (!item || attached(item)) return;
            const shift = owner.value.length - lastValue.length;
            for (const other of results) if (other.start > item.start) other.start += shift;
            results.splice(results.indexOf(item), 1);
            latest = null;
            lastValue = owner.value;
            update?.();
        }
        const panel = {
            forget,
            changed(job, state, detail) {
                if (state === 'removed') jobs.delete(job);
                else jobs.set(job, {state, detail});
                if (!jobs.size) uploadingGroup = null;
                update?.();
                if (view?.valid()) view.changed(job, state, detail);
            },
            uploaded(job, result, action, inserted) {
                const item = {fh: result.fh, fileName: result.storedName || result.fileName || job?.data.name,
                    size: job?.data.size, url: result.url};
                if (editor) {
                    item.marker = inserted?.text.trim() ||
                        (result.title ? '[img=#' + result.title + ']' : filemanAttachmentMarker(owner, result.fh));
                    if (item.marker) {
                        if (inserted) item.start = inserted.start + inserted.text.indexOf(item.marker);
                        item.key = job?.data.key;
                        item.inserted = inserted;
                        item.detach = () => detach(item);
                    }
                    lastValue = owner.value;
                    latest = null;
                }
                results.push(item);
                if (view?.valid()) view.uploaded(item, action);
            },
            watch(fn) {
                update = fn;
                update();
                return () => { if (update === fn) update = null; };
            },
            connect(next) {
                view = next;
                for (const [job, row] of jobs) next.changed(job, row.state, row.detail);
                if (!next.group) {
                    for (const item of results) if (attached(item)) next.uploaded(item);
                }
                return () => { if (view === next) view = null; };
            },
            // Поставените файлове споделят позиция, която се мести при писане.
            // Ако между два от тях добавим готов файл, следващият идва след него.
            pastePositions(start, end) {
                const positions = new Set();
                for (const job of jobs.keys()) {
                    const pos = job.context?.position?.();
                    if (pos && pos.start === start && pos.end === end) positions.add(pos);
                }
                return positions;
            },
            selected() {
                if (jobs.size) return uploadingGroup?.valid() ? uploadingGroup : null;
                // Поставените от клипборда файлове имат отделни действия за махане.
                if (owner.selectionStart === owner.selectionEnd && this.recentGroup()) return;
                return window.filemanRichtextFiles?.(owner, owner.selectionStart, owner.selectionEnd, true);
            },
            // Повторено име или маркер извън качената група никога не е цел за заместване.
            recentGroup() {
                if (!editor || jobs.size || !results.length || owner.value !== lastValue) return;
                if (latest?.valid()) return latest;
                const last = results[results.length - 1];
                if (results.some(item => item.start == null || !owner.value.startsWith(item.marker, item.start))) return;
                const group = filemanRichtextFiles(owner, results[0].start, last.start + last.marker.length);
                if (group?.items.length !== results.length ||
                    !group.items.every((item, index) => item.marker === results[index].marker)) return;
                latest = group;
                return group;
            },
            start(group) {
                if (jobs.size) return;
                results.length = 0;
                latest = lastValue = null;
                uploadingGroup = group;
            },
            get pending() { return jobs.size > 0; },
            get active() {
                for (const {state} of jobs.values()) {
                    if (!['complete', 'expired', 'error', 'mismatch', 'select', 'interrupted'].includes(state)) return true;
                }
                return false;
            },
            get completed() { return results.some(attached); },
            get handles() { return results.filter(attached).map(item => item.fh); }
        };
        panels.set(owner, panel);
        return panel;
    }

    function fieldFor(win, callback) {
        const input = /^(?:placeFile_)?setInputFile(.+)$/.exec(callback);
        if (input) return win.document.getElementById(input[1] + '_id');
        const editor = /^place(?:File|Img)_(.+)$/.exec(callback);
        if (editor) return win.document.getElementById(editor[1]);
    }

    function bind(win, callback, status) {
        const handler = win[callback];
        const field = fieldFor(win, callback);
        const form = field?.form;
        let count = 0;
        function valid() {
            try {
                if (status && !status.closest('dialog[open]')) return false;
                if (win.closed || typeof handler !== 'function' || win[callback] !== handler) return false;
                return field === undefined || !!field && field.isConnected && field.form === form &&
                    !field.disabled && !field.readOnly && !form?.inert && fieldFor(win, callback) === field;
            } catch (error) {
                return false;
            }
        }
        function attach(fh, name, position) {
            if (!valid() || typeof fh !== 'string' || !/^[a-z0-9]{1,64}$/i.test(fh) ||
                typeof name !== 'string' || !name) return false;
            try {
                const keep = (position ? handler.call(win, fh, name, position) : handler.call(win, fh, name)) === true;
                if (status) {
                    status.title = name;
                    status.textContent = (name.length > 38 ? name.slice(0, 35) + '…' : name) + ' ✓ (' + (++count) + ')';
                }
                return keep ? 'keep' : 'close';
            } catch (error) {
                return false;
            }
        }
        return {callback, field, valid, attach};
    }

    function target(callback) {
        if (embedded) return host && host.callback === callback ? host : null;
        try {
            if (window.opener && !window.opener.closed) return bind(window.opener, callback);
        } catch (error) {
            // Отварящият прозорец вече е на друг адрес.
        }
        return null;
    }

    function close() {
        if (embedded) efFrameDialog.send('close');
        else window.close();
    }

    function select(choice) {
        const {fileCallback, fileHandle, fileName} = choice.dataset;
        const result = target(fileCallback)?.attach(fileHandle, fileName);
        if (result === 'close') close();
        return !!result;
    }

    // „В текста“ и „Последни“ използват еднакви данни за текущата версия.
    async function fetchFileInfo(url, refs, apply, signal) {
        for (let i = 0; i < refs.length; i += 32) {
            const batch = refs.slice(i, i + 32);
            let info;
            try {
                const res = await fetch(url, {method: 'POST', mode: 'same-origin', redirect: 'error',
                    headers: {'Content-Type': 'application/json'}, body: JSON.stringify(batch), signal});
                if (!res.ok) return;
                info = await res.json();
            } catch (error) {
                // Надписите и командите остават достъпни и при прекъснала връзка.
                return;
            }
            if (!Array.isArray(info) || signal?.aborted) return;
            for (const [j, ref] of batch.entries()) {
                if (apply(ref, info[j], i + j) === false) return;
            }
        }
        return true;
    }

    // Само изрично обозначен бутон може да качва без поле. Липсващо поле е null.
    function uploadOnly(button, field) {
        return field === undefined && button.dataset.fileUploadOnly === '1';
    }

    // Не пазим URL, сесийни данни или имена на файлове в историята.
    function fieldKey(button) {
        const {fileScope, fileCallback} = button.dataset;
        if (!fileScope) return null;
        const field = fieldFor(window, fileCallback);
        if (uploadOnly(button, field)) return JSON.stringify([fileScope, location.pathname, 'upload', fileCallback]);
        if (!field) return null;
        return JSON.stringify([fileScope, location.pathname, Array.from(document.forms).indexOf(field.form),
            field.name || field.id, field.type]);
    }

    // Преди pushState на диалога запазваме връзката с полето и в записа на самата форма.
    function uploadPage(key, button) {
        if (!key || !button.dataset.fileUpload) return;
        const pages = history.state?.filemanUploadPages || {};
        if (pages[key]) return pages[key];
        const page = filemanUploadKey();
        try {
            history.replaceState({...history.state, filemanUploadPages: {...pages, [key]: page}}, '');
        } catch (e) {
            // Опашката в паметта продължава да работи и при забранена история.
        }
        return page;
    }

    function queueFor(button, page, onlyPage = false) {
        const {fileCallback, fileScope, fileUpload} = button.dataset;
        if (!settings || !page || !fileUpload || !fileScope?.startsWith(settings.owner + '-')) return;
        const target = bind(window, fileCallback);
        const {field} = target;
        const standalone = uploadOnly(button, field);
        const owner = standalone ? button : field;
        if (!owner || !target.valid()) return;
        const bucket = Number(fileScope.slice(settings.owner.length + 1));
        if (!Number.isInteger(bucket) || bucket <= 0) return;
        const current = queues.get(owner);
        if (current && !current.idle()) {
            if (current.page === page && current.valid()) return current;
            return;
        }
        // Списъкът не бива да потвърждава чакащи прикачвания от други форми в същата кофа.
        const options = {...settings, page, onlyPage: onlyPage || standalone, bucket, url: fileUpload,
            uploadOnly: standalone, multiple: standalone || fileCallback.startsWith('placeFile_')};
        const queue = filemanPickerUploads(target, options, panelFor(owner));
        queues.set(owner, queue);
        return queue;
    }

    function configure(options) {
        if (settings || embedded) return;
        settings = options;
        function recover() {
            const pages = history.state?.filemanUploadPages;
            if (!pages) return;
            const buttons = Array.from(document.querySelectorAll('[data-file-upload]'));
            for (const [key, page] of Object.entries(pages)) {
                if (history.state?.efDialog && history.state.filemanPicker === key) continue;
                const matched = buttons.filter(button => fieldKey(button) === key);
                if (matched.length === 1) queueFor(matched[0], page, true);
            }
        }
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', recover);
        else recover();
    }

    function prepare(button, field, selection) {
        if (!button?.dataset.fileResume || !settings || !window.efFrameDialog ||
            fieldFor(window, button.dataset.fileCallback) !== field || !bind(window, button.dataset.fileCallback).valid()) return false;
        // Резервираме идентификаторите в историята на редактора преди pushState на диалога.
        selection.reserve();
        return open(button, button.dataset, false, selection);
    }

    // Редактор само с галерия и избор на заглавие запазват формата за група и стил.
    function openGallery(field, data) {
        if (!data?.galleryAdd) return false;
        const callback = 'placeImg_' + field.id;
        let value = field.value, start = field.selectionStart, end = field.selectionEnd;
        const url = new URL(data.galleryAdd, document.baseURI);
        url.searchParams.set('selText', value.slice(start, end));
        return window.efFrameDialog?.open(url, {
            title: data.dialogTitle, closeLabel: data.dialogClose, returnFocus: field,
            onFrame(frame, status, saveState, setCloseLabel) {
                prepareFrame(frame);
                const picker = frame.filemanPicker = bind(window, callback, status);
                picker.picture = {
                    insert(name, title, saved) {
                        if (name !== callback || !picker.valid() || picker.field !== field || field.value !== value) return false;
                        field.setSelectionRange(start, end);
                        if (!window[callback](title)) return false;
                        value = field.value;
                        start = field.selectionStart;
                        end = field.selectionEnd;
                        field.dispatchEvent(new Event('input', {bubbles:true}));
                        if (saved) status.nextElementSibling.click();
                        else setCloseLabel(data.dialogDone);
                        return true;
                    }
                };
            }
        });
    }

    // При празен избор започваме нова група на курсора, независимо от предишните качвания.
    function openMedia(field, source) {
        if (!field || field.disabled || field.readOnly || field.form?.inert) return true;
        const button = field.closest('.richEdit')?.querySelector('[data-paste-file]');
        if (!settings?.media || !button?.dataset.fileResume ||
            fieldFor(window, button.dataset.fileCallback) !== field) return openGallery(field, source?.dataset);
        if (panels.get(field)?.pending) return open(button);
        const empty = field.selectionStart === field.selectionEnd;
        const group = filemanRichtextFiles(field, field.selectionStart, field.selectionEnd, empty);
        if (!group) return openGallery(field, source?.dataset);
        return open(button, button.dataset, false, null, {group, picture:empty && source?.dataset});
    }

    // Индикаторът сочи само към еднозначни срещания в активния редактор.
    // Дори след подреждане работим в реда на текста, без да включваме чужди файлове.
    function openRecent(field, markers) {
        const button = field.closest('.richEdit')?.querySelector('[data-file-picker]');
        if (!button?.dataset.fileResume || !settings?.media || !markers.length ||
            fieldFor(window, button.dataset.fileCallback) !== field || panels.get(field)?.pending) return false;
        const refs = new Set(markers);
        let start = field.value.length, end = 0;
        for (const marker of refs) {
            if (!marker) return false;
            const index = field.value.indexOf(marker);
            if (index < 0 || index !== field.value.lastIndexOf(marker)) return false;
            start = Math.min(start, index);
            end = Math.max(end, index + marker.length);
        }
        const group = filemanRichtextFiles(field, start, end);
        if (!group?.valid()) return false;
        // Каченият файл може вече да е оформен заедно със снимки от „Последни“.
        const blocks = new Set(group.items.filter(item => refs.has(item.marker) && item.block).map(item => item.block));
        if (group.items.some(item => !refs.has(item.marker) && !blocks.has(item.block))) return false;
        return open(button, button.dataset, false, null, {group, recent:true});
    }

    function open(button, data = button.dataset, restore = false, selection, shortcut) {
        const picture = shortcut?.picture;
        const {filePicker, fileCallback, dialogClose, dialogHide, dialogDone} = data;
        const dialogTitle = picture?.dialogTitle || data.dialogTitle;
        const field = fieldFor(window, fileCallback);
        if (field === null || field?.disabled || field?.readOnly) return;
        const key = data.fileResume && fieldKey(button);
        const page = uploadPage(key, button);
        const editor = field?.tagName === 'TEXTAREA';
        const panel = page && panelFor(field || button);
        if (!editor) panel?.start();
        const group = shortcut?.group || (editor && !restore && !selection ? panel?.selected() : null);
        // Формата за качване остава монтирана при смяна на източника.
        const upload = restore || selection || shortcut?.files || group || panel?.pending || page && settings;
        if (group?.items.length && !panel?.pending) group.select();
        if (window.efFrameDialog?.open(upload ? data.fileResume : filePicker, {
            title: dialogTitle, closeLabel: dialogClose, restore,
            returnFocus: editor ? field : button,
            onFrame(frame, status, saveState, setCloseLabel) {
                prepareFrame(frame);
                // При добавяне в CMS галерията полето за изображение има собствен избор.
                // Докато той е отворен, оставяме само неговата лента за затваряне.
                if (host?.picture) {
                    const bar = host.picture.bar || window.frameElement.closest('dialog').querySelector('.ef-frame-dialog-bar');
                    bar.style.display = 'none';
                    const restoreBar = () => {
                        bar.style.removeProperty('display');
                        window.removeEventListener('pagehide', restoreBar);
                    };
                    status.closest('dialog').addEventListener('close', restoreBar, {once:true});
                    window.addEventListener('pagehide', restoreBar);
                }
                const picker = frame.filemanPicker = bind(window, fileCallback, status);
                const {attach} = picker;
                picker.files = selection?.files || [];
                picker.initialFiles = shortcut?.files;
                picker.hasSelection = !!group?.items.length;
                let chosen = false, started = panel?.pending, media;
                picker.refresh = () => {
                    const done = !picker.files.length && !panel?.pending &&
                        (group ? group.valid() && group.items.length : chosen || panel?.completed);
                    if (group || !done && !panel?.pending) status.textContent = '';
                    picker.syncRecent?.();
                    setCloseLabel(panel?.active ? dialogHide : done ? dialogDone : dialogClose);
                    media?.refresh(done && picker.valid() ? group || panel.recentGroup() : null);
                };
                if (panel) {
                    const unwatch = panel.watch(picker.refresh);
                    status.closest('dialog').addEventListener('close', unwatch, {once: true});
                }
                if (editor && panel) {
                    // Списъкът се зарежда отново при търсене и смяна на страница.
                    // Източник за отметките е текущата група в редактора.
                    picker.watchRecent = refresh => {
                        const sync = () => refresh(new Set(group ? group.items.map(item => item.fh) : panel.handles));
                        picker.syncRecent = sync;
                        sync();
                        return () => { if (picker.syncRecent === sync) picker.syncRecent = null; };
                    };
                    picker.deletion = items => {
                        const action = window.filemanUploadCenter?.deletion?.(field, items.map(item => item.marker));
                        if (!action) return;
                        const current = () => picker.valid() && !panel.pending && (!group || group.valid());
                        return {
                            label:action.label, expires:action.expires,
                            async run() {
                                const bar = status.parentElement;
                                bar.inert = true;
                                try {
                                    return await action.run(current, (index, remove) => {
                                        const item = items[index];
                                        // Редактираме същата група, за да останат валидни
                                        // прегледът, оформлението и следващите команди.
                                        if (group) group.remove([item]);
                                        else if (picker.valid() && field.value.indexOf(item.marker) === field.value.lastIndexOf(item.marker)) remove();
                                        panel.forget(item.marker);
                                    });
                                } finally {
                                    bar.inert = false;
                                }
                            }
                        };
                    };
                }
                if (picture) {
                    picker.picture = {
                        bar: status.parentElement, gallery: picture.galleryPicker, label: picture.galleryLabel,
                        upload: data.fileResume, back: picture.uploadLabel,
                        insert(callback, title) {
                            if (callback !== 'placeImg_' + field.id || !picker.valid()) return false;
                            return choose(() => group.appendImage(title));
                        }
                    };
                }
                // Качванията на същото поле трябва да знаят за избора от „Последни“ и „От URL“.
                picker.attach = (fh, name) => choose(() => {
                    if (group) return group.append(pos => attach(fh, name, pos), fh);
                    if (!editor || !panel) {
                        const action = attach(fh, name);
                        if (action === 'keep') panel?.uploaded(null, {fh, fileName:name}, action);
                        return action;
                    }
                    // При поставяне от клипборда местните файлове имат своя опашка.
                    // Включваме и готовите препратки в същата група по реда на запис.
                    const {selectionStart:start, selectionEnd:end} = field;
                    const position = {start, end};
                    const positions = panel.pastePositions(start, end);
                    const action = attach(fh, name, position);
                    if (action) {
                        for (const pos of positions) pos.start = pos.end = position.end;
                        if (!started) {
                            started = true;
                            panel.start();
                            picker.clear?.();
                        }
                        panel.uploaded(null, {fh, fileName:name}, action,
                            {start, text:field.value.slice(start, position.end), length:field.value.length});
                    }
                    return action;
                });
                function choose(insert) {
                    const queue = picker.field && queues.get(picker.field);
                    const action = queue ? queue.choose(insert, group && group.position()) : insert();
                    if (action) {
                        chosen = true;
                        if (picker.updateList) picker.updateList();
                        else if (picture) frame.contentWindow.location.replace(data.fileResume);
                    }
                    picker.refresh();
                    return action;
                }
                picker.page = page || frame.name;
                if (page && settings) picker.connect = (owner, bucket, view) => {
                    if (!picker.valid() || owner !== settings?.owner || data.fileScope !== owner + '-' + bucket) return;
                    const queue = queueFor(button, page);
                    if (!queue) return;
                    const next = {...view, valid: picker.valid, attach, group};
                    picker.updateList = view.updateList;
                    picker.clear = view.clear;
                    const manager = queue.connect(next);
                    const disconnect = panel.connect(next);
                    if (editor && settings.media) {
                        media = filemanRichtextMedia(frame, status, settings.media, picker.valid, !!shortcut && !shortcut.recent);
                        if (!picture) shortcut = null;
                    }
                    return {
                        ready: manager.ready,
                        recentGroup: editor && !group && (() => panel.recentGroup()),
                        group: group && {
                            items: group.items,
                            valid: () => picker.valid() && group.valid(),
                            move: (item, index) => picker.valid() && group.move(item, index),
                            remove: items => picker.valid() && group.remove(items)
                        },
                        describe: selection?.describe,
                        add(files, copy) {
                            if (!picker.valid() || group && !group.valid()) return false;
                            if (!started || group && !panel.pending) {
                                panel.start(group);
                                if (!group) view.clear();
                            }
                            started = true;
                            if (selection) return selection.start(files);
                            return manager.add(files, copy);
                        },
                        disconnect() {
                            picker.updateList = picker.clear = null;
                            media?.dispose();
                            media = null;
                            disconnect();
                            manager.disconnect();
                        }
                    };
                };
                picker.chosen = new Set();
                picker.pending = active => {
                    if (key) saveState({filemanPicker: active ? key : null});
                };
            }
        })) return true;

        if (selection || shortcut) return false;
        if (restore) return;
        try { sessionStorage.removeItem('disabledRowArr'); } catch (error) {}
        const size = matchMedia('(max-width: 700px)').matches ? '' : 'width=400,height=530,';
        openWindow(filePicker, editor ? fileCallback : 'addFileDialog', size + 'resizable=yes,scrollbars=yes');
    }

    // При затворен диалог редакторът може вече да няма фокус. Променяме само
    // запомненото място и оставяме потребителя да работи в текущото поле.
    function insertFile(field, fh, name, position) {
        const marker = '[file=' + fh + ']' + name.replace(/[\[\]\r\n]/g, ' ') + '[/file]';
        if (position) {
            const {start, end} = position;
            const prefix = start && field.value[start - 1] !== '\n' ? '\n' : '';
            const advance = field.selectionStart === start && (field.selectionEnd === end || start === end);
            field.setRangeText(prefix + marker, start, end, advance ? 'end' : 'preserve');
            position.start = position.end = start + prefix.length + marker.length;
        } else {
            rp(marker, field, 1);
        }
        field.dispatchEvent(new Event('input', {bubbles: true}));
    }

    // Старите прозорци използват своя callback. Във вградената галерия изборът
    // може да достигне само до редактора, отворил този диалог.
    function selectImage(callback, title, saved = false) {
        if (embedded) return !!host?.picture?.insert(callback, title, saved);
        const opener = window.opener;
        if (!opener || opener.closed || !/^placeImg_\w+$/.test(callback) || typeof opener[callback] !== 'function') return false;
        const accepted = opener[callback](title) === true;
        // След „Добави“ диалогът приключва, а от списъка може да се избира многократно.
        if (saved ? accepted : !accepted) window.close();
        else window.focus();
        return accepted;
    }

    // Формата, изборът и опашката остават над източника. Отваряме страниците
    // при първа употреба и пазим търсенето и попълнените полета до затваряне.
    function sources() {
        const tabs = document.querySelector('.filemanUpload > .tab-row');
        const box = document.querySelector('#uploadform .uploadBox');
        if (!tabs || !box || !host || host.source) return;
        const links = [...tabs.querySelectorAll('a.tab-title[href]')];
        if (!links.some(link => link.classList.contains('fileman_Upload'))) return;
        const bar = document.createElement('div');
        bar.className = 'fm-source-tabs';
        box.before(bar);
        const page = box.closest('.tab-page');
        const frames = new Map();
        function show(button, link) {
            for (const option of bar.children) option.setAttribute('aria-pressed', String(option === button));
            const local = link.classList.contains('fileman_Upload');
            page.classList.toggle('fm-other-source', !local);
            for (const [option, frame] of frames) frame.hidden = option !== button;
            if (local || frames.has(button)) return;
            const frame = document.createElement('iframe');
            frame.className = 'ef-dialog-frame fm-source-frame';
            prepareFrame(frame);
            frame.title = link.textContent;
            frame.name = window.name + '-source-' + frames.size;
            frame.filemanPicker = {source:true, callback:host.callback, attach:host.attach,
                chosen:host.chosen, watchRecent:host.watchRecent, picture:host.picture};
            frame.src = link.href;
            frames.set(button, frame);
            page.append(frame);
        }
        for (const link of links) {
            if (link.origin !== location.origin) continue;
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = link.textContent;
            button.setAttribute('aria-pressed', String(link.classList.contains('fileman_Upload')));
            button.onclick = () => show(button, link);
            bar.append(button);
        }
        tabs.remove();
        if (bar.childElementCount < 2) bar.remove();
        window.addEventListener('message', event => {
            if (event.origin !== location.origin || event.data?.action !== 'close') return;
            for (const frame of frames.values()) {
                if (!frame.hidden && event.source === frame.contentWindow && event.data.dialog === frame.name) close();
            }
        });
    }

    window.filemanPicker = {open, openMedia, openRecent, sources, prepare, panelFor, target, close, select, selectImage, embedded, host, configure, insertFile, fetchFileInfo};

    // Само бутоните на файловите полета. Делегирането обхваща и обновени по AJAX форми.
    const dropSelector = '[data-file-drop][data-file-picker]';
    function acceptsFiles(button) {
        return !button.matches(':disabled, [readonly], [aria-disabled="true"]') &&
            !button.closest('[inert]') && bind(window, button.dataset.fileCallback).valid();
    }

    document.addEventListener('dragover', event => {
        const button = event.target.closest?.(dropSelector);
        if (!button || event.defaultPrevented || !event.dataTransfer?.types.includes('Files')) return;
        event.preventDefault();
        const allowed = acceptsFiles(button);
        event.dataTransfer.dropEffect = allowed ? 'copy' : 'none';
        button.classList.toggle('fm-drag-over', allowed);
    });
    document.addEventListener('dragleave', event => {
        event.target.closest?.(dropSelector)?.classList.remove('fm-drag-over');
    });
    for (const type of ['paste', 'drop']) {
        document.addEventListener(type, event => {
            const target = event.target === document ? document.activeElement : event.target;
            let button = target?.closest?.(dropSelector);
            // При фокус в текстово поле поставянето остава в него.
            if (type === 'paste' && (button || target === document.body)) {
                button = document.querySelector(dropSelector + ':hover') || button;
            }
            if (!button) return;
            button.classList.remove('fm-drag-over');
            if (event.defaultPrevented) return;
            const data = event.clipboardData || event.dataTransfer;
            if (!data) return;
            // DataTransfer е достъпен само по време на събитието.
            const files = data.files?.length ? Array.from(data.files) :
                Array.from(data.items || [], item => item.getAsFile()).filter(Boolean);
            if (!files.length) return;
            event.preventDefault();
            if (acceptsFiles(button)) open(button, button.dataset, false, null, {files});
        });
    }

    document.addEventListener('click', event => {
        const button = event.target.closest('[data-file-picker]');
        if (!button || event.defaultPrevented) return;
        event.preventDefault();
        open(button);
    });
    document.addEventListener('keydown', event => {
        if (event.key !== 'Enter' && event.key !== ' ') return;
        const button = event.target.closest('a.rtbutton[data-file-picker], a.rtbutton[data-gallery-picker]');
        if (button) {
            event.preventDefault();
            button.click();
        }
    });

    if (embedded) {
        // Търсенето и вземането от URL са GET форми. Не добавяме техни стъпки
        // между диалога и незаписания документ при натискане на „Назад“.
        document.addEventListener('submit', event => {
            const form = event.target;
            if (event.defaultPrevented || form.method !== 'get' || form.target || !form.closest('.filemanUpload')) return;
            const url = new URL(form.action, document.baseURI);
            if (url.origin !== location.origin) return;
            const data = new FormData(form);
            if (event.submitter?.name) data.append(event.submitter.name, event.submitter.value);
            event.preventDefault();
            url.search = new URLSearchParams(data);
            location.replace(url.href);
        });
    }

    // Общият диалог и CMS запазват собствените си раздели и ползват една и съща рамка.
    function pictureTab(picture) {
        const gallery = document.querySelector('.cssGallery .tab');
        const tab = gallery || document.querySelector('.filemanUpload .tab');
        if (!tab || !picture.gallery) return;
        const source = document.createElement('div');
        source.className = 'tab';
        const link = document.createElement('a');
        link.className = 'tab-title ' + (gallery ? 'fileman_Upload' : 'galleryGallery');
        link.href = gallery ? picture.upload : picture.gallery;
        link.textContent = gallery ? picture.back : picture.label;
        source.append(link);
        if (gallery) tab.before(source);
        else tab.parentNode.append(source);
    }

    function ready() {
        if (host?.source) document.documentElement.classList.add('fm-source-page');
        else if (host?.picture) pictureTab(host.picture);
        const blank = document.querySelector('form.fm-blank');
        if (blank) {
            const submit = blank.querySelector('button[type=submit]');
            const sync = () => { submit.disabled = !blank.querySelector('input[name=blankFormat]:checked'); };
            blank.addEventListener('change', sync);
            blank.addEventListener('submit', () => { submit.disabled = true; });
            window.addEventListener('pageshow', sync);
            sync();
        }
        const result = document.querySelector('.fileman-url-result[data-file-handle]');
        if (result) select(result);
        if (embedded || !history.state?.efDialog || !history.state.filemanPicker) return;
        const buttons = Array.from(document.querySelectorAll('[data-file-resume]'))
            .filter(button => fieldKey(button) === history.state.filemanPicker);
        if (buttons.length === 1) open(buttons[0], buttons[0].dataset, true);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready);
    else ready();
}());
