import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { createCameraExpansion } from '../../public/assets/nvr-expansion.js';

function fixture() {
    const events = {};
    const doc = { activeElement: null, addEventListener: (name, listener) => { events[name] = listener; } };
    function element() {
        const classes = new Set();
        const attributes = new Map();
        return {
            classList: { add: name => classes.add(name), remove: name => classes.delete(name), contains: name => classes.has(name) },
            setAttribute: (key, value) => attributes.set(key, value),
            removeAttribute: key => attributes.delete(key),
            getAttribute: key => attributes.get(key),
            focus() { doc.activeElement = this; },
            closest: () => null,
            getClientRects: () => [{}],
        };
    }
    doc.body = element();
    function camera() {
        const tile = element();
        const button = element();
        const video = element();
        video.currentTime = 45;
        video.src = '/nvr-stream/nvr-244/1/sub/index.m3u8';
        for (const method of ['play', 'pause', 'load']) video[method] = () => assert.fail(`Expansion must not call video.${method}`);
        for (const method of ['append', 'appendChild', 'replaceChildren', 'remove']) tile[method] = () => assert.fail('Expansion must not move or replace media DOM');
        tile.querySelectorAll = () => [video, button];
        tile.contains = target => [tile, video, button].includes(target);
        return { tile, button, video };
    }
    const controller = createCameraExpansion(doc);
    return { doc, events, controller, camera };
}

test('enlarge and return preserve the media node and playback position', () => {
    const { doc, controller, camera } = fixture();
    const { tile, button, video } = camera();
    button.focus();
    controller.toggle(tile, button);
    assert.equal(tile.classList.contains('is-expanded'), true);
    assert.equal(button.textContent, 'Kembali ke grid');
    assert.equal(button.getAttribute('aria-expanded'), 'true');
    assert.equal(doc.body.classList.contains('camera-expanded'), true);
    video.currentTime = 48;
    controller.toggle(tile, button);
    assert.equal(tile.classList.contains('is-expanded'), false);
    assert.equal(button.textContent, 'Perbesar');
    assert.equal(button.getAttribute('aria-expanded'), 'false');
    assert.equal(video.currentTime, 48);
    assert.equal(video.src, '/nvr-stream/nvr-244/1/sub/index.m3u8');
    assert.equal(doc.activeElement, button);
});

test('Escape closes enlargement and restores scrolling and focus', () => {
    const { doc, events, controller, camera } = fixture();
    const { tile, button } = camera();
    button.focus();
    controller.toggle(tile, button);
    let prevented = false;
    events.keydown({ key: 'Escape', preventDefault: () => { prevented = true; } });
    assert.equal(prevented, true);
    assert.equal(tile.getAttribute('aria-modal'), undefined);
    assert.equal(doc.body.classList.contains('camera-expanded'), false);
    assert.equal(doc.activeElement, button);
    controller.close();
});

test('keyboard focus stays inside the expanded camera', () => {
    const { doc, events, controller, camera } = fixture();
    const { tile, button, video } = camera();
    controller.toggle(tile, button);
    events.keydown({ key: 'Tab', preventDefault() {} });
    assert.equal(doc.activeElement, video);
    events.keydown({ key: 'Tab', shiftKey: true, preventDefault() {} });
    assert.equal(doc.activeElement, button);
    events.focusin({ target: {} });
    assert.equal(doc.activeElement, button);
});

test('opening another camera closes the previous enlargement', () => {
    const { controller, camera } = fixture();
    const first = camera();
    const second = camera();
    controller.toggle(first.tile, first.button);
    controller.toggle(second.tile, second.button);
    assert.equal(first.tile.classList.contains('is-expanded'), false);
    assert.equal(first.button.getAttribute('aria-expanded'), 'false');
    assert.equal(second.tile.classList.contains('is-expanded'), true);
    controller.close();
    assert.equal(second.tile.classList.contains('is-expanded'), false);
});

test('returning to grid restores stream quality, but page teardown does not restart video', () => {
    const { controller, camera } = fixture();
    const { tile, button } = camera();
    let restored = 0;
    controller.toggle(tile, button, () => { restored++; });
    assert.equal(restored, 0);
    controller.close();
    assert.equal(restored, 1);
    controller.toggle(tile, button, () => { restored++; });
    controller.close(false);
    assert.equal(restored, 1);
});

