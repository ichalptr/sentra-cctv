import { createCameraExpansion } from './nvr-expansion.js?v=20261201-console';

const channels = window.SENTRA_NVR_CHANNELS || [];
const grid = document.getElementById('nvr-grid');
const groupButtons = [...document.querySelectorAll('#nvr-filter button[value]')];
const playbackUrl = window.SENTRA_PLAYBACK_URL;
const expansion = createCameraExpansion();
const camerasPerPage = 9;
let page = 0;
let players = [];
const parked = new Map();
let selectedNvr = 'all';
const editor = document.getElementById('live-view-editor');
const editorForm = document.getElementById('live-view-form');
const layoutInput = document.getElementById('live-view-layout');
const mainInput = document.getElementById('live-view-main');
const cameraInputs = [...editorForm.querySelectorAll('input[name="view-camera"]')];
const customButton = groupButtons.find(button => button.value === 'custom');
const storageKey = 'sentra.live-view.' + editor.dataset.user;
const availableIds = new Set(channels.map(channel => channel.id));
const limits = { grid: 9, focus: 6 };
let customView = null;
try {
    const stored = JSON.parse(window.localStorage.getItem(storageKey));
    if (stored && Object.hasOwn(limits, stored.layout) && Array.isArray(stored.cameras)) {
        const cameras = [...new Set(stored.cameras.filter(id => availableIds.has(id)))].slice(0, limits[stored.layout]);
        if (cameras.length) {
            customView = { layout: stored.layout, cameras, main: cameras.includes(stored.main) ? stored.main : cameras[0] };
        }
    }
} catch {
    // Live View also works when the browser blocks local storage.
}
if (customButton) customButton.disabled = !customView;

