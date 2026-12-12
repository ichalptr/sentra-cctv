import { createCameraExpansion } from './nvr-expansion.js?v=20261201-console';
const channels = window.SENTRA_NVR_CHANNELS || [];
const grid = document.getElementById('nvr-grid');
const groupButtons = [...document.querySelectorAll('#nvr-filter button[value]')];
const playbackUrl = window.SENTRA_PLAYBACK_URL;
const expansion = createCameraExpansion();
let camerasPerPage = 9;
let page = 0;
let players = [];
const parked = new Map();
let selectedNvr = 'all';
const search = document.getElementById('camera-query');
const reset = document.getElementById('clear-query');
const layout = document.getElementById('focus-layout');
const normalize = value => value.trim().toLowerCase().replace(/\s+/g, ' ');
const keywords = new Map(channels.map(c => [c.id, normalize([c.area, c.alias, c.name, c.nvr, c.nvrName, 'D' + c.channel].join(' '))]));
let searchTimer;
let dirty = false;

function player(channel, focused) {
    const tile = document.createElement('article');
    tile.className = 'tile';
    tile.innerHTML = '<div class="video-wrap"><video muted playsinline controls tabindex="-1"></video><div class="video-notice"><p></p><button type="button">Coba lagi</button></div><div class="osd"><div class="osd-id"><span class="stream-state" aria-live="polite"></span><strong></strong><small class="expanded-hint">Pilih Main stream (HD) untuk resolusi asli. Pergantian kualitas memerlukan koneksi baru.</small></div><div class="camera-actions"><button type="button" class="stream-quality" aria-pressed="false">Main stream (HD)</button><button type="button" class="expand-camera" aria-expanded="false">Perbesar</button></div></div></div>';
    tile.setAttribute('aria-label', channel.name);
    tile.querySelector('strong').textContent = channel.name;
    tile.querySelector('strong').title = channel.name;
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
    let compatible = false;
    let generation = 0;
    let suspended = false, waitingForPlaylist = false;
    let hls, timeout, watchdog, retryTimer;
    let retryCount = 0, retryPending = false;
    let stopped = false, lastTime = 0, lastAdvance = Date.now();
    function inform(text, kind = 'waiting') {
        const changed = state.dataset.state !== kind;
        state.textContent = kind === 'error' ? 'Video belum tersedia' : text;
        state.dataset.state = kind;
        message.textContent = text;
        notice.hidden = kind === 'playing';
        if (changed) summarize();
    }
    function stop() {
        generation++;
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
    function start(useCompatible = false) {
        stop(); stopped = false; lastTime = 0; lastAdvance = Date.now();
        const active = generation;
        compatible = main && useCompatible && Boolean(channel.compatibleUrl);
        inform(compatible ? 'Menyiapkan main stream H.264 di server…' : main ? 'Menghubungkan main stream (HD)…' : 'Menghubungkan kamera…');
        armStartupTimeout();
        const url = main ? channel.mainUrl : channel.url;
        if (compatible) {
            video.src = channel.compatibleUrl;
            play();
        } else if (window.Hls?.isSupported()) {
            hls = new window.Hls({ maxBufferLength: 8, backBufferLength: 0, liveSyncDurationCount: 2, manifestLoadingTimeOut: 30000, manifestLoadingMaxRetry: 0, levelLoadingMaxRetry: 1, fragLoadingMaxRetry: 1 });
            hls.on(window.Hls.Events.MANIFEST_PARSED, () => { if (generation === active) play(); });
            hls.on(window.Hls.Events.ERROR, (_, data) => {
                if (generation !== active || !data.fatal || stopped || suspended) return;
                const status = data.response?.code;
                if (status === 401) { fail('Sesi berakhir. Masuk kembali ke Sentra.', false); return; }
                if (status === 403) { fail('Anda tidak memiliki akses ke kamera ini.', false); return; }
                if (status === 503) { fail('Gateway video kantor belum tersedia. Mencoba kembali…'); return; }
                if (main && channel.compatibleUrl && (!status || status < 400)) { start(true); return; }
                fail(main ? 'Main stream belum tersedia. Periksa sumber video di gateway.' : 'Video tidak tersedia atau codec tidak didukung. Periksa gateway dan konfigurasi NVR.');
            });
            hls.on(window.Hls.Events.LEVEL_UPDATED, () => {
                if (generation !== active || !waitingForPlaylist || suspended || stopped) return;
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
        inform('Video aktif · ' + (compatible ? 'Main stream H.264' : main ? 'Main stream' : 'Substream'), 'playing');
    });
    video.addEventListener('error', () => {
        if (stopped || suspended || !video.error) return;
        if (main && !compatible && channel.compatibleUrl && [3, 4].includes(video.error.code)) {
            start(true);
            return;
        }
        fail(compatible ? 'Konversi HD gagal. Periksa FFmpeg dan gateway di PC Sentra.' : 'Video gagal diputar. Periksa format dan koneksi.');
    });
    video.addEventListener('ended', () => {
        if (compatible && !stopped && !suspended && video.ended) start(true);
    });
    notice.querySelector('button').addEventListener('click', () => start());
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
    // Double-click a tile to enlarge it, like a recorder's own client. Buttons and links keep their own behavior.
    tile.addEventListener('dblclick', event => {
        if (tile.classList.contains('is-expanded') || event.target?.closest?.('button, a')) return;
        event.preventDefault?.();
        expandButton.click();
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
    return { id: channel.id, tile, dispose, park, resume, setFocus, visibilityChanged, status: () => state.dataset.state };
}
function summarize() {
    const counts = { playing: 0, waiting: 0, error: 0 };
    for (const p of players) {
        const kind = p.status();
        counts[kind in counts ? kind : 'waiting']++;
    }
    for (const kind of Object.keys(counts)) document.getElementById('count-' + kind).textContent = String(counts[kind]);
}
function stopGrid() {
    expansion.close(false);
    for (const p of [...players, ...parked.values()]) p.dispose();
    parked.clear();
    players = [];
}
function render() {
    expansion.close(false);
    const terms = normalize(search.value).split(' ').filter(Boolean);
    const focus = camerasPerPage === 6;
    const visible = channels.filter(c => {
        if (terms.length) return terms.every(word => keywords.get(c.id).includes(word));
        if (selectedNvr.startsWith('area:')) return normalize(c.area || '') === normalize(selectedNvr.slice(5));
        return selectedNvr === 'all' || c.nvr === selectedNvr;
    });
    reset.hidden = !search.value && selectedNvr === 'all';
    grid.classList.toggle('focus-grid', focus);
    document.getElementById('live-camera-count').textContent = `${visible.length} kamera terdaftar`;
    grid.closest('.monitor').classList.toggle('has-channels', visible.length > 0);
    const count = Math.max(1, Math.ceil(visible.length / camerasPerPage));
    page = Math.min(page, count - 1);
    document.getElementById('page-status').textContent = `Halaman ${page + 1} dari ${count}`;
    document.getElementById('previous').disabled = page === 0;
    document.getElementById('next').disabled = page >= count - 1;
    document.getElementById('empty').hidden = channels.length > 0;
    document.getElementById('no-matches').hidden = !channels.length || visible.length > 0;
    dirty = document.hidden;
    if (dirty) return;
    const requested = visible.slice(page * camerasPerPage, (page + 1) * camerasPerPage);
    grid.classList.toggle('one-result', requested.length === 1 && (terms.length > 0 || selectedNvr !== 'all'));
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
        const primary = focus && index === 0 && requested.length > 1;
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
    // The wall sizes itself to the cameras on this page: one, two, four, six or nine tiles.
    grid.dataset.count = String(players.length);
    summarize();
}
function selectGroup(group) {
    selectedNvr = group;
    page = 0;
    for (const button of groupButtons) {
        button.setAttribute('aria-pressed', String(button.value === group));
    }
    render();
}
function showGroup(group) {
    clearTimeout(searchTimer);
    search.value = '';
    selectGroup(group);
}
for (const button of groupButtons) {
    button.addEventListener('click', () => showGroup(button.value));
}
search.addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => selectGroup('all'), 250);
});
reset.addEventListener('click', () => {
    showGroup('all');
    search.focus();
});
layout.addEventListener('click', () => {
    camerasPerPage = camerasPerPage === 9 ? 6 : 9;
    layout.setAttribute('aria-pressed', String(camerasPerPage === 6));
    page = 0;
    render();
});
document.getElementById('previous').addEventListener('click', () => { page = Math.max(0, page - 1); render(); });
document.getElementById('next').addEventListener('click', () => { page++; render(); });
document.addEventListener('visibilitychange', () => {
    // Switching apps keeps media sessions, layout and the selected quality intact.
    if (!document.hidden && (dirty || players.length === 0)) render();
    else players.forEach(p => p.visibilityChanged());
});
const wallButton = document.getElementById('wall-mode');
function setWallMode(on) {
    document.body.classList.toggle('wall-mode', on);
    wallButton.setAttribute('aria-pressed', String(on));
    wallButton.textContent = on ? 'Keluar layar penuh' : 'Layar penuh';
}
wallButton.addEventListener('click', () => {
    const on = !document.body.classList.contains('wall-mode');
    setWallMode(on);
    if (on) document.documentElement?.requestFullscreen?.().catch(() => {});
    else if (document.fullscreenElement) document.exitFullscreen?.().catch(() => {});
});
document.addEventListener('fullscreenchange', () => { if (!document.fullscreenElement) setWallMode(false); });
window.addEventListener('pagehide', stopGrid);
window.addEventListener('pageshow', event => {
    if (!event.persisted || document.hidden) return;
    render();
});
selectGroup('all');
