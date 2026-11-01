import test from 'node:test';
import assert from 'node:assert/strict';
import { cameraGridPage } from '../../public/assets/camera-grid.js';

test('four live feeds fill the default 2 by 2 grid', () => {
    assert.deepEqual(cameraGridPage(4, 2), { capacity: 4, pageCount: 1, page: 0, start: 0, end: 4, visibleCount: 4 });
});

test('additional cameras remain reachable on the next page', () => {
    assert.deepEqual(cameraGridPage(5, 2, 1), { capacity: 4, pageCount: 2, page: 1, start: 4, end: 5, visibleCount: 1 });
});

test('changing density clamps a page that no longer exists', () => {
    assert.deepEqual(cameraGridPage(9, 3, 2), { capacity: 9, pageCount: 1, page: 0, start: 0, end: 9, visibleCount: 9 });
});

test('sixteen slots do not invent cameras when only four are available', () => {
    assert.deepEqual(cameraGridPage(4, 4), { capacity: 16, pageCount: 1, page: 0, start: 0, end: 4, visibleCount: 4 });
});

test('an empty result and a previous-page request stay on the first page', () => {
    assert.deepEqual(cameraGridPage(0, 2, -1), { capacity: 4, pageCount: 1, page: 0, start: 0, end: 0, visibleCount: 0 });
});
