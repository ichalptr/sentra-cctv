const video = document.getElementById('recording-player');
const timeline = document.getElementById('recording-timeline');
const position = document.getElementById('recording-position');
const clock = document.getElementById('recording-clock');
const status = document.getElementById('recording-status');
const startButton = document.getElementById('recording-start');
const first = Number(position.min);
let last = Number(position.max);
const midnight = Number(timeline.dataset.midnight);
const unavailable = 'Segmen rekaman gagal dimuat. Coba putar ulang posisi ini atau geser ke waktu lain.';
const codecError = 'Format video tidak didukung pemutar ini. Jika rekaman H.265, periksa HEVC Video Extensions dan dukungan dekoder di PC ini.';
const decodeError = 'Video gagal didekode. Coba waktu lain. Jika semua rekaman H.265 gagal, periksa dukungan HEVC di PC ini.';

function playbackMediaError(data) {
    if (data?.details === 'manifestIncompatibleCodecsError' || data?.details === 'bufferIncompatibleCodecsError') return codecError;
    if (video.error?.code === 4) return codecError;
    if (video.error?.code === 3) return decodeError;
    return unavailable;
}
let player;
let request;
let generation = 0;
let activeClip = null;
let preferCompatible = false;
let usingCompatible = false;
let firstFrame = null;
let dragging = false;
let ranges = null;
const coverage = document.getElementById('recording-coverage');
const availability = document.getElementById('recording-availability');
const refresh = document.getElementById('recording-refresh');

function timeLabel(timestamp) {
    const seconds = timestamp - midnight;
    const parts = [Math.floor(seconds / 3600), Math.floor(seconds / 60) % 60, seconds % 60];
    return parts.map(part => String(part).padStart(2, '0')).join(':');
}

function showPosition(timestamp) {
    position.value = String(timestamp);
    const label = timeLabel(timestamp) + ' WIB';
    clock.textContent = label;
    position.setAttribute('aria-valuetext', label);
}

function renderTicks() {
    const ticks = document.getElementById('recording-ticks');
    if (!ticks) return;
    const span = Math.max(1, last + 1 - first);
    const step = span > 12 * 3600 ? 3 : span > 6 * 3600 ? 2 : 1;
    const marks = [];
    for (let hour = Math.ceil((first - midnight) / 3600); midnight + hour * 3600 <= last; hour++) {
        if (hour % step) continue;
        const mark = document.createElement('span');
        mark.style.left = ((midnight + hour * 3600 - first) / span * 100) + '%';
        mark.textContent = String(hour).padStart(2, '0') + ':00';
        marks.push(mark);
    }
    ticks.replaceChildren(...marks);
}

function stopMedia() {
    activeClip = null;
    usingCompatible = false;
    firstFrame = null;
    player?.destroy();
    player = null;
    video.pause();
    video.removeAttribute('src');
    video.load();
}

function fail(message) {
    stopMedia();
    status.textContent = message;
}

function playCompatible(clip) {
    if (!clip.compatibleUrl) {
        fail('Format rekaman gagal diputar. Pasang ffmpeg.exe di storage/app/private/bin pada PC Sentra untuk memutar versi H.264.');
        return;
    }
    preferCompatible = true;
    if (elapsed() >= 1) {
        moveTo(Math.min(clip.end - 1, clip.start + Math.floor(elapsed())));
        return;
    }
    usingCompatible = true;
    player?.destroy();
    player = null;
    firstFrame = null;
    status.textContent = 'Server sedang mengambil dan menyiapkan rekaman H.264…';
    video.src = clip.compatibleUrl;
    video.play().catch(error => {
        if (activeClip === clip && usingCompatible && error.name === 'NotAllowedError') {
            status.textContent = 'Tekan tombol putar pada video untuk mulai.';
        }
    });
}

