(() => {
    const banner = document.querySelector('html[data-basket-preview] [data-basket-feature]');
    if (!banner) return;

    const [discover, saturdays] = banner.querySelectorAll('[data-slide]');
    const next = banner.querySelector('.mb-next-slide');
    const status = banner.querySelector('[role="status"]');
    next.hidden = false;

    function changeSlide() {
        const showStudio = saturdays.hidden;
        if (banner.querySelector('.mb-slide :focus')) next.focus({ preventScroll: true });
        discover.hidden = showStudio;
        saturdays.hidden = !showStudio;
        next.querySelector('span').textContent = showStudio ? '2 / 2' : '1 / 2';
        next.setAttribute('aria-label', showStudio ? 'Show Social media, made neighborly' : 'Show Find us between Saturdays');
        status.textContent = showStudio
            ? '2 of 2. Find us between Saturdays.'
            : '1 of 2. Social media, made neighborly.';
    }

    next.addEventListener('click', changeSlide);
    banner.addEventListener('keydown', event => {
        if (event.altKey || event.ctrlKey || event.metaKey || event.repeat || event.target.closest('.mb-search-row')) return;
        if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
        event.preventDefault();
        changeSlide();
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
        const dx = Math.abs(event.clientX - start.clientX);
        const dy = Math.abs(event.clientY - start.clientY);
        start = null;
        if (dx < 46 || dx < dy * 1.5) return;

        // A swipe across the photo or a link can also generate a click.
        const cancelTap = click => {
            if (!click.detail) return;
            click.preventDefault();
            click.stopImmediatePropagation();
        };
        banner.addEventListener('click', cancelTap, { capture: true, once: true });
        setTimeout(() => banner.removeEventListener('click', cancelTap, true), 250);
        changeSlide();
    });
})();
