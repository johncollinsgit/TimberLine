const drafts = 'marketplace:repeat-review:';
const visit = 'marketplace:repeat-visit';
const lifetime = 20 * 60 * 1000;
const reviewPath = /^\/account\/orders\/[1-9]\d*\/shop-again(?:\?(?:review=[\da-f-]{36}|session_expired=1))?$/i;

function read(key) {
    try {
        const value = JSON.parse(sessionStorage.getItem(key));
        if (value?.expires > Date.now()) return value;
        sessionStorage.removeItem(key);
    } catch { /* The current review still works without storage. */ }
}

function keep(key, value) {
    try {
        sessionStorage.setItem(key, JSON.stringify({...value, expires: Date.now() + lifetime}));
    } catch { /* The current review still works without storage. */ }
}

export function mountRepeatDraft(form, cards) {
    const key = drafts + form.dataset.repeatDraft;
    const submitted = drafts + form.dataset.repeatSubmitted;
    const saved = (form.hasAttribute('data-repeat-session-expired') ? read(submitted) : undefined) ?? read(key);
    let restored = false;
    if (saved && !form.hasAttribute('data-repeat-expired')) {
        for (const card of cards) {
            const row = saved.rows?.[card.dataset.repeatLine];
            if (!row) continue;
            restored = true;
            const include = card.querySelector('[data-include]');
            if (include) include.checked = row.include === true;
            const input = card.querySelector('[data-quantity]');
            if (typeof row.quantity === 'string' && /^\d{0,3}$/.test(row.quantity)) input.value = row.quantity;
            // A removed option must never become an implicit switch to another one.
            card.querySelectorAll('input[type=radio]').forEach(option => {
                option.checked = !option.disabled && option.value === row.group;
            });
        }
    }
    if (restored && !document.querySelector('.repeat-change')) {
        const banner = document.querySelector('[data-repeat-resumed]');
        banner.textContent = 'Choices restored. Review today’s prices and delivery.';
        banner.hidden = false;
    }
    form.querySelectorAll('[data-agree]').forEach(agreement => { agreement.checked = false; });

    const save = () => {
        const rows = Object.fromEntries([...cards].map(card => [
            card.dataset.repeatLine, {
                include: card.querySelector('[data-include]')?.checked ?? true,
                quantity: card.querySelector('[data-quantity]').value,
                group: card.querySelector('input[type=radio]:checked:not([disabled])')?.value ?? '',
            },
        ]));
        keep(key, {rows});
        return rows;
    };
    form.addEventListener('input', save);
    form.addEventListener('change', save);
    form.addEventListener('submit', () => keep(submitted, {rows:save()}));
    form.addEventListener('click', event => {
        const link = event.target.closest('a[data-repeat-visit], .repeat-product a.order-maker-link');
        if (!link || event.defaultPrevented || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || link.target) return;
        const target = new URL(link.href);
        const from = location.pathname + location.search;
        if (target.origin !== location.origin || !reviewPath.test(from)) return;
        save();
        keep(visit, {owner: form.dataset.repeatOwner, key, from, destination: target.pathname + target.search});
    });
}

export function mountRepeatReturn() {
    const receipt = document.querySelector('[data-repeat-finished]');
    if (receipt) {
        const key = drafts + receipt.dataset.repeatFinished;
        try {
            const completed = value => value === key || value?.startsWith(key + ':');
            for (const savedKey of Object.keys(sessionStorage)) {
                if (completed(savedKey)) sessionStorage.removeItem(savedKey);
            }
            if (completed(read(visit)?.key)) sessionStorage.removeItem(visit);
        } catch { /* The cart addition already succeeded. */ }
    }

    const link = document.querySelector('[data-repeat-return]');
    if (!link || !document.referrer) return;
    const flow = read(visit);
    const referrer = new URL(document.referrer);
    if (!flow || flow.owner !== link.dataset.repeatReturn || !reviewPath.test(flow.from)
        || referrer.origin !== location.origin || !read(flow.key)) return;

    const fromReview = referrer.pathname + referrer.search === flow.from && flow.destination === location.pathname + location.search;
    const fromVisitedItem = link.hasAttribute('data-repeat-bag') && flow.destination === referrer.pathname + referrer.search;
    if (!fromReview && !fromVisitedItem) return;

    link.href = flow.from;
    link.hidden = false;
}
