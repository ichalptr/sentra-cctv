// Console clock in Western Indonesia Time, the same clock the recorders and Playback labels use.
const date = document.getElementById('station-date');
const time = document.getElementById('station-time');
if (date && time) {
    const zone = 'Asia/Jakarta';
    const dateFormat = new Intl.DateTimeFormat('id-ID', { timeZone: zone, weekday: 'short', day: 'numeric', month: 'short' });
    const timeFormat = new Intl.DateTimeFormat('en-GB', { timeZone: zone, hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' });
    const tick = () => {
        if (document.hidden) return;
        const now = new Date();
        date.textContent = dateFormat.format(now);
        time.textContent = timeFormat.format(now) + ' WIB';
    };
    tick();
    setInterval(tick, 1000);
    document.addEventListener('visibilitychange', tick);
}
