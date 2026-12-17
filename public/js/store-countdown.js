(() => {
    const banner = document.querySelector('[data-store-promotion]');
    if (!banner) return;

    const clock = banner.querySelector('[role="timer"]');
    const digits = clock.querySelectorAll('b');
    const duration = Number(banner.dataset.end) - Number(banner.dataset.now);
    if (!Number.isFinite(duration)) return;

    // The visitor's wall clock and time zone never establish the offer deadline.
    const start = performance.getEntriesByType('navigation')[0]?.responseStart || performance.now();
    let timeout;
    function render() {
        clearTimeout(timeout);
        const remaining = duration - (performance.now() - start);
        if (remaining <= 0) {
            document.querySelectorAll('[data-regular-price]').forEach((price) => {
                price.textContent = price.dataset.regularPrice;
            });
            banner.hidden = true;
            return;
        }
        const seconds = Math.ceil(remaining / 1000);
        const values = [Math.floor(seconds / 86400), Math.floor(seconds / 3600) % 24, Math.floor(seconds / 60) % 60, seconds % 60];
        values.forEach((value, index) => {
            const label = String(value).padStart(2, '0');
            if (digits[index].textContent !== label) digits[index].textContent = label;
        });
        clock.hidden = false;
        timeout = setTimeout(render, remaining % 1000 || 1000);
    }

    window.addEventListener('pageshow', render);
    document.addEventListener('visibilitychange', render);
    render();
})();
