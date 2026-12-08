// Load the organizer's public Instagram player only when a visitor opens a post.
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
