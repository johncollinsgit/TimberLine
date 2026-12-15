for (const shelf of document.querySelectorAll('.home-shelf')) {
    const track = shelf.querySelector('.home-track');
    const buttons = shelf.querySelectorAll('[data-shelf-step]');
    const update = () => {
        const end = track.scrollWidth - track.clientWidth;
        for (const button of buttons) {
            button.hidden = end <= 1;
            button.disabled = Number(button.dataset.shelfStep) < 0
                ? track.scrollLeft <= 1 : track.scrollLeft >= end - 1;
        }
    };
    for (const button of buttons) {
        button.addEventListener('click', () => {
            const gap = parseFloat(getComputedStyle(track).columnGap);
            track.scrollBy({
                left: Number(button.dataset.shelfStep) * (track.clientWidth + gap),
                behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth',
            });
        });
    }
    track.addEventListener('scroll', update, { passive: true });
    new ResizeObserver(update).observe(track);
    update();
}
