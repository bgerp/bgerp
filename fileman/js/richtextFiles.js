// Всяко срещане в маркирания откъс е отделен ред. Пазим маркерите и
// разделителите дословно, включително при две препратки към един файл.
function filemanRichtextFiles(field) {
    const form = field.form;
    let value = field.value;
    const selected = value.slice(field.selectionStart, field.selectionEnd).trim();
    if (!selected) return;
    const start = value.indexOf(selected, field.selectionStart);
    let end = start + selected.length;
    let prefix = '';
    const items = [], gaps = [];
    // Само цели маркери от RichEdit. При смесен текст и вложено форматиране остава обичайният избор.
    const tag = /\[file=([a-z0-9]{4,32}(?:-[1-9][0-9]*)?)\]([^\[\]\r\n]*)\[\/file\]|\[img=#([^\[\]\r\n]+)\]/iy;
    const space = /\s*/y;
    let offset = start;
    while (offset < end) {
        tag.lastIndex = offset;
        const match = tag.exec(value);
        if (!match || tag.lastIndex > end) return;
        const [marker, fh, label, title] = match;
        items.push({marker, fh, title, name: title || label || fh, image: !!title, checked: true});
        offset = tag.lastIndex;
        if (offset === end) break;
        space.lastIndex = offset;
        gaps.push(space.exec(value)[0]);
        offset = space.lastIndex;
    }

    function valid() {
        return field.isConnected && field.form === form && !field.disabled && !field.readOnly &&
            !form?.inert && field.value === value;
    }

    function write() {
        const text = items.map((item, index) => (index ? gaps[index - 1] : prefix) + item.marker).join('');
        field.setRangeText(text, start, end, 'end');
        end = start + text.length;
        value = field.value;
        field.dispatchEvent(new Event('input', {bubbles: true}));
    }

    return {
        items, valid,
        position: () => ({start: end, end}),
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
