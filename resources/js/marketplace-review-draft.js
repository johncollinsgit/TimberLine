const slot = 'marketplace-product-review';
const lifetime = 20 * 60 * 1000;

function setup(sheet) {
    const key = sheet.dataset.reviewDraft;
    const revision = sheet.dataset.reviewRevision ?? '';
    const form = sheet.querySelector('.write-review');
    let storage;
    try {
        storage = window.sessionStorage;
        const saved = JSON.parse(storage.getItem(slot));
        if (saved?.key === key && ((!form && !revision) || (saved.revision ?? '') !== revision
            || !Number.isFinite(saved.until) || saved.until <= Date.now())) {
            storage.removeItem(slot);
        } else if (form && saved?.key === key && typeof saved.body === 'string' && !form.hasAttribute('data-review-retry')) {
            form.elements.body.value = saved.body.slice(0, 1500);
            form.elements.rating.value = saved.rating;
            form.querySelector('[data-review-restored]').hidden = false;
        }
    } catch {
        // Reviews remain usable if the browser blocks or clears tab storage.
    }
    if (!form) return;

    form.elements.public_review.checked = false;
    form.addEventListener('input', event => {
        if (!['rating', 'body'].includes(event.target.name)) return;
        const rating = form.elements.rating.value;
        const body = form.elements.body.value;
        try {
            if (rating || body) {
                storage?.setItem(slot, JSON.stringify({key, revision, rating, body, until: Date.now() + lifetime}));
            } else if (JSON.parse(storage?.getItem(slot))?.key === key) {
                storage.removeItem(slot);
            }
        } catch {
            // A full or disabled browser store doesn't stop submission.
        }
    });
    window.addEventListener('pageshow', event => {
        if (event.persisted) form.elements.public_review.checked = false;
    });
}

document.querySelectorAll('[data-review-draft]').forEach(setup);
