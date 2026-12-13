// Work in stage coordinates so a pinch keeps the same point beneath the fingers.
export function photoGestures(stage, track, actions) {
    const fingers = new Map();
    let image, start, tap, moving, pressed, blockTap, holdTimer, tapTimer;
    let scale = 1, x = 0, y = 0;
    const clamp = (n, edge) => Math.max(-edge, Math.min(edge, n));
    const pair = () => {
        const [a, b = a] = fingers.values();
        return { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2, distance: Math.hypot(b.x - a.x, b.y - a.y) };
    };
    const local = e => {
        const r = stage.getBoundingClientRect();
        return { x: e.clientX - r.left - r.width / 2, y: e.clientY - r.top - r.height / 2 };
    };
    function draw(zoom, left, top) {
        if (!image) return;
        scale = Math.min(5, Math.max(1, zoom));
        const w = stage.clientWidth, h = stage.clientHeight;
        const fit = Math.min(w / (image.naturalWidth || w), h / (image.naturalHeight || h));
        x = clamp(left, Math.max(0, (image.naturalWidth * fit * scale - w) / 2));
        y = clamp(top, Math.max(0, (image.naturalHeight * fit * scale - h) / 2));
        image.style.transform = 'translate3d(' + x + 'px,' + y + 'px,0) scale(' + scale + ')';
        actions.zoomed(scale > 1);
    }
    function toggle(at = { x: 0, y: 0 }) {
        if (scale > 1) draw(1, 0, 0);
        else draw(2.5, -1.5 * at.x, -1.5 * at.y);
    }
    function cancelTaps() {
        clearTimeout(holdTimer);
        clearTimeout(tapTimer);
        tap = null;
    }
    function drag(dx = 0, dy = 0) {
        track.style.transform = 'translate3d(' + dx + 'px,' + dy + 'px,0)';
    }
    function begin() {
        start = { ...pair(), scale, panX: x, panY: y, t: performance.now() };
        drag();
    }
    function reset(next) {
        cancelTaps();
        fingers.clear();
        stage.classList.add('is-tracking');
        image = next;
        drag();
        draw(1, 0, 0);
        // The new slide must be at rest before transitions resume.
        void track.offsetWidth;
        stage.classList.remove('is-tracking');
    }
    stage.addEventListener('pointerdown', e => {
        if (e.button !== 0 || fingers.size >= 2 || !image) return;
        e.preventDefault();
        if (actions.dismissPanel()) return;
        stage.setPointerCapture(e.pointerId);
        stage.classList.add('is-tracking');
        fingers.set(e.pointerId, local(e));
        begin();
        if (fingers.size > 1) {
            cancelTaps();
            blockTap = true;
            return;
        }
        moving = pressed = blockTap = false;
        holdTimer = setTimeout(() => {
            pressed = true;
            actions.details();
        }, 500);
    });
    stage.addEventListener('pointermove', e => {
        if (!fingers.has(e.pointerId) || pressed) return;
        fingers.set(e.pointerId, local(e));
        const now = pair();
        const dx = now.x - start.x, dy = now.y - start.y;
        if (fingers.size === 2) {
            const next = Math.min(5, Math.max(1, start.scale * now.distance / Math.max(1, start.distance)));
            draw(next, now.x - (start.x - start.panX) * next / start.scale, now.y - (start.y - start.panY) * next / start.scale);
            return;
        }
        if (!moving && Math.hypot(dx, dy) < 7) return;
        cancelTaps();
        moving = true;
        if (scale > 1) draw(scale, start.panX + dx, start.panY + dy);
        else if (!blockTap) {
            if (Math.abs(dx) > Math.abs(dy)) drag(actions.canStep(-Math.sign(dx)) ? dx : dx * .18);
            else drag(0, dy > 0 ? dy : dy * .18);
        }
    });
    function finish(e) {
        if (!fingers.delete(e.pointerId)) return;
        clearTimeout(holdTimer);
        if (e.type !== 'pointerup') blockTap = true;
        if (fingers.size) {
            begin();
            return;
        }
        stage.classList.remove('is-tracking');
        if (blockTap || pressed) {
            drag();
            return;
        }
        const at = local(e);
        const dx = at.x - start.x, dy = at.y - start.y;
        const elapsed = performance.now() - start.t;
        if (moving || Math.hypot(dx, dy) > 10) {
            if (scale === 1) {
                if (Math.abs(dx) > Math.abs(dy) && Math.abs(dx) > Math.min(80, stage.clientWidth * .2, Math.max(24, elapsed * .43))) {
                    if (actions.step(-Math.sign(dx))) return;
                } else if (Math.abs(dy) > Math.abs(dx) && Math.abs(dy) > 75) {
                    if (dy > 0) actions.close();
                    else actions.details();
                }
            }
            drag();
        } else if (tap && Math.hypot(at.x - tap.x, at.y - tap.y) < 40) {
            cancelTaps();
            toggle(at);
        } else {
            cancelTaps();
            tap = at;
            tapTimer = setTimeout(() => { tap = null; actions.controls(); }, 280);
        }
    }
    for (const event of ['pointerup', 'pointercancel', 'lostpointercapture']) stage.addEventListener(event, finish);
    stage.addEventListener('contextmenu', event => event.preventDefault());
    stage.addEventListener('wheel', event => {
        if (!image || (!event.ctrlKey && !event.metaKey)) return;
        event.preventDefault();
        const at = local(event);
        const z = Math.min(5, Math.max(1, scale * Math.exp(-event.deltaY / 220)));
        draw(z, at.x - (at.x - x) * z / scale, at.y - (at.y - y) * z / scale);
    }, { passive: false });
    return { reset, toggle, center: () => draw(1, 0, 0), isZoomed: () => scale > 1 };
}
