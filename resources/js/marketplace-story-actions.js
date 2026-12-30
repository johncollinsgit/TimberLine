export function renderTopComment(discussion, winner) {
    if (!discussion || winner === undefined) return;
    const top = Number.isSafeInteger(winner) && winner > 0 ? winner : null;
    let onPage = false;
    for (const badge of discussion.querySelectorAll('[data-top-comment]')) {
        badge.hidden = Number(badge.dataset.topComment) !== top;
        if (!badge.hidden) onPage = true;
    }
    const link = discussion.querySelector('[data-top-link]');
    if (!link) return;
    link.hidden = !top || onPage;
    if (link.hidden) link.removeAttribute('href');
    else link.href = link.dataset.topLink.replace('__winner__', String(top));
}

export function renderReaction(card, result) {
    renderTopComment(card.closest('[data-discussion]'), result.top);
    const form = card.querySelector('[data-community-like]');
    if (!form) return;
    const button = form.querySelector('button');
    form.elements.liked.value = result.liked ? '0' : '1';
    button.setAttribute('aria-pressed', String(result.liked));
    const action = result.liked ? 'Unlike' : 'Like';
    button.setAttribute('aria-label', action + (form.hasAttribute('data-comment-like') ? ' comment' : ' post'));
    const label = button.querySelector('[data-like-label]');
    if (label) label.textContent = action;
    const count = card.querySelector('[data-like-count]');
    count.textContent = new Intl.NumberFormat('en-US').format(result.likes);
    count.dataset.count = String(result.likes);
    button.setAttribute('aria-description', `${result.likes} ${result.likes === 1 ? 'like' : 'likes'}`);
}

export function mountStoryActions(root = document) {
    for (const form of root.querySelectorAll('[data-community-like]')) {
        if (form.dataset.mounted) continue;
        form.dataset.mounted = '1';
        form.addEventListener('submit', async event => {
            event.preventDefault();
            const button = form.querySelector('button');
            if (button.disabled) return;
            const card = form.closest('.community-entry,.film-answer');
            const status = card.querySelector('[data-community-status]');
            button.disabled = true;
            status.textContent = '';
            const controller = new AbortController();
            const timer = setTimeout(() => controller.abort(), 12000);
            try {
                const response = await fetch(form.action, {method: 'POST', body: new FormData(form), signal: controller.signal, credentials: 'same-origin', headers: {Accept: 'application/json'}});
                if (!response.ok || response.redirected) throw new Error('Not saved');
                const result = await response.json();
                if (typeof result.liked !== 'boolean' || !Number.isInteger(result.likes) || result.likes < 0) throw new Error('Invalid response');
                renderReaction(card, result);
            } catch {
                status.textContent = 'Couldn’t save your like. Please try again.';
            } finally {
                clearTimeout(timer);
                button.disabled = false;
            }
        });
    }
}
mountStoryActions();

function mountStoryAnswers() {
    const context = document.querySelector('.story-thread #reply-context');
    if (!context) return;
    const form = context.closest('form');
    const actor = form.elements.actor;
    const personal = form.querySelector('[data-personal-name]');
    const showName = () => {
        if (!personal) return;
        const label = personal.querySelector('[data-reply-name]');
        if (label) label.textContent = form.elements.public_name.value.trim() || 'Market member';
        personal.hidden = actor.value !== 'customer';
        personal.querySelector('input').disabled = personal.hidden;
        if (personal.hidden) personal.open = false;
    };
    personal?.addEventListener('input', showName);
    actor.addEventListener('change', showName);
    showName();
    const home = document.createComment('Comment composer');
    form.before(home);
    let selected;
    const field = form.querySelector('textarea[name="body"]');
    function choose(link) {
        selected = link;
        context.hidden = !link;
        context.querySelector('input').value = link?.dataset.answer || '';
        context.querySelector('strong').textContent = link ? 'Replying to ' + link.dataset.author : '';
        context.querySelector('span').textContent = link?.dataset.excerpt || '';
        form.querySelector('button.button').textContent = link ? 'Reply' : 'Comment';
        field.placeholder = link ? 'Write a reply…' : 'Add a comment…';
        (link ? link.closest('.community-reply') : home).after(form);
    }
    for (const link of document.querySelectorAll('.story-thread [data-answer]')) {
        if (link.dataset.answer === context.querySelector('input').value) choose(link);
        link.addEventListener('click', event => {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            choose(link);
            field.focus({ preventScroll: true });
            form.scrollIntoView({ block: 'nearest' });
        });
    }
    context.querySelector('[data-cancel-answer]').addEventListener('click', event => {
        event.preventDefault();
        const previous = selected;
        choose(null);
        (previous || field).focus();
    });
}
mountStoryAnswers();
