export function mountShare(group) {
    const button = group.querySelector('button');
    const link = group.querySelector('input');
    const feedback = group.querySelector('[role="status"]');
    if (!navigator.share && group.closest('.craft-post')?.querySelector('.story-byline')) {
        button.textContent = 'Copy link';
    }
    button.hidden = false;
    button.addEventListener('click', async () => {
        try {
            if (navigator.share) {
                await navigator.share({title: button.dataset.title, url: link.value});
            } else {
                await navigator.clipboard.writeText(link.value);
                feedback.textContent = 'Link copied';
            }
        } catch (error) {
            if (error.name === 'AbortError') return;
            link.focus();
            link.select();
            feedback.textContent = 'Select and copy this link';
        }
    });
}

for (const group of document.querySelectorAll('[data-share-post]')) mountShare(group);

for (const card of document.querySelectorAll('[data-local-ad]')) {
    if (!('IntersectionObserver' in window)) continue;

    let inView = false;
    let qualified = false;
    let pending;
    let timer;
    const measure = (kind) => fetch(card.dataset.measure, {
        method: 'POST', credentials: 'same-origin', keepalive: true,
        body: new URLSearchParams({_token: card.dataset.csrf, issued: card.dataset.issued, token: card.dataset.token, kind}),
    }).then(response => response.ok).catch(() => false);

    function onVisibility() {
        clearTimeout(timer);
        if (qualified || pending || !inView || document.visibilityState !== 'visible') return;
        timer = setTimeout(() => {
            if (!inView || document.visibilityState !== 'visible') return;
            pending = measure('view').then(recorded => {
                qualified = recorded;
                pending = null;
                if (qualified) {
                    observer.disconnect();
                    document.removeEventListener('visibilitychange', onVisibility);
                }
            });
        }, 1000);
    }

    const observer = new IntersectionObserver(([entry]) => {
        inView = entry.isIntersecting && entry.intersectionRatio >= .5;
        onVisibility();
    }, {threshold: [0, .5]});
    observer.observe(card);
    document.addEventListener('visibilitychange', onVisibility);
    card.querySelector('[data-local-ad-link]').addEventListener('click', event => {
        if (!event.isTrusted || !qualified || document.visibilityState !== 'visible' || event.defaultPrevented
            || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        card.querySelector('form').requestSubmit();
    });
}
