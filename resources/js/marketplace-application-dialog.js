import '../css/marketplace-application-dialog.css';

const dialog = document.querySelector('[data-application-dialog]');
const finder = document.querySelector('[data-event-finder]');

if (finder && typeof dialog?.showModal === 'function') {
    const body = dialog.querySelector('[data-application-body]');
    const full = dialog.querySelector('[data-application-full]');
    const status = dialog.querySelector('[data-application-status]');
    const message = status.querySelector('p');
    const fallback = status.querySelector('[data-application-fallback]');
    const loading = message.textContent;
    // Only the current finder page holds unfinished text. A fresh request still
    // checks access and supplies the latest questions, terms and consent fields.
    const edits = new Map();
    window.addEventListener('pagehide', () => edits.clear());
    function resumeAnswers(link, form, errors) {
        const scope = form?.dataset.answerScope;
        if (!scope || errors || edits.get(link)?.scope !== scope) edits.delete(link);
        if (!scope) return;
        const values = edits.get(link)?.values ?? new Map();
        for (const field of form.querySelectorAll('textarea, input[type=url], input[type=text], input:not([type]), select')) {
            if (!/^(category|portfolio|statement|booth_needs|answer|(?:answers|extra_answers)\[\w+\])$/.test(field.name)) continue;
            if (values.has(field.name)) field.value = values.get(field.name);
            field.addEventListener('input', () => {
                values.set(field.name, field.value);
                edits.set(link, { scope, values });
            });
        }
    }
    dialog.querySelector('[data-application-close]').addEventListener('click', () => dialog.close());

    // Only links to editable hosted forms can open in the dialog.
    for (const link of finder.querySelectorAll('.me-card a[data-hosted-application][href]')) {
        if (link.hasAttribute('download') || (link.target && link.target !== '_self')) continue;
        const card = link.closest('.me-card');
        const url = new URL(link.href);
        const market = url.pathname.match(/^\/markets\/(\d+)\/apply$/);
        if (url.origin !== location.origin || !market || card.id !== 'market-' + market[1] ||
            url.searchParams.get('maker') !== dialog.dataset.makerId) continue;

        link.setAttribute('aria-haspopup', 'dialog');
        link.setAttribute('aria-controls', dialog.id);
        link.addEventListener('click', event => {
            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey ||
                event.altKey || event.shiftKey || dialog.open) return;
            try { dialog.showModal(); } catch { return; }
            event.preventDefault();
            document.documentElement.classList.add('me-application-open');
            full.href = fallback.href = url.href;
            status.hidden = false;
            message.textContent = loading;
            fallback.hidden = true;

            // Mount only the selected date's form, and discard its document on close.
            const popup = new URL(url);
            popup.searchParams.set('popup', '1');
            const frame = document.createElement('iframe');
            frame.title = 'Application for ' + card.querySelector('h2').textContent.trim();
            frame.hidden = true;
            frame.referrerPolicy = 'same-origin';
            frame.src = popup.href;
            let saved = false;
            function offerFullPage() {
                frame.hidden = true;
                status.hidden = false;
                message.textContent = 'Open the full page to continue your application.';
                fallback.hidden = false;
            }
            const timeout = setTimeout(offerFullPage, 12000);
            frame.addEventListener('load', () => {
                const doc = frame.contentDocument;
                if (!dialog.open || doc?.URL === 'about:blank') return;
                clearTimeout(timeout);
                if (!doc || doc.location.origin !== url.origin || doc.location.pathname !== url.pathname ||
                    new URL(doc.URL).searchParams.get('maker') !== dialog.dataset.makerId) {
                    return offerFullPage();
                }
                const success = doc.querySelector('[data-application-saved]');
                if (!success && !doc.querySelector('[data-application-popup]')) return offerFullPage();
                status.hidden = true;
                frame.hidden = false;
                doc.addEventListener('keydown', event => {
                    if (event.key === 'Escape' && !event.defaultPrevented && !event.isComposing) {
                        event.preventDefault();
                        dialog.close();
                    }
                });
                const errors = doc.querySelector('[data-application-popup] [role="alert"]');
                resumeAnswers(link, doc.querySelector('#maker-application'), errors);
                if (errors) {
                    errors.tabIndex = -1;
                    errors.focus();
                }
                if (success) {
                    saved = true;
                    const done = doc.querySelector('[data-application-done]');
                    done?.addEventListener('click', event => {
                        event.preventDefault();
                        dialog.close();
                    });
                    done?.focus();
                }
            });
            dialog.addEventListener('close', () => {
                clearTimeout(timeout);
                frame.remove();
                document.documentElement.classList.remove('me-application-open');
                link.focus({ preventScroll: true });
                if (saved) {
                    history.replaceState(history.state, '', '#' + card.id);
                    location.reload();
                }
            }, { once: true });
            body.append(frame);
        });
    }
}
