(() => {
    const dialog = document.querySelector('dialog#mm-opening');
    const trigger = document.querySelector('[data-opening-trigger]');
    const form = document.querySelector('[data-opening-form]');
    if (!form) return;

    // Visitors can open the signup at their own pace, even on slow connections.
    if (dialog?.showModal && trigger) {
        trigger.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            if (!document.querySelector('dialog[open]')) dialog.showModal();
        });
        dialog.querySelectorAll('[data-opening-dismiss]').forEach(button =>
            button.addEventListener('click', () => dialog.close()));
        dialog.addEventListener('click', event => {
            if (event.target !== dialog) return;
            const rect = dialog.getBoundingClientRect();
            if (event.clientX < rect.left || event.clientX > rect.right ||
                event.clientY < rect.top || event.clientY > rect.bottom) dialog.close();
        });
        dialog.addEventListener('close', () => {
            // The close event is queued. A visitor may already be typing in Search.
            const active = document.activeElement;
            if (!dialog.open && (active === document.body || dialog.contains(active))) {
                trigger.focus({preventScroll: true});
            }
        });
    }
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const button = form.querySelector('button');
        const message = document.querySelector('[data-opening-message]');
        if (button.disabled) return;
        button.disabled = true;
        message.textContent = '';
        try {
            const response = await fetch(form.action, {method: 'POST', body: new FormData(form),
                headers: {Accept: 'application/json'}, redirect: 'error'});
            if (response.ok || response.status === 410) {
                const result = await response.json();
                form.hidden = true;
                form.reset();
                message.textContent = result.message;
                if (response.status === 410 && trigger) trigger.remove();
            } else if (response.status === 422) {
                message.textContent = 'Check your email address and try again.';
                form.elements.email.focus();
            } else if (response.status === 429) {
                message.textContent = 'Too many requests. Try again in 10 minutes.';
            } else if (response.status === 419) {
                message.textContent = 'Please refresh the page and try again.';
            } else throw new Error();
        } catch {
            message.textContent = 'We couldn’t save your email. Please try again.';
        } finally {
            button.disabled = false;
        }
    });
})();
