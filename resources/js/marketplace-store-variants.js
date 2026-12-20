
let product = document.querySelector('[data-store-product]');

if (product) {
    let pending;
    let disabled = [];

    document.addEventListener('click', async event => {
        const link = event.target.closest('a[data-store-option]');
        if (!link || !product.contains(link) || event.defaultPrevented || event.button !== 0
            || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || link.origin !== location.origin) return;

        event.preventDefault();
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
        if (link.hasAttribute('aria-current')) {
            enableActions();
            return;
        }

        const controller = new AbortController();
        pending = controller;
        product.setAttribute('aria-busy', 'true');
        disabled.push(...product.querySelectorAll('button:not(:disabled)'));
        disabled.forEach(button => { button.disabled = true; });

        try {
            const response = await fetch(link.href, { signal: controller.signal, redirect: 'error' });
            if (!response.ok) throw new Error('Option unavailable');

            const html = new DOMParser().parseFromString(await response.text(), 'text/html');
            const next = html.querySelector('[data-store-product]');
            if (pending !== controller) return;
            if (next?.dataset.storeProduct !== link.dataset.storeOption) throw new Error('Product mismatch');

            const quantity = product.querySelector('[name="quantity"]');
            const nextQuantity = next.querySelector('[name="quantity"]');
            if (quantity?.validity.valid && nextQuantity) nextQuantity.value = quantity.value;
            const focusOption = document.activeElement === link;
            const top = product.querySelector('.store-product-options').getBoundingClientRect().top;

            product.replaceWith(next);
            product = next;
            disabled = [];
            history.replaceState(history.state, '', link.href);
            const options = product.querySelector('.store-product-options');
            if (options) {
                const offset = options.getBoundingClientRect().top - top;
                if (Math.abs(offset) > 1) window.scrollBy({ top: offset, behavior: 'instant' });
            }
            if (focusOption) product.querySelector('[aria-current="true"][data-store-option]')?.focus({ preventScroll: true });
            product.querySelector('[data-store-option-status]').textContent =
                [link.textContent.trim(), product.querySelector('[data-store-price]').textContent.trim()].join(' · ');
        } catch {
            if (pending !== controller) return;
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
