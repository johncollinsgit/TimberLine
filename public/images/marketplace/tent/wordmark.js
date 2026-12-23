// The rendered logo is a still, including when storage or scripting is unavailable.
(() => {
    const logos = [...document.querySelectorAll('picture[data-tent-logo]')];
    const motion = matchMedia('(prefers-reduced-motion: no-preference)');
    const key = 'mm.tent.seen.v2';
    const pending = 'mm.tent.replay.v1';
    const read = name => { try { return sessionStorage.getItem(name); } catch { return null; } };
    const write = (name, value) => {
        try { sessionStorage.setItem(name, value); return true; } catch { return false; }
    };
    function paint(logo, mode) {
        const base = logo.dataset.tentLogo;
        const suffix = mode === 'still' ? '' : '-motion';
        const replay = mode === 'replay' ? '?play=' + Date.now() + '#replay' : '';
        const wide = logo.querySelector('source');
        if (wide) wide.srcset = base + suffix + '-wide.svg' + replay;
        logo.querySelector('img').src = base + suffix + '.svg' + replay;
    }
    let timer;
    function play(logo, replay) {
        if (!logo || !motion.matches) return;
        clearTimeout(timer);
        paint(logo, replay ? 'replay' : 'open');
        // The last bulb settles at 2.14s. Keep it on screen before swapping to the still.
        timer = setTimeout(() => paint(logo, 'still'), 2550);
    }
    const current = location.pathname + location.search;
    const repeat = read(pending) === current;
    const first = !read(key);
    const visible = logos.find(logo => logo.getClientRects().length);
    if (visible && write(key, '1')) {
        write(pending, '');
        if (repeat || first) play(visible, repeat);
    }
    motion.addEventListener('change', () => {
        if (!motion.matches) logos.forEach(logo => paint(logo, 'still'));
    });
    for (const logo of logos) {
        const home = logo.closest('a[href]');
        if (!home || home.origin !== location.origin || home.pathname !== '/' || home.hash || home.target) continue;
        home.addEventListener('click', event => {
            if (!motion.matches || event.defaultPrevented || event.button !== 0 ||
                event.ctrlKey || event.shiftKey || event.metaKey || event.altKey) return;
            const destination = home.pathname + home.search;
            if (current === destination && !location.hash) {
                event.preventDefault();
                play(logo, true);
            } else {
                write(pending, destination);
            }
        });
    }
})();
