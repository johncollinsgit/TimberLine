(() => {
    const banner = document.querySelector('html[data-basket-preview] [data-basket-feature]');
    if (!banner) return;

    const slides = [...banner.querySelectorAll('[data-slide]')];
    const films = [...banner.querySelectorAll('[data-film]')];
    const dots = [...banner.querySelectorAll('.mb-film-dot')];
    const play = banner.querySelector('.mb-film-play');
    const next = banner.querySelector('.mb-next-slide');
    const status = banner.querySelector('[role="status"]');
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');
    const portrait = matchMedia('(max-width: 760px) and (orientation: portrait)');
    let paused = reduced.matches || !!navigator.connection?.saveData;
    let visible = false;
    let index = 0;
    let timer;
    let attempt = 0;
    const playLabel = play.querySelector('span');
    const hover = matchMedia('(hover: hover)');

    function renderControl() {
        play.setAttribute('aria-label', paused ? 'Play video' : 'Pause slideshow');
        play.classList.toggle('is-paused', paused);
        playLabel.hidden = !paused;
    }

    // The posters stand alone without JavaScript, video support or autoplay permission.
    function sync() {
        clearTimeout(timer);
        const run = ++attempt;
        const film = films[index];
        const reading = banner.querySelector('.mb-search-row :focus, .mb-slide :focus')
            || (hover.matches && banner.querySelector('.mb-slide a:hover'));
        const running = !paused && visible && !document.hidden && !reading;
        renderControl();
        if (!running) {
            film.pause();
            return;
        }
        film.muted = true;
        if (!film.src || film.error) {
            film.src = film.dataset.film + (portrait.matches ? '-portrait.mp4' : '.mp4');
        }
        // A late rejection from the previous scene must never pause the current one.
        const offerReplay = () => {
            if (run !== attempt) return;
            paused = true;
            sync();
        };
        timer = setTimeout(offerReplay, 10000);
        film.play().then(() => {
            if (run !== attempt) return;
            clearTimeout(timer);
            // Count time on screen from playback, not from the start of the download.
            timer = setTimeout(() => show(index + 1, true), 5000);
        }, offerReplay);
    }

    function show(target, automatic = false) {
        if (banner.querySelector('.mb-slide :focus')) next.focus({ preventScroll: true });
        films[index].pause();
        slides[index].hidden = true;
        dots[index].setAttribute('aria-current', 'false');
        index = (target + slides.length) % slides.length;
        slides[index].hidden = false;
        dots[index].setAttribute('aria-current', 'true');
        if (films[index].readyState) films[index].currentTime = 0;
        if (!automatic) {
            status.textContent = slides[index].getAttribute('aria-label') + '. ' + slides[index].querySelector('h1').innerText;
        }
        sync();
    }

    banner.querySelector('.mb-film-controls').hidden = false;
    play.addEventListener('click', () => { paused = !paused; sync(); });
    next.addEventListener('click', () => show(index + 1));
    banner.querySelector('.mb-prev-slide').addEventListener('click', () => show(index - 1));
    dots.forEach((dot, i) => dot.addEventListener('click', () => show(i)));
    reduced.addEventListener('change', () => { if (reduced.matches) { paused = true; sync(); } });
    const interrupts = '.mb-search-row, .mb-slide';
    banner.addEventListener('focusin', e => { if (e.target.closest(interrupts)) sync(); });
    banner.addEventListener('focusout', e => { if (e.target.closest(interrupts)) queueMicrotask(sync); });
    banner.querySelectorAll('.mb-slide a').forEach(link => {
        if (!hover.matches) return;
        link.addEventListener('mouseenter', sync);
        link.addEventListener('mouseleave', sync);
    });
    document.addEventListener('visibilitychange', sync);
    if ('IntersectionObserver' in window) {
        new IntersectionObserver(([entry]) => {
            visible = entry.isIntersecting;
            sync();
        }).observe(banner);
    } else {
        visible = true;
    }
    sync();

    banner.addEventListener('keydown', event => {
        if (event.altKey || event.ctrlKey || event.metaKey || event.repeat || event.target.closest('.mb-search-row')) return;
        if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
        event.preventDefault();
        show(index + (event.key === 'ArrowRight' ? 1 : -1));
    });

    // Leave vertical panning, pinch zoom and normal taps to the browser.
    let start;
    banner.addEventListener('pointerdown', event => {
        start = event.isPrimary && event.pointerType === 'touch' && event.target.closest('.mb-slide')
            ? event : null;
    });
    banner.addEventListener('pointercancel', () => { start = null; });
    banner.addEventListener('pointerup', event => {
        if (event.pointerId !== start?.pointerId) return;
        const dx = event.clientX - start.clientX;
        const dy = Math.abs(event.clientY - start.clientY);
        start = null;
        if (Math.abs(dx) < Math.max(46, dy * 1.5)) return;

        // A swipe across the photo or a link can also generate a click.
        const cancelTap = click => {
            if (!click.detail) return;
            click.preventDefault();
            click.stopImmediatePropagation();
        };
        banner.addEventListener('click', cancelTap, { capture: true, once: true });
        setTimeout(() => banner.removeEventListener('click', cancelTap, true), 250);
        show(index + (dx < 0 ? 1 : -1));
    });
})();
