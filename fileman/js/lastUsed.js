// „Последни“ запазва избора между страниците само в текущия диалог.
function lastUsedActions()
{
    $('.narrow.dialog-window .listRows').height($(window).height() - 200);
    const chosen = filemanPicker.host?.chosen || new Set();
    if (!filemanPicker.embedded) {
        try {
            for (const id of (sessionStorage.getItem('disabledRowArr') || '').split(',')) {
                if (id) chosen.add(id);
            }
        } catch (error) {}
    }
    for (const id of chosen) $(document.getElementById(id)).addClass('disabledRow');

    $('.filemanLastLog .file-log-link')
        .off('click.lastUsedActions')
        .on('click.lastUsedActions', function(event) {
            event.preventDefault();
            const row = $(this).closest('tr');
            const id = row.attr('id');
            if (!id || row.hasClass('disabledRow') || !filemanPicker.select(this)) return;
            chosen.add(id);
            row.addClass('disabledRow');
            if (!filemanPicker.embedded) {
                try { sessionStorage.setItem('disabledRowArr', Array.from(chosen).join(',')); } catch (error) {}
            }
        });
}
