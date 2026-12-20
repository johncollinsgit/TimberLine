
import { setupStorePhotos } from './marketplace-store-photos.js';

let product = document.querySelector('[data-store-product]');

if (product) {
    let pending;
    let disabled = [];
    const showOptions = () => {
        setupStorePhotos(product);
        const field = product.querySelector('[data-store-variant-field]');
        if (field) field.hidden = false;
    };
    showOptions();

    document.addEventListener('change', async event => {
        const select = event.target;
        if (!select.matches('[data-store-options]') || !product.contains(select)) return;
        const option = select.selectedOptions[0];
        const url = new URL(option.dataset.url || location.href, location.href);
        if (!option.dataset.url || url.origin !== location.origin) return;

        pending?.abort();
        pending = undefined;

        const status = product.querySelector('[data-store-option-status]');
        const enableActions = () => {
            product.removeAttribute('aria-busy');
            disabled.forEach(button => { button.disabled = false; });
            disabled = [];
        };

        status.classList.add('sr-only');
        status.textContent = '';
        if (option.value === product.dataset.storeProduct) {
            enableActions();
            return;
        }

        const controller = new AbortController();
        pending = controller;
        product.setAttribute('aria-busy', 'true');
        disabled.push(...product.querySelectorAll('form button:not(:disabled)'));
        disabled.forEach(button => { button.disabled = true; });

        try {
            const response = await fetch(url, { signal: controller.signal, redirect: 'error' });
            if (!response.ok) throw new Error('Option unavailable');

            const html = new DOMParser().parseFromString(await response.text(), 'text/html');
            const next = html.querySelector('[data-store-product]');
            if (pending !== controller) return;
            if (next?.dataset.storeProduct !== option.value) throw new Error('Product mismatch');

            const quantity = product.querySelector('[name="quantity"]');
            const nextQuantity = next.querySelector('[name="quantity"]');
            if (quantity?.validity.valid && nextQuantity) nextQuantity.value = quantity.value;
            const focusOption = document.activeElement === select;
            const top = select.getBoundingClientRect().top;

            product.replaceWith(next);
            product = next;
            disabled = [];
            history.replaceState(history.state, '', url);
            showOptions();
            const options = product.querySelector('[data-store-options]');
            if (options) {
                const offset = options.getBoundingClientRect().top - top;
                if (Math.abs(offset) > 1) window.scrollBy({ top: offset, behavior: 'instant' });
            }
            if (focusOption) options?.focus({ preventScroll: true });
            product.querySelector('[data-store-option-status]').textContent =
                [option.textContent.trim(), product.querySelector('[data-store-price]').textContent.trim()].join(' · ');
        } catch {
            if (pending !== controller) return;
            select.value = product.dataset.storeProduct;
            status.textContent = 'Couldn’t load this option. Try again.';
            status.classList.remove('sr-only');
        } finally {
            if (pending === controller) {
                pending = undefined;
                enableActions();
            }
        }
    });
}
