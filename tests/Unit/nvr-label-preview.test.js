import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

test('changing label rows replaces the player and ignores late events from the old camera', () => {
    const element = () => ({
        dataset: {}, handlers: {}, children: [],
        addEventListener(event, fn) { this.handlers[event] = fn; },
        replaceChildren(...children) { this.children = children; },
        setAttribute() {}, removeAttribute() {}, pause() {}, load() {},
    });
    const rows = [4, 7, 3].map(channel => {
        const row = element();
        row.dataset = { labelChannel: channel, previewUrl: channel === 3 ? '' : '/nvr-244/' + channel + '/sub/index.m3u8' };
        const button = element();
        row.querySelector = () => button;
        return row;
    });
    const parts = {};
    const panel = element();
    panel.dataset.device = 'NVR 244';
    panel.querySelector = selector => parts[selector] ??= element();
    const streams = [];
    class Hls {
        static Events = { MANIFEST_PARSED: 'manifest', ERROR: 'error' };
        static isSupported() { return true; }
        constructor() { streams.push(this); this.handlers = {}; }
        on(event, fn) { this.handlers[event] = fn; }
        loadSource(url) { this.url = url; }
        attachMedia() {}
        destroy() { this.destroyed = true; }
    }
    const document = {
        querySelector: () => panel,
        querySelectorAll: selector => selector === '[data-label-channel]' ? rows : [],
        createElement: element,
    };
    runInNewContext(readFileSync(new URL('../../public/assets/nvr-settings.js', import.meta.url), 'utf8'), {
        document, window: { Hls, addEventListener() {} }, setTimeout() {}, clearTimeout() {},
    });
    rows[0].handlers.focusin();
    rows[0].querySelector().handlers.click();
    assert.equal(streams.length, 1);
    assert.equal(streams[0].url, '/nvr-244/4/sub/index.m3u8');
    const first = parts['[data-preview-screen]'].children[0];
    rows[1].handlers.focusin();
    assert.equal(streams[0].destroyed, true);
    assert.equal(streams[1].url, '/nvr-244/7/sub/index.m3u8');
    first.handlers.playing();
    streams[0].handlers.error(null, { fatal: true });
    const current = parts['[data-preview-screen]'].children[0];
    assert.notEqual(first, current);
    assert.equal(parts['[data-preview-title]'].textContent, 'NVR 244 · D7');
    current.handlers.playing();
    assert.equal(parts['[data-preview-status]'].textContent, 'Tayangan langsung');
    rows[1].dataset.alternateUrl = '/nvr-244/7/main/index.m3u8';
    streams[1].handlers.error(null, { fatal: true, response: { code: 424 } });
    assert.equal(streams[2].url, '/nvr-244/7/main/index.m3u8');
    assert.equal(streams[1].destroyed, true);
    streams[2].handlers.error(null, { fatal: true, response: { code: 424 } });
    assert.equal(streams.length, 3);
    assert.equal(parts['[data-preview-retry]'].hidden, false);
    rows[2].handlers.focusin();
    streams[1].handlers.error(null, { fatal: true, response: { code: 424 } });
    assert.equal(streams.length, 3);
    assert.equal(streams[1].destroyed, true);
    assert.equal(parts['[data-preview-screen]'].children.length, 0);
    assert.match(parts['[data-preview-status]'].textContent, /belum aktif/);
});
