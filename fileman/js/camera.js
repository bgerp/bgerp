/**
 * Екран „Камера“: снимане, баркод и избор на действие. Сървърната част е в fileman_Camera.
 * Без шаблонни низове: минификаторът на bgERP маха интервалите в тях.
 */
function filemanCamera() {
    const root = document.getElementById('camera');
    if (!root) return;
    const $ = selector => root.querySelector(selector);
    const video = $('video'), shot = $('.camera-shot'), torch = $('.camera-torch'), chip = $('.camera-code');
    const photo = $('.camera-photo'), message = $('.camera-message'), list = $('.camera-actions');
    const texts = $('.camera-texts').dataset;
    const LAST_KEY = 'cameraLastAction', MAX_SIDE = 4096;
    // start: номер на последното включване, за да не остане работеща камера след бързо превключване
    // pages: {original, blob, rect, front} - изрязаното е в blob, а original остава за ново изрязване
    const pages = [], uploads = new WeakMap(), pagesBar = $('.camera-pages'), add = $('.camera-add'), done = $('.camera-done');
    const maxPages = +root.dataset.maxPages, PDF_SIDE = 3508;
    let selected = 0, pdf, crop;
    let stream, front = false, start = 0, ownFacing = false, scanTimer, reader, detector, busy = false;

    const say = text => { message.textContent = text || ''; };

    function stop() {
        start++;
        clearTimeout(scanTimer);
        if (stream) stream.getTracks().forEach(track => track.stop());
        stream = null;
        video.srcObject = null;
        shot.disabled = true;
        torch.hidden = true;
        torch.setAttribute('aria-pressed', 'false');
    }

    async function play() {
        stop();
        const current = start;
        say('');
        chip.hidden = true;
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) return say(texts.none);
        try {
            const opened = await navigator.mediaDevices.getUserMedia({audio: false, video: {
                facingMode: {ideal: front ? 'user' : 'environment'}, width: {ideal: 2560}, height: {ideal: 1440}}});
            if (current !== start) return opened.getTracks().forEach(track => track.stop());
            stream = opened;
            const track = stream.getVideoTracks()[0];
            // Компютърните камери не казват посока; тогава важи поисканата
            const facing = track.getSettings().facingMode;
            root.classList.toggle('front', facing ? facing === 'user' : front);
            ownFacing = facing ? facing === 'user' : true;
            video.srcObject = stream;
            await video.play();
            if (current !== start) return;
            shot.disabled = false;
            torch.hidden = !(track.getCapabilities && track.getCapabilities().torch);
            if (!pages.length) scan(current);
        } catch (error) {
            if (current !== start) return;
            const denied = ['NotAllowedError', 'SecurityError'].includes(error.name);
            say(denied ? texts.denied : error.name === 'NotFoundError' ? texts.none : texts.failed);
        }
    }

    // ==== Баркод ====
    async function prepareReader() {
        if (reader !== undefined) return;
        reader = null;
        if (!root.dataset.codeUrl) return;
        if (window.BarcodeDetector) {
            const formats = await BarcodeDetector.getSupportedFormats().catch(() => []);
            if (formats.includes('ean_13') && formats.includes('qr_code')) {
                detector = new BarcodeDetector({formats});
                reader = async () => ((await detector.detect(video))[0] || {}).rawValue;
                return;
            }
        }
        if (!root.dataset.codeLibrary) return;
        await new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = root.dataset.codeLibrary;
            script.onload = resolve;
            script.onerror = reject;
            document.head.append(script);
        });
        const engine = new Html5Qrcode('cameraCodeReader', {verbose: false});
        reader = async () => {
            const blob = await toBlob(draw(video, 1024), 0.9);
            return engine.scanFile(new File([blob], 'frame.jpg', {type: 'image/jpeg'}), false).catch(() => null);
        };
    }

    async function scan(current) {
        try {
            await prepareReader();
        } catch (error) {
            console.error('Barcode reader:', error);
        }
        const step = async () => {
            if (current !== start || !reader) return;
            try {
                const code = await reader();
                // Кодът остава на екрана и след като излезе от кадъра, докато не дойде друг
                if (code && current === start) {
                    chip.dataset.code = code;
                    chip.firstElementChild.textContent = code;
                    chip.hidden = false;
                }
            } catch (error) { /* Кадър, който не може да се прочете, се пропуска */ }
            if (current === start) scanTimer = setTimeout(step, 300);
        };
        step();
    }

    // ==== Снимка ====
    function draw(source, maxSide) {
        const width = source.videoWidth || source.naturalWidth || source.width;
        const height = source.videoHeight || source.naturalHeight || source.height;
        const scale = Math.min(1, maxSide / Math.max(width, height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(width * scale);
        canvas.height = Math.round(height * scale);
        const context = canvas.getContext('2d');
        context.fillStyle = '#fff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(source, 0, 0, canvas.width, canvas.height);
        return canvas;
    }

    const toBlob = (canvas, quality) => new Promise((resolve, reject) =>
        canvas.toBlob(blob => blob ? resolve(blob) : reject(new Error('No image')), 'image/jpeg', quality));

    /** През <img> браузърът сам завърта снимката според EXIF, а HEIC става JPEG. */
    async function fromFile(blob) {
        const url = URL.createObjectURL(blob);
        try {
            const image = new Image();
            image.src = url;
            await image.decode();
            return await toBlob(draw(image, MAX_SIDE), 0.9);
        } finally {
            URL.revokeObjectURL(url);
        }
    }

    /** Пълната разделителна способност на камерата, където браузърът я дава. */
    async function fullPhoto() {
        if (!window.ImageCapture || front) return null;
        try {
            const capture = new ImageCapture(stream.getVideoTracks()[0]);
            const timeout = new Promise(resolve => setTimeout(resolve, 4000));
            const blob = await Promise.race([capture.takePhoto(), timeout]);
            return blob ? await fromFile(blob) : null;
        } catch (error) {
            return null;
        }
    }

    function addPage(blob, isFront) {
        pages.push({original: blob, blob, rect: null, front: isFront});
        show(pages.length - 1);
    }

    /** Показва снимките с избраната отпред. */
    function show(index) {
        stop();
        say('');
        selected = index;
        pdf = null;
        photo.src = imageUrl(pages[index].blob);
        root.classList.add('taken');
        root.classList.toggle('many', pages.length > 1);
        pagesBar.querySelectorAll('button:not(.camera-add)').forEach(button => button.remove());
        pages.forEach((page, number) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.setAttribute('aria-pressed', number === index);
            button.setAttribute('aria-label', texts.name + ' ' + (number + 1));
            const image = new Image();
            image.alt = '';
            image.src = imageUrl(page.blob);
            button.append(image);
            button.addEventListener('click', () => busy || show(number));
            add.before(button);
        });
        add.hidden = pages.length >= maxPages;
        (add.hidden ? add.previousElementSibling : add).scrollIntoView({block: 'nearest'});
        list.querySelectorAll('button').forEach(button => {
            button.hidden = button.dataset.crop === 'avatar' && !(pages.length === 1 && pages[0].front);
        });
    }

    const urls = new WeakMap();
    function imageUrl(blob) {
        if (!urls.has(blob)) urls.set(blob, URL.createObjectURL(blob));
        return urls.get(blob);
    }

    function toCamera() {
        if (busy) return;
        root.classList.remove('taken');
        done.hidden = !pages.length;
        done.querySelector('b').textContent = pages.length || '';
        play();
    }

    function removePage() {
        if (busy) return;
        const [page] = pages.splice(selected, 1);
        new Set([page.blob, page.original]).forEach(blob => {
            if (urls.has(blob)) URL.revokeObjectURL(urls.get(blob));
        });
        if (pages.length) show(Math.min(selected, pages.length - 1)); else toCamera();
    }

    // ==== Изрязване ====
    const box = $('.camera-crop'), cropSave = $('.camera-crop-save');

    /** Мястото на самата снимка в изгледа, без празните ивици около нея. */
    function photoArea() {
        const scale = Math.min(photo.clientWidth / photo.naturalWidth, photo.clientHeight / photo.naturalHeight);
        const width = photo.naturalWidth * scale, height = photo.naturalHeight * scale;
        return {width, height, left: photo.offsetLeft + (photo.clientWidth - width) / 2, top: photo.offsetTop + (photo.clientHeight - height) / 2};
    }

    function placeBox() {
        if (!crop) return;
        const area = photoArea(), rect = crop.rect;
        Object.assign(box.style, {left: area.left + rect.x * area.width + 'px', top: area.top + rect.y * area.height + 'px',
            width: rect.width * area.width + 'px', height: rect.height * area.height + 'px'});
    }

    /** Без button е изрязване на страницата, а с него - квадрат за това действие. */
    async function openCrop(button) {
        const page = pages[selected];
        photo.src = imageUrl(button ? page.blob : page.original);
        await photo.decode();
        let rect = !button && page.rect ? {...page.rect} : {x: 0, y: 0, width: 1, height: 1};
        if (button) {
            const side = Math.min(photo.naturalWidth, photo.naturalHeight) * 0.9;
            const width = side / photo.naturalWidth, height = side / photo.naturalHeight;
            rect = {x: (1 - width) / 2, y: (1 - height) / 2, width, height};
        }
        crop = {button, rect};
        box.classList.toggle('round', !!button);
        cropSave.textContent = button ? texts.avatar : texts.crop;
        say('');
        root.classList.add('cropping');
        box.hidden = false;
        placeBox();
    }

    function closeCrop() {
        crop = null;
        box.hidden = true;
        root.classList.remove('cropping');
        show(selected);
    }

    const clamp = (value, min, max) => Math.min(Math.max(value, min), max);

    /** dx и dy са в пиксели на екрана. Без ъгъл се мести цялата област. */
    function changeBox(from, corner, dx, dy) {
        const area = photoArea(), rect = {...from}, min = 48;
        if (!corner) {
            rect.x = clamp(from.x + dx / area.width, 0, 1 - from.width);
            rect.y = clamp(from.y + dy / area.height, 0, 1 - from.height);
        } else {
            const right = +corner.x, bottom = +corner.y;
            const maxWidth = (right ? 1 - from.x : from.x + from.width) * area.width;
            const maxHeight = (bottom ? 1 - from.y : from.y + from.height) * area.height;
            let width = from.width * area.width + (right ? dx : -dx), height = from.height * area.height + (bottom ? dy : -dy);
            if (crop.button) {
                const limit = Math.min(maxWidth, maxHeight);
                width = height = clamp((width + height) / 2, Math.min(min, limit), limit);
            } else {
                width = clamp(width, Math.min(min, maxWidth), maxWidth);
                height = clamp(height, Math.min(min, maxHeight), maxHeight);
            }
            rect.width = width / area.width;
            rect.height = height / area.height;
            if (!right) rect.x = from.x + from.width - rect.width;
            if (!bottom) rect.y = from.y + from.height - rect.height;
        }
        crop.rect = rect;
        placeBox();
    }

    box.addEventListener('pointerdown', event => {
        event.preventDefault();
        box.focus({preventScroll: true});
        const corner = event.target.closest('i'), from = crop.rect, {clientX, clientY, pointerId} = event;
        box.setPointerCapture(pointerId);
        const move = next => next.pointerId === pointerId && crop
            && changeBox(from, corner && corner.dataset, next.clientX - clientX, next.clientY - clientY);
        const end = next => {
            if (next.pointerId !== pointerId) return;
            box.removeEventListener('pointermove', move);
            box.removeEventListener('pointerup', end);
            box.removeEventListener('pointercancel', end);
        };
        box.addEventListener('pointermove', move);
        box.addEventListener('pointerup', end);
        box.addEventListener('pointercancel', end);
    });
    box.addEventListener('keydown', event => {
        const step = {ArrowLeft: [-10, 0], ArrowRight: [10, 0], ArrowUp: [0, -10], ArrowDown: [0, 10]}[event.key];
        if (!step || !crop) return;
        event.preventDefault();
        const resize = event.shiftKey, same = step[0] + step[1];
        changeBox(crop.rect, resize ? {x: 1, y: 1} : null, ...(resize && crop.button ? [same, same] : step));
    });
    window.addEventListener('resize', placeBox);

    function cut(image, rect, maxSide) {
        const width = Math.max(1, Math.round(rect.width * image.naturalWidth)), height = Math.max(1, Math.round(rect.height * image.naturalHeight));
        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        canvas.getContext('2d').drawImage(image, Math.round(rect.x * image.naturalWidth), Math.round(rect.y * image.naturalHeight),
            width, height, 0, 0, width, height);
        return toBlob(Math.max(width, height) > maxSide ? draw(canvas, maxSide) : canvas, 0.92);
    }

    cropSave.addEventListener('click', async () => {
        if (!crop || busy) return;
        const {button, rect} = crop;
        cropSave.disabled = true;
        try {
            if (button) {
                const blob = await cut(photo, rect, 1024);
                if (crop) await run(button, [blob]);
            } else {
                const page = pages[selected], whole = rect.width > 0.999 && rect.height > 0.999;
                const blob = whole ? page.original : await cut(photo, rect, MAX_SIDE);
                if (!crop) return;
                Object.assign(page, {blob, rect: whole ? null : rect});
                closeCrop();
            }
        } catch (error) {
            say(texts.image);
        } finally {
            cropSave.disabled = false;
        }
    });
    $('.camera-crop-cancel').addEventListener('click', () => busy || closeCrop());
    $('.camera-crop-open').addEventListener('click', () => busy || openCrop());

    shot.addEventListener('click', async () => {
        shot.disabled = true;
        const current = start;
        try {
            // Кадърът се пази преди бавното снимане, за да има резерва
            const frame = draw(video, MAX_SIDE);
            const isFront = ownFacing;
            const blob = await fullPhoto() || await toBlob(frame, 0.92);
            if (current === start) addPage(blob, isFront);
        } catch (error) {
            if (current !== start) return;
            say(texts.failed);
            shot.disabled = false;
        }
    });

    root.querySelectorAll('input[type=file]').forEach(input => input.addEventListener('change', async () => {
        const file = input.files[0];
        input.value = '';
        if (!file) return;
        try {
            addPage(await fromFile(file), false);
        } catch (error) {
            say(texts.image);
        }
    }));

    $('.camera-switch').addEventListener('click', () => { front = !front; play(); });
    $('.camera-back').addEventListener('click', removePage);
    $('.camera-delete').addEventListener('click', removePage);
    add.addEventListener('click', toCamera);
    done.addEventListener('click', () => show(pages.length - 1));
    // Със снети страници затварянето връща при тях, вместо да ги изгуби
    $('.camera-close').addEventListener('click', event => {
        if (!pages.length) return;
        event.preventDefault();
        show(pages.length - 1);
    });
    torch.addEventListener('click', async () => {
        const on = torch.getAttribute('aria-pressed') !== 'true';
        try {
            await stream.getVideoTracks()[0].applyConstraints({advanced: [{torch: on}]});
            torch.setAttribute('aria-pressed', on);
        } catch (error) {
            torch.hidden = true;
        }
    });
    chip.addEventListener('click', () => {
        location.href = root.dataset.codeUrl.replace('__CODE__', () => encodeURIComponent(chip.dataset.code));
    });

    // ==== Качване и действие ====
    async function request(options) {
        options.headers['X-Camera'] = '1';
        const response = await fetch(root.dataset.upload, {method: 'POST', credentials: 'same-origin', ...options});
        const result = await response.json();
        if (!result.ok) throw Object.assign(new Error('Upload'), {text: result.error});
        return result;
    }

    function fileName(base, ext) {
        const pad = number => String(number).padStart(2, '0');
        const now = new Date();
        return base + '_' + [now.getFullYear(), pad(now.getMonth() + 1), pad(now.getDate())].join('-') + '_'
            + [now.getHours(), now.getMinutes(), now.getSeconds()].map(pad).join('-') + '.' + ext;
    }

    async function upload(file, name, progress) {
        let result = await request({headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({name, size: file.size, sha256: await sha256File(file)})});
        const {uploadId, chunkSize} = result;
        const count = Math.ceil(file.size / chunkSize);
        for (let index = 0; index < count; index++) {
            const send = () => request({headers: {'Content-Type': 'application/octet-stream', 'X-Upload-Id': uploadId,
                'X-File-Index': '0', 'X-Chunk-Index': String(index)}, body: file.slice(index * chunkSize, (index + 1) * chunkSize)});
            // Мобилната връзка прекъсва за кратко; повторената част е безопасна
            result = await send().catch(() => new Promise(resolve => setTimeout(resolve, 1000)).then(send));
            progress((index + 1) / count);
        }
        if (!result.fh) throw new Error('No file');
        return result.fh;
    }

    /** PDF с по една снимка на страница. Дългата страна е колкото на A4, а JPEG данните влизат непроменени. */
    async function makePdf(blobs) {
        const parts = [], offsets = [];
        let length = 0;
        const write = part => { parts.push(part); length += part.size ?? part.length; };
        const object = (id, ...content) => {
            offsets[id] = length;
            write(id + ' 0 obj\n');
            content.forEach(write);
            write('\nendobj\n');
        };
        write('%PDF-1.4\n');
        object(1, '<</Type/Catalog/Pages 2 0 R>>');
        object(2, '<</Type/Pages/Count ' + blobs.length + '/Kids[' + blobs.map((blob, i) => 3 + i * 3 + ' 0 R').join(' ') + ']>>');
        for (let i = 0; i < blobs.length; i++) {
            const image = new Image();
            image.src = imageUrl(blobs[i]);
            await image.decode();
            let width = image.naturalWidth, height = image.naturalHeight, data = blobs[i];
            if (Math.max(width, height) > PDF_SIDE) {
                const canvas = draw(image, PDF_SIDE);
                ({width, height} = canvas);
                data = await toBlob(canvas, 0.85);
            }
            const scale = 842 / Math.max(width, height), w = (width * scale).toFixed(2), h = (height * scale).toFixed(2);
            const id = 3 + i * 3, content = 'q ' + w + ' 0 0 ' + h + ' 0 0 cm /I Do Q';
            object(id, '<</Type/Page/Parent 2 0 R/MediaBox[0 0 ' + w + ' ' + h + ']/Resources<</XObject<</I ' + (id + 1)
                + ' 0 R>>>>/Contents ' + (id + 2) + ' 0 R>>');
            object(id + 1, '<</Type/XObject/Subtype/Image/Width ' + width + '/Height ' + height + '/ColorSpace/DeviceRGB/BitsPerComponent 8'
                + '/Filter/DCTDecode/Length ' + data.size + '>>\nstream\n', data, '\nendstream');
            object(id + 2, '<</Length ' + content.length + '>>\nstream\n' + content + '\nendstream');
        }
        const xref = length;
        write('xref\n0 ' + offsets.length + '\n0000000000 65535 f \n'
            + offsets.slice(1).map(offset => String(offset).padStart(10, '0') + ' 00000 n \n').join('')
            + 'trailer\n<</Size ' + offsets.length + '/Root 1 0 R>>\nstartxref\n' + xref + '\n%%EOF\n');
        return new Blob(parts, {type: 'application/pdf'});
    }

    /** Качва снимките според действието и го отваря. Каченото веднъж не се качва пак. */
    async function run(button, blobs) {
        busy = true;
        say('');
        list.classList.add('busy');
        button.classList.add('active');
        try {
            let files = blobs, base = texts.name, ext = 'jpg';
            if (blobs.length > 1 && button.dataset.pages === 'pdf') {
                pdf = pdf || await makePdf(blobs);
                [files, base, ext] = [[pdf], texts.names, 'pdf'];
            }
            const handles = [];
            for (const [index, file] of files.entries()) {
                if (!uploads.has(file)) {
                    uploads.set(file, await upload(file, fileName(files.length > 1 ? base + '_' + (index + 1) : base, ext),
                        part => button.style.setProperty('--done', (index + part) / files.length * 100 + '%')));
                }
                handles.push(uploads.get(file));
            }
            try { localStorage.setItem(LAST_KEY, button.dataset.key); } catch (error) { /* Без памет редът остава обичайният */ }
            location.href = button.dataset.url.replace('__FILE__', handles.join(','));
        } catch (error) {
            say(error.text || texts.upload);
            release();
        }
    }

    list.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button || busy) return;
        if (button.dataset.crop === 'avatar') openCrop(button); else run(button, pages.map(page => page.blob));
    });

    function release() {
        busy = false;
        list.classList.remove('busy');
        list.querySelectorAll('button').forEach(button => {
            button.classList.remove('active');
            button.style.removeProperty('--done');
        });
    }

    // Последно ползваното действие е най-отгоре
    try {
        const last = list.querySelector('[data-key="' + CSS.escape(localStorage.getItem(LAST_KEY) || '') + '"]');
        if (last) list.prepend(last);
    } catch (error) { /* Без памет редът остава обичайният */ }

    window.addEventListener('pagehide', stop);
    window.addEventListener('pageshow', event => {
        if (!event.persisted) return;
        release();
        if (!root.classList.contains('taken')) play();
    });
    // Телефонът спира камерата на приложение във фонов режим
    document.addEventListener('visibilitychange', () => {
        if (root.classList.contains('taken')) return;
        if (document.hidden) stop(); else play();
    });
    play();
}
