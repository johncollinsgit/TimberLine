import '../css/marketplace-plus-feature.css';
import {shortsPlayback} from './marketplace-shorts-playback.js';

function mountFeature(root) {
    const items = JSON.parse(root.dataset.playlist);
    const video = root.querySelector('video');
    const track = video.querySelector('track');
    const title = root.querySelector('[data-mp-title]');
    const counter = root.querySelector('[data-mp-count]');
    const discover = root.querySelector('[data-mp-discover]');
    const sound = root.querySelector('[data-mp-sound]');
    const playback = shortsPlayback();
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');
    const automatic = () => !reduced.matches && !navigator.connection?.saveData;
    const key = 'mm-plus-next-' + root.dataset.plusFeature;
    let index = 0;
    let visible = false;
    let resume = automatic();
    let version = 0;

    function syncSound() {
        const muted = playback.isMuted(video);
        sound.setAttribute('aria-pressed', String(!muted));
        sound.querySelector('span').textContent = muted ? 'Sound off' : 'Sound on';
        sound.title = muted ? 'Turn sound on' : 'Mute sound';
    }

    function play() {
        if (document.hidden || !visible) return;
        const current = version;
        playback.play(video, () => current === version && visible && !document.hidden).then(syncSound);
    }

    function select(next, start) {
        version++;
        playback.remember(video);
        video.pause();
        index = (next + items.length) % items.length;
        const item = items[index];
        video.poster = item.poster;
        video.src = item.video;
        track.src = item.captions;
        video.load();
        playback.apply(video);
        syncSound();
        title.textContent = item.title;
        video.setAttribute('aria-label', item.title);
        discover.href = item.discover;
        counter.textContent = (index + 1) + ' / ' + items.length;
        resume = start;
        if (start) play();
    }

    // Only a position lives in this tab. A fresh tab starts on the day's pick.
    try {
        const next = Number(sessionStorage.getItem(key));
        if (Number.isInteger(next) && next > 0 && next < items.length) select(next, resume);
    } catch { /* Storage is optional. */ }

    function visibility() {
        if (document.hidden || !visible) {
            if (!video.paused) {
                resume = true;
                video.pause();
            }
        } else if (resume) {
            resume = false;
            play();
        }
    }

    video.addEventListener('playing', () => {
        if (document.hidden || !visible) return video.pause();
        resume = false;
        try { sessionStorage.setItem(key, String((index + 1) % items.length)); } catch { /* Private tab. */ }
    });
    video.addEventListener('volumechange', () => {
        playback.rememberSound(video);
        syncSound();
    });
    video.addEventListener('ended', () => {
        if (video.ended && visible && !document.hidden && automatic()) select(index + 1, true);
    });
    for (const button of root.querySelectorAll('[data-mp-step]')) {
        button.addEventListener('click', () => select(index + Number(button.dataset.mpStep), true));
    }
    sound.addEventListener('click', () => {
        playback.toggle(video);
        syncSound();
        if (!playback.isMuted(video) && video.paused) play();
    });
    new IntersectionObserver(([entry]) => {
        visible = entry.intersectionRatio >= .5;
        visibility();
    }, {threshold:.5}).observe(video);
    document.addEventListener('visibilitychange', visibility);
    window.addEventListener('pagehide', () => video.pause());
    window.addEventListener('pageshow', event => { if (event.persisted) location.reload(); });
    root.querySelector('.mp-controls').hidden = false;
    syncSound();
}

document.querySelectorAll('[data-plus-feature]').forEach(mountFeature);
