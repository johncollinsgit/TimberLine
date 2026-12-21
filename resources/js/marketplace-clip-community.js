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
    const label = form.querySelector('[data-replying]');
    const reply = button.dataset.replyTo;
    form.elements.reply_to.disabled = !reply;
    form.elements.reply_to.value = reply || '';
    label.hidden = !reply;
    label.querySelector('strong').textContent = button.dataset.replyName || '';
    form.elements.body.focus({preventScroll: true});
    form.scrollIntoView({block:'nearest', behavior:'instant'});
});

requestAnimationFrame(() => {
    const answer = document.querySelector('[data-focus-answer]');
    if (!answer || (answer.closest('dialog') && !answer.closest('dialog').open)) return;
    answer.focus({preventScroll:true});
    answer.scrollIntoView({block:'center', behavior:'instant'});
});

document.addEventListener('submit', async event => {
    const form = event.target;
    if (!form.matches('[data-clip-choice]') || !window.fetch || !window.AbortController) return;
    event.preventDefault();
    // The same maker can appear in the action row, shop drawer and later Shorts.
    const matching = () => [...document.querySelectorAll('[data-clip-choice]')].filter(other => other.action === form.action);
    if (matching().some(other => other.querySelector('button').disabled)) return;
    const status = form.querySelector('[role=status]');
    for (const other of matching()) {
        other.querySelector('[role=status]').textContent = '';
        other.querySelector('button').disabled = true;
    }
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 12000);
    try {
        const response = await fetch(form.action, {
            method:'POST', mode:'same-origin', body:new FormData(form), headers:{Accept:'application/json'},
            signal:controller.signal, redirect:'error',
        });
        if (!response.ok) {
            status.textContent = [401,403,419].includes(response.status) ? 'Sign in again to continue.'
                : [404,410].includes(response.status) ? 'This is no longer available.' : 'Couldn’t update. Try again.';
            return;
        }
        const {selected} = await response.json();
        if (typeof selected !== 'boolean') throw new Error();
        for (const other of matching()) {
            const choice = other.querySelector('button');
            (other.elements.selected || other.elements.following).value = selected ? '0' : '1';
            const label = selected ? choice.dataset.on : choice.dataset.off;
            if (choice.closest('.clip-quick')) {
                choice.setAttribute('aria-label', label);
                choice.title = label;
            } else {
                choice.textContent = label;
            }
            choice.setAttribute('aria-pressed', String(selected));
        }
        const picker = form.closest('[data-first-follow]');
        if (picker) {
            const see = picker.querySelector('[data-open-following]');
            const explore = picker.querySelector('[data-explore]');
            see.hidden = !see.hasAttribute('data-existing') && !picker.querySelector('[aria-pressed=true]');
            if (explore) explore.hidden = !see.hidden;
        }
    } catch {
        status.textContent = 'Couldn’t confirm. Try again.';
    } finally {
        clearTimeout(timeout);
        for (const other of matching()) other.querySelector('button').disabled = false;
    }
});

function commentIdentity(form) {
    const name = form.querySelector('.film-name');
    if (!name) return;
    name.hidden = form.elements.actor.value !== 'customer';
    name.querySelector('[data-public-label]').textContent = form.elements.public_name.value.trim() || 'Market member';
}

function resetReply(form) {
    form.elements.reply_to.disabled = true;
    form.elements.reply_to.value = '';
    form.querySelector('[data-replying]').hidden = true;
}

document.addEventListener('input', event => {
    if (event.target.matches('[name=actor],[name=public_name]')) {
        const form = event.target.closest('[data-sheet=comment] [data-public-comment]');
        if (form) commentIdentity(form);
    }
});
document.querySelectorAll('[data-sheet=comment] [data-public-comment]').forEach(commentIdentity);

document.addEventListener('click', event => {
    event.target.closest('[data-continue-watching]')?.closest('dialog').close();
});

// Submit in place. Keep the same request key and the draft until the server confirms it.
document.addEventListener('submit', async event => {
    const form = event.target;
    if (!form.matches('[data-sheet=comment] [data-public-comment]')) return;
    event.preventDefault();
    if (form.hasAttribute('aria-busy')) return;
    const dialog = form.closest('dialog');
    const status = form.querySelector('[data-comment-error]');
    const receipt = dialog.querySelector('[data-comment-receipt]');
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
        if (dialog.open) status.focus();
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
        form.elements.request_key.value = data.next_key;
        form.elements.body.value = '';
        form.elements.promise.checked = false;
        form.querySelectorAll('details').forEach(node => node.open = false);
        resetReply(form);
        form.hidden = true;
        receipt.hidden = false;
        const notice = receipt.querySelector('[role=status]');
        notice.textContent = data.status === 'published' ? 'Already published' : 'Sent for review';
        if (dialog.open) notice.focus();
        dialog.addEventListener('close', () => {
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
