import test from 'node:test';
import assert from 'node:assert/strict';
import {nextFilm, receiveNext, sendNext} from '../../resources/js/marketplace-autoplay.js';
import {moveInQueue, nextInQueue, readLibrary, reconcileLibrary, recordPosition} from '../../resources/js/marketplace-watch.js';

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
    assert.equal(nextInQueue([1, 2, 3], 3), undefined);
    assert.deepEqual(readLibrary('broken JSON'), {remember: false, queue: [], positions: []});
    assert.equal(readLibrary(JSON.stringify({queue: Array.from({length: 100}, (_, i) => i + 1)})).queue.length, 24);
});

test('autoplay follows explicit native handoffs in one tab, once per video, without wrapping', () => {
    const data = new Map();
    const tab = {getItem: k => data.get(k), setItem: (k,v) => data.set(k,v), removeItem: k => data.delete(k)};
    const [first, second, third] = [1, 2, 3].map(i => new URL('https://example.com/watch/' + i));
    assert.equal(sendNext(tab, 'guest', first, second, []), true);
    assert.equal(second.search, '?play=next');
    const visited = receiveNext(tab, 'guest', second, first.href);
    assert.deepEqual(visited, ['1']);
    assert.equal(receiveNext(tab, 'guest', second, first.href), null);
    assert.equal(sendNext(tab, 'guest', second, third, visited), true);
    const seen = receiveNext(tab, 'guest', third, second.href);
    assert.deepEqual(seen, ['1', '2']);
    assert.equal(nextFilm(third, first, seen), false);
    assert.equal(nextFilm(third, third, seen), false);
    assert.equal(nextFilm(first, second, [], true), false);
    assert.equal(nextFilm(first, new URL('https://other.test/watch/2'), []), false);
    assert.equal(sendNext(tab, 'guest', first, second, []), true);
    assert.equal(receiveNext(tab, 'guest', second, 'https://other.test/watch/1'), null);
    assert.equal(sendNext(tab, 'guest', first, second, []), true);
    assert.equal(receiveNext(tab, 'different', second, first.href), null);
    assert.equal(sendNext(null, 'guest', first, second, []), false);
});
