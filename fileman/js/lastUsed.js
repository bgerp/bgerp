// „Последни“ запазва избора между страниците само в текущия диалог.
function lastUsedActions(infoUrl)
{
    if (filemanPicker.embedded) {
        const frame = filemanPicker.host?.source ? window.parent.frameElement : window.frameElement;
        const accent = frame && getComputedStyle(frame).getPropertyValue('--ui-accent-strong');
        if (accent) document.documentElement.style.setProperty('--ui-accent-strong', accent);
        if (window.parent.filemanUploadSize) {
            for (const size of document.querySelectorAll('.fm-recent-size[data-bytes]')) {
                size.textContent = window.parent.filemanUploadSize(Number(size.dataset.bytes));
            }
        }
    } else {
        $('.narrow.dialog-window .listRows').height($(window).height() - 200);
    }
    // При връщане от редактора пазим филтрите, страницата и мястото в списъка.
    const blanks = '.fm-recent-actions .fm-blank-edit';
    if (infoUrl && document.querySelector(blanks)) {
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) return;
            const links = [...document.querySelectorAll(blanks)];
            const refs = links.map(link => link.closest('tr').querySelector('.file-log-link').dataset.fileHandle);
            filemanPicker.fetchFileInfo(infoUrl, refs, (ref, info, index) => {
                if (info?.editUrl) return;
                const link = links[index];
                const row = link.closest('tr');
                link.remove();
                if (!row || !info) return;
                const size = row.querySelector('.fm-recent-size');
                size.dataset.bytes = info.size;
                size.textContent = filemanPicker.embedded && window.parent.filemanUploadSize
                    ? window.parent.filemanUploadSize(info.size) : info.details.size;
                const image = row.querySelector('.file-log-link img');
                if (image && info.preview) image.src = info.preview;
            });
        });
    }
    const chosen = filemanPicker.host?.chosen || new Set();
    if (!filemanPicker.embedded) {
        try {
            for (const id of (sessionStorage.getItem('disabledRowArr') || '').split(',')) {
                if (id) chosen.add(id);
            }
        } catch (error) {}
    }
    function markChosen(row, active = true) {
        row.toggleClass('disabledRow', active).find('.file-log-link')
            .attr('aria-disabled', active ? 'true' : null)
            .not('[aria-hidden]').attr('tabindex', active ? '-1' : null);
    }
    const watch = filemanPicker.host?.watchRecent;
    if (watch) {
        const rows = $('.filemanLastLog');
        const stop = watch(handles => {
            rows.each(function () {
                const active = handles.has(this.querySelector('.file-log-link')?.dataset.fileHandle);
                if (active !== this.classList.contains('disabledRow')) markChosen($(this), active);
            });
        });
        window.addEventListener('pagehide', stop, {once:true});
    } else {
        for (const id of chosen) markChosen($(document.getElementById(id)));
    }

    $('.filemanLastLog .file-log-link')
        .off('click.lastUsedActions')
        .on('click.lastUsedActions', function(event) {
            event.preventDefault();
            const row = $(this).closest('tr');
            const id = row.attr('id');
            if (!id || row.hasClass('disabledRow') || !filemanPicker.select(this)) return;
            if (watch) return;
            chosen.add(id);
            markChosen(row);
            if (!filemanPicker.embedded) {
                try { sessionStorage.setItem('disabledRowArr', Array.from(chosen).join(',')); } catch (error) {}
            }
        });
}
