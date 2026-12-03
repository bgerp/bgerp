function prepareCollada(xml) {
    const doc = new DOMParser().parseFromString(xml, 'application/xml');
    if (doc.documentElement.localName !== 'COLLADA') throw new Error('Invalid COLLADA document');
    // EngView can export only GLSL effects. Express their base color as a standard material.
    let changed = false;
    for (const effect of doc.getElementsByTagNameNS('*', 'effect')) {
        if (effect.getElementsByTagNameNS('*', 'profile_COMMON').length) continue;
        const base = Array.from(effect.getElementsByTagNameNS('*', 'newparam')).find(
            p => /^albedo\d*_Uni$/i.test(p.getAttribute('sid')) && p.getElementsByTagNameNS('*','float4').length
        );
        const rgba = base ? base.textContent.trim().split(/\s+/).map(Number) : [];
        let element = effect;
        for (const tag of ['profile_COMMON','technique','lambert','diffuse','color']) {
            element = element.appendChild(doc.createElementNS(effect.namespaceURI, tag));
            if (tag === 'technique') element.setAttribute('sid','common');
        }
        element.textContent = rgba.length === 4 && rgba.every(Number.isFinite) ? rgba.join(' ') : '0.8 0.8 0.8 1';
        changed = true;
    }
    return changed ? new XMLSerializer().serializeToString(doc) : xml;
}

async function renderFileFormat(response, frame) {
    const xml = prepareCollada(await response.text());
    // Models uploaded as separate files may reference artwork outside the document.
    // Only embedded raster textures belong to the preview of this file.
    const manager = new THREE.LoadingManager();
    const blank = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=';
    const embeddedRaster = /^data:image\/(?:png|jpeg|webp|gif);base64,/i;
    manager.setURLModifier(url => embeddedRaster.test(url) ? url : blank);
    const model = new THREE.ColladaLoader(manager).parse(xml, '').scene;
    const box = new THREE.Box3().setFromObject(model);
    if (box.isEmpty()) throw new Error('Empty COLLADA scene');
    const center = box.getCenter(new THREE.Vector3());
    const radius = box.getSize(new THREE.Vector3()).length() / 2;
    if (!(radius > 0 && Number.isFinite(radius))) throw new Error('Invalid bounds');
    const scene = new THREE.Scene();
    scene.background = new THREE.Color(0xf3f4f5);
    scene.add(model);
    scene.add(new THREE.HemisphereLight(0xffffff, 0x888888, 1.5));
    const light = new THREE.DirectionalLight(0xffffff, 1.1);
    light.position.set(2, 3, 4);
    scene.add(light);
    const renderer = new THREE.WebGLRenderer({antialias:true});
    renderer.outputEncoding = THREE.sRGBEncoding;
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    const area = frame.querySelector('.content');
    area.style.height = 'max(250px, calc(100vh - 2.5em))';
    area.appendChild(renderer.domElement);
    const camera = new THREE.PerspectiveCamera(40, 1, radius / 1000, radius * 100);
    const controls = new THREE.OrbitControls(camera, renderer.domElement);
    controls.target.copy(center);
    const draw = () => renderer.render(scene, camera);
    const resize = () => {
        const width = Math.max(1, area.clientWidth), height = Math.max(1, area.clientHeight);
        camera.aspect = width / height;
        camera.updateProjectionMatrix();
        renderer.setSize(width, height);
        draw();
    };
    const aspect = Math.min(1, area.clientWidth / Math.max(1, area.clientHeight));
    camera.position.copy(center).add(new THREE.Vector3(1, 0.8, 1.3).normalize()
        .multiplyScalar(radius * 3.4 / Math.max(0.1, aspect)));
    controls.maxDistance = radius * 50;
    controls.update();
    controls.addEventListener('change', draw);
    resize();
    manager.onLoad = draw;
    window.addEventListener('resize', resize);
    window.addEventListener('pagehide', () => { controls.dispose(); renderer.dispose(); }, {once:true});
}
