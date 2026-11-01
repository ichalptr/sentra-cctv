(() => {
    const video = document.getElementById('live-video');
    const notice = document.getElementById('notice');
    const message = document.getElementById('message');
    const retry = document.getElementById('retry');
    video.controls = new URLSearchParams(location.search).get('controls') !== 'false';
    let hls;
    let timeout;
    function inform(text, canRetry = false) {
        message.textContent = text;
        notice.hidden = false;
        retry.hidden = !canRetry;
    }
    function stop() {
        clearTimeout(timeout);
        hls?.destroy();
        hls = undefined;
        video.pause();
        video.removeAttribute('src');
        video.load();
    }
    function play() {
        video.play().catch(() => inform('Tekan Putar kembali untuk memulai.', true));
    }
    function start() {
        stop();
        inform('Menghubungkan tayangan…');
        timeout = setTimeout(() => inform('Tayangan belum diterima. Coba muat ulang.', true), 15000);
        if (window.Hls && Hls.isSupported()) {
            hls = new Hls({ liveSyncDurationCount: 3, liveMaxLatencyDurationCount: 6, maxBufferLength: 12, backBufferLength: 0 });
            hls.on(Hls.Events.MANIFEST_PARSED, play);
            hls.on(Hls.Events.ERROR, (_, data) => {
                if (data.fatal) {
                    clearTimeout(timeout);
                    hls?.destroy();
                    hls = undefined;
                    inform('Tayangan terputus atau format tidak didukung. Coba lagi.', true);
                }
            });
            hls.loadSource(window.SENTRA_PUBLIC_PLAYER.url);
            hls.attachMedia(video);
        } else if (video.canPlayType('application/vnd.apple.mpegurl')) {
            video.src = window.SENTRA_PUBLIC_PLAYER.url;
            play();
        } else {
            clearTimeout(timeout);
            inform('Browser ini belum mendukung pemutar HLS.');
        }
    }
    video.addEventListener('playing', () => { clearTimeout(timeout); notice.hidden = true; });
    video.addEventListener('waiting', () => {
        clearTimeout(timeout);
        timeout = setTimeout(() => inform('Tayangan sedang menunggu data. Coba lagi bila tetap berhenti.', true), 10000);
    });
    video.addEventListener('error', () => { clearTimeout(timeout); inform('Video tidak dapat diputar. Coba lagi.', true); });
    retry.addEventListener('click', start);
    window.addEventListener('pagehide', stop);
    document.addEventListener('visibilitychange', () => { if (document.hidden) stop(); else start(); });
    start();
})();
