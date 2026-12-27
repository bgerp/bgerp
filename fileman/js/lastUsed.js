// „Последни“ запазва избора между страниците само в текущия диалог.
function lastUsedActions()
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
