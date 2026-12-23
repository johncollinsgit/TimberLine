// Time is in milliseconds. Velocity is measured in physical scroll CSS pixels/ms.
const clamp = (n, min, max) => Math.max(min, Math.min(max, n));
const brake = .3;
const travel = 1 - brake / 2;

// Hold release speed for the first 70% of the time. Integrate smoothstep over
// the final part so velocity and acceleration reach zero together at the edge.
export function snapProgress(t, speed = 0) {
    const x = clamp(t, 0, 1);
    if (speed <= 0) return x * x * (3 - 2 * x);
    const u = Math.max(0, (x - 1 + brake) / brake);
    return x === 1 ? 1 : (x - brake * u ** 3 * (1 - u / 2)) / travel;
}

export function clipGlide(delta, velocity, height) {
    const distance = Math.abs(delta);
    const forward = delta * velocity > 0;
    // A gentle release must not spend seconds waiting for the next film.
    // Preserve a fast flick's speed and let it brake naturally. On a slow
    // drag, ease up from the measured velocity, then arrive at rest.
    const natural = forward ? distance / Math.abs(velocity) / travel : Infinity;
    if (natural <= 350) {
        const duration = Math.max(60, natural);
        return {duration, position:elapsed => delta * snapProgress(elapsed / duration, 1)};
    }
    const duration = forward ? 350 : 140 + 150 * Math.sqrt(Math.min(distance / Math.max(height, 1), 1));
    const slope = forward ? Math.abs(velocity) * duration / distance : 0;
    return {duration, position(elapsed) {
        const t = clamp(elapsed / duration, 0, 1);
        return delta * (snapProgress(t) + slope * t * (1 - t) ** 2);
    }};
}

export function swipeDirection(distance, velocity, height) {
    const projected = distance + velocity * 130;
    return Math.abs(projected) >= Math.min(80, height * .15) ? Math.sign(projected) : 0;
}

