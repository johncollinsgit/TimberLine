// Only request the signed-in member's choices when they open Home or its setting.
let opening = false;

function present(dialog, opener) {
    if (!dialog.showModal) return;
    const close = dialog.querySelector('[data-home-close]');
    if (dialog.open) dialog.close();
    dialog.showModal();
    if (!opener) {
        dialog.addEventListener('cancel', event => {
            event.preventDefault();
            location.replace(close.href);
        });
        return;
    }
    close.addEventListener('click', event => {
        event.preventDefault();
        dialog.close();
    });
    dialog.addEventListener('close', () => {
        dialog.remove();
        opener.focus({preventScroll: true});
    }, {once: true});
    dialog.addEventListener('click', event => {
        if (event.target !== dialog) return;
        const r = dialog.getBoundingClientRect();
        if (event.clientX < r.left || event.clientX > r.right || event.clientY < r.top || event.clientY > r.bottom) dialog.close();
    });
}

async function choose(link) {
    if (opening || document.querySelector('dialog[open][data-home-dialog]')) return;
    opening = true;
    link.setAttribute('aria-busy', 'true');
    try {
        const response = await fetch(link.href, {cache:'no-store', mode:'same-origin', redirect:'error'});
        if (!response.ok) throw Error();
        const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
        const dialog = doc.querySelector('dialog[data-home-dialog]');
        if (!dialog) throw Error();
        dialog.removeAttribute('open');
        document.body.append(dialog);
        present(dialog, link);
    } catch {
        // Expired sessions and a choice made in another tab are handled server-side.
        location.assign(link.href);
    } finally {
        link.removeAttribute('aria-busy');
        opening = false;
    }
}

const standalone = document.querySelector('dialog[data-home-dialog]');
if (standalone) present(standalone);
else if (typeof HTMLDialogElement !== 'undefined' && HTMLDialogElement.prototype.showModal) {
    const selector = 'a[data-member-home][href*="/account/home?first=1"], a[data-home-settings]';
    document.addEventListener('click', event => {
        if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const link = event.target.closest(selector);
        if (!link || link.origin !== location.origin || link.target) return;
        event.preventDefault();
        choose(link);
    });
    const first = document.querySelector('[data-first-home]') && document.querySelector(selector);
    if (first && !location.hash) choose(first);
}
