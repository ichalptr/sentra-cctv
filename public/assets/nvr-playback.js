const video = document.getElementById('recording-player');
const status = document.getElementById('recording-status');
const unavailable = 'Rekaman gagal dimuat. Periksa waktu yang dipilih, izin playback akun NVR, dan koneksi gateway.';
const codecError = 'Browser ini gagal memutar format rekaman. Untuk kamera H.265, coba Microsoft Edge pada PC ruang security.';
let player;
let firstFrame;
let completed = false;

function fail(message) {
    if (completed) return;
    if (player) player.destroy();
    status.textContent = message;
}
video.addEventListener('playing', () => {
    firstFrame ??= video.currentTime;
    status.textContent = 'Memutar rekaman NVR';
});
video.addEventListener('timeupdate', () => {
    if (completed || firstFrame === undefined || video.currentTime - firstFrame < Number(video.dataset.duration)) return;
    completed = true;
    video.pause();
    if (player) player.destroy();
    video.removeAttribute('src');
    video.load();
    status.textContent = 'Pemutaran selesai. Pilih waktu mulai untuk membuka rekaman lain.';
});
video.addEventListener('ended', () => { status.textContent = 'Pemutaran selesai.'; });
video.addEventListener('error', () => fail([3, 4].includes(video.error?.code) ? codecError : unavailable));
function begin() {
    video.play().catch(() => { if (!video.error) status.textContent = 'Tekan tombol putar untuk mulai.'; });
}
if (window.Hls?.isSupported()) {
    player = new Hls({ manifestLoadingTimeOut: 30000, manifestLoadingMaxRetry: 0, startPosition: 0 });
    player.on(Hls.Events.ERROR, (_, data) => {
        if (!data.fatal) return;
        const messages = {401: 'Sesi berakhir. Masuk kembali ke Sentra.', 403: 'Anda tidak memiliki akses rekaman ini.', 503: 'Gateway video kantor belum tersedia.'};
        fail(messages[data.response?.code] || (data.type === Hls.ErrorTypes.MEDIA_ERROR ? codecError : unavailable));
    });
    player.on(Hls.Events.MANIFEST_PARSED, begin);
    player.loadSource(video.dataset.src);
    player.attachMedia(video);
} else if (video.canPlayType('application/vnd.apple.mpegurl')) {
    video.src = video.dataset.src;
    begin();
} else {
    fail(codecError);
}
