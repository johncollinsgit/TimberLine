(() => {
    const banner = document.querySelector('html[data-basket-preview] [data-basket-feature]');
    if (!banner) return;

    const slides = [...banner.querySelectorAll('[data-slide]')];
    // WebKit can grant playback to just the element the visitor started.
    // Keep that player for every town, including after a swipe or rotation.
    const film = banner.querySelector('.mb-film');
    const stills = [banner.querySelector('.mb-film-still')];
    const dots = [...banner.querySelectorAll('.mb-film-dot')];
    const play = banner.querySelector('.mb-film-play');
    const progress = banner.querySelector('.mb-film-progress');
    const duration = 6600;
    let animation;
    const status = banner.querySelector('[role="status"]');
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');
    const portrait = matchMedia('(max-width: 760px) and (orientation: portrait)');
    const connection = navigator.connection;
    let paused = false;
    let photos = false;
    let visible = false;
    let index = 0;
    let timer;
    let attempt = 0;
    const playLabel = play.querySelector('span');
    const menus = document.querySelectorAll('.site-header [data-market-menu], #mm-opening');

    function source() {
        return slides[index].dataset.film + (portrait.matches ? '-portrait.mp4' : '.mp4');
    }

    function staticMode() {
        return reduced.matches || !!connection?.saveData;
    }

    function renderControl() {
        banner.classList.toggle('uses-photos', photos && !staticMode());
        play.hidden = staticMode();
        play.setAttribute('aria-label', paused ? 'Resume slideshow' : 'Pause slideshow');
        play.classList.toggle('is-paused', paused);
        playLabel.hidden = !paused;
    }

    function poster(i) {
        if (!stills[i]) {
            const image = new Image();
            image.alt = '';
            image.className = 'mb-film-still';
            image.src = slides[i].dataset.poster;
            stills[0].after(image);
            stills[i] = image;
        }
        return stills[i];
    }

    function rotate() {
        poster((index + 1) % slides.length);
        animation = progress.animate?.([{strokeDashoffset: 100}, {strokeDashoffset: 0}], {duration, fill: 'forwards'});
        timer = setTimeout(() => show(index + 1, true), duration);
    }

    // A blocked background switches to photos, never a player prompt or repeated requests.
    function sync() {
        clearTimeout(timer);
        const run = ++attempt;
        animation?.cancel();
        const reading = banner.querySelector('.mb-search-row :focus') || [...menus].some(el => el.open);
        const running = !paused && !staticMode() && visible && !document.hidden && !reading;
        film.autoplay = running && !photos;
        renderControl();
        if (!running || photos) {
            film.pause();
            if (photos || staticMode()) {
                film.hidden = true;
                film.classList.remove('has-frame');
            }
            if (running) rotate();
            return;
        }
        film.hidden = false;
        film.playsInline = true;
        film.muted = true;
        const src = source();
        if (film.getAttribute('src') !== src || film.error) {
            film.classList.remove('has-frame');
            film.src = src;
        }
        // A late rejection from the previous scene must never pause the current one.
        const usePhotos = () => {
            if (run !== attempt) return;
            photos = true;
            sync();
        };
        timer = setTimeout(usePhotos, 10000);
        film.play().then(() => {
            if (run !== attempt) return;
            clearTimeout(timer);
            film.classList.add('has-frame');
            // Count time on screen from playback, not from the start of the download.
            rotate();
        }, usePhotos);
    }

    function show(target, automatic = false) {
        film.pause();
        film.classList.remove('has-frame');
        stills[index].classList.remove('is-current');
        slides[index].hidden = true;
        dots[index].setAttribute('aria-current', 'false');
        index = (target + slides.length) % slides.length;
        slides[index].hidden = false;
        poster(index).classList.add('is-current');
        dots[index].setAttribute('aria-current', 'true');
        if (film.readyState && film.getAttribute('src') === source()) film.currentTime = 0;
        if (!automatic) {
            status.textContent = slides[index].getAttribute('aria-label');
        }
        sync();
    }

    banner.querySelector('.mb-film-controls').hidden = false;
    play.addEventListener('click', () => {
        paused = !paused;
        if (!paused) photos = false;
        sync();
    });
    // Keep play() in the tap handler. Never spend a navigation or search tap on video.
    banner.addEventListener('click', event => {
        if (!photos || paused || staticMode() || event.target.closest('a, button, .mb-search-row, .mb-film-controls')) return;
        photos = false;
        sync();
    });
    dots.forEach((dot, i) => dot.addEventListener('click', () => {
        if (!paused && !staticMode()) photos = false;
        show(i);
    }));
    reduced.addEventListener('change', sync);
    let savingData = connection?.saveData;
    connection?.addEventListener?.('change', () => {
        if (savingData === connection.saveData) return;
        savingData = connection.saveData;
        sync();
    });
    const search = banner.querySelector('.mb-search-row');
    search.addEventListener('focusin', sync);
    search.addEventListener('focusout', () => queueMicrotask(sync));
    const observer = new MutationObserver(sync);
    menus.forEach(el => observer.observe(el, {attributes: true, attributeFilter: ['open']}));
    portrait.addEventListener('change', sync);
    document.addEventListener('visibilitychange', sync);
    window.addEventListener('pageshow', event => { if (event.persisted) sync(); });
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
