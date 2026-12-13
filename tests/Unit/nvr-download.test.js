import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const source = readFileSync(new URL('../../public/assets/nvr-playback.js', import.meta.url), 'utf8');

async function download(response) {
    const downloads = [];
    function element() {
        return {
            dataset: {}, children: [], events: {},
            addEventListener(name, fn) { this.events[name] = fn; },
            append(child) { this.children.push(child); },
            replaceChildren() { this.children = []; },
            querySelectorAll: () => [],
            click() { downloads.push([this.href, this.download]); },
        };
    }
    const ids = new Map();
    function getElementById(id) {
        if (!ids.has(id)) ids.set(id, element());
        return ids.get(id);
    }
    const form = getElementById('download-form');
    form.action = '/plan';
    form.elements = { mode: { value: 'clip' } };
    const date = '2026-11-29';
    runInNewContext(source.slice(source.indexOf('function setupDownloads')), {
        document: { getElementById, createElement: element, querySelector: () => ({ value: date }) },
        window: {}, AbortController, FormData: class { get() { return '12:00:00'; } },
        URL: { createObjectURL: () => 'blob:video' }, setTimeout: () => {},
        timeline: { dataset: { date } },
        fetch: async url => url === '/plan'
            ? Response.json({ parts: [{ url: '/part', from: '12:00:00', to: '12:05:00' }], seconds: 300 })
            : response,
    });
    await form.events.submit({ preventDefault() {} });
    await getElementById('download-parts').children[0].events.click();
    return { downloads, message: getElementById('download-status').textContent };
}

test('HTML and HTTP errors never trigger an Edge download', async () => {
    for (const status of [200, 500]) {
        const result = await download(new Response('<html>error</html>', { status, headers: { 'Content-Type': 'text/html' } }));
        assert.deepEqual(result.downloads, []);
        assert.match(result.message, status === 500 ? /HTTP 500/ : /tidak mengirim video/);
    }
    const denied = await download(Response.json({ message: 'NVR menolak akses.' }, { status: 502 }));
    assert.equal(denied.message, 'NVR menolak akses.');
    assert.deepEqual(denied.downloads, []);
});

test('a complete video uses the Sentra filename and a truncated file is rejected', async () => {
    const name = 'nvr-244-d1_20261129_120000_120500_WIB.mp4';
    const headers = { 'Content-Type': 'application/octet-stream', 'Content-Disposition': 'attachment; filename=' + name, 'Content-Length': '5' };
    const result = await download(new Response('video', { headers }));
    assert.deepEqual(result.downloads, [['blob:video', name]]);
    const short = await download(new Response('vid', { headers }));
    assert.deepEqual(short.downloads, []);
    assert.match(short.message, /tidak lengkap/);
});

test('a codec rejection switches the current clip to H.264 once; seeking keeps compatibility mode', async () => {
    const nodes = new Map();
    const getElementById = id => {
        if (!nodes.has(id)) nodes.set(id, { dataset: {}, addEventListener() {}, load() {}, pause() {}, removeAttribute() {}, play: async () => {} });
        return nodes.get(id);
    };
    let fatal, destroyed = 0, instances = 0;
    class Hls {
        static isSupported = () => true;
        static Events = { ERROR: 'error', MANIFEST_PARSED: 'parsed' };
        static ErrorTypes = { MEDIA_ERROR: 'mediaError' };
        constructor() { instances++; }
        on(name, fn) { if (name === 'error') fatal = fn; }
        destroy() { destroyed++; }
        attachMedia() {}
        loadSource() {}
    }
    const env = { document: { getElementById }, window: { Hls }, AbortController };
    runInNewContext(source.slice(0, source.indexOf("video.addEventListener('playing'")), env);
    await env.loadAt(0, { start: 0, end: 300, url: 'index.m3u8', compatibleUrl: '/clip1.mp4' });
    const event = { fatal: true, type: 'mediaError', details: 'manifestIncompatibleCodecsError' };
    fatal(null, event);
    fatal(null, event);
    assert.equal(destroyed, 1);
    assert.equal(getElementById('recording-player').src, '/clip1.mp4');
    await env.loadAt(300, { start: 300, end: 600, url: 'index.m3u8', compatibleUrl: '/clip2.mp4' });
    assert.equal(instances, 1);
    assert.equal(getElementById('recording-player').src, '/clip2.mp4');
    const statusRequests = [];
    env.URL = URL;
    env.window.location = { href: 'http://sentra.test/nvr/playback' };
    env.fetch = async url => {
        statusRequests.push(url.pathname + url.search);
        return Response.json({ message: 'NVR menolak RTSP PLAY (457).' });
    };
    await runInNewContext('compatibleFailure(activeClip)', env);
    assert.deepEqual(statusRequests, ['/clip2.mp4?status=1']);
    assert.equal(getElementById('recording-status').textContent, 'NVR menolak RTSP PLAY (457).');
});

test('RTSP 453 retries once after release and changing position cancels the pending replay', async () => {
    const nodes = new Map();
    const getElementById = id => {
        if (!nodes.has(id)) nodes.set(id, { dataset: {}, canPlayType: () => '', addEventListener() {}, load() {}, pause() {}, removeAttribute() {}, play: async () => {} });
        return nodes.get(id);
    };
    let timer;
    const env = {
        document: { getElementById }, window: { location: { href: 'http://sentra.test/nvr/playback' } }, AbortController, URL,
        fetch: async () => Response.json({ message: 'RTSP DESCRIBE 453', retryAfter: 22 }),
        setTimeout: (callback, delay) => { assert.equal(delay, 22000); timer = callback; return callback; },
        clearTimeout: id => { if (timer === id) timer = null; },
    };
    runInNewContext(source.slice(0, source.indexOf("video.addEventListener('playing'")), env);
    const clip = { start: 0, end: 300, compatibleUrl: '/video.mp4' };
    await env.loadAt(0, clip);
    await runInNewContext('compatibleFailure(activeClip)', env);
    assert.match(getElementById('recording-status').textContent, /22 detik/);
    const firstRetry = timer;
    await env.loadAt(300, { start: 300, end: 600, compatibleUrl: '/new.mp4' });
    assert.equal(timer, null);
    firstRetry();
    assert.equal(getElementById('recording-player').src, '/new.mp4');
    await runInNewContext('compatibleFailure(activeClip)', env);
    timer();
    assert.equal(timer, null);
    assert.equal(runInNewContext('activeClip.start', env), 300);
    await runInNewContext('compatibleFailure(activeClip)', env);
    assert.equal(timer, null);
    assert.equal(getElementById('recording-status').textContent, 'RTSP DESCRIBE 453');
});
