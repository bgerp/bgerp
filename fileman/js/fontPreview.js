async function showFontPreview() {
    const preview = document.getElementById('fontPreview');
    const loading = document.getElementById('fontPreviewLoading');
    const error = document.getElementById('fontPreviewError');
    const picker = document.getElementById('fontFace');
    let faces, active, revision = 0;

    async function showFace() {
        const request = ++revision;
        preview.hidden = true;
        error.hidden = true;
        loading.hidden = false;
        try {
            const source = faces ? faces[picker.selectedIndex].extract() : 'url(' + JSON.stringify(preview.dataset.url) + ')';
            const font = await new FontFace('FilemanSpecimen', source).load();
            if (request !== revision) return;
            if (active) document.fonts.delete(active);
            document.fonts.add(font);
            active = font;
            preview.hidden = false;
        } catch (e) {
            if (request === revision) error.hidden = false;
        } finally {
            if (request === revision) loading.hidden = true;
        }
    }

    try {
        if (preview.dataset.collection === '1') {
            const response = await fetch(preview.dataset.url);
            if (!response.ok || response.redirected) throw new Error('Collection unavailable');
            faces = readFontCollection(await response.arrayBuffer());
            faces.forEach(face => picker.add(new Option(face.name)));
            picker.parentElement.hidden = false;
            picker.onchange = showFace;
        }
        await showFace();
    } catch (e) {
        loading.hidden = true;
        error.hidden = false;
    }
}
