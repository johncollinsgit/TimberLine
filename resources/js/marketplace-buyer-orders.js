import '../css/marketplace-sales.css';
import '../css/marketplace-order-dialog.css';
import '../css/marketplace-buyer-orders.css';
import { recordDialogs } from './marketplace-record-dialog.js';
import { orderThread } from './marketplace-order-thread.js';

document.querySelectorAll('.od-card').forEach(orderThread);
recordDialogs(document.querySelector('.buyer-orders .ms-directory'));

// The private receipt rechecks order ownership and current pickup status on every reveal.
document.querySelectorAll('[data-reveal-code]').forEach(link => {
    const secret = link.nextElementSibling;
    const dialog = link.closest('dialog');
    let request;
    function hide() {
        request?.abort();
        secret.replaceChildren();
        secret.hidden = true;
        link.textContent = 'Show pickup code';
        link.setAttribute('aria-expanded','false');
    }
    dialog?.addEventListener('close', hide);
    addEventListener('pagehide', hide);
    link.addEventListener('click', async event => {
        if (!dialog || event.metaKey || event.ctrlKey || link.origin !== location.origin) return;
        event.preventDefault();
        if (!secret.hidden) return hide();
        request = new AbortController();
        secret.hidden = false;
        secret.textContent = 'Checking pickup…';
        link.textContent = 'Hide pickup code';
        link.setAttribute('aria-expanded','true');
        try {
            const response = await fetch(link.href, {signal:request.signal,credentials:'same-origin',mode:'same-origin',cache:'no-store',redirect:'error'});
            if (!response.ok) throw Error();
            const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
            const code = doc.getElementById(link.hash.slice(1));
            if (!code?.matches('.buyer-token')) throw Error();
            if (dialog.open && !secret.hidden) secret.replaceChildren(code);
        } catch (error) {
            if (error.name !== 'AbortError') secret.textContent = 'Pickup code unavailable. Check the latest order details.';
        }
    });
});
