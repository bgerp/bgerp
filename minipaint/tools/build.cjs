// Run from a clean miniPaint v5.0.1 checkout after npm ci --ignore-scripts.
// Build the browser editor and its workers without a runtime CDN or Node dependency.
const fs = require('node:fs');
const path = require('node:path');
const root = process.cwd();
const webpack = require(path.join(root, 'node_modules/webpack'));
const config = require(path.join(root, 'webpack.config.js'));
const pack = path.resolve(__dirname, '..');
const version = require(path.join(root, 'package.json')).version;
if (version !== '5.0.1') throw Error('Expected miniPaint 5.0.1');
const output = path.join(pack, version);
const dist = path.join(root, 'dist-bgerp');
const files = new Map();

function change(name, transform) {
    const file = path.join(root, 'src/js', name);
    const original = fs.readFileSync(file, 'utf8');
    files.set(file, original);
    const updated = transform(original.replace(/\r\n/g, '\n'));
    if (updated === original) throw Error('Cannot adapt ' + name);
    fs.writeFileSync(file, updated);
}

function compile(entry, filename, target) {
    const options = {...config, entry, mode: 'production', target, devtool: false,
        output: {path: dist, filename, publicPath: ''},
        plugins: [...config.plugins, new webpack.optimize.LimitChunkCountPlugin({maxChunks: 1})]};
    return new Promise((resolve, reject) => webpack(options, (err, stats) => {
        if (err || stats.hasErrors()) return reject(err || Error(stats.toString({all: false, errors: true})));
        resolve(fs.readFileSync(path.join(dist, filename), 'utf8'));
    }));
}

