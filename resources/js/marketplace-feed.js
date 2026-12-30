// Share is temporary. A card left open several screens above the reader
// must not keep the rest of an endless feed paused. Listen only while open.
function watchFeedShare(group, link, feedback) {
    let cleanup;
    group.addEventListener('toggle', () => {
        cleanup?.();
        feedback.textContent = '';
        if (!group.open) return;
        const controller = new AbortController();
        const {signal} = controller;
        const dismiss = () => {
            group.open = false;
            cleanup();
        };
        const observer = window.IntersectionObserver && new IntersectionObserver(entries => {
            if (!signal.aborted && !entries.at(-1).isIntersecting) dismiss();
        });
        cleanup = () => {
            observer?.disconnect();
            controller.abort();
        };
        observer?.observe(group);
        document.addEventListener('click', event => {
            if (!group.contains(event.target)) dismiss();
        }, {signal});
        document.addEventListener('keydown', event => {
            if (event.key !== 'Escape' || event.defaultPrevented || document.querySelector('dialog[open]')) return;
            const returnFocus = group.contains(document.activeElement);
            dismiss();
            if (returnFocus) group.querySelector('summary').focus({preventScroll:true});
        }, {signal});
    });
    link.addEventListener('click', () => link.select());
}

export function mountShare(group) {
    const button = group.querySelector('button');
    const link = group.querySelector('input');
    const feedback = group.querySelector('[role="status"]');
    // Appended cards are mounted before their fragment enters #feed.
    const feedShare = group.matches('details[data-share-post]') && (
        group.closest('#feed.stories-stream') || (!group.isConnected && group.closest('article[data-feed-page]'))
    );
    if (feedShare) watchFeedShare(group, link, feedback);
    if (!navigator.share && group.closest('.craft-post')?.querySelector('.story-byline')) {
        button.textContent = 'Copy link';
    }
    const label = button.textContent;
    let copyInstead = false;
    if (feedShare) group.addEventListener('toggle', () => {
        if (!group.open) {
            copyInstead = false;
            button.textContent = label;
        }
    });
    button.hidden = false;
    button.addEventListener('click', async () => {
        try {
            if (feedShare) feedback.textContent = '';
            if (navigator.share && !copyInstead) {
                await navigator.share({title: button.dataset.title, url: link.value});
            } else {
                await navigator.clipboard.writeText(link.value);
                feedback.textContent = 'Link copied';
            }
        } catch (error) {
            if (error.name === 'AbortError') {
                // A dismissed device sheet did not send or copy anything.
                // Leave a deliberate copy action until the panel closes.
                if (feedShare && group.open && !copyInstead) {
                    copyInstead = true;
                    button.textContent = 'Copy link';
                    feedback.textContent = 'Sharing canceled';
                }
                return;
            }
            if (feedShare && !group.open) return;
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
