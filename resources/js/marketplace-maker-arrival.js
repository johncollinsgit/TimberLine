import { finishWelcome, endOutro } from './marketplace-welcome-tail.js';

const film = document.querySelector('[data-maker-arrival]');
if (film?.showModal) {
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');
    const key = 'mm:arrival:v1:' + film.dataset.makerArrival;
    const chapters = [...film.querySelectorAll('[data-scene]')];
    const steps = [...film.querySelectorAll('[data-scene-go]')];
    const play = film.querySelector('[data-arrival-play]');
    const next = film.querySelector('[data-arrival-next]');
    const replay = document.querySelectorAll('[data-welcome-replay]');
    const skip = film.querySelector('[data-arrival-close]');
    const last = chapters.length - 1;
    const restart = film.querySelector('[data-arrival-restart]');
    const preview = film.querySelector('[data-arrival-preview]');
    // Leave the last ten seconds of the original recording for the workspace.
    const lengths = [4050, 3400, 4200, 3600, 3550, 3150, 4650, 3100];
    const gate = film.querySelector('[data-arrival-gate]');
    const enter = film.querySelector('[data-arrival-enter]');
    const cue = film.querySelector('[data-gate-sound]');
    const opening = film.querySelector('[data-opening-logo]');
    let position = 0, paused = false, timer, remaining, since, celebrated = false;
    let storage;
    try { storage = localStorage; } catch { /* Storage disabled. Replay is still available. */ }

    // The soundtrack is only loaded while watching the film. Its final four seconds
    // fade in the recording, including on iOS where page volume changes are ignored.
    const song = film.querySelector('[data-arrival-music]');
    const sound = film.querySelector('[data-arrival-sound]');
    const stop = document.querySelector('[data-arrival-stop]');
    const soundKey = 'mm:arrival:muted';
    let muted = false, blocked = false, trailing = false, attempt = 0;
    try { muted = storage?.getItem(soundKey) === 'yes'; } catch { /* Current page only. */ }

    function soundIcon(enabled) {
        sound.setAttribute('aria-pressed', String(enabled));
        sound.title = enabled ? 'Mute music' : 'Play music';
        sound.setAttribute('aria-label', sound.title);
    }

    function silence() {
        attempt++;
        endOutro();
        trailing = false;
        stop.hidden = true;
        song.pause();
        soundIcon(false);
    }

    function syncMusic(playing) {
        if (!playing || muted || blocked || !song.canPlayType('audio/mpeg')) {
            silence();
            return;
        }
        const cursor = (lengths.slice(0, position+1).reduce((sum,n) => sum+n,0) - remaining
            + (since ? performance.now() - since : 0))/1000;
        const ticket = ++attempt;
        if (!song.hasAttribute('src')) song.src = song.dataset.arrivalMusic;
        if (song.paused || Math.abs(song.currentTime - cursor) > .45) song.currentTime = cursor;
        soundIcon(true);
        song.play().catch(() => {
            if (ticket !== attempt) return;
            blocked = true;
            soundIcon(false);
        });
    }

    sound.addEventListener('click', () => {
        muted = sound.getAttribute('aria-pressed') === 'true';
        blocked = false;
        try { storage?.setItem(soundKey, muted ? 'yes' : 'no'); } catch { /* Current page only. */ }
        if (paused && !muted) { paused = false; run(); }
        else syncMusic(!paused && !document.hidden && !sound.hidden);
    });
    function updateCue() {
        cue.hidden = reduced.matches || navigator.connection?.saveData || !song.canPlayType('audio/mpeg') || !!song.error;
        cue.setAttribute('aria-pressed', String(!muted));
        cue.querySelector('span').textContent = muted ? 'Sound off' : 'Sound on';
    }
    cue.addEventListener('click', () => {
        muted = !muted;
        try { storage?.setItem(soundKey, muted ? 'yes' : 'no'); } catch { /* Current page only. */ }
        updateCue();
    });
    enter.addEventListener('click', () => {
        // play() runs synchronously inside this gesture, including on touch devices.
        gate.hidden = true;
        blocked = false;
        film.focus({preventScroll:true});
        showControls();
        show(0);
    });
    song.addEventListener('ended', silence);
    song.addEventListener('error', () => { silence(); sound.hidden = true; });

    function celebrate() {
        if (navigator.connection?.saveData || !film.hasAttribute('data-import-success') || celebrated || reduced.matches || !Element.prototype.animate) return;
        celebrated = true;
        const layer = document.createElement('div');
        layer.className = 'ma-confetti';
        layer.setAttribute('aria-hidden', 'true');
        (film.open ? film : document.body).append(layer);
        for (let i = 0; i < 42; i++) {
            const flake = document.createElement('i');
            layer.append(flake);
            const x = (Math.random() - .5) * 78;
            const y = 12 + Math.random() * 65;
            flake.animate([
                {transform:'translate(0,0)', opacity:0},
                {transform:'translate(' + x * .53 + 'vw, -10vh) rotate(130deg)', opacity:1,offset:.35},
                {transform:'translate(' + x + 'vw,' + y + 'vh) rotate(525deg)', opacity:0},
            ], {duration:1200 + Math.random() * 850, delay:Math.random()*220, easing:'ease-out', fill:'both'});
        }
        setTimeout(() => layer.remove(), 2500);
    }

    function prepare(i) {
        const scene = chapters[i];
        if (!scene) return;
        if (!scene.dataset.film) return;
        const clip = scene.querySelector('video');
        const url = '/images/marketplace/films/' + scene.dataset.film;
        clip.poster ||= url + '.webp';
        const photo = scene.querySelector('[data-arrival-photo]');
        if (photo && !photo.hasAttribute('src') && matchMedia('(min-width:880px), (max-width:720px) and (min-height:720px)').matches) {
            photo.addEventListener('error', () => { photo.closest('figure').hidden = true; }, {once:true});
            photo.src = photo.dataset.arrivalPhoto;
        }
        if (!reduced.matches && !navigator.connection?.saveData && !clip.getAttribute('src')) {
            clip.muted = true;
            clip.src = url + (matchMedia('(orientation:portrait)').matches ? '-portrait' : '') + '.mp4';
        }
    }

    function suspend() {
        clearTimeout(timer);
        if (since) remaining = Math.max(0, remaining - (performance.now() - since));
        since = 0;
        for (const clip of film.querySelectorAll('video[src]')) clip.pause();
        film.classList.remove('ma-leaving');
    }

    function run() {
        suspend();
        if (!film.open || !gate.hidden) return;
        const manual = reduced.matches || navigator.connection?.saveData;
        const active = !manual && !paused && !document.hidden;
        film.toggleAttribute('data-paused', paused || !!manual);
        play.hidden = manual;
        sound.hidden = !!manual || !!song.error || !song.canPlayType('audio/mpeg');
        syncMusic(active && !sound.hidden);
        play.textContent = paused ? 'Play' : 'Pause';
        if (!active) return;
        const clip = chapters[position].querySelector('video');
        clip?.play().catch(() => { /* Keep the poster and chapter controls. */ });
        since = performance.now();
        timer = setTimeout(advance, remaining);
    }

    function advance() {
        if (position !== last) return show(position + 1);
        if (film.hasAttribute('data-paused')) return film.close();
        clearTimeout(timer);
        film.classList.add('ma-leaving');
        timer = setTimeout(() => {
            trailing = !muted && !document.hidden && !song.paused && song.currentTime > 28;
            film.close();
        }, 920);
    }

    function show(i) {
        suspend();
        position = i;
        remaining = lengths[i];
        film.classList.toggle('ma-at-title', i === 0);
        if (i === 0 && opening) {
            const animated = !reduced.matches && !navigator.connection?.saveData;
            opening.src = animated ? opening.dataset.openingLogo + '#play-' + Date.now()
                : opening.dataset.openingLogo.replace('-motion.svg', '.svg');
        }
        if (i === 0) prepare(1);
        if (i >= last - 2 && preview.isConnected) preview.replaceWith(preview.content);
        film.classList.toggle('ma-ending', i === last);
        if (i === last && !paused && !reduced.matches && document.activeElement !== film && !document.activeElement?.matches(':focus-visible')) film.focus({preventScroll:true});
        restart.hidden = i !== last;
        prepare(i);
        chapters.forEach((chapter, index) => {
            const here = i === index;
            chapter.inert = !here;
            chapter.setAttribute('aria-hidden', String(!here));
            steps[index].setAttribute('aria-current', String(here));
            const clip = chapter.querySelector('video');
            if (here && clip?.readyState) clip.currentTime = 0;
        });
        skip.textContent = i === last ? 'Close' : 'Skip intro';
        next.firstChild.textContent = i === last ? 'Enter ' : 'Next ';
        if (i === last - 2) {
            setTimeout(() => { if (film.open && position === last - 2 && !paused) celebrate(); }, 800);
        }
        run();
    }

    let quietTimer;
    function showControls() {
        film.classList.remove('ma-quiet');
        clearTimeout(quietTimer);
        quietTimer = setTimeout(() => film.classList.add('ma-quiet'), 2200);
    }
    for (const event of ['pointermove','pointerdown','keydown']) film.addEventListener(event, showControls);

    function start(first = false) {
        if (film.open) return;
        silence();
        blocked = false;
        paused = false;
        showControls();
        film.showModal();
        film.focus({preventScroll:true});
        if (!film.matches(':modal')) return;
        // Keep the Plus shortcut available even when the welcome is a silent series of stills.
        if (first && (gate.querySelector('[data-arrival-plus]') || (!reduced.matches && !navigator.connection?.saveData))) {
            gate.hidden = false;
            updateCue();
            // The dialog already has focus. The entry action is the first tab stop.
        } else {
            gate.hidden = true;
            show(0);
        }
        try { storage?.setItem(key, 'seen'); } catch { /* Do not block the workspace. */ }
    }

    for (const button of replay) {
        button.hidden = false;
        button.addEventListener('click', () => start());
    }
    steps.forEach((button, i) => button.addEventListener('click', () => show(i)));
    next.addEventListener('click', advance);
    restart.addEventListener('click', () => { paused = false; show(0); });
    for (const button of film.querySelectorAll('[data-arrival-close]')) button.addEventListener('click', () => film.close());
    play.addEventListener('click', () => { paused = !paused; run(); });
    film.addEventListener('close', () => {
        if (trailing && !document.hidden) {
            finishWelcome(song);
            trailing = false;
        } else silence();
        clearTimeout(quietTimer);
        suspend();
        for (const clip of film.querySelectorAll('video[src]')) {
            clip.removeAttribute('src');
            clip.load();
        }
        celebrate();
    });
    document.addEventListener('visibilitychange', run);
    reduced.addEventListener('change', () => {
        if (!film.open) return;
        if (!gate.hidden) {
            updateCue();
            return;
        }
        prepare(position);
        run();
    });
    window.addEventListener('pagehide', () => { if (film.open) { silence(); film.close(); } });
    let seen = true;
    try { seen = !storage || !!storage.getItem(key); } catch { /* Use the replay button. */ }
    if (!seen && film.hasAttribute('data-first-arrival') && !location.hash && !document.querySelector('dialog[open]')) start(true);
    else if (!document.querySelector('dialog[open]')) celebrate();
}