function playerFixture(initiallyHidden = false, cameraCount = 4, mainChannels = []) {
    const listeners = new Map();
    const windowListeners = new Map();
    const elements = new Map();
    const sessions = [];
    const timeouts = new Map();
    const intervals = new Map();
    let now = 1000;
    let timerId = 0;
    let doc;
    function element() {
        const children = new Map();
        const handlers = {};
        const classes = new Set();
        const attributes = new Map();
        return {
            value: 'all', style: {}, children: [], hidden: false, dataset: {}, currentTime: 0, paused: false,
            classList: { add: c => classes.add(c), remove: c => classes.delete(c), contains: c => classes.has(c), toggle: (c, on) => on ? classes.add(c) : classes.delete(c) },
            setAttribute: (k, v) => attributes.set(k, v), removeAttribute: k => attributes.delete(k),
            getAttribute: k => attributes.get(k),
            addEventListener: (k, fn) => { handlers[k] = fn; },
            click() { if (!this.disabled) handlers.click?.(); },
            emit(name) { handlers[name]?.({ preventDefault() {} }); },
            showModal() { this.open = true; },
            close() { this.open = false; },
            querySelector(selector) {
                if (!children.has(selector)) children.set(selector, element());
                return children.get(selector);
            },
            querySelectorAll: () => [],
            closest: () => element(),
            contains: () => true,
            focus() { doc.activeElement = this; },
            append(child) { this.children.push(child); child.parent = this; },
            remove() { if (this.parent) this.parent.children = this.parent.children.filter(el => el !== this); },
            replaceChildren() { this.children = []; },
            add() {}, pause() {}, load() {},
            play: () => Promise.resolve(),
        };
    }
    doc = {
        hidden: initiallyHidden, body: element(), activeElement: null,
        querySelectorAll: () => [], createElement: element,
        getElementById(id) { if (!elements.has(id)) elements.set(id, element()); return elements.get(id); },
        addEventListener: (name, fn) => listeners.set(name, fn),
    };
    class Hls {
        static isSupported() { return true; }
        static Events = { MANIFEST_PARSED: 'manifest', LEVEL_UPDATED: 'level-updated', ERROR: 'error' };
        constructor() { this.destroyed = false; sessions.push(this); }
        levels = [{}];
        loading = true;
        startLoad() { this.loading = true; }
        stopLoad() { this.loading = false; }
        handlers = new Map();
        on(event, fn) { this.handlers.set(event, fn); }
        fail(status) { this.handlers.get('error')('error', { fatal: true, response: { code: status } }); }
        loadSource(url) { this.url = url; }
        attachMedia(video) { this.video = video; }
        destroy() { this.destroyed = true; }
    }
    const groups = ['all', 'nvr-244', 'nvr-251', 'area:Resto Kals'].map(value => Object.assign(element(), { value }));
    doc.querySelectorAll = selector => selector === '#nvr-filter button[value]' ? groups : [];
    doc.getElementById('camera-query').value = '';
    const source = readFileSync(new URL('../../public/assets/nvrs.js', import.meta.url), 'utf8').replace(/^import[^\n]+\n/, '');
    runInNewContext(source, {
        document: doc,
        window: { Hls, SENTRA_NVR_CHANNELS: Array.from({ length: cameraCount }, (_, i) => i + 1).map(id => ({ id, channel: id, gridMain: mainChannels.includes(id), area: id === 1 ? 'Resto Kals' : id === 10 ? 'RESTO KALS' : '', alias: id === 10 ? 'Pintu masuk' : '', nvr: id <= 9 ? 'nvr-244' : 'nvr-251', nvrName: id <= 9 ? '244' : '251', name: `D${id}`, url: `/sub/${id}`, compatibleUrl: `/compatible/${id}`, mainUrl: `/main/${id}` })), addEventListener: (name, fn) => windowListeners.set(name, fn) },
        createCameraExpansion: () => createCameraExpansion(doc),
        Date: class extends Date { static now() { return now; } },
        setTimeout(fn, delay) { const id = ++timerId; timeouts.set(id, { fn, at: now + delay }); return id; },
        clearTimeout: id => timeouts.delete(id),
        setInterval(fn) { const id = ++timerId; intervals.set(id, fn); return id; },
        clearInterval: id => intervals.delete(id),
    });
    return {
        doc, listeners, windowListeners, elements, sessions, groups,
        visibility(hidden) { doc.hidden = hidden; listeners.get('visibilitychange')(); },
        advance(ms) {
            now += ms;
            for (const [id, timer] of [...timeouts]) {
                if (timer.at <= now && timeouts.has(id)) { timeouts.delete(id); timer.fn(); }
            }
            for (const fn of [...intervals.values()]) fn();
        },
    };
}

