import { createCameraExpansion } from './nvr-expansion.js?v=20261126-1';

const channels = window.SENTRA_NVR_CHANNELS || [];
const grid = document.getElementById('nvr-grid');
const filter = document.getElementById('nvr-filter');
const expansion = createCameraExpansion();
let page = 0;
let players = [];
for (const [id, name] of new Map(channels.map(c => [c.nvr, c.nvrName]))) filter.add(new Option(name, id));
function player(channel) {
    const tile = document.createElement('article');
    tile.className = 'tile';
    tile.innerHTML = '<div class="video-wrap"><video muted playsinline controls></video><div class="video-notice"><p></p><button type="button">Coba lagi</button></div></div><footer><div><strong></strong><span class="stream-state" aria-live="polite"></span><small class="expanded-hint">Pilih Main stream (HD) untuk resolusi asli. Pergantian kualitas memerlukan koneksi baru.</small></div><div class="camera-actions"><button type="button" class="stream-quality" aria-pressed="false">Main stream (HD)</button><button type="button" class="expand-camera" aria-expanded="false">Perbesar</button></div></footer>';
    tile.setAttribute('aria-label', channel.name);
    tile.querySelector('strong').textContent = channel.name;
    const video = tile.querySelector('video');
    const state = tile.querySelector('.stream-state');
    const notice = tile.querySelector('.video-notice');
    const message = notice.querySelector('p');
    const qualityButton = tile.querySelector('.stream-quality');
    let main = false;
    let hls, timeout, watchdog;
    let stopped = false, lastTime = 0, lastAdvance = Date.now();
    function inform(text, kind = 'waiting') {
        state.textContent = kind === 'error' ? 'Video belum tersedia' : text;
        state.dataset.state = kind;
        message.textContent = text;
        notice.hidden = kind === 'playing';
    }
    function stop() {
        stopped = true;
        clearTimeout(timeout);
        clearInterval(watchdog);
        hls?.destroy();
        hls = null;
        video.pause();
        video.removeAttribute('src');
        video.load();
    }
    function fail(text) { stop(); inform(text, 'error'); }
    function play() { video.play().catch(() => { if (!stopped) inform('Tekan Coba lagi untuk memulai video.'); }); }
    function armStartupTimeout() {
        clearTimeout(timeout);
        if (!document.hidden) timeout = setTimeout(() => fail('Video belum diterima. Periksa gateway, akun dan codec.'), 35000);
    }
    function visibilityChanged() {
        clearTimeout(timeout);
        if (document.hidden || stopped) return;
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
                if (!data.fatal || stopped) return;
                const status = data.response?.code;
                fail(status === 401 || status === 403 ? 'Akses atau sesi berakhir. Masuk kembali ke Sentra.' : main ? 'Main stream belum dapat diputar. Coba kembali ke substream; format H.265 memerlukan dukungan browser.' : 'Video tidak tersedia atau codec tidak didukung. Periksa gateway dan konfigurasi NVR.');
            });
            hls.loadSource(url); hls.attachMedia(video);
        } else if (video.canPlayType('application/vnd.apple.mpegurl')) {
            video.src = url; play();
        } else { fail('Browser ini tidak mendukung pemutar HLS.'); return; }
        watchdog = setInterval(() => {
            if (!document.hidden && !stopped && !video.paused && Date.now() - lastAdvance > 15000 && video.currentTime > 0) fail('Tayangan berhenti menerima gambar. Coba lagi.');
        }, 3000);
    }
    video.addEventListener('timeupdate', () => {
        if (stopped || video.currentTime <= lastTime) return;
        lastTime = video.currentTime; lastAdvance = Date.now(); clearTimeout(timeout);
        inform('Video aktif · ' + (main ? 'Main stream' : 'Substream'), 'playing');
    });
    video.addEventListener('error', () => { if (!stopped) fail('Video gagal diputar. Periksa format dan koneksi.'); });
    notice.querySelector('button').addEventListener('click', start);
    function setMainStream(enabled) {
        if (main === enabled) return;
        main = enabled;
        qualityButton.textContent = main ? 'Kembali ke substream' : 'Main stream (HD)';
        qualityButton.setAttribute('aria-pressed', String(main));
        start();
    }
    qualityButton.disabled = !channel.mainUrl;
    qualityButton.addEventListener('click', () => setMainStream(!main));
    const expandButton = tile.querySelector('.expand-camera');
    expandButton.addEventListener('click', () => expansion.toggle(tile, expandButton, () => setMainStream(false)));
    if (!document.hidden) start();
    return { tile, stop, visibilityChanged };
}
function stopGrid() { expansion.close(false); players.forEach(p => p.stop()); players = []; }
function render() {
    stopGrid(); grid.replaceChildren();
    const visible = channels.filter(c => filter.value === 'all' || c.nvr === filter.value);
    grid.closest('.monitor').classList.toggle('has-channels', visible.length > 0);
    const count = Math.max(1, Math.ceil(visible.length / 4));
    page = Math.min(page, count - 1);
    document.getElementById('page-status').textContent = `Halaman ${page + 1} dari ${count}`;
    document.getElementById('previous').disabled = page === 0;
    document.getElementById('next').disabled = page >= count - 1;
    document.getElementById('empty').hidden = visible.length > 0;
    if (document.hidden) return;
    players = visible.slice(page * 4, page * 4 + 4).map(c => player(c));
    players.forEach(p => grid.append(p.tile));
}
filter.addEventListener('change', () => { page = 0; render(); });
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
render();
