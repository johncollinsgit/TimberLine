import '../css/marketplace-join-film.css';

const open = document.querySelector('[data-join-film-open]');
const dialog = document.querySelector('[data-join-film]');
if (open && dialog?.showModal) {
    const player = dialog.querySelector('video');
    const close = dialog.querySelector('button');
    open.hidden = false;
    open.addEventListener('click', () => {
        const portrait = matchMedia('(orientation: portrait)').matches;
        player.poster = player.dataset.poster;
        player.src = player.dataset.filmSrc + (portrait ? '-portrait' : '') + '-v1.mp4';
        dialog.showModal();
        // Keep native controls available when the browser blocks playback.
        player.play().catch(() => {});
    });
    close.addEventListener('click', () => dialog.close());
    player.addEventListener('ended', () => dialog.close());
    dialog.addEventListener('close', () => {
        player.pause();
        player.removeAttribute('src');
        player.load();
        open.focus({preventScroll: true});
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden && dialog.open) player.pause();
    });
}
