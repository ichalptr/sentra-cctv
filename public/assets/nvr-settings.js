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
