import test from 'node:test';
import assert from 'node:assert/strict';
import {nextFilm, receiveNext, sendNext} from '../../resources/js/marketplace-autoplay.js';
import {clipGlide, snapProgress, swipeDirection} from '../../resources/js/marketplace-shorts-scroll.js';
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

test('short glides carry the measured release speed, then brake smoothly in either direction', () => {
    for (const direction of [-1, 1]) {
        const delta = direction * 90;
        const slow = clipGlide(delta, direction * .32, 760);
        const fast = clipGlide(delta, direction * 1.6, 760);
        for (const [motion, speed] of [[slow, .32], [fast, 1.6]]) {
            assert.equal(motion.duration, 90 / speed / .85);
            assert.ok(Math.abs(motion.position(30) - direction * speed * 30) < .01);
            let lastSpeed = speed;
            for (let i = 1; i <= 100; i++) {
                const dt = motion.duration / 100;
                const v = direction * (motion.position(i * dt) - motion.position((i - 1) * dt)) / dt;
                assert.ok(v >= 0 && v <= lastSpeed + 1e-8);
                if (i <= 70) assert.ok(Math.abs(v - speed) < 1e-8);
                lastSpeed = v;
            }
            assert.ok(lastSpeed < .005);
            assert.equal(motion.position(motion.duration + 1), delta);
        }
    }
});

test('slow releases, reversals and wheel steps reach the next frame within 350 ms without overshoot', () => {
    for (const delta of [-540, 540, -920, 920]) {
        for (const velocity of [-2.4, -.32, 0, .01, .32, 2.4]) {
            const glide = clipGlide(delta, velocity, 760);
            assert.ok(glide.duration > 0 && glide.duration <= 350);
            assert.equal(glide.position(glide.duration), delta);
            assert.equal(glide.position(351), delta);
            assert.ok(Math.abs(glide.position(.001) / .001 - (delta * velocity > 0 ? velocity : 0)) < .001);
            assert.ok(Math.abs(delta - glide.position(glide.duration - .1)) < .001);
            const samples = Array.from({length:101}, (_, i) => glide.position(glide.duration * i / 100) / delta);
            assert.ok(samples.every((value, i) => value >= 0 && value <= 1 && (!i || value >= samples[i-1])));
        }
    }
});

test('a short drag returns to the current film and a flick moves exactly one film', () => {
    assert.equal(swipeDirection(45, 0, 680), 0);
    assert.equal(swipeDirection(25, 1.3, 680), 1);
    assert.equal(swipeDirection(-28, -1.5, 680), -1);
    assert.equal(swipeDirection(330, .05, 680), 1);
    assert.equal(swipeDirection(65, -.45, 680), 0);
    assert.equal(swipeDirection(80, 0, 844), 1);
    assert.equal(swipeDirection(-80, 0, 844), -1);
    assert.equal(swipeDirection(60, 0, 844), 0);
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

test('Watch index autoplay only hands off a distinct native film from the same index and identity', () => {
    const data = new Map();
    const tab = {getItem: k => data.get(k), setItem: (k,v) => data.set(k,v), removeItem: k => data.delete(k)};
    const home = new URL('https://example.com/watch');
    const target = new URL('https://example.com/watch/2');
    assert.equal(sendNext(tab, 'guest', home, target, []), false);
    assert.equal(sendNext(tab, 'guest', home, target, [], '2'), false);
    assert.equal(nextFilm(home, target, [], true), false);
    for (const ref of ['https://other.example.com/watch', 'https://example.com/watch/1']) {
        assert.equal(sendNext(tab, 'guest', home, target, [], '1'), true);
        assert.equal(receiveNext(tab, 'guest', target, ref), null);
    }
    assert.equal(sendNext(tab, 'guest', home, target, [], '1'), true);
    assert.equal(receiveNext(tab, 'member', target, home.href), null);
    assert.equal(sendNext(tab, 'guest', home, target, [], '1'), true);
    assert.deepEqual(receiveNext(tab, 'guest', target, home.href), ['1']);
    assert.equal(receiveNext(tab, 'guest', target, home.href), null);
});