async function compatibleFailure(clip) {
    const action = generation;
    let retryAfter = 0;
    let message = 'Pemutar berhenti sebelum klip H.264 selesai. Periksa waktu yang sama di Playback NVR.';
    try {
        const url = new URL(clip.compatibleUrl, window.location.href);
        url.searchParams.set('status', '1');
        const response = await fetch(url, { cache: 'no-store', headers: { Accept: 'application/json' } });
        if (response.ok) {
            const detail = await response.json();
            message = detail.message || message;
            retryAfter = detail.retryAfter;
        }
    } catch { /* Keep the local player message if the status request fails. */ }
    if (activeClip !== clip || generation !== action) return;
    if (!clip.retriedBusy && firstFrame === null && retryAfter > 0 && retryAfter <= 60 && !dragging) {
        stopMedia();
        status.textContent = message + ' Mencoba lagi dalam ' + retryAfter + ' detik.';
        const timer = setTimeout(() => {
            if (generation === action && !dragging) void loadAt(clip.start, { ...clip, retriedBusy: true });
        }, retryAfter * 1000);
        request.signal.addEventListener('abort', () => clearTimeout(timer), { once: true });
        return;
    }
    fail(message);
}

function indexUrl() {
    const url = new URL(timeline.dataset.endpoint);
    url.searchParams.set('camera', timeline.dataset.camera);
    url.searchParams.set('date', timeline.dataset.date);
    return url;
}

async function refreshCoverage() {
    refresh.disabled = true;
    availability.textContent = 'Membaca ketersediaan rekaman dari NVR…';
    try {
        const url = indexUrl();
        url.searchParams.set('coverage', '1');
        const response = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
        if (!response.ok) throw new Error();
        const data = await response.json();
        ranges = data.ranges;
        last = data.until - 1;
        position.max = String(last);
        document.getElementById('recording-day-end').textContent = timeLabel(last);
        renderTicks();
        coverage.dataset.status = 'ready';
        const rangeList = document.getElementById('recording-range-list');
        coverage.replaceChildren();
        rangeList.replaceChildren();
        document.getElementById('recording-ranges').hidden = ranges.length === 0;
        const span = Math.max(1, data.until - first);
        for (const range of ranges) {
            const marker = document.createElement('span');
            marker.style.left = ((range.start - first) / span * 100) + '%';
            marker.style.width = ((range.end - range.start) / span * 100) + '%';
            coverage.append(marker);
            const row = document.createElement('li');
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = timeLabel(range.start) + ' – ' + (range.end === midnight + 86400 ? '24:00:00' : timeLabel(range.end)) + ' WIB';
            button.addEventListener('click', () => moveTo(range.start));
            row.append(button);
            rangeList.append(row);
        }
        availability.textContent = ranges.length ? 'Hijau: rekaman tersedia. Abu-abu: indeks tidak mencatat rekaman.' : 'NVR tidak mencatat rekaman pada tanggal ini.';
    } catch {
        ranges = null;
        coverage.replaceChildren();
        delete coverage.dataset.status;
        document.getElementById('recording-ranges').hidden = true;
        availability.textContent = 'Ketersediaan belum terverifikasi. Coba perbarui indeks NVR.';
    } finally {
        refresh.disabled = false;
    }
}

function moveTo(timestamp) {
    const target = Math.min(last, Math.max(first, timestamp));
    dragging = false;
    showPosition(target);
    void loadAt(target);
}

