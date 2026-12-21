// Event delegation also covers products fetched on demand and the next page of Shorts.
document.addEventListener('click', event => {
    const button = event.target.closest('[data-reply-to],[data-stop-reply]');
    if (!button) return;
    const form = button.closest('.film-comments').querySelector('[data-public-comment]');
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
    if (!form.matches('[data-clip-choice]')) return;
    event.preventDefault();
    // The same maker can appear in the action row, shop drawer and later Shorts.
    const matching = () => [...document.querySelectorAll('[data-clip-choice]')].filter(other => other.action === form.action);
    if (matching().some(other => other.querySelector('button').disabled)) return;
    const status = form.querySelector('[role=status]');
    for (const other of matching()) {
        other.querySelector('[role=status]').textContent = '';
        other.querySelector('button').disabled = true;
    }
    try {
        const response = await fetch(form.action, {
            method:'POST', mode:'same-origin', body:new FormData(form), headers:{Accept:'application/json'},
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
    } catch {
        status.textContent = 'Couldn’t confirm. Try again.';
    } finally {
        for (const other of matching()) other.querySelector('button').disabled = false;
    }
});
