// miniPaint runs in an opaque sandbox. Only the host page receives the file token.
window.addEventListener('message', async function openEditor(event) {
    if (event.source !== parent || event.data?.type !== 'open' || !event.ports[0]) return;
    window.removeEventListener('message', openEditor);
    const port = event.ports[0];
    const {lang, source, options, name, canCopy} = event.data;
    let target = name, copyName = null, saving;

    try {
        const editor = window.miniPaint;
        await editor.ready;
        const gui = window.Layers.Base_gui;
        function applyTheme(dark) {
            const theme = dark ? 'dark' : 'light';
            gui.Tools_settings.save_setting('theme', theme);
            gui.change_theme(theme);
        }
        applyTheme(event.data.dark);
        const translate = gui.Tools_translate;
        if (translate.trans_lang_codes.includes(lang)) {
            await translate.load_language(lang);
            translate.translate(lang);
        }
        // A new document must never overwrite the file that launched this tab.
        gui.modules['file/new'].new = () => port.postMessage({type:'new'});
        gui.GUI_tools.tools_modules.media.object.on_activate = () => port.postMessage({type:'images'});
        document.addEventListener('click', e => {
            if (e.target.closest('a[href^="javascript:"]')) e.preventDefault();
        }, true);
        const type = filename => filename.split('.').pop().toUpperCase().replace('JPEG', 'JPG');
        if (source) {
            await editor.open(source, {name});
        } else {
            const canvas = document.createElement('canvas');
            canvas.width = options.width;
            canvas.height = options.height;
            if (options.background !== 'transparent') {
                const ctx = canvas.getContext('2d');
                ctx.fillStyle = options.background;
                ctx.fillRect(0, 0, canvas.width, canvas.height);
            }
            await editor.open(canvas, {name});
        }
        window.AppConfig.TRANSPARENCY = type(name) !== 'JPG';
        gui.prepare_canvas();
        window.AppConfig.need_render = true;

        // Native Save as writes a local PSD or JSON. Here it creates a new file in the same bucket.
        const askCopy = () => {
            if (canCopy && !saving) port.postMessage({type:'copy'});
        };
        if (canCopy) window.FileSave.save = askCopy;
        editor.on_save = async ({blob}) => {
            const filename = copyName || target;
            const format = type(filename);
            if (blob.type !== 'image/' + (format === 'JPG' ? 'jpeg' : format.toLowerCase())) {
                blob = await editor.export({type:format});
            }
            const project = await editor.export({type:'JSON'});
            return new Promise((resolve, reject) => {
                saving = {resolve, reject};
                port.postMessage({type:'store', name:filename, copy:!!copyName, image:blob, project});
            });
        };
        port.onmessage = async ({data}) => {
            if (data.type === 'theme') applyTheme(data.dark);
            if (data.type === 'image') {
                try {
                    // Insert as a layer, preserving both the document file and the canvas size.
                    const file = new File([data.blob], data.name, {type:data.blob.type});
                    const previousLayer = window.AppConfig.layer;
                    await gui.modules['file/open'].open_image_file({file}, false, false);
                    port.postMessage({type:'inserted', ok:window.AppConfig.layer !== previousLayer});
                } catch (error) {
                    port.postMessage({type:'inserted', ok:false});
                }
            }
            if (data.type === 'copy') askCopy();
            if (data.type === 'save' && !saving) {
                copyName = data.copy ? data.name : null;
                try {
                    await editor.save();
                } finally {
                    copyName = null;
                }
            }
            if (data.type === 'stored' && saving) {
                target = data.name;
                saving.resolve({name:target});
                saving = null;
            }
            if (data.type === 'failed' && saving) {
                saving.reject(Error(data.reason));
                saving = null;
            }
        };
        new MutationObserver(() => {
            port.postMessage({type:'dirty', value:window.DocumentFile.has_unsaved_changes()});
        }).observe(document.querySelector('title'), {childList:true});
        port.postMessage({type:'ready', dirty:window.DocumentFile.has_unsaved_changes()});
    } catch (error) {
        console.error(error);
        port.postMessage({type:'error'});
    }
});
