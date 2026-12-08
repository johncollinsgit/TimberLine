const feed = document.querySelector('[data-market-dispatches]');
if (feed) {
    const choice = feed.querySelector('[data-instagram-photos]');
    const panels = [...feed.querySelectorAll('[data-instagram-inline]')];
    const preference = 'mm_hide_organizer_embeds';
    let observer;
    const load = panel => {
        if (!choice.checked || panel.firstElementChild) return;
        const frame = document.createElement('iframe');
        frame.title = panel.dataset.embedTitle;
        frame.src = panel.dataset.instagramInline;
        frame.loading = observer ? 'eager' : 'lazy';
        frame.referrerPolicy = 'no-referrer';
        panel.append(frame);
    };
    if ('IntersectionObserver' in window) {
        observer = new IntersectionObserver(entries => {
            entries.filter(entry => entry.isIntersecting).forEach(({target}) => {
                load(target);
                observer.unobserve(target);
            });
        }, {rootMargin: '750px 0px'});
    }
    const update = () => {
        observer?.disconnect();
        panels.forEach(panel => {
            panel.hidden = !choice.checked;
            if (!choice.checked) panel.replaceChildren();
            else if (observer) observer.observe(panel);
            else load(panel);
        });
    };
    try { choice.checked = localStorage.getItem(preference) !== '1'; } catch { /* Storage may be unavailable. */ }
    choice.parentElement.hidden = !panels.length;
    choice.addEventListener('change', () => {
        try { localStorage.setItem(preference, choice.checked ? '0' : '1'); } catch { /* Applies to this page. */ }
        update();
    });
    update();
}

// Event directory embeds open in an accessible viewer.
document.addEventListener('click', event => {
    const link = event.target.closest('a[data-event-instagram]');
    if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey
        || typeof HTMLDialogElement === 'undefined' || !HTMLDialogElement.prototype.showModal) return;
    const code = link.dataset.eventInstagram;
    if (!/^[A-Za-z0-9_-]{1,32}$/.test(code)) return;
    event.preventDefault();
    const dialog = document.createElement('dialog');
    dialog.className = 'event-post-dialog';
    dialog.setAttribute('aria-label', link.dataset.postTitle);
    const actions = document.createElement('div');
    const original = document.createElement('a');
    original.className = 'text-link';
    original.href = link.href;
    original.textContent = 'Open on Instagram';
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'button compact secondary';
    close.textContent = 'Close';
    close.addEventListener('click', () => dialog.close());
    const frame = document.createElement('iframe');
    frame.title = link.dataset.postTitle;
    const type = link.dataset.instagramType === 'reel' ? 'reel' : 'p';
    frame.src = 'https://www.instagram.com/' + type + '/' + code + '/embed/';
    frame.referrerPolicy = 'no-referrer';
    actions.append(original, close);
    dialog.append(actions, frame);
    dialog.addEventListener('close', () => {
        dialog.remove();
        link.focus();
    }, { once: true });
    document.body.append(dialog);
    dialog.showModal();
    close.focus();
});

for (const form of document.querySelectorAll('[data-event-cover-form]')) {
    const previews = form.querySelector('[data-crop-previews]');
    const images = [...previews.querySelectorAll('img')];
    let previewUrl;
    form.elements.photo.addEventListener('change', () => {
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        const file = form.elements.photo.files[0];
        previews.hidden = !file;
        if (!file) return;
        previewUrl = URL.createObjectURL(file);
        images.forEach(image => { image.src = previewUrl; });
    });
    form.addEventListener('input', () => {
        const position = form.elements.focus_x.value + '% ' + form.elements.focus_y.value + '%';
        images.forEach(image => { image.style.objectPosition = position; });
    });
    window.addEventListener('pagehide', () => { if (previewUrl) URL.revokeObjectURL(previewUrl); }, {once: true});
}
