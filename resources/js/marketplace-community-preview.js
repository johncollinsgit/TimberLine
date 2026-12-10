const prompt = document.getElementById('community-prompt');

if (prompt) {
    const join = prompt.querySelector('[data-preview-join]');
    const defaultJoin = join.href;
    const interact = event => {
        if (!(event.target instanceof Element) || prompt.contains(event.target) || event.target.closest('.market-welcome')) return;
        if (event.target.closest('.skip-link, [data-preview-join], [data-market-menu] summary, a[href*="/policies/"]')) return;
        const action = event.target.closest('a, button, input, select, textarea, form, summary, img, video, article, [role="button"]');
        if (!action) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        const link = action.closest('a');
        join.href = link?.origin === location.origin && link.pathname === new URL(defaultJoin).pathname ? link.href : defaultJoin;
        if (typeof prompt.showModal !== 'function') location.assign(join.href);
        else if (!prompt.open) prompt.showModal();
    };
    for (const type of ['click', 'auxclick', 'submit']) document.addEventListener(type, interact, true);
}