test('real player handlers keep substream on enlargement and reconnect only the selected HD camera', () => {
    const { elements, sessions, listeners } = playerFixture();
    const tile = elements.get('nvr-grid').children[0];
    const video = sessions[0].video;
    tile.querySelector('.expand-camera').click();
    assert.equal(sessions.length, 4, 'enlargement must not open another stream');
    assert.equal(sessions[0].destroyed, false);
    tile.querySelector('.stream-quality').click();
    assert.equal(sessions.length, 5);
    assert.equal(sessions[4].url, '/main/1');
    assert.equal(sessions[4].video, video);
    assert.equal(sessions[0].destroyed, true);
    assert.equal(sessions.slice(1, 4).every(session => !session.destroyed), true);
    listeners.get('keydown')({ key: 'Escape', preventDefault() {} });
    assert.equal(sessions.length, 6);
    assert.equal(sessions[5].url, '/sub/1');
    assert.equal(sessions[5].video, video);
    assert.equal(sessions[4].destroyed, true);
});

test('unsupported HD uses H.264 only for the selected camera and ignores the previous HLS session', () => {
    const f = playerFixture();
    const tile = f.elements.get('nvr-grid').children[0];
    const button = tile.querySelector('.stream-quality');
    button.click();
    const hd = f.sessions.at(-1);
    hd.handlers.get('error')('error', { fatal: true, details: 'manifestIncompatibleCodecsError', response: { code: 200 } });
    assert.equal(hd.video.src, '/compatible/1');
    assert.equal(hd.destroyed, true);
    assert.ok(f.sessions.slice(1, 4).every(stream => !stream.destroyed));
    hd.video.currentTime = 1;
    hd.video.emit('timeupdate');
    assert.equal(tile.querySelector('.video-notice').hidden, true);
    button.click();
    hd.fail(502);
    assert.equal(f.sessions.at(-1).url, '/sub/1');
    assert.equal(f.sessions.at(-1).destroyed, false);
});

test('Alt+Tab preserves all grid sessions even while the first video is loading', () => {
    const f = playerFixture();
    const tiles = [...f.elements.get('nvr-grid').children];
    f.visibility(true);
    f.advance(120000);
    assert.equal(f.sessions.every(session => !session.destroyed), true);
    f.visibility(false);
    f.advance(10000);
    assert.equal(f.sessions.length, 4);
    assert.deepEqual(f.elements.get('nvr-grid').children, tiles);
    assert.equal(f.sessions.every(session => !session.destroyed), true);
    f.advance(26000);
    assert.equal(f.sessions.every(session => session.destroyed), true, 'visible startup failures must still time out');
});

test('Alt+Tab preserves expanded main stream and does not trigger a stale watchdog', () => {
    const f = playerFixture();
    const tile = f.elements.get('nvr-grid').children[0];
    tile.querySelector('.expand-camera').click();
    tile.querySelector('.stream-quality').click();
    const stream = f.sessions[4];
    stream.video.currentTime = 20;
    stream.video.emit('timeupdate');
    f.visibility(true);
    f.advance(120000);
    f.visibility(false);
    f.advance(1000);
    assert.equal(f.sessions.length, 5);
    assert.equal(stream.destroyed, false);
    assert.equal(stream.url, '/main/1');
    assert.equal(tile.classList.contains('is-expanded'), true);
    assert.equal(tile.querySelector('.stream-quality').getAttribute('aria-pressed'), 'true');
    f.advance(15000);
    assert.equal(stream.destroyed, true, 'a genuine foreground stall must still be detected');
});

test('an initially hidden page starts streams on first visibility and cleans up on navigation', () => {
    const f = playerFixture(true);
    assert.equal(f.sessions.length, 0);
    f.visibility(false);
    assert.equal(f.sessions.length, 4);
    f.windowListeners.get('pagehide')();
    assert.equal(f.sessions.every(session => session.destroyed), true);
    f.windowListeners.get('pageshow')({ persisted: true });
    assert.equal(f.sessions.length, 8);
    assert.equal(f.sessions.slice(4).every(session => !session.destroyed), true);
});

test('expanded camera does not intercept operating system or browser tab shortcuts', () => {
    const { events, controller, camera } = fixture();
    const { tile, button } = camera();
    controller.toggle(tile, button);
    for (const modifier of ['altKey', 'ctrlKey', 'metaKey']) {
        events.keydown({ key: 'Tab', [modifier]: true, preventDefault() { assert.fail('Modified Tab must pass through'); } });
    }
    assert.equal(tile.classList.contains('is-expanded'), true);
});

