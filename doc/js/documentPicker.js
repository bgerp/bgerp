/**
 * Избор на повече от един документ или папка за конкретен ричтекст редактор.
 */
(function () {
    if (window.docPickerBound) return;
    window.docPickerBound = true;

    function openPicker(button) {
        const editor = document.getElementById(button.dataset.editor);
        if (!editor) return;
        let count = 0;
        function insert(handle, status) {
            if (!editor.isConnected || editor.disabled || editor.readOnly) return false;
            if (typeof handle !== 'string' || !/^#[a-z]{1,3}\d{1,10}!?$/i.test(handle)) return false;
            // Не сливаме номера с цифрите или текста след маркираната част.
            const separate = /^[a-zа-я0-9]/i.test(editor.value.charAt(editor.selectionEnd));
            rp(handle + (separate ? '\n' : ''), editor, true);
            if (separate) {
                const end = editor.selectionEnd - 1;
                editor.setSelectionRange(end, end);
            }
            editor.dispatchEvent(new Event('input', {bubbles: true}));
            if (status) status.textContent = handle + ' ✓ (' + (++count) + ')';
            return true;
        }

        if (efFrameDialog.open(button.dataset.docPicker, {
            title: button.dataset.dialogTitle,
            closeLabel: button.dataset.dialogClose,
            returnFocus: editor,
            onSelect: insert
        })) return;

        // Съвместимост с браузъри без <dialog>.
        const callback = 'placeDoc_' + editor.id;
        window[callback] = insert;
        openWindow(button.dataset.docPicker, callback, 'width=600,height=600,resizable=yes,scrollbars=yes');
    }

    document.addEventListener('keydown', event => {
        if (event.key !== 'Enter' && event.key !== ' ') return;
        const button = event.target.closest('a.rtbutton[data-doc-picker]');
        if (button) {
            event.preventDefault();
            button.click();
        }
    });

    document.addEventListener('click', event => {
        const button = event.target.closest('a.rtbutton[data-doc-picker]');
        if (button) {
            event.preventDefault();
            openPicker(button);
            return;
        }

        const choice = event.target.closest('.addDoc [data-doc-callback] button[data-doc-handle]');
        if (!choice) return;
        const handle = choice.dataset.docHandle;
        if (efFrameDialog.embedded) {
            efFrameDialog.send('select', handle);
        } else {
            // Отделен прозорец, включително от форма, отворена преди обновяването.
            const callback = choice.closest('[data-doc-callback]').dataset.docCallback;
            if (!callback.startsWith('placeDoc_') || !window.opener || window.opener.closed ||
                typeof window.opener[callback] !== 'function') return;
            if (window.opener[callback](handle) !== true) window.close();
        }
        choice.classList.add('doc-picked');
    });
}());
