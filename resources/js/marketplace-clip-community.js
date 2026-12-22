// Keep unfinished messages and their retry keys with one form and one parent.
// No comment text or personal names go into session storage or navigation.
const drafts = new WeakMap();

function changeThread(form, button, nextKey) {
    const fields = form.elements;
    const parent = fields.reply_to.value;
    const next = button?.dataset.replyTo || '';
    const saved = drafts.get(form) || new Map();
    drafts.set(form, saved);
    if (parent === next && !nextKey) return;

    if (!nextKey && fields.body.value) {
        saved.set(parent, {
            body: fields.body.value, actor: fields.actor.value, name: fields.public_name.value,
            key: fields.request_key.value, agreed: fields.promise.checked,
        });
    } else {
        saved.delete(parent);
    }

    const draft = saved.get(next);
    fields.request_key.value = draft?.key || nextKey || crypto.randomUUID();
    fields.reply_to.disabled = !next;
    fields.reply_to.value = next;
    fields.body.value = draft?.body || '';
    fields.actor.value = draft?.actor || button?.dataset.replyActor || 'customer';
    fields.public_name.value = draft?.name || '';
    fields.promise.checked = draft?.agreed || false;
    fields.body.dataset.prompt ??= fields.body.placeholder;
    fields.body.placeholder = next ? 'Write a reply…' : fields.body.dataset.prompt;
    form.querySelectorAll('details').forEach(node => node.open = false);
    form.querySelectorAll('[role=alert]').forEach(node => node.hidden = true);

    const label = form.querySelector('[data-replying]');
    label.hidden = !next;
    label.querySelector('strong').textContent = button?.dataset.replyName || '';
    label.querySelector('[data-question-text]').textContent =
        button?.closest('.film-answer')?.querySelector('[data-comment-text]')?.textContent || '';
    const author = form.querySelector('[data-author-label]');
    if (author) author.textContent = next ? 'Reply as' : 'Comment as';
    for (const action of form.closest('.film-comments').querySelectorAll('[data-reply-to]')) {
        action.textContent = action.dataset.replyTo === next ? 'Replying…'
            : saved.has(action.dataset.replyTo) ? 'Resume reply'
            : action.dataset.replyActor ? 'Reply as maker' : 'Reply';
    }
    commentIdentity(form);
}

// Event delegation also covers products fetched on demand and the next page of Shorts.
document.addEventListener('click', event => {
    const button = event.target.closest('[data-reply-to],[data-stop-reply]');
    if (!button) return;
    const form = button.closest('.film-comments').querySelector('[data-public-comment]');
    if (form.hasAttribute('aria-busy')) return;
    const receipt = form.closest('.film-comments').querySelector('[data-comment-receipt]');
    if (receipt) {
        receipt.hidden = true;
        form.hidden = false;
    }
    changeThread(form, button);
    form.elements.body.focus({preventScroll: true});
    form.scrollIntoView({block:'nearest', behavior:'instant'});
});

requestAnimationFrame(() => {
    const answer = document.querySelector('[data-focus-answer]');
    if (!answer || (answer.closest('dialog') && !answer.closest('dialog').open)) return;
    answer.focus({preventScroll:true});
    answer.scrollIntoView({block:'center', behavior:'instant'});
});

function commentIdentity(form) {
    const name = form.querySelector('.film-name');
    if (!name) return;
    name.hidden = form.elements.actor.value !== 'customer';
    const publicLabel = name.querySelector('[data-public-label]');
    if (publicLabel) publicLabel.textContent = form.elements.public_name.value.trim() || 'Market member';
}

document.addEventListener('input', event => {
    if (event.target.matches('[name=actor],[name=public_name]')) {
        const form = event.target.closest('[data-public-comment]');
        if (form) commentIdentity(form);
    }
});
document.querySelectorAll('[data-public-comment]').forEach(commentIdentity);

document.addEventListener('click', event => {
    event.target.closest('[data-continue-watching]')?.closest('dialog').close();
    const thread = event.target.closest('[data-more-comments]')?.closest('[data-discussion]');
    if (thread) {
        thread.querySelector('[data-comment-receipt]').hidden = true;
        const form = thread.querySelector('[data-public-comment]');
        form.hidden = false;
        form.elements.body.focus();
    }
});

// Submit in place. Keep the same request key and the draft until the server confirms it.
document.addEventListener('submit', async event => {
    const form = event.target;
    if (!form.matches('[data-public-comment]')) return;
    event.preventDefault();
    if (form.hasAttribute('aria-busy')) return;
    const dialog = form.closest('dialog');
    const status = form.querySelector('[data-comment-error]');
    const receipt = form.closest('[data-discussion]').querySelector('[data-comment-receipt]');
    const payload = new FormData(form);
    const controls = [...form.elements].filter(control => !control.disabled && control.type !== 'hidden');
    const submit = form.querySelector('[type=submit]');
    const original = submit.textContent;
    status.hidden = true;
    form.querySelectorAll('[role=alert]:not([data-comment-error])').forEach(node => node.remove());
    form.setAttribute('aria-busy', 'true');
    controls.forEach(control => control.disabled = true);
    submit.textContent = 'Sending…';
    const fail = (message, login = false) => {
        status.querySelector('span').textContent = message;
        status.querySelector('[data-comment-login]').hidden = !login;
        status.querySelector('[data-check-comments]').hidden = login;
        status.hidden = false;
        if (!dialog || dialog.open) status.focus();
    };
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 20000);
    try {
        const response = await fetch(form.action, {
            method:'POST', mode:'same-origin', body:payload, headers:{Accept:'application/json'},
            signal:controller.signal, redirect:'error',
        });
        if (response.status === 422) {
            const data = await response.json();
            return fail(Object.values(data.errors || {}).flat()[0] || 'Check your comment and try again.');
        }
        if (response.status === 401 || response.status === 419) return fail('Sign in again to send.', true);
        if (response.status === 403 || response.status === 404) return fail('This conversation is unavailable.');
        if (response.status === 409) return fail('Check your contributions and reopen the video before sending again.');
        if (response.status === 429) return fail('Please wait a moment before retrying.');
        if (!response.ok) throw new Error();
        const data = await response.json();
        if (!['published','pending'].includes(data.status) || !data.next_key) throw new Error();
        changeThread(form, null, data.next_key);
        form.hidden = true;
        receipt.hidden = false;
        const notice = receipt.querySelector('[role=status]');
        notice.textContent = data.status === 'published' ? 'Already published' : 'Sent for review';
        if (!dialog || dialog.open) notice.focus();
        dialog?.addEventListener('close', () => {
            receipt.hidden = true;
            form.hidden = false;
        }, {once:true});
    } catch {
        fail('Couldn’t confirm. Retry the same message.');
    } finally {
        clearTimeout(timeout);
        submit.textContent = original;
        form.removeAttribute('aria-busy');
        controls.forEach(control => control.disabled = false);
    }
});
