// Only the open order can fetch its private conversation. Forms remain independent of fulfillment.
export function orderThread(card) {
    const trigger = card.querySelector('[data-order-chat]');
    if (!trigger) return;
    const body = card.querySelector('.od-conversation');
    const wide = matchMedia('(min-width: 800px)');
    const endpoint = new URL(trigger.href);
    endpoint.searchParams.set('inline', '1');
    let loading = false;

    function select(key) {
        for (const tab of body.querySelectorAll('[data-chat-tab]')) {
            tab.setAttribute('aria-pressed', String(key === tab.dataset.chatTab));
        }
        for (const panel of body.querySelectorAll('[data-chat-panel]')) {
            panel.hidden = key !== panel.dataset.chatPanel;
            if (!panel.hidden) {
                const log = panel.querySelector('.od-log');
                if (log) log.scrollTop = log.scrollHeight;
            }
        }
        const feedback = body.querySelector('[role=status]');
        if (feedback) feedback.textContent = '';
    }

    async function read(form) {
        if (endpoint.origin !== location.origin) throw Error('Wrong host');
        const response = await fetch(endpoint, {
            method:form ? 'POST' : 'GET', body: form ? new FormData(form) : undefined,
            credentials:'same-origin', mode:'same-origin', cache:'no-store', redirect:'error',
            headers: { 'X-Requested-With':'XMLHttpRequest', Accept:'text/html' }
        });
        if (!response.ok) throw Error(String(response.status));
        const html = new DOMParser().parseFromString(await response.text(), 'text/html');
        const thread = html.body.querySelector(':scope > [data-order-thread]');
        if (!thread) throw Error('Missing thread');
        return thread;
    }
    async function open() {
        body.hidden = false;
        trigger.setAttribute('aria-expanded','true');
        if (loading) return;
        if (!body.querySelector('[data-order-thread]')) {
            loading = true;
            body.textContent = 'Loading messages…';
            try {
                body.replaceChildren(await read());
            } catch {
                const link = document.createElement('a');
                link.className = 'ms-link';
                link.href = trigger.href;
                link.textContent = 'Open order messages';
                body.replaceChildren(link);
            } finally { loading = false; }
        }
        select(body.querySelector('[aria-pressed=true]')?.dataset.chatTab || 'message');
        if (!wide.matches && !body.hidden && card.closest('dialog[open]')) {
            trigger.scrollIntoView({block:'start', behavior:'instant'});
        }
    }
    body.addEventListener('click', e => {
        const tab = e.target.closest('[data-chat-tab]');
        if (tab) select(tab.dataset.chatTab);
    });
    body.addEventListener('submit', async e => {
        const form = e.target;
        if (!form.matches('form.od-compose,form[data-chat-change]')) return;
        e.preventDefault();
        const input = form.elements.namedItem('body');
        if (loading || (input && !input.value.trim())) return;
        const panel = form.closest('[data-chat-panel]');
        const key = panel.dataset.chatPanel;
        const feedback = body.querySelector('[role=status]');
        const button = form.querySelector('[type=submit]');
        feedback.textContent = '';
        loading = true;
        button.disabled = true;
        if (input) input.readOnly = true;
        try {
            const result = await read(form);
            const updated = result.querySelector('[data-chat-panel="' + key + '"]');
            if (!updated && key === 'contact') {
                body.replaceChildren(result);
                select('message');
                return;
            }
            if (!updated) throw Error('Access changed');
            panel.replaceWith(updated);
            select(key);
            feedback.textContent = !input ? 'Saved.' : key === 'notes' ? 'Private note saved.' : 'Sent in the app.';
        } catch (error) {
            feedback.textContent = error.message === '422' ? (input ? 'Check your text. Leave out pickup codes.' : 'Check the contact details. An invitation needs an email address.') : 'Couldn’t confirm. Reopen this order to check its history.';
        } finally {
            button.disabled = false;
            if (input) input.readOnly = false;
            loading = false;
        }
    });
    trigger.setAttribute('aria-expanded','false');
    trigger.addEventListener('click', event => {
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        if (body.hidden) open();
        else { body.hidden = true; trigger.setAttribute('aria-expanded','false'); }
    });
    card.addEventListener('recordshown', () => {
        if (wide.matches || !body.hidden) open();
    });
}
