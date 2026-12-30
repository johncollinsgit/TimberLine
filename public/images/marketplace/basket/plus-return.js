// A delayed webhook may arrive after the owner returns. Only the authenticated
// server-rendered workspace can confirm access. Never initiate or resume a payment.
(() => {
    const panel = document.querySelector('[data-plus-confirming]');
    if (!panel) return;
    const url = location.href;
    const delays = [1500, 3000, 6000];
    async function check() {
        if (location.href !== url || !panel.isConnected) return;
        try {
            const response = await fetch(url, {method: 'HEAD', cache: 'no-store', redirect: 'error', signal: AbortSignal.timeout(6000)});
            if (!response.ok) return;
            if (response.headers.get('X-Maker-Plus-Ready') === '1' && location.href === url) {
                location.replace(url);
                return;
            }
        } catch {
            // The manual status link remains available offline and on older browsers.
        }
        if (delays.length) setTimeout(check, delays.shift());
    }
    setTimeout(check, delays.shift());
})();
