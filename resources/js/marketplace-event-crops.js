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