test('gateway retries back off per tile and stop after access is denied', () => {
    const f = playerFixture();
    f.sessions[0].fail(503);
    f.advance(1999);
    assert.equal(f.sessions.length, 4);
    f.advance(1);
    assert.equal(f.sessions[4].url, '/sub/1');
    f.sessions[4].fail(503);
    f.advance(3999);
    assert.equal(f.sessions.length, 5);
    f.advance(1);
    f.sessions[5].fail(403);
    f.advance(10000);
    assert.equal(f.sessions.length, 6);
});

test('a pending retry waits for visibility and is cancelled on navigation', () => {
    const f = playerFixture();
    f.sessions[0].fail(503);
    f.visibility(true);
    f.advance(2000);
    assert.equal(f.sessions.length, 4);
    f.visibility(false);
    assert.equal(f.sessions.length, 5);
    f.sessions[4].fail(503);
    f.windowListeners.get('pagehide')();
    f.advance(8000);
    assert.equal(f.sessions.length, 5);
});

test('main-first grid cameras keep their stream across enlargement and page reuse', () => {
    const f = playerFixture(false, 10, [1, 2, 3, 4, 5]);
    assert.equal(f.sessions.length, 4);
    for (const session of f.sessions) session.handlers.get('manifest')();
    assert.equal(f.sessions[4].url, '/main/5');
    assert.equal(f.sessions[5].url, '/sub/6');
    const tile = f.elements.get('nvr-grid').children[4];
    tile.querySelector('.expand-camera').click();
    assert.equal(tile.querySelector('.stream-quality').hidden, true);
    f.listeners.get('keydown')({ key: 'Escape', preventDefault() {} });
    assert.equal(f.sessions.length, 9);
    f.elements.get('next').click();
    assert.equal(f.sessions[4].loading, false);
    f.elements.get('previous').click();
    assert.equal(f.sessions[4].loading, true);
    assert.equal(f.sessions[4].destroyed, false);
});

test('missing live profile tries the other stream once without bypassing the queue or starting FFmpeg', () => {
    const f = playerFixture(false, 5, [2]);
    f.sessions[0].fail(424);
    assert.equal(f.sessions[4].url, '/sub/5');
    f.sessions[1].fail(424);
    assert.equal(f.sessions[5].url, '/main/1');
    f.sessions[0].fail(424);
    assert.equal(f.sessions.length, 6);
    f.sessions[5].fail(424);
    assert.equal(f.sessions[6].url, '/sub/2');
    assert.equal(f.sessions.length, 7);
    const first = f.elements.get('nvr-grid').children[0];
    assert.match(first.querySelector('.video-notice').querySelector('p').textContent, /Kedua profil/);
    f.advance(1999);
    assert.equal(f.sessions.length, 7);
    f.sessions[6].fail(403);
    assert.equal(f.sessions.length, 7);
});

test('slow manifests leave room for video and a failed startup releases the next camera', () => {
    const f = playerFixture(false, 9);
    const tiles = f.elements.get('nvr-grid').children;
    assert.equal(tiles.length, 9);
    assert.equal(f.sessions.length, 4);
    f.sessions[0].fail(409);
    assert.match(tiles[0].querySelector('.video-notice').querySelector('p').textContent, /jalankan ulang gateway/);
    assert.equal(f.sessions[4].url, '/sub/5');
    f.sessions[1].fail(502);
    assert.match(tiles[1].querySelector('.video-notice').querySelector('p').textContent, /substream/);
    assert.equal(f.sessions[5].url, '/sub/6');
    f.sessions[2].handlers.get('manifest')();
    assert.equal(f.sessions[6].url, '/sub/7');
    f.visibility(true);
    f.sessions[3].handlers.get('manifest')();
    assert.equal(f.sessions.length, 7);
    f.visibility(false);
    assert.equal(f.sessions[7].url, '/sub/8');
    f.windowListeners.get('pagehide')();
    f.advance(60000);
    assert.equal(f.sessions.length, 8);
});

test('switching pages while connecting cancels startup of queued cameras', () => {
    const f = playerFixture(false, 12);
    f.elements.get('next').click();
    assert.deepEqual(f.sessions.slice(4).map(s => s.url), ['/sub/10', '/sub/11', '/sub/12']);
    f.sessions[0].handlers.get('manifest')();
    f.sessions[4].handlers.get('manifest')();
    assert.equal(f.sessions.length, 7);
});

