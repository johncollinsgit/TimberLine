// Without JavaScript each choice is a standard POST, then a redirect to the thread.
document.addEventListener('click', event => {
    const button = event.target.closest('[data-remove-poll]');
    if (!button) return;
    const details = button.closest('.mm-poll-add');
    for (const option of details.querySelectorAll('input')) option.value = '';
    details.open = false;
    details.querySelector('summary').focus();
});
for (const button of document.querySelectorAll('[data-remove-poll]')) button.hidden = false;
document.addEventListener('submit', async event => {
    const form = event.target;
    if (!form.matches('form[data-circle-poll]') || !event.submitter) return;
    event.preventDefault();
    if (form.getAttribute('aria-busy') === 'true') return;
    const note = form.querySelector('[data-poll-note]');
    const body = new FormData(form);
    body.set('choice', event.submitter.value);
    form.setAttribute('aria-busy', 'true');
    note.textContent = '';
    try {
        const response = await fetch(form.action, {
            method: 'POST', headers: {Accept: 'application/json'}, body, redirect: 'error'
        });
        if (!response.ok) {
            const messages = {
                403: 'Check your sign-in and Circle access to vote.',
                404: 'This poll is no longer available.',
                409: 'Voting has closed. Refresh to see the results.',
                419: 'Your session expired. Sign in again to vote.',
                429: 'Please wait a minute before voting again.'
            };
            note.textContent = messages[response.status] || 'Couldn’t save your vote. Try again.';
            return;
        }
        const {counts, total, choice} = await response.json();
        for (const button of form.querySelectorAll('[data-option]')) {
            const number = Number(button.dataset.option);
            const selected = number === choice;
            const percent = total ? Math.round(100 * (counts[number] || 0) / total) : 0;
            button.setAttribute('aria-pressed', String(selected));
            button.value = selected ? '0' : String(number);
            button.style.setProperty('--poll-width', (choice ? percent : 0) + '%');
            button.querySelector('[data-percent]').textContent = choice ? percent + '%' : '';
        }
        form.querySelector('[data-votes]').textContent = total + (total === 1 ? ' vote' : ' votes');
        note.textContent = choice ? 'Vote saved' : 'Vote removed';
    } catch {
        note.textContent = 'Couldn’t confirm your vote. Try again or refresh.';
    } finally {
        form.removeAttribute('aria-busy');
    }
});