function player(channel, focused) {
    const tile = document.createElement('article');
    tile.className = 'tile';
    tile.innerHTML = '<div class="video-wrap"><video muted playsinline controls></video><div class="video-notice"><p></p><button type="button">Coba lagi</button></div></div><footer><div><strong></strong><span class="stream-state" aria-live="polite"></span><small class="expanded-hint">Pilih Main stream (HD) untuk resolusi asli. Pergantian kualitas memerlukan koneksi baru.</small></div><div class="camera-actions"><button type="button" class="stream-quality" aria-pressed="false">Main stream (HD)</button><button type="button" class="expand-camera" aria-expanded="false">Perbesar</button></div></footer>';
    tile.setAttribute('aria-label', channel.name);
    tile.querySelector('strong').textContent = channel.name;
    if (playbackUrl) {
        const history = document.createElement('a');
        history.className = 'camera-history';
        history.href = playbackUrl + '?camera=' + encodeURIComponent(channel.id);
        history.textContent = 'Buka Playback';
        tile.querySelector('.camera-actions').prepend(history);
    }
    const video = tile.querySelector('video');
    const state = tile.querySelector('.stream-state');
    const notice = tile.querySelector('.video-notice');
    const message = notice.querySelector('p');
    const qualityButton = tile.querySelector('.stream-quality');
    let focus = focused;
    let main = focus && Boolean(channel.mainUrl);
    let automaticMain = main;
    let suspended = false, waitingForPlaylist = false;
    let hls, timeout, watchdog, retryTimer;
    let retryCount = 0, retryPending = false;
    let stopped = false, lastTime = 0, lastAdvance = Date.now();
    function inform(text, kind = 'waiting') {
        state.textContent = kind === 'error' ? 'Video belum tersedia' : text;
        state.dataset.state = kind;
        message.textContent = text;
        notice.hidden = kind === 'playing';
    }
    function stop() {
        stopped = true;
        waitingForPlaylist = false;
        retryPending = false;
        clearTimeout(retryTimer);
        clearTimeout(timeout);
        clearInterval(watchdog);
        hls?.destroy();
        hls = null;
        video.pause();
        video.removeAttribute('src');
        video.load();
    }
    function fail(text, retry = true) {
        if (automaticMain && retry) {
            automaticMain = false;
            setMainStream(false);
            return;
        }
        stop();
        inform(text, 'error');
        if (!retry) return;
        retryPending = true;
        const delay = Math.min(30000, 2000 * 2 ** Math.min(retryCount++, 4));
        retryTimer = setTimeout(() => { if (retryPending && !document.hidden) start(); }, delay);
    }
    function play() { if (suspended || stopped) return; video.play().catch(() => { if (!stopped) inform('Tekan Coba lagi untuk memulai video.'); }); }
    function armStartupTimeout() {
        clearTimeout(timeout);
        if (!document.hidden) timeout = setTimeout(() => fail('Video belum diterima. Periksa gateway, akun dan codec.'), 35000);
    }
    function visibilityChanged() {
        clearTimeout(timeout);
        if (document.hidden) return;
        if (retryPending) { start(); return; }
        if (stopped) return;
        lastAdvance = Date.now();
        if (video.currentTime <= 0) armStartupTimeout();
    }
    function start() {
        stop(); stopped = false; lastTime = 0; lastAdvance = Date.now();
        inform(main ? 'Menghubungkan main stream (HD)…' : 'Menghubungkan kamera…');
        armStartupTimeout();
        const url = main ? channel.mainUrl : channel.url;
        if (window.Hls?.isSupported()) {
            hls = new window.Hls({ maxBufferLength: 8, backBufferLength: 0, liveSyncDurationCount: 2, manifestLoadingTimeOut: 30000, manifestLoadingMaxRetry: 0, levelLoadingMaxRetry: 1, fragLoadingMaxRetry: 1 });
            hls.on(window.Hls.Events.MANIFEST_PARSED, play);
            hls.on(window.Hls.Events.ERROR, (_, data) => {
                if (!data.fatal || stopped || suspended) return;
                const status = data.response?.code;
                if (status === 401) { fail('Sesi berakhir. Masuk kembali ke Sentra.', false); return; }
                if (status === 403) { fail('Anda tidak memiliki akses ke kamera ini.', false); return; }
                if (status === 503) { fail('Gateway video kantor belum tersedia. Mencoba kembali…'); return; }
                fail(main ? 'Main stream belum dapat diputar. Coba kembali ke substream; format H.265 memerlukan dukungan browser.' : 'Video tidak tersedia atau codec tidak didukung. Periksa gateway dan konfigurasi NVR.');
            });
            hls.on(window.Hls.Events.LEVEL_UPDATED, () => {
                if (!waitingForPlaylist || suspended || stopped) return;
                waitingForPlaylist = false;
                const live = hls.liveSyncPosition;
                if (Number.isFinite(live)) video.currentTime = live;
                lastTime = video.currentTime;
                play();
            });
            hls.loadSource(url); hls.attachMedia(video);
        } else if (video.canPlayType('application/vnd.apple.mpegurl')) {
            video.src = url; play();
        } else { fail('Browser ini tidak mendukung pemutar HLS.', false); return; }
        watchdog = setInterval(() => {
            if (!document.hidden && !suspended && !stopped && !video.paused && Date.now() - lastAdvance > 15000 && video.currentTime > 0) fail('Tayangan berhenti menerima gambar. Coba lagi.');
        }, 3000);
    }
    video.addEventListener('timeupdate', () => {
        if (stopped || suspended || waitingForPlaylist || video.currentTime <= lastTime) return;
        retryCount = 0;
        lastTime = video.currentTime; lastAdvance = Date.now(); clearTimeout(timeout);
        inform('Video aktif · ' + (main ? 'Main stream' : 'Substream'), 'playing');
    });
    video.addEventListener('error', () => { if (!stopped && !suspended) fail('Video gagal diputar. Periksa format dan koneksi.'); });
    notice.querySelector('button').addEventListener('click', start);
    function setMainStream(enabled) {
        if (main === enabled || (enabled && !channel.mainUrl)) return;
        main = enabled;
        updateQualityButton();
        start();
    }
    function updateQualityButton() {
        qualityButton.textContent = main ? 'Kembali ke substream' : 'Main stream (HD)';
        qualityButton.setAttribute('aria-pressed', String(main));
    }
    function setFocus(enabled) {
        if (focus === enabled) {
            if (!focus && main) setMainStream(false);
            return;
        }
        focus = enabled;
        automaticMain = focus && Boolean(channel.mainUrl);
        setMainStream(automaticMain);
    }
    qualityButton.disabled = !channel.mainUrl;
    updateQualityButton();
    qualityButton.addEventListener('click', () => { automaticMain = false; setMainStream(!main); });
    const expandButton = tile.querySelector('.expand-camera');
    expandButton.addEventListener('click', () => {
        const gridMain = main;
        expansion.toggle(tile, expandButton, () => setMainStream(focus && gridMain));
    });
    if (!document.hidden) start();
    function park() {
        if (!hls?.levels?.length || stopped || main) return false;
        suspended = true;
        clearTimeout(timeout);
        hls.stopLoad();
        video.pause();
        tile.hidden = true;
        return true;
    }
    function resume() {
        tile.hidden = false;
        suspended = false;
        waitingForPlaylist = true;
        lastAdvance = Date.now();
        inform('Menyelaraskan tayangan langsung…');
        armStartupTimeout();
        hls.startLoad(-1);
    }
    function dispose() { stop(); tile.remove(); }
    return { id: channel.id, tile, dispose, park, resume, setFocus, visibilityChanged };
}
function stopGrid() {
    expansion.close(false);
    for (const p of [...players, ...parked.values()]) p.dispose();
    parked.clear();
    players = [];
}
function render() {
    expansion.close(false);
    const custom = selectedNvr === 'custom' ? customView : null;
    const focus = custom?.layout === 'focus';
    const visible = custom
        ? channels.filter(c => custom.cameras.includes(c.id))
        : channels.filter(c => selectedNvr === 'all' || c.nvr === selectedNvr);
    if (focus) visible.sort((a, b) => Number(b.id === custom.main) - Number(a.id === custom.main));
    grid.classList.toggle('focus-grid', focus);
    document.getElementById('live-camera-count').textContent = `${visible.length} kamera terdaftar`;
    grid.closest('.monitor').classList.toggle('has-channels', visible.length > 0);
    const count = custom ? 1 : Math.max(1, Math.ceil(visible.length / camerasPerPage));
    page = Math.min(page, count - 1);
    document.getElementById('page-status').textContent = `Halaman ${page + 1} dari ${count}`;
    document.getElementById('previous').disabled = page === 0;
    document.getElementById('next').disabled = page >= count - 1;
    document.getElementById('empty').hidden = visible.length > 0;
    if (document.hidden) return;
    const requested = custom ? visible : visible.slice(page * camerasPerPage, (page + 1) * camerasPerPage);
    const ids = new Set(requested.map(c => c.id));
    const current = new Map(players.map(p => [p.id, p]));
    // Retain only the previous page. Parked HLS players have no active downloads.
    for (const [id, p] of parked) {
        if (!ids.has(id)) { p.dispose(); parked.delete(id); }
    }
    for (const p of players) {
        if (ids.has(p.id)) continue;
        if (p.park()) parked.set(p.id, p);
        else p.dispose();
    }
    players = requested.map((c, index) => {
        const primary = focus && c.id === custom.main;
        let p = current.get(c.id);
        if (!p) {
            p = parked.get(c.id);
            if (p) { parked.delete(c.id); p.resume(); }
            else { p = player(c, primary); grid.append(p.tile); }
        }
        p.setFocus(primary);
        p.tile.classList.toggle('focus-primary', primary);
        p.tile.style.order = index;
        return p;
    });
}
function selectGroup(group) {
    selectedNvr = group;
    page = 0;
    for (const button of groupButtons) {
        button.setAttribute('aria-pressed', String(button.value === group));
    }
    render();
}
for (const button of groupButtons) {
    button.addEventListener('click', () => {
        if (selectedNvr !== button.value) selectGroup(button.value);
    });
}
function selectedCameras() {
    return cameraInputs.filter(input => input.checked).map(input => input.value);
}
function syncEditor() {
    document.getElementById('live-view-error').hidden = true;
    const ids = selectedCameras();
    const layout = layoutInput.value;
    document.getElementById('live-view-selection').textContent = `${ids.length} dari maksimal ${limits[layout]} kamera dipilih`;
    document.getElementById('live-view-main-field').hidden = layout !== 'focus';
    for (const option of mainInput.options) option.disabled = Boolean(option.value) && !ids.includes(option.value);
    if (!ids.includes(mainInput.value)) mainInput.value = ids[0] || '';
}
const editorError = document.getElementById('live-view-error');
document.getElementById('edit-live-view').addEventListener('click', () => {
    layoutInput.value = customView?.layout || 'grid';
    cameraInputs.forEach(input => { input.checked = customView?.cameras.includes(input.value) || false; });
    syncEditor();
    if (customView?.main) mainInput.value = customView.main;
    editorError.hidden = true;
    editor.showModal();
});
document.getElementById('close-live-view').addEventListener('click', () => editor.close());
editorForm.addEventListener('change', syncEditor);
editorForm.addEventListener('submit', event => {
    event.preventDefault();
    const layout = layoutInput.value;
    const cameras = selectedCameras();
    if (!cameras.length || cameras.length > limits[layout]) {
        editorError.textContent = `Pilih 1 hingga ${limits[layout]} kamera.`;
        editorError.hidden = false;
        return;
    }
    if (layout === 'focus' && !cameras.includes(mainInput.value)) {
        editorError.textContent = 'Pilih kamera utama dari daftar kamera yang dicentang.';
        editorError.hidden = false;
        return;
    }
    const view = { layout, cameras, main: layout === 'focus' ? mainInput.value : null };
    try {
        window.localStorage.setItem(storageKey, JSON.stringify(view));
    } catch {
        editorError.textContent = 'Browser tidak dapat menyimpan tampilan. Periksa izin penyimpanan situs.';
        editorError.hidden = false;
        return;
    }
    customView = view;
    customButton.disabled = false;
    editor.close();
    selectGroup('custom');
});
document.getElementById('previous').addEventListener('click', () => { page = Math.max(0, page - 1); render(); });
document.getElementById('next').addEventListener('click', () => { page++; render(); });
document.addEventListener('visibilitychange', () => {
    // Switching apps keeps media sessions, layout and the selected quality intact.
    if (!document.hidden && players.length === 0) render();
    else players.forEach(p => p.visibilityChanged());
});
window.addEventListener('pagehide', stopGrid);
window.addEventListener('pageshow', event => {
    if (!event.persisted || document.hidden) return;
    render();
});
selectGroup(customView ? 'custom' : 'all');
