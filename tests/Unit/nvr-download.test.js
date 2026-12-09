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
