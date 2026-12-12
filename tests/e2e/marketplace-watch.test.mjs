import test from 'node:test';
import assert from 'node:assert/strict';
import {snapProgress, swipeDirection} from '../../resources/js/marketplace-shorts-scroll.js';
import {moveInQueue, nextInQueue, readLibrary, reconcileLibrary, recordPosition} from '../../resources/js/marketplace-watch.js';

test('each snap decelerates to rest without overshooting, including a fast release', () => {
    for (const speed of [-2, 0, .5, 1.7, 3, 12]) {
        const steps = Array.from({length:101}, (_, i) => snapProgress(i / 100, speed));
        assert.equal(steps[0], 0);
        assert.equal(steps[100], 1);
        assert.ok(steps.every((n, i) => !i || n >= steps[i - 1]));
        assert.ok(steps[100] - steps[99] < .0004);
    }
});

test('a short drag returns to the current film and a flick moves exactly one film', () => {
    assert.equal(swipeDirection(45, 0, 680), 0);
    assert.equal(swipeDirection(25, 1.3, 680), 1);
    assert.equal(swipeDirection(-28, -1.5, 680), -1);
    assert.equal(swipeDirection(330, .05, 680), 1);
    assert.equal(swipeDirection(65, -.45, 680), 0);
});

test('only explicit consent enables resume, and positions clear on completion, expiry or revision change', () => {
    const state = readLibrary(null);
    const video = {id: 12, revision: 3, external: false};
    recordPosition(state, video, 18.6, 120);
    assert.deepEqual(state.positions, []);
    state.remember = true;
    recordPosition(state, {...video, external: true}, 18.6, 120);
    assert.deepEqual(state.positions, []);
    recordPosition(state, video, 18.6, 120);
    const snapshot = JSON.stringify(state);
    assert.equal(readLibrary(snapshot).positions[0].time, 18);
    assert.deepEqual(readLibrary(snapshot, Date.now() + 31 * 86400000).positions, []);
    recordPosition(state, video, 120, 120, true);
    assert.deepEqual(state.positions, []);
    recordPosition(state, video, 52, 120);
    reconcileLibrary(state, new Set([12]), new Map([[12, {...video, revision: 4}]]));
    assert.deepEqual(state.positions, []);
});

test('queue preserves order across reloads and removes only IDs confirmed unavailable', () => {
    const state = readLibrary(JSON.stringify({queue: [3, 5, 5, null, -4, 1, 2]}));
    assert.deepEqual(state.queue, [3, 5, 1, 2]);
    moveInQueue(state.queue, 5, -1);
    assert.equal(nextInQueue(state.queue, 9), 5);
    assert.equal(nextInQueue(state.queue, 5), 3);
    reconcileLibrary(state, new Set([5, 3]), new Map([[3, {id: 3}]]));
    assert.deepEqual(readLibrary(JSON.stringify(state)).queue, [3, 1, 2]);
    assert.equal(nextInQueue([3], 3), undefined);
    assert.deepEqual(readLibrary('broken JSON'), {remember: false, queue: [], positions: []});
    assert.equal(readLibrary(JSON.stringify({queue: Array.from({length: 100}, (_, i) => i + 1)})).queue.length, 24);
});
