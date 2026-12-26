const search = document.querySelector('[data-search-notes]');
if (search) {
    search.hidden = false;
    const plain = value => value.normalize('NFKD').replace(/[\u0300-\u036f'’]/g, '').toLowerCase();
    const cards = Array.from(document.querySelectorAll('[data-note-card]'), card => [card, plain(card.textContent)]);
    search.querySelector('input').addEventListener('input', event => {
        const terms = plain(event.target.value.trim()).split(/\s+/);
        for (const [card, text] of cards) card.hidden = !terms.every(term => text.includes(term));
        document.querySelector('[data-no-notes]').hidden = cards.some(([card]) => !card.hidden);
    });
}

for (const field of document.querySelectorAll('.mn-date fieldset')) {
    field.addEventListener('change', event => {
        if (!event.target.checked) return;
        for (const input of field.querySelectorAll('input')) {
            if (input !== event.target) input.checked = false;
        }
    });
}

// Keep the finder and its scroll position. The href still works without JS.
let pending;
document.addEventListener('click', async event => {
    const link = event.target.closest('a[data-market-notes]');
    if (!link || !window.HTMLDialogElement || event.button !== 0 || event.defaultPrevented ||
        event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
    event.preventDefault();
    if (pending) return;
    pending = new AbortController();
    const controller = pending;
    const timeout = setTimeout(() => controller.abort(), 8000);
    link.setAttribute('aria-busy', 'true');
    try {
        const response = await fetch(link.href, {
            signal: controller.signal, cache: 'no-store', mode: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (response.redirected || !response.ok) throw new Error('Open the full page');
        const panel = new DOMParser().parseFromString(await response.text(), 'text/html').querySelector('[data-event-notes]');
        if (!panel) throw new Error('Missing notes');
        if (!link.isConnected || !link.getClientRects().length || document.visibilityState === 'hidden') return;
        const dialog = document.createElement('dialog');
        dialog.className = 'mn-modal';
        dialog.setAttribute('aria-labelledby', 'market-notes-title');
        dialog.append(panel);
        const close = panel.querySelector('[data-close-notes]');
        close.hidden = false;
        close.addEventListener('click', () => dialog.close());
        dialog.addEventListener('click', e => { if (e.target === dialog) dialog.close(); });
        dialog.addEventListener('close', () => {
            dialog.remove();
            link.focus({ preventScroll: true });
        }, { once: true });
        document.body.append(dialog);
        dialog.showModal();
    } catch {
        if (link.isConnected && document.visibilityState !== 'hidden') window.location.assign(link.href);
    } finally {
        link.removeAttribute('aria-busy');
        clearTimeout(timeout);
        pending = null;
    }
});

window.addEventListener('pagehide', () => {
    pending?.abort();
    document.querySelector('.mn-modal')?.close();
});
