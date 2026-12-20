import '../css/marketplace-pickup-clock.css';

// One clock for the whole page. Anchor it to server time even if the phone clock is wrong.
const clocks = Array.from(document.querySelectorAll('[data-pickup-clock]'), root => ({
    root,
    end: Date.parse(root.querySelector('time').dateTime) - Number(root.dataset.now),
    remaining: root.querySelector('[data-remaining]'),
    timer: root.querySelector('.pickup-left'),
})).filter(clock => Number.isFinite(clock.end));

if (clocks.length) {
    const navigation = performance.getEntriesByType('navigation')[0];
    const initial = Math.max(0, performance.now() - (navigation?.responseStart || 0));
    const wall = Date.now(), monotonic = performance.now();
    const two = value => String(value).padStart(2, '0');
    let tick;
    const label = seconds => {
        const days = Math.floor(seconds / 86400);
        const hours = Math.floor(seconds / 3600) % 24;
        const minutes = Math.floor(seconds / 60) % 60;
        if (days) return days + 'd ' + hours + 'h ' + two(minutes) + 'm left';
        if (hours) return hours + 'h ' + two(minutes) + 'm left';
        return minutes + 'm ' + two(seconds % 60) + 's left';
    };
    function update() {
        clearTimeout(tick);
        if (document.hidden) return;
        const elapsed = initial + Math.max(performance.now() - monotonic, Date.now() - wall);
        let delay = Infinity;
        for (const {root, end, remaining, timer} of clocks) {
            if (root.hasAttribute('data-closed')) continue;
            const ms = end - elapsed;
            const text = ms <= 0 ? 'Pickup orders closed' : label(Math.ceil(ms / 1000));
            if (remaining.textContent !== text) remaining.textContent = text;
            timer.hidden = false;
            if (ms > 0) {
                delay = Math.min(delay, ms % (ms > 3600000 ? 60000 : 1000) + 15);
                continue;
            }
            root.setAttribute('data-closed', '');
            const option = root.closest('.delivery-option, form.option');
            const actions = option || root.closest('.bag .group')?.querySelector('.checkout-actions');
            actions?.querySelectorAll('button, input[type=submit]').forEach(button => { button.disabled = true; });
        }
        if (Number.isFinite(delay)) tick = setTimeout(update, delay);
    }
    document.addEventListener('visibilitychange', update);
    window.addEventListener('pageshow', update);
    update();
}
