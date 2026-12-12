// Interpolate from the release velocity to a complete stop at the new card.
// A limited initial slope keeps a fast flick from overshooting its destination.
export function snapProgress(t, slope = 0) {
    const x = Math.max(0, Math.min(1, t));
    return x * x * (3 - 2 * x) + Math.max(0, Math.min(2.7, slope)) * x * (1 - x) ** 2;
}

export function swipeDirection(distance, velocity, height) {
    const projected = distance + velocity * 130;
    return Math.abs(projected) >= Math.min(105, height * .22) ? Math.sign(projected) : 0;
}

export function shortsPager(track, items, reduced, loadPage, hasNextPage) {
    let frame;
    let settle;
    let target;
    let touch;
    let generation = 0;
    const nearest = () => Math.max(0, Math.min(items.length - 1, Math.round(track.scrollTop / track.clientHeight)));
    function interrupt() {
        generation++;
        cancelAnimationFrame(frame);
        clearTimeout(settle);
        target = undefined;
    }
    function finish(index) {
        interrupt();
        if (items[index]) track.scrollTop = items[index].offsetTop;
        track.removeAttribute('data-scrolling');
    }
    function glide(index, velocity = 0) {
        interrupt();
        if (!items[index] || reduced.matches) return finish(index);
        const start = track.scrollTop;
        const delta = items[index].offsetTop - start;
        if (Math.abs(delta) < 1) return finish(index);
        target = index;
        const duration = Math.min(480, 190 + 245 * Math.sqrt(Math.abs(delta) / track.clientHeight));
        const slope = velocity * duration / delta;
        const began = performance.now();
        track.setAttribute('data-scrolling', '');
        function move(now) {
            const progress = (now - began) / duration;
            if (progress >= 1 || reduced.matches) return finish(index);
            track.scrollTop = start + delta * snapProgress(progress, slope);
            frame = requestAnimationFrame(move);
        }
        frame = requestAnimationFrame(move);
        // A media or visibility transition can suspend animation frames mid-swipe.
        // Always return scrolling control to the browser at the end of the glide.
        settle = setTimeout(() => finish(index), duration + 100);
    }
    async function step(direction, from = target ?? nearest(), velocity = 0) {
        const index = from + direction;
        if (!items[index] && direction > 0 && hasNextPage()) {
            const before = generation;
            await loadPage();
            if (generation !== before) return;
        }
        glide(items[index] ? index : from, velocity);
    }
    function skip(element) {
        const details = element.closest('[data-short-details]');
        return document.fullscreenElement || element.closest('input,select,textarea,[contenteditable]')
            || (details && details.scrollHeight > details.clientHeight + 1);
    }
    let accumulated = 0;
    let previous = -Infinity;
    let wheelDirection = 0;
    track.addEventListener('wheel', event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.defaultPrevented || skip(event.target)
            || Math.abs(event.deltaX) >= Math.abs(event.deltaY)) return;
        const direction = Math.sign(event.deltaY);
        const gap = event.timeStamp - previous;
        previous = event.timeStamp;
        if (gap > 150 || direction !== wheelDirection) accumulated = 0;
        wheelDirection = direction;
        // Ignore the tail of one trackpad gesture, including at either edge.
        if (accumulated === Infinity) {
            if (event.cancelable) event.preventDefault();
            return;
        }
        const index = target ?? nearest();
        if (!items[index + direction] && (direction < 0 || !hasNextPage())) return;
        if (!event.cancelable) return;
        event.preventDefault();
        accumulated += Math.abs(event.deltaY) * (event.deltaMode === 1 ? 16 : event.deltaMode === 2 ? track.clientHeight : 1);
        if (accumulated < 30) return;
        accumulated = Infinity;
        step(direction);
    }, {passive:false});

    // Follow the finger during a vertical swipe. Leave taps, horizontal seeks,
    // pinch zoom, links and independently scrollable details to the browser.
    track.addEventListener('touchstart', event => {
        if (event.touches.length !== 1 || skip(event.target) || event.target.closest('button,a:not([data-load-film])')) {
            if (touch?.dragging) glide(nearest());
            touch = null;
            return;
        }
        const p = event.touches[0];
        touch = {x:p.clientX, y:p.clientY, lastY:p.clientY, time:event.timeStamp, velocity:0, dragging:false};
    }, {passive:true});
    track.addEventListener('touchmove', event => {
        if (!touch || event.touches.length !== 1 || !event.cancelable) return;
        const p = event.touches[0];
        const distance = touch.y - p.clientY;
        if (!touch.dragging) {
            if (Math.abs(distance) < 4) return;
            const from = nearest();
            if (Math.abs(distance) <= Math.abs(touch.x - p.clientX)
                || (!from && distance < 0) || (from === items.length - 1 && distance > 0 && !hasNextPage())) {
                touch = null;
                return;
            }
            interrupt();
            track.setAttribute('data-scrolling', '');
            Object.assign(touch, {dragging:true, top:track.scrollTop, from});
        }
        event.preventDefault();
        const elapsed = Math.max(1, event.timeStamp - touch.time);
        touch.velocity = .35 * touch.velocity + .65 * (touch.lastY - p.clientY) / elapsed;
        touch.time = event.timeStamp;
        touch.lastY = p.clientY;
        const anchor = items[touch.from].offsetTop;
        track.scrollTop = Math.min(anchor + track.clientHeight, Math.max(anchor - track.clientHeight, touch.top + distance));
    }, {passive:false});
    function release(event) {
        const drag = touch;
        touch = null;
        if (!drag?.dragging) return;
        if (event.type === 'touchcancel') return glide(nearest());
        const speed = event.timeStamp - drag.time > 85 ? 0 : drag.velocity;
        const distance = track.scrollTop - items[drag.from].offsetTop;
        step(swipeDirection(distance, speed, track.clientHeight), drag.from, speed);
    }
    track.addEventListener('touchend', release);
    track.addEventListener('touchcancel', release);
    window.addEventListener('resize', () => {
        if (target !== undefined) finish(target);
    });
    return direction => step(direction);
}