async function loadAt(timestamp, prefetched = null) {
    request?.abort();
    const controller = new AbortController();
    request = controller;
    const action = ++generation;
    stopMedia();
    if (ranges && !ranges.some(range => range.start <= timestamp && timestamp < range.end)) {
        status.textContent = 'NVR tidak mencatat rekaman pada posisi ini. Pilih rentang hijau atau buka daftar rentang rekaman.';
        return;
    }
    status.textContent = 'Menghubungkan rekaman pukul ' + timeLabel(timestamp) + ' WIB…';
    try {
        let clip = prefetched;
        if (!clip) {
            const url = indexUrl();
            url.searchParams.set('start', timeline.dataset.date + 'T' + timeLabel(timestamp));
            const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: controller.signal });
            if (!response.ok) {
                const messages = {401: 'Sesi berakhir. Masuk kembali ke Sentra.', 403: 'Anda tidak memiliki akses rekaman ini.', 429: 'Terlalu banyak permintaan. Tunggu sebentar lalu coba lagi.'};
                const detail = response.status === 422 ? await response.json() : null;
                throw new Error(messages[response.status] || detail?.message || unavailable);
            }
            clip = await response.json();
        }
        if (action !== generation) return;
        activeClip = clip;
        const begin = () => {
            if (action !== generation || activeClip !== clip) return;
            video.play().catch(() => {
                if (action === generation && activeClip === clip && !video.error) status.textContent = 'Tekan tombol putar pada video untuk mulai.';
            });
        };
        if (preferCompatible && clip.compatibleUrl) {
            playCompatible(clip);
        } else if (window.Hls?.isSupported()) {
            player = new window.Hls({ manifestLoadingTimeOut: 30000, manifestLoadingMaxRetry: 0, startPosition: 0 });
            player.on(window.Hls.Events.ERROR, (_, data) => {
                if (!data.fatal || action !== generation || activeClip !== clip || usingCompatible) return;
                const code = data.response?.code;
                const messages = {401: 'Sesi berakhir. Masuk kembali ke Sentra.', 403: 'Anda tidak memiliki akses rekaman ini.', 503: 'Gateway video kantor belum tersedia.'};
                if (!messages[code] && data.type !== window.Hls.ErrorTypes.MEDIA_ERROR && reachedBoundary(4)) finishClip();
                else if (clip.compatibleUrl && [502, 503].includes(code)) playCompatible(clip);
                else if ((!code || code < 400) && [codecError, decodeError].includes(playbackMediaError(data))) playCompatible(clip);
                else fail(messages[code] || playbackMediaError(data));
            });
            player.on(window.Hls.Events.MANIFEST_PARSED, begin);
            player.loadSource(clip.url);
            player.attachMedia(video);
        } else if (video.canPlayType('application/vnd.apple.mpegurl')) {
            video.src = clip.url;
            begin();
        } else {
            playCompatible(clip);
        }
    } catch (error) {
        if (action === generation) fail(error.name === 'AbortError' || error instanceof TypeError ? unavailable : error.message);
    }
}

function elapsed() {
    return firstFrame === null ? 0 : Math.max(0, video.currentTime - firstFrame);
}

function clipEnd() {
    const range = ranges?.find(item => item.start <= activeClip.start && activeClip.start < item.end);
    return Math.min(activeClip.end, range?.end ?? Infinity);
}

function reachedBoundary(tolerance = 0) {
    return activeClip && firstFrame !== null && elapsed() >= Math.max(0, clipEnd() - activeClip.start - tolerance);
}

function finishClip() {
    const boundary = clipEnd();
    const nextRange = ranges?.find(range => range.end > boundary);
    const next = ranges && !nextRange ? null : Math.max(boundary, nextRange?.start ?? boundary);
    if (next !== null && next <= last) {
        if (!dragging) showPosition(next);
        void loadAt(next);
    } else {
        stopMedia();
        if (!dragging) showPosition(Math.min(last, boundary));
        status.textContent = 'Pemutaran untuk tanggal ini selesai. Pilih posisi lain atau buka tanggal lain.';
    }
}

