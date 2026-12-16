(() => {
    const dialog = document.getElementById('ask-everbranch');
    if (!dialog) return;
    const form = dialog.querySelector('form');
    const input = form.querySelector('textarea');
    const email = form.querySelector('input[type="email"]');
    const thread = dialog.querySelector('[role="log"]');
    const status = dialog.querySelector('.eb-ask-status');
    const transcript = [];
    const newConversationId = () => globalThis.crypto?.randomUUID?.() || `visitor-${Date.now()}-${Math.random().toString(36).slice(2)}`;
    let conversationId = newConversationId();
    let busy = false;
    let finishPending = false;
    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    function finishConversation() {
        if (transcript.length === 0) return;
        const endedId = conversationId;
        conversationId = newConversationId();
        transcript.length = 0;
        thread.replaceChildren();
        status.textContent = '';
        email.disabled = false;
        email.parentElement.hidden = false;
        fetch(dialog.dataset.finishEndpoint, {
            method: 'POST', credentials: 'same-origin', keepalive: true,
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() },
            body: JSON.stringify({ conversation_id: endedId })
        }).catch(() => { /* The server closes idle conversations. */ });
    }
    const enterprisePricing = '/platform/contact?intent=walkthrough&offer=enterprise';
    function add(role, text, followUp) {
        const item = document.createElement('p');
        item.dataset.role = role;
        item.textContent = text;
        thread.append(item);
        if (role === 'assistant' && followUp === enterprisePricing) {
            const link = document.createElement('a');
            link.className = 'fb-btn fb-btn-secondary';
            link.href = new URL(enterprisePricing, location.origin).href;
            link.textContent = 'Request Enterprise pricing';
            thread.append(link);
        }
        thread.scrollTop = thread.scrollHeight;
        transcript.push({ role, text });
    }
    document.querySelectorAll('[data-ask-everbranch-open]').forEach(button => button.addEventListener('click', () => {
        dialog.showModal();
        (email.disabled ? input : email).focus();
    }));
    dialog.querySelector('[data-ask-everbranch-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        if (busy) {
            finishPending = true;
        } else {
            finishConversation();
        }
    });
    dialog.addEventListener('click', event => {
        if (event.target === dialog) {
            const bounds = dialog.getBoundingClientRect();
            if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) dialog.close();
        }
    });
    dialog.querySelectorAll('[data-ask-question]').forEach(button => button.addEventListener('click', () => {
        input.value = button.dataset.askQuestion;
        form.requestSubmit();
    }));
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const question = input.value.trim();
        if (busy || !question) return;
        busy = true;
        add('user', question);
        status.textContent = 'Finding your next step…';
        form.querySelector('button').disabled = true;
        dialog.querySelectorAll('[data-ask-question]').forEach(button => button.disabled = true);
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 20000);
        try {
            const response = await fetch(dialog.dataset.endpoint, {
                method: 'POST', credentials: 'same-origin', signal: controller.signal,
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() },
                body: JSON.stringify({ conversation_id: conversationId, source_page: 'everbranch_public_help', page_url: location.origin + location.pathname, visitor_email: email.value.trim(), question, transcript: transcript.slice(-12), context: { source: 'public_help', surface: 'public' } })
            });
            if (!response.ok) throw new Error('unavailable');
            const result = await response.json();
            if (typeof result.reply !== 'string' || !result.reply) throw new Error('unavailable');
            add('assistant', result.reply, result.follow_up);
            email.disabled = true;
            email.parentElement.hidden = true;
            input.value = '';
            status.textContent = '';
        } catch {
            status.textContent = 'Help is taking a moment. Try again, or choose Contact a person below.';
        } finally {
            clearTimeout(timeout);
            busy = false;
            form.querySelector('button').disabled = false;
            dialog.querySelectorAll('[data-ask-question]').forEach(button => button.disabled = false);
            if (finishPending) {
                finishPending = false;
                finishConversation();
            }
        }
    });
})();
