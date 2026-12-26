// Един плейър на поредица. Само текущият запис получава src.
function filemanMediaPlaylist(root) {
    const doc = root.ownerDocument;
    const kind = root.dataset.kind;
    const list = root.querySelector('ol');
    if (!list || !['audio', 'video'].includes(kind) || root.querySelector('audio,video')) return;
    const tracks = Array.from(list.querySelectorAll('li[data-src] > a'));
    if (!tracks.length) return;

    const player = doc.createElement(kind);
    player.controls = true;
    player.preload = kind === 'video' ? 'metadata' : 'none';
    if (kind === 'video') player.playsInline = true;
    const error = doc.createElement('div');
    error.setAttribute('role', 'status');
    root.prepend(player, error);
    let index;

    function select(i, play) {
        const track = tracks[i];
        tracks[index]?.removeAttribute('aria-current');
        index = i;
        track.setAttribute('aria-current', 'true');
        player.setAttribute('aria-label', track.textContent);
        root.classList.remove('fm-playing');
        error.replaceChildren();
        player.src = track.parentElement.dataset.src;
        const top = track.parentElement.offsetTop;
        const bottom = top + track.parentElement.offsetHeight;
        if (top < list.scrollTop) list.scrollTop = top;
        else if (bottom > list.scrollTop + list.clientHeight) list.scrollTop = bottom - list.clientHeight;
        if (play) start();
    }

    function unavailable() {
        // Запазваме достъпа до файла дори при неподдържан кодек или прекъсната връзка.
        root.classList.remove('fm-playing');
        const link = tracks[index].cloneNode(true);
        link.removeAttribute('aria-current');
        error.replaceChildren(root.dataset.error + ' ', link);
    }

    function start() {
        const current = index;
        player.play().catch(reason => {
            // При забранено автоматично продължаване остава достъпен стандартният Play.
            if (index === current && reason.name !== 'AbortError' && reason.name !== 'NotAllowedError') unavailable();
        });
    }
    player.onerror = unavailable;
    player.onended = () => {
        if (root.isConnected && index + 1 < tracks.length) select(index + 1, true);
    };
    player.onplaying = () => {
        error.replaceChildren();
        root.classList.add('fm-playing');
    };
    player.onpause = () => root.classList.remove('fm-playing');
    tracks.forEach((track, i) => {
        track.onclick = event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button) return;
            event.preventDefault();
            if (i !== index || player.error) select(i, true);
            else if (player.paused) start();
            else player.pause();
        };
    });
    select(0, false);

    return () => {
        player.onended = player.onerror = player.onplaying = player.onpause = null;
        player.pause();
        player.removeAttribute('src');
        player.load();
        tracks.forEach(track => { track.onclick = null; });
        player.remove();
        error.remove();
    };
}

function initFilemanMediaPlaylists() {
    document.querySelectorAll('.fm-playlist:not([data-preview])').forEach(filemanMediaPlaylist);
}