video.addEventListener('playing', () => {
    if (!activeClip) return;
    firstFrame ??= video.currentTime;
    status.textContent = 'Memutar rekaman NVR';
});
video.addEventListener('timeupdate', () => {
    if (!activeClip || firstFrame === null) return;
    if (reachedBoundary()) {
        finishClip();
    } else if (!dragging) {
        showPosition(Math.min(last, activeClip.start + Math.floor(elapsed())));
    }
});
video.addEventListener('ended', () => {
    if (!activeClip) return;
    if (reachedBoundary(4)) finishClip();
    else if (usingCompatible) void compatibleFailure(activeClip);
    else fail('Rekaman berakhir sebelum batas segmen. Geser timeline atau lanjutkan ke waktu berikutnya.');
});
video.addEventListener('error', () => {
    if (!activeClip || !video.error) return;
    if (usingCompatible) void compatibleFailure(activeClip);
    else if ([3, 4].includes(video.error.code)) playCompatible(activeClip);
    else fail(playbackMediaError());
});
position.addEventListener('input', () => {
    dragging = true;
    showPosition(Number(position.value));
});
position.addEventListener('change', () => moveTo(Number(position.value)));
startButton.addEventListener('click', () => moveTo(Number(position.value)));
document.getElementById('recording-back').addEventListener('click', () => moveTo(Number(position.value) - 300));
document.getElementById('recording-forward').addEventListener('click', () => moveTo(Number(position.value) + 300));

showPosition(Number(position.value));
renderTicks();
refresh.addEventListener('click', () => void refreshCoverage());
void refreshCoverage();
const initialClip = JSON.parse(timeline.dataset.clip);
if (initialClip) void loadAt(initialClip.start, initialClip);