test('the 3x3 wall reuses the previous page and downloads at most nine cameras', () => {
    const f = playerFixture(false, 19);
    const grid = f.elements.get('nvr-grid');
    const visible = () => grid.children.filter(tile => !tile.hidden);
    const active = () => f.sessions.filter(p => p.loading && !p.destroyed);
    for (const session of f.sessions) session.handlers.get('manifest')();
    const original = [...visible()];
    f.elements.get('next').click();
    for (let i = 9; i < f.sessions.length; i++) f.sessions[i].handlers.get('manifest')();
    assert.equal(active().length, 9);
    assert.equal(f.sessions.length, 18);
    assert.equal(active()[0].url, '/sub/10');
    assert.ok(original.every(tile => tile.hidden));
    f.elements.get('previous').click();
    assert.deepEqual(visible(), original);
    assert.equal(f.sessions.length, 18);
    assert.equal(active().length, 9);
    const stream = f.sessions[0];
    stream.liveSyncPosition = 32;
    stream.handlers.get('level-updated')();
    assert.equal(stream.video.currentTime, 32);
    f.elements.get('next').click();
    f.elements.get('next').click();
    assert.equal(visible().length, 1);
    assert.equal(active()[0].url, '/sub/19');
    assert.ok(f.sessions.slice(0, 9).every(p => p.destroyed));
    assert.equal(f.elements.get('next').disabled, true);
    f.windowListeners.get('pagehide')();
    assert.ok(f.sessions.every(p => p.destroyed));
});

test('NVR group buttons filter the grid and reset pagination', () => {
    const f = playerFixture(false, 13);
    f.elements.get('next').click();
    f.groups[1].click();
    assert.equal(f.groups[1].getAttribute('aria-pressed'), 'true');
    assert.equal(f.groups[0].getAttribute('aria-pressed'), 'false');
    assert.equal(f.elements.get('page-status').textContent, 'Halaman 1 dari 1');
    assert.equal(f.elements.get('nvr-grid').children.filter(tile => !tile.hidden).length, 9);
    f.groups[2].click();
    assert.equal(f.elements.get('nvr-grid').children.filter(tile => !tile.hidden).length, 4);
});

test('area search crosses NVR pages, matches multiple words, and preserves matching players', () => {
    const f = playerFixture(false, 13);
    const search = f.elements.get('camera-query');
    const visible = () => f.elements.get('nvr-grid').children.filter(tile => !tile.hidden).map(tile => tile.getAttribute('aria-label'));
    f.groups[1].click();
    const first = f.sessions[0];
    search.value = '  Kals   resto ';
    search.emit('input');
    f.advance(260);
    assert.deepEqual(visible(), ['D1', 'D10']);
    assert.equal(first.destroyed, false);
    assert.equal(f.groups[0].getAttribute('aria-pressed'), 'true');
    search.value = 'kals d1';
    search.emit('input');
    f.advance(260);
    assert.deepEqual(visible(), ['D1']);
    search.value = 'pintu kals';
    search.emit('input');
    f.advance(260);
    assert.deepEqual(visible(), ['D10']);
    assert.ok(f.elements.get('nvr-grid').classList.contains('one-result'));
    search.value = 'tidak ditemukan';
    search.emit('input');
    f.advance(260);
    assert.deepEqual(visible(), []);
    assert.equal(f.elements.get('no-matches').hidden, false);
    f.groups[3].click();
    assert.equal(search.value, '');
    assert.deepEqual(visible().sort(), ['D1', 'D10']);
    f.elements.get('clear-query').click();
    assert.equal(visible().length, 9);
    assert.equal(f.elements.get('page-status').textContent, 'Halaman 1 dari 2');
});

test('filtering many areas keeps the grid running until a group is selected', () => {
    const f = playerFixture(false, 13);
    const filter = f.elements.get('nvr-filter');
    filter.showModal = () => { filter.open = true; };
    filter.close = () => { filter.open = false; };
    f.groups[3].textContent = 'Resto Kals';
    f.elements.get('open-filter').click();
    const query = f.elements.get('filter-query');
    query.value = 'KaLs';
    query.emit('input');
    assert.equal(f.groups[1].hidden, true);
    assert.equal(f.groups[3].hidden, false);
    assert.equal(f.sessions.length, 4);
    f.groups[3].click();
    assert.equal(filter.open, false);
    assert.equal(f.elements.get('filter-title').textContent, 'Resto Kals');
    assert.ok(f.sessions.every(s => s.url.startsWith('/sub/')));
    f.groups[0].click();
    assert.equal(f.elements.get('page-status').textContent, 'Halaman 1 dari 2');
});
