(() => {
    const banner = document.querySelector('html[data-basket-preview] [data-basket-feature]');
    if (!banner) return;

    const slides = [...banner.querySelectorAll('[data-slide]')];
    const films = [...banner.querySelectorAll('[data-film]')];
    const dots = [...banner.querySelectorAll('.mb-film-dot')];
    const play = banner.querySelector('.mb-film-play');
    const progress = banner.querySelector('.mb-film-progress');
    const duration = 6600;
    let animation;
    const status = banner.querySelector('[role="status"]');
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');
    const portrait = matchMedia('(max-width: 760px) and (orientation: portrait)');
    let paused = reduced.matches || !!navigator.connection?.saveData;
    let visible = false;
    let index = 0;
    let timer;
    let attempt = 0;
    const playLabel = play.querySelector('span');
    const menus = document.querySelectorAll('.site-header [data-market-menu], #mm-opening');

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
        animation?.cancel();
        const reading = banner.querySelector('.mb-search-row :focus') || [...menus].some(el => el.open);
        const running = !paused && visible && !document.hidden && !reading;
        renderControl();
        if (!running) {
            film.pause();
            return;
        }
        film.muted = true;
        const src = film.dataset.film + (portrait.matches ? '-portrait.mp4' : '.mp4');
        if (film.getAttribute('src') !== src || film.error) film.src = src;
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
            if (!reduced.matches) {
                animation = progress.animate?.([{strokeDashoffset: 100}, {strokeDashoffset: 0}], {duration, fill: 'forwards'});
            }
            timer = setTimeout(() => show(index + 1, true), duration);
        }, offerReplay);
    }

    function show(target, automatic = false) {
        films[index].pause();
        slides[index].hidden = true;
        dots[index].setAttribute('aria-current', 'false');
        index = (target + slides.length) % slides.length;
        slides[index].hidden = false;
        dots[index].setAttribute('aria-current', 'true');
        if (films[index].readyState) films[index].currentTime = 0;
        if (!automatic) {
            status.textContent = slides[index].getAttribute('aria-label');
        }
        sync();
    }

    banner.querySelector('.mb-film-controls').hidden = false;
    play.addEventListener('click', () => { paused = !paused; sync(); });
    dots.forEach((dot, i) => dot.addEventListener('click', () => show(i)));
    reduced.addEventListener('change', () => { if (reduced.matches) { paused = true; sync(); } });
    const search = banner.querySelector('.mb-search-row');
    search.addEventListener('focusin', sync);
    search.addEventListener('focusout', () => queueMicrotask(sync));
    const observer = new MutationObserver(sync);
    menus.forEach(el => observer.observe(el, {attributes: true, attributeFilter: ['open']}));
    portrait.addEventListener('change', sync);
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

    document.addEventListener('keydown', event => {
        if (!visible || event.altKey || event.ctrlKey || event.metaKey || event.repeat || event.defaultPrevented) return;
        if (event.target !== document.body && !banner.contains(event.target)) return;
        if (event.target.closest('.mb-search-row') || [...menus].some(el => el.open)) return;
        if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
        event.preventDefault();
        show(index + (event.key === 'ArrowRight' ? 1 : -1));
        if (event.target.closest('.mb-film-dot')) dots[index].focus({preventScroll: true});
    });

    // Leave vertical panning, pinch zoom and normal taps to the browser.
    let start;
    banner.addEventListener('pointerdown', event => {
        start = event.isPrimary && event.pointerType === 'touch' && !event.target.closest('.mb-search-row, .mb-film-controls, a')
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