async function build() {
    fs.mkdirSync(output, {recursive: true});
    // CSS masks in the sandbox cannot read SVGs from the application's origin.
    const inline = file => 'data:image/' + (file.endsWith('.svg') ? 'svg+xml' : 'png') +
        ';base64,' + fs.readFileSync(file).toString('base64');
    for (const style of ['layout', 'menu']) {
        change('../css/' + style + '.css', s => s.replace(/(images\/[\w/-]+\.(?:svg|png))(\?v=2)?/g,
            (match, file) => inline(file)));
    }
    const icons = Object.fromEntries(fs.readdirSync('images/icons').map(name => [name, inline('images/icons/' + name)]));
    const importIcons = "import {localIcons} from '../../config.js';\n";
    change('core/gui/gui-layers.js', s => importIcons + s.replace("images/icons/' + TYPE_ICONS[layer.type] + '.svg",
        "' + localIcons[TYPE_ICONS[layer.type] + '.svg'] + '"));
    change('core/gui/attribute-fields.js', s => importIcons + s.replace("images/icons/' + item.icon + '", "' + localIcons[item.icon] + '"));
    change('modules/help/about.js', s => s.replace('images/logo.avif', inline('images/logo.svg')));
    // Workers in an opaque sandbox cannot load a same-origin URL. Bundle them as local blobs.
    for (const [module, worker] of Object.entries({
        'filters/filters': 'filter', 'inpaint/inpaint': 'inpaint', 'psd/psd-file': 'psd'
    })) {
        const name = worker + '-worker.js';
        const code = await compile('./src/js/libs/' + path.dirname(module) + '/' + name, name, 'webworker');
        change('libs/' + module + '.js', s => s.replace(/new Worker\(new URL\(.*?\)\)/,
            () => 'createLocalWorker(' + JSON.stringify(code) + ')') + '\nfunction createLocalWorker(code) {\n' +
            ' const url = URL.createObjectURL(new Blob([code], {type:"text/javascript"}));\n' +
            ' try { return new Worker(url); } finally { URL.revokeObjectURL(url); }\n}\n');
    }
    // No remote services, browser storage, AI downloads or external converters inside the frame.
    change('config.js', s => s.replace(/^(config\.(?:pixabay|google_webfonts)_key) = .*$/gm, "$1 = '';")
        .replace("title: 'Search Images'", "title: 'Insert from My Files'")
        .replace(/,\s*'\[Save Preset\.\.\.\]', '\[Delete Preset\.\.\.\]'/, '')
        .replace("value: 'AI',", "value: 'Classic',").replace("['AI', 'Classic']", "['Classic']") +
        '\nexport const localIcons = ' + JSON.stringify(icons) + ';\n');
    change('config-menu.js', s => s.replace('export default menuDefinition;', String.raw`
        const skip = ['External', 'Quick Save', 'Quick Load', 'Open Sample Image', 'Open URL',
            'Open from Webcam', 'AI Upscale', 'Remove Background', 'Select Subject'];
        function available(items) {
            return items.filter(item => {
                if (item.href || skip.includes(item.name)) return false;
                if (item.name === 'Search Images') item.name = 'Insert from My Files';
                if (item.name === 'Language') item.children.push({name:'Български', target:'tools/translate.translate', parameter:'bg'});
                if (item.children) item.children = available(item.children);
                return true;
            }).filter((item,i,arr) => !item.divider || (i && i < arr.length - 1 && !arr[i - 1].divider));
        }
        export default available(menuDefinition);
    `));
    // Both the toolbar and the File menu invoke media. Opening the picker is not an undo step.
    change('tools/media.js', () => "export default class Media { name = 'media'; }\n");
    change('core/gui/gui-tools.js', s => s.replace('async activate_tool(key) {',
        "async activate_tool(key) {\n\t\tif (key === 'media') return this.tools_modules.media.object.on_activate?.();"));
    change('libs/helpers.js', s => s.replace(/\t_getCookie\([^]*?(?=\tgetRandomInt\()/,
        '\t_getCookie() { return settings; }\n\t_setCookie(key, value) { settings = value; }\n\n') + '\nlet settings = "";\n');
    change('libs/ai/ai.js', () =>
        'export const confirm_download = async () => false;\n' +
        'export const upscale_canvas = confirm_download, run_with_progress = confirm_download,\n' +
        ' get_subject_mask = confirm_download, inpaint_canvas_ai = confirm_download;\n');
    change('modules/file/save.js', s => s.replace(/^\s*(AVIF|GIF): .*$/gm, '')
        .replace(/var worker = new Worker\(new URL\(.*?\)\);/, 'throw Error("AVIF encoding is not available in this browser.");'));
    // Save as may change the name and format. The host confirms the actual name after storage.
    change('core/base-document-file.js', s => s.replace('await on_save({ blob, name });', `
                const stored = await on_save({ blob, name });
                if (stored?.name) {
                    name = stored.name;
                    if (name !== file.name) file = this.create_file(name);
                }`));
    change('modules/tools/translate.js', s => s.replace(", 'lazy');", ", 'sync');")
        .replace("this.languages_context('./' + lang_code + '.json').then", "Promise.resolve(this.languages_context('./' + lang_code + '.json')).then"));
    // The upstream alerts use the dictionary keys but render outside the editor panels.
    change('main.js', s => s + `
        import alertify from '../../node_modules/alertifyjs/build/alertify.min.js';
        for (const kind of ['message', 'success', 'warning', 'error']) {
            const show = alertify[kind];
            alertify[kind] = function (message, ...args) {
                if (typeof message === 'string' && app.GUI) {
                    const t = app.GUI.Tools_translate;
                    message = t.get_text(message).replace('<span class="trn">Saved</span>', t.get_text('Saved'));
                }
                return show.call(this, message, ...args);
            };
        }
    `);
    const lang = path.join(root, 'src/js/languages/bg.json');
    if (fs.existsSync(lang)) throw Error('Unexpected upstream bg.json');
    fs.copyFileSync(path.join(pack, 'bg.json'), lang);
    try {
        await compile(config.entry, 'bundle.js', 'web');
    } finally {
        fs.unlinkSync(lang);
    }
    for (const file of fs.readdirSync(dist).filter(f => f === 'bundle.js' || f.endsWith('.LICENSE.txt'))) {
        fs.copyFileSync(path.join(dist, file), path.join(output, file));
    }
    fs.copyFileSync('MIT-LICENSE.txt', path.join(output, 'MIT-LICENSE.txt'));
    const body = fs.readFileSync('index.html', 'utf8').replace(/\r\n/g, '\n').split('</script>').pop().split('</body>')[0];
    fs.writeFileSync(path.join(output, 'body.shtml'), body.trim().replace(/[ \t]+$/gm, '') + '\n');
}

build().finally(() => {
    for (const [file, original] of files) fs.writeFileSync(file, original);
}).catch(error => {console.error(error); process.exitCode = 1;});
