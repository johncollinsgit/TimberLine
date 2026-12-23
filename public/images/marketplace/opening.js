(() => {
    const dialog = document.querySelector('dialog#mm-opening');
    const trigger = document.querySelector('[data-opening-trigger]');
    const form = document.querySelector('[data-opening-form]');
    if (!form) return;

    const key = 'mm.january-2027.seen';
    const remember = () => { try { localStorage.setItem(key, '1'); } catch {} };
    if (dialog?.showModal && trigger) {
        let timer;
        const cancel = () => clearTimeout(timer);
        const open = () => {
            cancel();
            if (dialog.open || document.querySelector('dialog[open]')) return;
            dialog.showModal();
            remember();
        };
        trigger.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            open();
        });
        dialog.querySelectorAll('[data-opening-dismiss]').forEach(button =>
            button.addEventListener('click', () => dialog.close()));
        dialog.addEventListener('click', event => {
            if (event.target !== dialog) return;
            const rect = dialog.getBoundingClientRect();
            if (event.clientX < rect.left || event.clientX > rect.right ||
                event.clientY < rect.top || event.clientY > rect.bottom) dialog.close();
        });
        dialog.addEventListener('close', () => trigger.focus({preventScroll: true}));
        // Only greet idle home visitors. Leave deep links, searches and returning users alone.
        if (dialog.hasAttribute('data-welcome') && !location.hash && !document.referrer.startsWith(location.origin + '/')) {
            try {
                if (!localStorage.getItem(key)) {
                    timer = setTimeout(() => {
                        if (!document.hidden && !location.hash && scrollY < 8 && document.activeElement === document.body) open();
                    }, 2200);
                    for (const name of ['pointerdown','keydown','scroll','pagehide']) {
                        window.addEventListener(name, cancel, {once: true, passive: true});
                    }
                }
            } catch {}
        }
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
                remember();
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
