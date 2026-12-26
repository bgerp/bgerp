// Използваме проверените данни за файла, а не разширението в надписа.
function filemanMediaKind(item) {
    if (item.preview) return 'auto';
    if (item.fh && item.playback?.src && ['audio', 'video'].includes(item.playback.kind)) return item.playback.kind;
    if (item.details && item.url) return 'files';
}

// Всяко срещане в маркирания откъс е отделен ред. Пазим маркерите и
// разделителите дословно, включително при две препратки към един файл.
function filemanRichtextFiles(field, from = field.selectionStart, to = field.selectionEnd, allowEmpty = false) {
    const form = field.form;
    let value = field.value;
    if (from === to && !allowEmpty) return;
    let start = from, end = to;
    const tag = /\[file=([a-z0-9]{4,32}(?:-[1-9][0-9]*)?)\]([^\[\]\r\n]*)\[\/file\]|\[img=#([^\[\]\r\n]+)\]/iy;
    const layout = /\[media=(auto|grid|stack|slider|gallery|audio|video|files)\]/iy;
    if (from !== to) {
        // Разширяваме само границите на избора. Проверката по-долу изисква
        // целият получен откъс да е съставен от валидни файлове и оформления.
        const edges = new RegExp(layout.source + '|\\[/media\\]|' + tag.source, 'ig');
        let opening, count = 0, first, last;
        for (const match of value.matchAll(edges)) {
            const left = match.index, right = left + match[0].length;
            if (left >= to && opening == null) break;
            if (match[1]) {
                opening = left;
            } else if (match[0].toLowerCase() === '[/media]') {
                if (opening != null && opening < to && right > from) {
                    start = Math.min(start, opening);
                    end = Math.max(end, right);
                }
                opening = null;
            } else if (right > from && left < to) {
                if (!count) first = left;
                count++;
                last = right;
            }
        }
        if (count > 1) {
            start = Math.min(start, first);
            end = Math.max(end, last);
        }
        const selected = value.slice(start, end).trim();
        if (!selected) return;
        start = value.indexOf(selected, start);
        end = start + selected.length;
    }
    const before = value.slice(0, start).toLowerCase();
    if (before.lastIndexOf('[media=') > before.lastIndexOf('[/media]')) return;
    // Курсорът може да е в средата на съществуващ маркер.
    if (from === to && /\[(?:img=|file=)[^\]]*$|\[file=[^\]]+\][^\[]*$/.test(before)) return;
    let prefix = '';
    const items = [], gaps = [];
    const space = /\s*/y;
    let block;
    let offset = start;
    while (offset < end) {
        layout.lastIndex = offset;
        const open = layout.exec(value);
        if (open) {
            if (block) return;
            block = {layout: open[1].toLowerCase()};
            space.lastIndex = layout.lastIndex;
            space.exec(value);
            offset = space.lastIndex;
        }
        tag.lastIndex = offset;
        const match = tag.exec(value);
        if (!match || tag.lastIndex > end) return;
        const [marker, fh, label, title] = match;
        items.push({marker, fh, title, name: title || label || fh, image: !!title, checked: true, block});
        offset = tag.lastIndex;
        if (block) {
            space.lastIndex = offset;
            space.exec(value);
            if (value.slice(space.lastIndex, space.lastIndex + 8).toLowerCase() === '[/media]') {
                block = null;
                offset = space.lastIndex + 8;
            }
        }
        if (offset === end) break;
        space.lastIndex = offset;
        gaps.push(space.exec(value)[0]);
        offset = space.lastIndex;
    }
    if (block || offset !== end) return;

    function valid() {
        return field.isConnected && field.form === form && !field.disabled && !field.readOnly &&
            !form?.inert && field.value === value;
    }

    function write(suffix = '') {
        const text = items.map(({marker, block}, index) => {
            const open = block && block !== items[index - 1]?.block ? '[media=' + block.layout + ']' : '';
            const close = block && block !== items[index + 1]?.block ? '[/media]' : '';
            return (index ? gaps[index - 1] : prefix) + open + marker + close;
        }).join('') + suffix;
        field.setRangeText(text, start, end, 'end');
        end = start + text.length;
        value = field.value;
        field.dispatchEvent(new Event('input', {bubbles: true}));
    }

    // Една и съща подредба за прегледа и записа. Смесеният избор създава
    // обичайните блокове по вид, без да обгръща или премества пропуснатите редове.
    function mediaGroups(chosen, layout) {
        const selected = new Set(chosen);
        if (!selected.size || selected.size !== chosen.length) return;
        const groups = [];
        let group;
        for (const item of items) {
            if (!selected.delete(item)) {
                group = null;
                continue;
            }
            const kind = filemanMediaKind(item);
            if (!item.checked || !kind) return;
            const mode = layout === 'mixed' ? kind : layout;
            if (mode === 'files') {
                if (!item.details || !item.url) return;
            } else if (mode !== 'none' && mode !== kind &&
                !(kind === 'auto' && ['grid', 'stack', 'separate', 'slider', 'gallery'].includes(mode))) return;
            if (group?.layout !== mode) {
                group = {layout: mode, items: []};
                groups.push(group);
            }
            group.items.push(item);
        }
        if (!selected.size) return groups;
    }

    return {
        items, valid, mediaGroups,
        select() { field.setSelectionRange(start, end); },
        position: () => ({start: end, end}),
        // Разделителите и непосочените файлове остават по местата си.
        canSlide(chosen) {
            const start = items.indexOf(chosen[0]);
            return chosen.length > 1 && start >= 0 && chosen.every((item, i) => items[start + i] === item);
        },
        format(chosen, layout) {
            if (!valid() || (['slider', 'gallery'].includes(layout) && !this.canSlide(chosen))) return false;
            const groups = mediaGroups(chosen, layout);
            if (!groups) return false;
            let suffix = '';
            for (const group of groups) {
                if (group.layout === 'separate') {
                    // Галерийната картинка е самостоятелна. Снимката от кофа се
                    // показва чрез собствен блок, без да се копира в галерията.
                    let index = items.indexOf(group.items[0]);
                    for (const item of group.items) {
                        item.block = item.title ? null : {layout: 'auto'};
                        if (!index && !prefix && start && value[start - 1] !== '\n') prefix = '\n';
                        if (index && !gaps[index - 1].includes('\n')) gaps[index - 1] = '\n';
                        if (index < gaps.length) {
                            if (!/\n[ \t]*\n/.test(gaps[index])) gaps[index] = '\n\n';
                        } else if (!/^\n[ \t]*\n/.test(value.slice(end))) {
                            suffix = value[end] === '\n' ? '\n' : '\n\n';
                        }
                        index++;
                    }
                } else {
                    const block = group.layout === 'none' ? null : {layout: group.layout};
                    for (const item of group.items) item.block = block;
                }
            }
            write(suffix);
            return true;
        },
        move(item, index) {
            const from = items.indexOf(item);
            if (!valid() || from < 0 || index < 0 || index >= items.length || index === from) return false;
            items.splice(from, 1);
            items.splice(index, 0, item);
            write();
            return true;
        },
        remove(chosen) {
            const removed = new Set(chosen);
            if (!valid() || !removed.size || items.filter(item => removed.has(item)).length !== removed.size) return false;
            for (let i = items.length - 1; i >= 0; i--) {
                if (!removed.has(items[i])) continue;
                items.splice(i, 1);
                gaps.splice(Math.max(0, i - 1), 1);
            }
            write();
            return true;
        },
        // Връзката към съществуваща картинка запазва групата и правата ѝ в галерията.
        appendImage(title) {
            if (!valid() || typeof title !== 'string' || !/^[^\[\]\r\n]{1,128}$/u.test(title)) return false;
            const gap = end && value[end - 1] !== '\n' ? '\n' : '';
            if (items.length) gaps.push(gap);
            else prefix = gap;
            items.push({marker: '[img=#' + title + ']', title, name: title, image: true, checked: true});
            write();
            return true;
        },
        // Вмъкването остава при стандартния callback на RichEdit. Използваме реалния
        // резултат от него, включително почистеното име и добавения разделител.
        append(insert, fh, data) {
            if (!valid()) return false;
            const selectedHere = field.selectionStart <= start && field.selectionEnd >= end &&
                value.slice(field.selectionStart, field.selectionEnd).trim() === value.slice(start, end);
            const position = this.position();
            const action = insert(position);
            if (!action) return false;
            const added = field.value.slice(end, position.end);
            const gap = added.match(/^\s*/)[0];
            const marker = added.slice(gap.length);
            tag.lastIndex = 0;
            const match = tag.exec(marker);
            if (!match || match[1] !== fh || match[0] !== marker ||
                field.value !== value.slice(0, end) + added + value.slice(end)) return action;
            if (items.length) gaps.push(gap);
            else prefix = gap;
            items.push({marker, fh, name: match[2] || fh, checked: true, ...data});
            end = position.end;
            value = field.value;
            if (selectedHere) field.setSelectionRange(end, end);
            return action;
        }
    };
}
