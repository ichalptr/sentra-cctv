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
const mainFirst = new Set(channels.filter(c => c.gridMain).map(c => c.id));
let selectedNvr = 'all';
const search = document.getElementById('camera-query');
const reset = document.getElementById('clear-query');
const filter = document.getElementById('nvr-filter');
const filterTitle = document.getElementById('filter-title');
const filterQuery = document.getElementById('filter-query');
const normalize = value => value.trim().toLowerCase().replace(/\s+/g, ' ');
const keywords = new Map(channels.map(c => [c.id, normalize([c.area, c.alias, c.name, c.nvr, c.nvrName, 'D' + c.channel].join(' '))]));
let searchTimer;
let dirty = false;

// Reserve capacity for segment requests while slow cameras start on the same origin.
const pendingStarts = new Set();
const opening = new Set();
function startWaitingCameras() {
    if (document.hidden) return;
    for (const connect of pendingStarts) {
        if (opening.size >= 4) break;
        pendingStarts.delete(connect);
        opening.add(connect);
        connect();
    }
}

function player(channel) {
    const tile = document.createElement('article');
    tile.className = 'tile';
    tile.innerHTML = '<div class="video-wrap"><video muted playsinline controls tabindex="-1"></video><div class="video-notice"><p></p><button type="button">Coba lagi</button></div><div class="osd"><div class="osd-id"><strong></strong><small class="expanded-hint"></small></div><div class="camera-actions"><button type="button" class="stream-quality" aria-pressed="false">Main stream (HD)</button><button type="button" class="expand-camera" aria-expanded="false">Perbesar</button></div></div></div>';
    tile.setAttribute('aria-label', channel.name);
    const shortName = channel.alias || channel.area;
    tile.querySelector('strong').textContent = shortName && channel.nvrName
        ? [shortName, channel.nvrName, 'D' + channel.channel].join(' · ') : channel.name;
    tile.querySelector('strong').title = channel.name;
    if (playbackUrl) {
        const history = document.createElement('a');
        history.className = 'camera-history';
        history.href = playbackUrl + '?camera=' + encodeURIComponent(channel.id);
        history.textContent = 'Buka Playback';
        tile.querySelector('.camera-actions').prepend(history);
    }
    const video = tile.querySelector('video');
    const notice = tile.querySelector('.video-notice');
    const message = notice.querySelector('p');
    const qualityButton = tile.querySelector('.stream-quality');
    // Main-profile tiles in the grid still use the startup queue and page reuse.
    let gridMain = mainFirst.has(channel.id) && Boolean(channel.mainUrl);
    let triedAlternate = false;
    let main = false;
    let compatible = false;
    let generation = 0;
    let suspended = false, waitingForPlaylist = false;
    let hls, timeout, watchdog, retryTimer;
    let retryCount = 0, retryPending = false;
    let stopped = false, lastTime = 0, lastAdvance = Date.now();
    function inform(text, kind = 'waiting') {
        notice.hidden = kind === 'playing';
        notice.classList.toggle('buffering', kind === 'waiting');
        message.textContent = kind === 'error' ? text : '';
        notice.querySelector('button').hidden = kind !== 'error';
    }
    function stop() {
        pendingStarts.delete(connect);
        opening.delete(connect);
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
        stop();
        inform(text, 'error');
        startWaitingCameras();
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
        if (stopped || pendingStarts.has(connect)) return;
        lastAdvance = Date.now();
        if (video.currentTime <= 0) armStartupTimeout();
    }
    function start(useCompatible = false) {
        stop(); stopped = false; lastTime = 0; lastAdvance = Date.now();
        compatible = main && useCompatible && Boolean(channel.compatibleUrl);
        inform();
        if (!main && window.Hls?.isSupported()) pendingStarts.add(connect);
        else connect();
        startWaitingCameras();
    }
    function connect() {
        const active = generation;
        armStartupTimeout();
        const usingMain = main || gridMain;
        const url = usingMain ? channel.mainUrl : channel.url;
        if (compatible) {
            video.src = channel.compatibleUrl;
            play();
        } else if (window.Hls?.isSupported()) {
            hls = new window.Hls({ maxBufferLength: 8, backBufferLength: 0, liveSyncDurationCount: 2, manifestLoadingTimeOut: 30000, manifestLoadingMaxRetry: 0, levelLoadingMaxRetry: 1, fragLoadingMaxRetry: 1 });
            hls.on(window.Hls.Events.MANIFEST_PARSED, () => {
                if (generation !== active) return;
                opening.delete(connect);
                play();
                startWaitingCameras();
            });
            hls.on(window.Hls.Events.ERROR, (_, data) => {
                if (generation !== active || !data.fatal || stopped || suspended) return;
                const status = data.response?.code;
                if (status === 401) { fail('Sesi berakhir. Masuk kembali ke Sentra.', false); return; }
                if (status === 403) { fail('Anda tidak memiliki akses ke kamera ini.', false); return; }
                if (status === 409) { fail('Channel belum dimuat gateway. Jika berulang, jalankan ulang gateway Sentra.'); return; }
                if (status === 424) {
                    if (!main && !triedAlternate && channel.mainUrl && channel.url) {
                        triedAlternate = true;
                        gridMain = !gridMain;
                        updateQualityButton();
                        start();
                    } else {
                        fail(main ? 'Main stream gagal dimuat.' : 'Kedua profil video gagal dimuat. Periksa status kamera di NVR.');
                    }
                    return;
                }
                if (status === 502) { fail('Gateway gagal mengambil video. Periksa ' + (usingMain ? 'main stream' : 'substream') + ' channel ini di NVR.'); return; }
                if (status === 503) { fail('Gateway video kantor belum tersedia. Mencoba kembali…'); return; }
                if (main && channel.compatibleUrl && (!status || status < 400)) { start(true); return; }
                if (data.details === 'manifestIncompatibleCodecsError') { fail(usingMain ? 'Codec main stream tidak didukung browser.' : 'Codec substream tidak didukung. Periksa opsi H.264 di NVR.', false); return; }
                fail(main ? 'Main stream belum tersedia. Periksa sumber video di gateway.' : 'Gagal memutar video. Periksa gateway dan konfigurasi NVR.');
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
        if (!main && triedAlternate) {
            if (gridMain) mainFirst.add(channel.id);
            else mainFirst.delete(channel.id);
            triedAlternate = false;
        }
        retryCount = 0;
        lastTime = video.currentTime; lastAdvance = Date.now(); clearTimeout(timeout);
        if (!notice.hidden) inform('', 'playing');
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
    notice.querySelector('button').addEventListener('click', () => {
        triedAlternate = false;
        start();
    });
    function setMainStream(enabled) {
        if (gridMain || main === enabled || (enabled && !channel.mainUrl)) return;
        main = enabled;
        updateQualityButton();
        start();
    }
    function updateQualityButton() {
        qualityButton.hidden = gridMain;
        tile.querySelector('.expanded-hint').textContent = gridMain
            ? 'Tayangan ini sudah menggunakan main stream.'
            : 'Pilih Main stream (HD) untuk resolusi asli. Pergantian kualitas memerlukan koneksi baru.';
        qualityButton.textContent = main ? 'Kembali ke substream' : 'Main stream (HD)';
        qualityButton.setAttribute('aria-pressed', String(main));
    }
    qualityButton.disabled = !channel.mainUrl;
    updateQualityButton();
    qualityButton.addEventListener('click', () => setMainStream(!main));
    const expandButton = tile.querySelector('.expand-camera');
    expandButton.addEventListener('click', () => {
        expansion.toggle(tile, expandButton, () => setMainStream(false));
    });
    // Double-click a tile to enlarge it, like a recorder's own client. Buttons and links keep their own behavior.
    tile.addEventListener('dblclick', event => {
        if (tile.classList.contains('is-expanded') || event.target?.closest?.('button, a')) return;
        event.preventDefault?.();
        expandButton.click();
    });
    if (!document.hidden) start();
    function park() {
        if (opening.has(connect) || !hls?.levels?.length || stopped || main) return false;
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
        inform();
        armStartupTimeout();
        hls.startLoad(-1);
    }
    function dispose() { stop(); tile.remove(); }
    return { id: channel.id, tile, dispose, park, resume, visibilityChanged };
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
    const visible = channels.filter(c => {
        if (terms.length) return terms.every(word => /^d\d+$/.test(word) ? word === 'd' + c.channel : keywords.get(c.id).includes(word));
        if (selectedNvr.startsWith('area:')) return normalize(c.area || '') === normalize(selectedNvr.slice(5));
        return selectedNvr === 'all' || c.nvr === selectedNvr;
    });
    reset.hidden = !search.value && selectedNvr === 'all';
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
        let p = current.get(c.id);
        if (!p) {
            p = parked.get(c.id);
            if (p) { parked.delete(c.id); p.resume(); }
            else { p = player(c); grid.append(p.tile); }
        }
        p.tile.style.order = index;
        return p;
    });
    // The wall sizes itself to the cameras on this page: one, two, four, six or nine tiles.
    grid.dataset.count = String(players.length);
    startWaitingCameras();
}
function selectGroup(group) {
    selectedNvr = group;
    page = 0;
    for (const button of groupButtons) {
        const selected = button.value === group;
        button.setAttribute('aria-pressed', String(selected));
        if (selected) {
            filterTitle.textContent = group === 'all' ? 'Area & NVR' : button.textContent;
            filterTitle.title = filterTitle.textContent;
        }
    }
    render();
}
function showGroup(group) {
    clearTimeout(searchTimer);
    search.value = '';
    selectGroup(group);
}
for (const button of groupButtons) {
    button.addEventListener('click', () => {
        if (filter.open) filter.close();
        showGroup(button.value);
    });
}
search.addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => selectGroup('all'), 250);
});
reset.addEventListener('click', () => {
    showGroup('all');
    search.focus();
});
function filterGroups() {
    const terms = normalize(filterQuery.value).split(' ');
    let areas = 0, devices = 0;
    for (const button of groupButtons) {
        if (button.value === 'all') continue;
        const isArea = button.value.startsWith('area:');
        const label = normalize(button.textContent + (isArea ? '' : ' ' + button.value));
        button.hidden = !terms.every(term => label.includes(term));
        if (!button.hidden) {
            if (isArea) areas++;
            else devices++;
        }
    }
    document.getElementById('area-group').hidden = !areas;
    document.getElementById('recorder-group').hidden = !devices;
    document.getElementById('filter-empty').hidden = areas + devices > 0;
}
document.getElementById('open-filter').addEventListener('click', () => {
    filterQuery.value = '';
    filterGroups();
    filter.showModal();
    filter.querySelector('.filter-list').scrollTop = 0;
});
document.getElementById('close-filter').addEventListener('click', () => filter.close());
filterQuery.addEventListener('input', filterGroups);
document.getElementById('previous').addEventListener('click', () => { page = Math.max(0, page - 1); render(); });
document.getElementById('next').addEventListener('click', () => { page++; render(); });
document.addEventListener('visibilitychange', () => {
    // Switching apps keeps media sessions, layout and the selected quality intact.
    if (!document.hidden && (dirty || players.length === 0)) render();
    else players.forEach(p => p.visibilityChanged());
    startWaitingCameras();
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
