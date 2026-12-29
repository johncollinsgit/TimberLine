// Delegate so appended feed pages use the same server-confirmed, save-only action.
document.addEventListener('submit', async event => {
    const form = event.target;
    if (!form.matches('.stories-stream form[data-story-save]')) return;
    event.preventDefault();
    if (form.hasAttribute('aria-busy')) return;
    const status = form.closest('[data-story-find]').querySelector('[role="status"]');
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 12000);
    form.setAttribute('aria-busy', 'true');
    status.textContent = '';
    try {
        const response = await fetch(form.action, {
            method: 'POST', credentials: 'same-origin', redirect: 'error', signal: controller.signal,
            headers: {Accept: 'application/json'}, body: new FormData(form),
        });
        if ([403, 419].includes(response.status)) {
            status.textContent = 'Refresh this page to sign in again.';
            return;
        }
        if ([404, 410].includes(response.status)) {
            status.textContent = 'This is no longer available.';
            return;
        }
        if (!response.ok || (await response.json()).selected !== true) throw new Error('Unconfirmed save');
        for (const copy of document.querySelectorAll('.stories-stream form[data-story-save]')) {
            if (copy.action !== form.action) continue;
            const focused = copy.contains(document.activeElement);
            const saved = copy.closest('[data-story-find]').querySelector('[data-story-saved]');
            copy.hidden = true;
            saved.hidden = false;
            if (focused) saved.focus({preventScroll: true});
        }
        status.textContent = 'Saved privately.';
        status.classList.add('sr-only');
    } catch {
        status.textContent = 'Couldn’t confirm the save. Try again.';
    } finally {
        clearTimeout(timer);
        form.removeAttribute('aria-busy');
    }
});
