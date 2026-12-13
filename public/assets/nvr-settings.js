for (const group of document.querySelectorAll('[data-camera-selection]')) {
    const all = group.querySelector('[data-select-all]');
    const cameras = [...group.querySelectorAll('input[name="channels[]"]')];
    const count = group.querySelector('[data-selection-count]');
    function syncSelection() {
        const selected = cameras.filter(camera => camera.checked).length;
        all.checked = selected === cameras.length;
        all.indeterminate = selected > 0 && selected < cameras.length;
        count.textContent = `${selected} / ${cameras.length} kamera dipilih`;
        all.setCustomValidity(selected ? '' : 'Pilih minimal satu kamera.');
    }
    all.addEventListener('change', () => {
        for (const camera of cameras) camera.checked = all.checked;
        syncSelection();
    });
    for (const camera of cameras) camera.addEventListener('change', syncSelection);
    window.addEventListener('pageshow', syncSelection);
    syncSelection();
}
for (const form of document.querySelectorAll('[data-reset-nvr]')) {
    form.addEventListener('submit', event => {
        const message = `Reset konfigurasi ${form.dataset.resetNvr} di Sentra?\n\nNama dan port kembali ke nilai awal. Username/password tersimpan dihapus, hanya D1 dipilih, dan tayangan dinonaktifkan.\n\nRekaman, password, dan pengaturan pada perangkat NVR tidak berubah.`;
        if (!window.confirm(message)) event.preventDefault();
    });
    form.querySelector('button[type="submit"]').disabled = false;
}

function setupLabelPreview(panel) {
    const rows = document.querySelectorAll('[data-label-channel]');
    const screen = panel.querySelector('[data-preview-screen]');
    const title = panel.querySelector('[data-preview-title]');
    const status = panel.querySelector('[data-preview-status]');
    const retry = panel.querySelector('[data-preview-retry]');
    let selected, player, video, timeout;

    function clear() {
        const previous = video;
        video = null;
        clearTimeout(timeout);
        player?.destroy();
        player = null;
        screen.replaceChildren();
        if (previous) {
            previous.pause();
            previous.removeAttribute('src');
            previous.load();
        }
    }
    function show(row, force = false, alternate = false) {
        if (!force && selected === row) return;
        selected?.removeAttribute('data-selected');
        clear();
        selected = row;
        row.setAttribute('data-selected', '');
        title.textContent = panel.dataset.device + ' · D' + row.dataset.labelChannel;
        retry.hidden = true;
        const url = alternate ? row.dataset.alternateUrl : row.dataset.previewUrl;
        if (!url) {
            status.textContent = 'Channel ini belum aktif di konfigurasi Sentra.';
            return;
        }
        status.textContent = 'Menghubungkan kamera…';
        const current = document.createElement('video');
        current.muted = true;
        current.playsInline = true;
        current.controls = true;
        video = current;
        screen.replaceChildren(current);
        const failed = message => {
            if (video !== current) return;
            clear();
            status.textContent = message;
            retry.hidden = false;
        };
        current.addEventListener('playing', () => {
            if (video !== current) return;
            clearTimeout(timeout);
            status.textContent = 'Tayangan langsung';
        });
        current.addEventListener('error', () => failed('Pratinjau gagal diputar.'));
        const play = () => {
            if (video === current) current.play().catch(() => {
                if (video === current) status.textContent = 'Tekan putar untuk melihat kamera.';
            });
        };
        timeout = setTimeout(() => failed('Kamera belum mengirim gambar. Periksa gateway atau coba lagi.'), 35000);
        if (window.Hls?.isSupported()) {
            player = new window.Hls({ backBufferLength: 0, maxBufferLength: 8 });
            player.on(window.Hls.Events.MANIFEST_PARSED, play);
            player.on(window.Hls.Events.ERROR, (_, data) => {
                if (video !== current || !data.fatal) return;
                if (!alternate && data.response?.code === 424 && row.dataset.alternateUrl) {
                    show(row, true, true);
                    return;
                }
                failed(data.response?.code === 401 ? 'Sesi berakhir. Masuk kembali ke Sentra.' : 'Pratinjau gagal dimuat. Periksa koneksi kamera dan gateway.');
            });
            player.loadSource(url);
            player.attachMedia(current);
        } else if (current.canPlayType('application/vnd.apple.mpegurl')) {
            current.src = url;
            play();
        } else failed('Browser tidak mendukung pemutar pratinjau.');
    }
    for (const row of rows) {
        row.addEventListener('focusin', () => show(row));
        row.querySelector('.preview-channel').addEventListener('click', () => show(row));
    }
    retry.addEventListener('click', () => { if (selected) show(selected, true); });
    window.addEventListener('pagehide', () => { clear(); selected?.removeAttribute('data-selected'); selected = null; });
}
const previewPanel = document.querySelector('[data-label-preview]');
if (previewPanel) setupLabelPreview(previewPanel);
