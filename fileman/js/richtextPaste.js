/**
 * Поставяне на таблици, връзки, файлове и картинки в ричтекст.
 *
 * @category  bgerp
 * @package   fileman
 * @author    Stefan Arsov <stefan.arsof@gmail.com> with Codex
 * @copyright 2006 - 2026 Experta EOOD
 * @license   GPL 3
 * @since     v 0.1
 */
function bindRichtextPaste(messages) {
    const uploads = new WeakMap();
    // При обновяване на формата по AJAX полетата и адресите за качване може да са нови.
    $(document).off('paste.filemanRichtext').on('paste.filemanRichtext', '.richEdit > textarea', function (event) {
        const data = event.originalEvent && event.originalEvent.clipboardData;
        if (!data || this !== document.activeElement || !this.isConnected || this.readOnly || this.disabled || event.isDefaultPrevented()) return;

        const text = data.getData('text/plain') || data.getData('text/tab-separated-values');
        const html = data.getData('text/html');
        const start = this.selectionStart, end = this.selectionEnd;
        // Excel може да подава едни и същи клетки и като снимка.
        if (text || /<table\b/i.test(html)) {
            // При много големи копирания запазваме обичайното поставяне като текст.
            if (text.length > 1024 * 1024 || (!text && html.length > 2 * 1024 * 1024)) return;
            const table = clipboardTable(text, html);
            const link = !table && clipboardLink(text, this.value, start, end);
            if (table || link) {
                event.preventDefault();
                insertBlock(this, start, end, table || link);
            }
            return;
        }

        const files = Array.from(data.files || []);
        if (!files.length && data.items) {
            for (const item of data.items) {
                const file = item.kind === 'file' && item.getAsFile();
                if (file) files.push(file);
            }
        }
        if (!files.length) return;
        const editor = this.closest('.richEdit');
        const fileButton = editor.querySelector('[data-paste-file]');
        const imageButton = editor.querySelector('[data-paste-image]');
        if (!fileButton && !imageButton) return;

        event.preventDefault();
        // Повторно поставяне на същото място продължава започнатата поредица.
        const pending = uploads.get(this);
        if (pending && pending.start === start && pending.end === end) {
            pending.files.push(...files);
            return;
        }
        const fileOptions = fileButton && readOptions(fileButton.dataset.pasteFile);
        const imageOptions = imageButton && readOptions(imageButton.dataset.pasteImage);
        pasteFiles(this, files, fileOptions, imageOptions);
    });

    function readOptions(json) {
        try {
            const options = JSON.parse(json);
            if (options.url && options.token) {
                const url = new URL(options.url, location.href);
                if (url.origin === location.origin && url.protocol === location.protocol) {
                    options.url = url.href;
                    return options;
                }
            }
            return {extensions: options.extensions};
        } catch (error) {
            return {};
        }
    }

    function clipboardTable(text, html) {
        const hasTable = /<table\b/i.test(html);
        if (!hasTable && !text.includes('\t')) return;

        let rows;
        if (text) {
            // Последният нов ред на Excel не е допълнителен ред от таблицата.
            const tsv = text.replace(/\r\n?/g, '\n').replace(/\n$/, '');
            rows = [[]];
            const cell = /"((?:[^"]|"")*)"(?=\t|\n|$)|[^\t\n]*/y;
            let cells = 0;
            for (let i = 0; i <= tsv.length; i++) {
                if (++cells > 50000) return;
                cell.lastIndex = i;
                const match = cell.exec(tsv);
                rows[rows.length - 1].push(match[1] === undefined ? match[0] : match[1].replace(/""/g, '"'));
                i = cell.lastIndex;
                if (tsv[i] === '\n') rows.push([]);
            }
        } else {
            // Шаблонът не зарежда ресурси от клипборда. Вземаме само текста на клетките.
            const template = document.createElement('template');
            template.innerHTML = html;
            const table = template.content.querySelector('table');
            if (!table) return;
            rows = Array.from(table.rows, row => Array.from(row.cells, cell => cell.textContent));
        }

        const width = rows.length && rows[0].length;
        if (width * rows.length < 2 || rows.some(row => row.length !== width)) return;
        if (!hasTable && (width < 2 || rows.every(row => !row[0].trim()))) return;
        if (width === 1 && !/<tr\b[^>]*>[\s\S]*<tr\b/i.test(html)) return;

        // Интервалът пази крайните празни клетки при trim('|') в type_Richtext.
        return rows.map(row => '|' + row.map(value =>
            value.replace(/[\t\r\n]+/g, ' ').replace(/\|/g, '`|`') || ' '
        ).join('|') + '|').join('\n');
    }

    function clipboardLink(text, value, start, end) {
        const url = text.trim();
        if (!/^(?:https?:\/\/|ftps?:\/\/|www\.)[^\s<>"'\[\]]+$/i.test(url)) return;
        try {
            if (!new URL(/^www\./i.test(url) ? 'http://' + url : url).hostname) return;
        } catch (error) {
            return;
        }

        // При поправка на готов маркер адресът трябва да остане обикновен текст.
        const before = value.slice(0, start);
        const tag = before.slice(before.lastIndexOf('['));
        if (/^\[[^\]\n]*$/.test(tag) || /^\[(?:link|code|html|img(?!=#))(?:=[^\]]*)?\]/i.test(tag)) return;
        return '[link=' + url + ']' + value.slice(start, end) + '[/link]';
    }

    function insertBlock(field, start, end, block) {
        const before = field.value.slice(0, start), after = field.value.slice(end);
        const prefix = /(?:^|\n)[ \t]*\n$/.test(before) ? '' : (/(?:^|\n)[ \t]*$/.test(before) ? '\n' : '\n\n');
        const suffix = /^\n[ \t]*\n/.test(after) ? '' : (/^[ \t]*\n/.test(after) ? '\n' : '\n\n');
        const text = prefix + block + suffix;
        const current = start === field.selectionStart && end === field.selectionEnd;
        // Запазваме възможността за Отмяна в браузърите, които поддържат insertText.
        if (!current || field !== document.activeElement || !document.execCommand || !document.execCommand('insertText', false, text)) {
            field.setRangeText(text, start, end, current ? 'end' : 'preserve');
            field.dispatchEvent(new Event('input', {bubbles: true}));
        }
        if (current) {
            const pos = start + prefix.length + block.length + (suffix + after).match(/^\n[ \t]*\n/)[0].length;
            field.setSelectionRange(pos, pos);
        }
    }

    async function pasteFiles(field, files, fileOptions, imageOptions) {
        let start = field.selectionStart, end = field.selectionEnd, previous = field.value;
        const pending = {start, end, files};
        uploads.set(field, pending);
        const status = document.createElement('div');
        status.setAttribute('role', 'status');
        field.closest('.richEdit').appendChild(status);
        const form = field.form;
        const markers = [], errors = [];
        const cancelled = () => !field.isConnected || field.readOnly || field.disabled || field.form !== form;

        // Ако междувременно се пише, пазим мястото на поставяне и новия текст.
        function trackPosition() {
            const value = field.value;
            if (!value.startsWith(previous.slice(0, end))) {
                if (value.endsWith(previous.slice(start))) {
                    start += value.length - previous.length;
                    end += value.length - previous.length;
                } else {
                    start = end = Math.min(start, field.selectionStart);
                }
            }
            pending.start = start;
            pending.end = end;
            previous = value;
        }

        function waitForUpload(event) {
            event.preventDefault();
            event.stopImmediatePropagation();
            status.textContent = messages.wait;
        }

        field.addEventListener('input', trackPosition);
        if (form) form.addEventListener('submit', waitForUpload, {capture: true});
        try {
            for (const file of files) {
                if (cancelled()) break;
                let name = file.name || 'clipboard';
                if (!name.includes('.') && /^image\/[a-z0-9]+$/i.test(file.type)) name += '.' + file.type.slice(6);
                const ext = name.includes('.') ? name.split('.').pop().toLowerCase() : '';
                const image = imageOptions && Array.isArray(imageOptions.extensions) && imageOptions.extensions.includes(ext);
                const options = image ? imageOptions : fileOptions;
                if (!options || !options.url) {
                    errors.push(name + ' — ' + messages.notAllowed);
                    continue;
                }
                if (options.maxSize && file.size > options.maxSize) {
                    errors.push(name + ' — ' + messages.tooLarge);
                    continue;
                }

                // image/jpeg включва и .jpe, а при запис кофата проверява буквалното разширение.
                if (image && ext === 'jpe' && options.extensions.includes('jpg')) name = name.slice(0, -3) + 'jpg';
                const label = messages.uploading + ' ' + name;
                status.textContent = label;
                try {
                    const client = filemanUploadClient(options.url, messages.error, options.token);
                    const sha256 = await sha256File(file);
                    if (cancelled()) break;
                    const server = await client.init({name, size: file.size, sha256});
                    const result = server.ok ? await client.send(file, server, progress => {
                        status.textContent = label + ' ' + Math.round(progress) + '%';
                    }, cancelled) : server;
                    if (cancelled()) break;
                    const id = image ? result.title : result.fh;
                    if (!result.ok || typeof id !== 'string' || !id || /[\[\]\r\n]/.test(id)) {
                        errors.push(name + ' — ' + (result.error || messages.error));
                    } else if (image) {
                        markers.push('[img=#' + result.title + ']');
                    } else {
                        const title = (result.fileName || name).replace(/\[/g, '(').replace(/\]/g, ')').replace(/[\r\n]/g, ' ');
                        markers.push('[file=' + result.fh + ']' + title + '[/file]');
                    }
                } catch (error) {
                    errors.push(name + ' — ' + messages.error);
                }
            }
        } finally {
            if (uploads.get(field) === pending) uploads.delete(field);
            field.removeEventListener('input', trackPosition);
            if (form) form.removeEventListener('submit', waitForUpload, {capture: true});
            if (errors.length) {
                status.className = 'red';
                status.textContent = errors.join(' · ');
            } else {
                status.remove();
            }
        }

        if (!cancelled() && markers.length) {
            trackPosition();
            insertBlock(field, start, end, markers.join('\n\n'));
        }
    }
}
