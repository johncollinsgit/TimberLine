const accessForm = document.getElementById('community-access');
accessForm?.addEventListener('submit', event => {
    // Provider buttons skip the email field, but still require a workspace.
    if (event.submitter?.matches('[data-provider-signup]') && !accessForm.querySelector('[name="role"]:checked')) {
        event.preventDefault();
        accessForm.querySelector('[name="role"]').reportValidity();
    }
});

const form = document.querySelector('[data-profile-form]');
if (form && globalThis.createImageBitmap && globalThis.DataTransfer) {
    const photo = form.elements.namedItem('photo');
    const preview = form.querySelector('[data-photo-preview]');
    const button = form.querySelector('button[type="submit"], button:not([type])');
    const status = form.querySelector('[data-photo-status]');
    let revision = 0;
    let previewUrl;
    photo.addEventListener('change', async () => {
        const current = ++revision;
        const file = photo.files[0];
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        preview.hidden = true;
        status.textContent = '';
        photo.setCustomValidity('');
        button.disabled = Boolean(file);
        if (!file) return;
        let bitmap;
        try {
            bitmap = await createImageBitmap(file);
            if (current !== revision) return;
            const canvas = document.createElement('canvas');
            canvas.width = canvas.height = 256;
            const ctx = canvas.getContext('2d');
            ctx.fillStyle = 'white';
            ctx.fillRect(0, 0, 256, 256);
            const side = Math.min(bitmap.width, bitmap.height);
            ctx.drawImage(bitmap, (bitmap.width - side) / 2, (bitmap.height - side) / 2, side, side, 0, 0, 256, 256);
            const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', .88));
            if (current !== revision) return;
            if (!blob) throw new Error('Image conversion failed.');
            const selection = new DataTransfer();
            selection.items.add(new File([blob], 'profile.jpg', {type: 'image/jpeg'}));
            photo.files = selection.files;
            previewUrl = URL.createObjectURL(blob);
            preview.src = previewUrl;
            preview.hidden = false;
        } catch {
            if (current === revision) {
                status.textContent = 'Choose a JPEG, PNG or WebP image your browser can open.';
                photo.setCustomValidity(status.textContent);
            }
        } finally {
            bitmap?.close();
            if (current === revision) button.disabled = false;
        }
    });
}
