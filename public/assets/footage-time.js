export function relativeFileTime(timestamp, now = Date.now()) {
    if (!timestamp || !Number.isFinite(now)) return 'Waktu file tidak tersedia';
    const time = Date.parse(timestamp);
    if (!Number.isFinite(time)) return 'Waktu file tidak tersedia';
    const elapsed = Math.floor((now - time) / 1000);
    if (elapsed < 0) return 'Waktu file di masa depan';
    if (elapsed < 60) return 'Baru saja';
    if (elapsed < 3600) return `${Math.floor(elapsed / 60)} menit yang lalu`;
    if (elapsed < 86400) return `${Math.floor(elapsed / 3600)} jam yang lalu`;
    if (elapsed < 2592000) return `${Math.floor(elapsed / 86400)} hari yang lalu`;
    if (elapsed < 31536000) return `${Math.floor(elapsed / 2592000)} bulan yang lalu`;
    return `${Math.floor(elapsed / 31536000)} tahun yang lalu`;
}