export function shortsPager(track, items, reduced, loadPage = null, hasNextPage = () => false) {
    let frame, settle, target, drag, wheel, advance;
    let request = 0;
    const nearest = () => clamp(Math.round(track.scrollTop / track.clientHeight), 0, items.length - 1);
    function interrupt() {
        cancelAnimationFrame(frame);
        clearTimeout(settle);
        advance = undefined;
        target = undefined;
    }
    function finish(index) {
        interrupt();
        if (items[index]) track.scrollTop = items[index].offsetTop;
        track.removeAttribute('data-scrolling');
        track.dispatchEvent(new CustomEvent('mm:settled', {detail:index}));
    }
    function glide(index, velocity = 0) {
        interrupt();
        if (!items[index] || reduced.matches) return finish(index);
        const start = track.scrollTop;
        const delta = items[index].offsetTop - start;
        if (Math.abs(delta) < 1) return finish(index);
        target = index;
        const motion = clipGlide(delta, velocity, track.clientHeight);
        const began = performance.now();
        track.setAttribute('data-scrolling', '');
        advance = now => { track.scrollTop = start + motion.position(now - began); };
        function move() {
            const now = performance.now();
            if (now - began >= motion.duration || reduced.matches) return finish(index);
            advance(now);
            frame = requestAnimationFrame(move);
        }
        frame = requestAnimationFrame(move);
        // A media or visibility transition can suspend animation frames mid-swipe.
        settle = setTimeout(() => finish(index), motion.duration + 100);
    }
    async function step(direction, from = target ?? nearest(), velocity = 0) {
        const intent = ++request;
        const index = from + direction;
        if (!items[index] && direction > 0 && hasNextPage()) {
            await loadPage();
            // Finishing the previous glide should not cancel a queued Next,
            // but a newer gesture or key press should.
            if (intent !== request) return;
            if (document.hidden || track.querySelector('dialog[open]')) return finish(from);
        }
        glide(items[index] ? index : from, velocity);
    }
    function skip(element) {
        return document.fullscreenElement || element.closest('dialog,input,select,textarea,[contenteditable],.mm-settings');
    }
    // A wheel burst gets one destination. Extend the glide with the cadence of
    // subsequent deltas, without starting over from rest or paging on inertia.
    track.addEventListener('wheel', event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.defaultPrevented || skip(event.target)
            || !event.cancelable || Math.abs(event.deltaX) >= Math.abs(event.deltaY)) return;
        // Wheel events can arrive faster than frames are painted.
        advance?.(performance.now());
        const dir = Math.sign(event.deltaY);
        const pixels = Math.abs(event.deltaY) * (event.deltaMode === 1 ? 16 : event.deltaMode === 2 ? track.clientHeight : 1);
        const gap = event.timeStamp - (wheel?.time ?? -Infinity);
        if (!wheel || gap > 170 || dir !== wheel.dir) {
            // Re-grab the visible interval, including when reversing mid-glide.
            const top = track.scrollTop / track.clientHeight;
            const from = dir > 0 ? Math.floor(top + .002) : Math.ceil(top - .002);
            if (!items[from + dir] && (dir < 0 || !hasNextPage())) { wheel = null; return; }
            wheel = {from, dir, sum:0, speed:pixels / 82, peak:0, started:false, time:event.timeStamp};
        } else {
            const sample = pixels / Math.max(8, gap);
            wheel.speed = .52 * wheel.speed + .48 * sample;
        }
        event.preventDefault();
        wheel.time = event.timeStamp;
        wheel.sum += pixels;
        wheel.peak = Math.max(wheel.peak, pixels);
        if (wheel.sum < 22) return;
        const speed = clamp(wheel.speed, track.clientHeight / 2600, track.clientHeight / 145);
        if (wheel.started && (target === undefined || pixels < wheel.peak * .4 ||
            Math.abs(track.scrollTop - (items[target]?.offsetTop ?? 0)) < track.clientHeight * .2)) return;
        wheel.started = true;
        step(dir, wheel.from, dir * speed);
    }, {passive:false});

    function begin(x, y, time) {
        request++;
        wheel = null;
        const grabbed = target !== undefined;
        if (grabbed) {
            advance(performance.now());
            interrupt();
        }
        drag = {x, y, top:track.scrollTop, from:nearest(), grabbed, dragging:false, samples:[{y,time}]};
    }
    function moveDrag(event, x, y) {
        if (!drag || !event.cancelable) return;
        const distance = drag.y - y;
        if (!drag.dragging) {
            if (Math.abs(distance) < 4) return;
            if (Math.abs(distance) <= Math.abs(drag.x - x)
                || (drag.top <= 0 && distance < 0)
                || (drag.top >= track.scrollHeight - track.clientHeight - 1 && distance > 0 && !hasNextPage())) {
                if (drag.grabbed) glide(nearest());
                drag = null;
                return;
            }
            interrupt();
            track.setAttribute('data-scrolling', '');
            drag.dragging = true;
        }
        event.preventDefault();
        const samples = drag.samples;
        samples.push({y, time:event.timeStamp});
        while (samples.length > 2 && event.timeStamp - samples[1].time >= 85) samples.shift();
        const anchor = items[drag.from].offsetTop;
        track.scrollTop = clamp(drag.top + distance, anchor - track.clientHeight, anchor + track.clientHeight);
    }
    function release(event, cancelled = false) {
        const gesture = drag;
        drag = null;
        if (!gesture) return;
        if (!gesture.dragging) {
            if (gesture.grabbed) glide(nearest());
            return;
        }
        if (cancelled) return glide(nearest());
        const samples = gesture.samples;
        const first = samples[0], last = samples.at(-1);
        const pause = event.timeStamp - last.time;
        const velocity = (first.y - last.y) / Math.max(8, last.time - first.time);
        const speed = velocity * clamp((150 - pause) / 90, 0, 1);
        // At the end of a loaded page scrollTop can't move any farther.
        // A slow drag still counts when the next cursor is waiting.
        const distance = gesture.from === items.length - 1 && hasNextPage()
            ? gesture.top + gesture.y - last.y - items[gesture.from].offsetTop
            : track.scrollTop - items[gesture.from].offsetTop;
        step(swipeDirection(distance, speed, track.clientHeight), gesture.from, speed);
    }
    const control = element => skip(element) || element.closest('.mm-controls,button,a:not(.film-cover)');
    track.addEventListener('touchstart', event => {
        if (event.touches.length !== 1 || control(event.target)) return release(event, true);
        const p = event.touches[0];
        begin(p.clientX,p.clientY,event.timeStamp);
    }, {passive:true});
    track.addEventListener('touchmove', event => {
        if (!drag || event.touches.length !== 1) return;
        const p = event.touches[0];
        moveDrag(event,p.clientX,p.clientY);
    }, {passive:false});
    track.addEventListener('touchend', event => release(event));
    track.addEventListener('touchcancel', event => release(event,true));
    let mouse, blockClickUntil = 0;
    track.addEventListener('pointerdown',event=>{
        if (event.pointerType !== 'mouse' || event.button !== 0 || control(event.target)) return;
        mouse=event.pointerId;
        begin(event.clientX,event.clientY,event.timeStamp);
    });
    track.addEventListener('dragstart',event=>{if(mouse!==undefined)event.preventDefault();});
    track.addEventListener('pointermove',event=>{
        if (event.pointerId !== mouse) return;
        moveDrag(event,event.clientX,event.clientY);
        if(drag?.dragging && !track.hasPointerCapture(mouse))track.setPointerCapture(mouse);
    });
    function releaseMouse(event) {
        if (event.pointerId !== mouse) return;
        if (drag?.dragging) blockClickUntil=performance.now()+200;
        mouse=undefined;
        release(event,event.type!=='pointerup');
    }
    window.addEventListener('pointerup',releaseMouse);
    window.addEventListener('pointercancel',releaseMouse);
    track.addEventListener('click',event=>{
        if (event.detail && performance.now()<blockClickUntil) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    },true);
    window.addEventListener('resize', () => {
        if (target !== undefined) finish(target);
    });
    return (direction, from) => {
        wheel = null;
        return step(direction,from);
    };
}