function setupDownloads() {
    const form = document.getElementById('download-form');
    if (!form) return;
    const panel = document.getElementById('download-panel');
    const open = document.getElementById('open-download');
    const clip = document.getElementById('download-clip');
    const info = document.getElementById('download-status');
    const links = document.getElementById('download-parts');
    const batch = document.getElementById('download-all');
    const stop = document.getElementById('download-stop');
    const date = document.querySelector('.playback-search input[name=date]');
    let transfer;
    let folder;
    let completed = 0;

    function reset() {
        links.replaceChildren();
        info.textContent = '';
        batch.hidden = true;
        folder = null;
        completed = 0;
        clip.hidden = form.elements.mode.value === 'day';
        clip.querySelectorAll('input').forEach(input => input.disabled = clip.hidden);
    }

    function busy(value) {
        form.inert = batch.disabled = value;
        links.inert = value;
        stop.hidden = !value;
        if (!value) transfer = null;
    }

    function usePosition() {
        form.elements.time.value = timeLabel(Number(position.value));
        reset();
    }

    open.addEventListener('click', () => {
        panel.hidden = !panel.hidden;
        open.setAttribute('aria-expanded', String(!panel.hidden));
        if (!panel.hidden && !transfer && !links.childElementCount) usePosition();
    });
    form.addEventListener('input', reset);
    document.getElementById('download-current').addEventListener('click', usePosition);
    stop.addEventListener('click', () => transfer?.abort());

    async function checkedFetch(url, options = {}) {
        const response = await fetch(url, { ...options, signal: transfer.signal, cache: 'no-store', headers: { Accept: 'application/json' } });
        if (response.redirected || [401, 419].includes(response.status)) throw new Error('Sesi berakhir. Masuk kembali ke Sentra.');
        if (response.status === 403) throw new Error('Akses ditolak atau tautan kedaluwarsa. Siapkan ulang unduhan.');
        if (response.status === 429) throw new Error('Tunggu sebentar sebelum mencoba kembali.');
        if (!response.ok) {
            const detail = [413, 422, 502, 503].includes(response.status) ? await response.json().catch(() => null) : null;
            throw new Error(detail?.message || 'Unduhan gagal (HTTP ' + response.status + '). Periksa server Sentra.');
        }
        return response;
    }

    async function fetchVideo(url) {
        const response = await checkedFetch(url);
        const name = response.headers.get('Content-Disposition')?.match(/^attachment;\s*filename="?([a-z0-9_-]+\.(?:mp4|mpg|ts))"?(?:;|$)/i)?.[1];
        const type = response.headers.get('Content-Type')?.split(';')[0].trim().toLowerCase();
        if (!name || type !== 'application/octet-stream' || !response.body) {
            throw new Error('Server tidak mengirim video. Periksa sesi dan versi Sentra di PC ini.');
        }
        return { response, name };
    }

    async function savePart(link) {
        if (transfer) return;
        transfer = new AbortController();
        busy(true);
        info.textContent = 'Mengambil video dari NVR. Tetap buka halaman ini…';
        try {
            const { response, name } = await fetchVideo(link.dataset.url);
            const blob = await response.blob();
            const length = Number(response.headers.get('Content-Length'));
            if (!blob.size || (length && length !== blob.size)) throw new Error('File tidak lengkap. Coba unduh ulang.');
            const anchor = document.createElement('a');
            const url = URL.createObjectURL(blob);
            anchor.href = url;
            anchor.download = name;
            anchor.click();
            setTimeout(() => URL.revokeObjectURL(url), 60000);
            info.textContent = 'File dikirim ke browser. Periksa daftar unduhan untuk ' + name + '.';
        } catch (error) {
            info.textContent = transfer.signal.aborted ? 'Unduhan dibatalkan.' : error.message;
        } finally {
            busy(false);
        }
    }

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (transfer) return;
        reset();
        if (date.value !== timeline.dataset.date) {
            info.textContent = 'Klik Buka tanggal terlebih dahulu agar tanggal video dan unduhan sama.';
            return;
        }
        const body = new FormData(form);
        if (body.get('time')?.length === 5) body.set('time', body.get('time') + ':00');
        transfer = new AbortController();
        busy(true);
        info.textContent = 'Memeriksa rekaman yang tersedia…';
        try {
            const response = await checkedFetch(form.action, { method: 'POST', body });
            const { parts, seconds, partial } = await response.json();
            for (const part of parts) {
                const link = document.createElement('button');
                link.type = 'button';
                link.dataset.url = part.url;
                link.addEventListener('click', () => savePart(link));
                link.textContent = '↓ ' + part.from + ' – ' + part.to;
                links.append(link);
            }
            batch.hidden = parts.length < 2 || !window.showDirectoryPicker;
            info.textContent = parts.length + ' file · ' + Math.floor(seconds / 60) + ' menit ' + seconds % 60 + ' detik. '
                + (partial ? 'Hanya bagian yang tersedia disertakan. ' : '') + 'Pilih waktu untuk mengunduh. Tautan berlaku 8 jam.';
        } catch (error) {
            info.textContent = transfer.signal.aborted ? 'Dibatalkan.' : error.message;
        } finally {
            busy(false);
        }
    });

    batch.addEventListener('click', async () => {
        if (transfer) return;
        transfer = new AbortController();
        busy(true);
        try {
            if (!folder) {
                const parent = await window.showDirectoryPicker({ mode: 'readwrite' });
                const name = 'Sentra_' + timeline.dataset.camera + '_' + timeline.dataset.date + '_' + Date.now();
                folder = await parent.getDirectoryHandle(name, { create: true });
            }
            const files = Array.from(links.children);
            for (; completed < files.length; completed++) {
                const link = files[completed];
                info.textContent = 'Mengunduh bagian ' + (completed + 1) + ' dari ' + files.length + '. Tetap buka halaman ini.';
                const { response, name } = await fetchVideo(link.dataset.url);
                const file = await folder.getFileHandle(name, { create: true });
                await response.body.pipeTo(await file.createWritable(), { signal: transfer.signal });
                link.classList.add('saved');
                link.textContent = link.textContent.replace('↓', '✓');
            }
            info.textContent = completed + ' file tersimpan di ' + folder.name + '.';
            batch.hidden = true;
        } catch (error) {
            const reason = transfer.signal.aborted || error.name === 'AbortError' ? 'Dihentikan.' : error.message;
            info.textContent = reason + ' ' + completed + ' file tersimpan. Klik simpan semua untuk melanjutkan.';
        } finally {
            busy(false);
        }
    });
}

setupDownloads();
