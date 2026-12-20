// Browsing photos never changes the option being ordered.
export function setupStorePhotos(product) {
    const gallery = product.querySelector('[data-store-gallery]');
    if (!gallery) return;
    const track = gallery.querySelector('[data-store-slides]');
    const buttons = gallery.querySelector('.store-photo-controls');
    if (!buttons) return;
    const [back, next] = buttons.querySelectorAll('button');
    const counter = buttons.querySelector('[role=status]');
    const images = [...track.children];
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');
    const positionOf = i => images[i].offsetLeft - images[0].offsetLeft;
    let index = -1;

    function sync() {
        const position = Math.round(track.scrollLeft * images.length / track.scrollWidth) || 0;
        const current = Math.max(0, Math.min(images.length - 1, position));
        if (current === index) return;
        index = current;
        back.setAttribute('aria-disabled', String(index === 0));
        next.setAttribute('aria-disabled', String(index === images.length - 1));
        images.forEach((image, i) => { image.tabIndex = i === index ? 0 : -1; });
        const label = images[index].dataset.optionLabel;
        counter.textContent = [label, (index + 1) + ' / ' + images.length].filter(Boolean).join(' · ');
    }
    function slide(i) {
        if (!images[i]) return;
        track.scrollTo({ left: positionOf(i), behavior: reduced.matches ? 'instant' : 'smooth' });
        if (track.contains(document.activeElement)) images[i].focus({ preventScroll: true });
    }
    for (const button of [back, next]) {
        button.addEventListener('click', () => slide(index + Number(button.dataset.photoStep)));
        // A tap just after a fling can lose its synthetic click. Handle only stationary taps.
        let start;
        button.addEventListener('touchstart', event => {
            start = event.touches.length === 1 ? event.touches[0] : null;
        }, { passive: true });
        button.addEventListener('touchend', event => {
            const end = event.changedTouches[0];
            if (!start || event.touches.length || !event.cancelable ||
                Math.hypot(start.clientX - end.clientX, start.clientY - end.clientY) > 10) return;
            event.preventDefault();
            button.click();
        }, { passive: false });
    }
    gallery.addEventListener('keydown', event => {
        if (event.altKey || event.ctrlKey || event.metaKey) return;
        const target = { ArrowLeft: index - 1, ArrowRight: index + 1, Home: 0, End: images.length - 1 }[event.key];
        if (typeof target !== 'number') return;
        event.preventDefault();
        slide(target);
    });
    // Some touch browsers can end between snap points. Let momentum finish before settling.
    let touching = false, settling = false, settle;
    function settlePhoto() {
        clearTimeout(settle);
        if (touching || !settling) return;
        settle = setTimeout(() => {
            settling = false;
            if (track.isConnected && Math.abs(track.scrollLeft - positionOf(index)) > 1) slide(index);
        }, 140);
    }
    track.addEventListener('touchstart', () => { touching = true; clearTimeout(settle); }, { passive: true });
    for (const type of ['touchend', 'touchcancel']) {
        track.addEventListener(type, event => {
            touching = event.touches.length > 0;
            settling = true;
            settlePhoto();
        }, { passive: true });
    }
    track.addEventListener('scroll', () => { sync(); settlePhoto(); }, { passive: true });

    // Touch and trackpad gestures use native horizontal scrolling and vertical page scrolling.
    let drag, moved = false;
    track.addEventListener('pointerdown', event => {
        moved = false;
        if (event.pointerType !== 'mouse' || event.button !== 0) return;
        drag = { start: event.clientX, left: track.scrollLeft, id: event.pointerId, index };
    });
    track.addEventListener('pointermove', event => {
        if (drag?.id !== event.pointerId || !event.buttons) return;
        const delta = event.clientX - drag.start;
        if (!moved && Math.abs(delta) < 6) return;
        if (!moved) {
            track.setPointerCapture(event.pointerId);
            track.classList.add('is-dragging');
            moved = true;
        }
        track.scrollLeft = drag.left - delta;
    });
    function finish(event) {
        if (drag?.id !== event.pointerId) return;
        const start = drag.index;
        drag = undefined;
        if (!moved) return;
        const distance = (track.scrollLeft - positionOf(start)) / track.clientWidth;
        track.classList.remove('is-dragging');
        const step = Math.abs(distance) > .15 ? Math.sign(distance) : 0;
        slide(Math.min(images.length - 1, Math.max(0, start + step)));
    }
    for (const event of ['pointerup', 'pointercancel', 'lostpointercapture']) track.addEventListener(event, finish);
    track.addEventListener('click', event => {
        if (moved && event.detail) event.preventDefault();
    });
    sync();
    buttons.hidden = false;
}
