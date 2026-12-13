import '../css/marketplace-plus-films.css';
import {shortsPlayback} from './marketplace-shorts-playback.js';

const feed = document.querySelector('[data-plus-feed]');
if (feed) {
    const videos = [...feed.querySelectorAll('video')];
    const copies = document.querySelectorAll('[data-plus-copy]');
    const count = document.querySelector('[data-plus-count]');
    const steps = document.querySelectorAll('[data-plus-step]');
    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
    let selected = -1;
    let onScreen = false;
    let resume;
    const playback = shortsPlayback();
    const sound = document.querySelector('[data-plus-sound]');

    function syncSound() {
        const silent = playback.isMuted(videos[selected]);
        sound.textContent = silent ? 'Sound off' : 'Sound on';
        sound.setAttribute('aria-pressed', String(!silent));
        sound.hidden = false;
    }

    function play(video) {
        playback.play(video, () => videos[selected] === video && onScreen && !document.hidden)
            .then(syncSound);
    }

    sound.addEventListener('click', () => {
        const video = videos[selected];
        if (!video) return;
        playback.toggle(video);
        syncSound();
        if (!playback.isMuted(video) && video.paused) play(video);
    });

    function playSelected() {
        if (onScreen && selected >= 0 && !reducedMotion.matches && !navigator.connection?.saveData && !document.hidden) {
            play(videos[selected]);
        }
    }

    function select(index) {
        if (index === selected) return;
        if (selected >= 0) {
            const previous = videos[selected];
            playback.remember(previous);
            previous.pause();
            copies[selected].hidden = true;
        }
        selected = index;
        copies[index].hidden = false;
        count.textContent = (index + 1) + ' of ' + videos.length;
        steps[0].disabled = index === 0;
        steps[1].disabled = index === videos.length - 1;
        const video = videos[index];
        playback.apply(video);
        syncSound();
        playSelected();
    }

    const observer = new IntersectionObserver(entries => {
        for (const entry of entries) {
            if (entry.intersectionRatio >= 0.56) select(videos.indexOf(entry.target));
            else if (entry.intersectionRatio < 0.4) entry.target.pause();
        }
    }, { root: feed, threshold: [0.4, 0.56] });
    videos.forEach(video => {
        video.addEventListener('play', () => {
            if (video !== videos[selected] || !onScreen || document.hidden) video.pause();
        });
        video.addEventListener('volumechange', () => {
            if (video !== videos[selected]) return;
            playback.rememberSound(video);
            syncSound();
        });
        observer.observe(video);
    });
    new IntersectionObserver(([entry]) => {
        onScreen = entry.intersectionRatio >= 0.5;
        if (onScreen) playSelected();
        else videos.forEach(video => video.pause());
    }, { threshold: 0.5 }).observe(feed);

    function move(step) {
        const target = Math.max(0, Math.min(videos.length - 1, Math.max(0, selected) + step));
        feed.scrollTo({ top: videos[target].parentElement.offsetTop });
    }
    steps.forEach(button => button.addEventListener('click', () => move(Number(button.dataset.plusStep))));
    feed.addEventListener('keydown', event => {
        if (event.target !== feed || !['ArrowUp', 'ArrowDown'].includes(event.key)) return;
        event.preventDefault();
        move(event.key === 'ArrowDown' ? 1 : -1);
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            const video = videos[selected];
            resume = video && !video.paused ? video : null;
            videos.forEach(video => video.pause());
        } else {
            if (resume && resume === videos[selected] && onScreen) play(resume);
            resume = null;
        }
    });
    window.addEventListener('pagehide', () => videos.forEach(video => video.pause()));
    window.addEventListener('pageshow', event => { if (event.persisted) location.reload(); });
}
