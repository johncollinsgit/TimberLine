// Keep Like, Save and Follow on the current page so the product, video and feed history stay intact.
document.addEventListener('submit', async event => {
    const form = event.target;
    const selector = '[data-clip-choice], [data-product-choice], [data-person-choice]';
    if (!form.matches(selector) || !window.fetch || !window.AbortController) return;
    event.preventDefault();
    // The same maker can appear in the action row, shop drawer and later Shorts.
    const matching = () => [...document.querySelectorAll(selector)].filter(other => other.action === form.action);
    if (matching().some(other => other.querySelector('button').disabled)) return;
    const status = form.querySelector('[role=status]');
    const choice = form.querySelector('button');
    const hadFocus = document.activeElement === choice;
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
            if ([401,403,419].includes(response.status) && form.dataset.choiceLogin) {
                const login = document.createElement('a');
                login.href = form.dataset.choiceLogin;
                login.className = 'button compact secondary choice-login';
                login.textContent = 'Sign in again';
                if (form.matches('[data-clip-choice]')) login.setAttribute('data-clip-login', '');
                else login.setAttribute('data-item-login', '');
                status.replaceChildren(login);
                if (hadFocus && [choice, document.body].includes(document.activeElement)) login.focus({preventScroll:true});
            } else {
                status.textContent = [401,403,419].includes(response.status) ? 'Sign in again to continue.'
                    : [404,410].includes(response.status) ? 'This is no longer available.' : 'Couldn’t update. Try again.';
            }
            return;
        }
        const {selected} = await response.json();
        if (typeof selected !== 'boolean') throw new Error();
        for (const other of matching()) {
            const choice = other.querySelector('button');
            (other.elements.selected || other.elements.following).value = selected ? '0' : '1';
            const label = selected ? choice.dataset.on : choice.dataset.off;
            const count = response.headers.get('X-Maker-Followers');
            if (other.matches('[data-clip-choice]') && count && /^\d+$/.test(count)) {
                const total = other.closest('[data-clip]')?.querySelector('[data-clip-followers]');
                if (total) total.textContent = Number(count).toLocaleString('en-US') + (count === '1' ? ' follower' : ' followers');
            }
            if (choice.closest('.clip-quick')) {
                choice.setAttribute('aria-label', label);
                choice.title = label;
            } else if (choice.querySelector('[data-choice-label]')) {
                choice.querySelector('[data-choice-label]').textContent = label;
                choice.setAttribute('aria-label', selected ? choice.dataset.labelOn : choice.dataset.labelOff);
                if (!other.hasAttribute('data-person-choice')) choice.querySelector('svg')?.setAttribute('fill', selected ? 'currentColor' : 'none');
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
