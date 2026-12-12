import test from 'node:test';
import assert from 'node:assert/strict';
import {snapProgress, swipeDirection} from '../../resources/js/marketplace-shorts-scroll.js';
import {shortsPlayback} from '../../resources/js/marketplace-shorts-playback.js';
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

const clip = () => ({muted: false, volume: 1, textTracks: [{mode: 'disabled'}]});

test('each feed starts silent, remembers explicit unmute and mute across fresh and returning players', () => {
    const feed = shortsPlayback();
    const first = clip();
    feed.apply(first);
    assert.equal(first.muted, true);
    feed.toggle(first);
    first.volume = .36;
    feed.remember(first);
    const next = clip();
    feed.apply(next);
    assert.equal(next.muted, false);
    assert.equal(next.volume, .36);
    feed.toggle(next);
    feed.apply(first);
    assert.equal(first.muted, true);
    first.muted = false;
    feed.rememberSound(first);
    feed.apply(next);
    assert.equal(next.muted, false);
    shortsPlayback().apply(next);
    assert.equal(next.muted, true);
});

test('native zero volume stays silent until an explicit unmute restores the previous level', () => {
    const feed = shortsPlayback();
    const first = clip();
    first.volume = .48;
    feed.rememberSound(first);
    first.volume = 0;
    feed.remember(first);
    const next = clip();
    feed.apply(next);
    assert.equal(next.volume, 0);
    assert.equal(feed.isMuted(next), true);
    feed.toggle(next);
    assert.equal(feed.isMuted(next), false);
    assert.equal(next.volume, .48);
    const phone = clip();
    Object.defineProperty(phone, 'volume', {get: () => 1, set: () => { throw Error('Hardware volume'); }});
    feed.apply(phone);
    assert.equal(phone.muted, false);
});

test('captions honor initial browser preferences and follow explicit changes through uncaptioned clips', () => {
    const feed = shortsPlayback();
    const first = clip();
    first.textTracks[0].mode = 'showing';
    feed.apply(first);
    assert.equal(first.textTracks[0].mode, 'showing');
    feed.remember(first);
    feed.remember({...clip(), textTracks: []});
    const next = clip();
    feed.apply(next);
    assert.equal(next.textTracks[0].mode, 'showing');
    next.textTracks[0].mode = 'disabled';
    feed.remember(next);
    feed.apply(first);
    assert.equal(first.textTracks[0].mode, 'disabled');
});

test('a browser policy block retries muted once without replacing the choice on the next short', async () => {
    const feed = shortsPlayback();
    const first = clip();
    feed.apply(first);
    feed.toggle(first);
    const calls = [];
    first.play = async () => {
        calls.push(first.muted);
        if (!first.muted) throw new DOMException('Blocked', 'NotAllowedError');
    };
    await feed.play(first, () => true);
    assert.deepEqual(calls, [false, true]);
    feed.rememberSound(first);
    feed.remember(first);
    const next = clip();
    feed.apply(next);
    assert.equal(next.muted, false);
    feed.toggle(first);
    assert.equal(first.muted, false);
});

test('a late browser rejection cannot silence a newer sound choice', async () => {
    for (const initiallyMuted of [true, false]) {
        const feed = shortsPlayback();
        const video = clip();
        feed.apply(video);
        if (!initiallyMuted) feed.toggle(video);
        let rejectOld;
        video.play = () => new Promise((_, reject) => { rejectOld = reject; });
        const old = feed.play(video, () => true);
        if (initiallyMuted) feed.toggle(video);
        video.play = async () => {};
        await feed.play(video, () => true);
        rejectOld(new DOMException('Blocked', 'NotAllowedError'));
        await old;
        assert.equal(video.muted, false);
    }
});

test('stale play requests, paused clips and playback errors do not trigger muted retries', async () => {
    for (const [error, current, muted] of [
        ['AbortError', true, false], ['NotAllowedError', false, false], ['NotAllowedError', true, true],
    ]) {
        const feed = shortsPlayback();
        const video = clip();
        let attempts = 0;
        video.muted = muted;
        video.play = async () => { attempts++; throw new DOMException('Failed', error); };
        await feed.play(video, () => current);
        assert.equal(attempts, 1);
        assert.equal(video.muted, muted);
    }
});
