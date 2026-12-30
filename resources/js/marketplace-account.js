import '../css/marketplace-account.css';
import './marketplace-join-film';
import '../css/marketplace-maker-introduction.css';

const fees = document.querySelector('[data-intro-example]');
if (fees?.showModal) {
    document.querySelector('[data-intro-fees]').addEventListener('click', event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        fees.showModal();
    });
}

// Keep the single-use code out of query strings and history. Never sign in on a GET.
const shopifyLogin = document.querySelector('[data-shopify-login]');
if (location.pathname.startsWith('/shopify/connect/') && /^#[a-zA-Z0-9]{64}$/.test(location.hash)) {
    const proof = location.hash.slice(1);
    history.replaceState(history.state, '', location.pathname + location.search);
    if (shopifyLogin) {
        shopifyLogin.elements.namedItem('proof').value = proof;
        shopifyLogin.hidden = false;
        document.querySelector('[data-shopify-alternative]').textContent = 'Or use a different account';
        shopifyLogin.addEventListener('submit', () => { shopifyLogin.querySelector('button').disabled = true; });
    }
}

for (const toggle of document.querySelectorAll('[data-password-toggle]')) {
    const inputs = [...toggle.form.querySelectorAll('input[type=password]')];
    toggle.hidden = false;
    toggle.addEventListener('click', () => {
        const show = inputs[0].type === 'password';
        inputs.forEach(input => { input.type = show ? 'text' : 'password'; });
        toggle.textContent = (show ? 'Hide' : 'Show') + (inputs.length > 1 ? ' passwords' : ' password');
    });
}

// Correct a typo without sending the form and clearing both fields.
const setup = document.querySelector('[data-password-setup]');
if (setup) {
    const password = setup.elements.namedItem('password');
    const confirmation = setup.elements.namedItem('password_confirmation');
    const mismatch = setup.querySelector('#password-mismatch');
    setup.addEventListener('submit', event => {
        if (password.value === confirmation.value) return;
        event.preventDefault();
        mismatch.hidden = false;
        confirmation.setAttribute('aria-invalid', 'true');
        confirmation.focus();
        confirmation.select();
    });
    setup.addEventListener('input', () => {
        mismatch.hidden = true;
        confirmation.removeAttribute('aria-invalid');
    });
}

const panel = document.getElementById('profile');
if (panel) {
    const openProfile = () => {
        panel.open = true;
        panel.querySelector('summary').focus({preventScroll:true});
        panel.scrollIntoView({block:'start'});
    };
    document.querySelectorAll('a[href="#profile"]').forEach(link => link.addEventListener('click', openProfile));
    const followHash = () => { if (location.hash === '#profile') openProfile(); };
    window.addEventListener('hashchange', followHash);
    followHash();
}

const portrait = document.querySelector('[data-portrait]');
if (portrait) {
    const fallback = () => {
        portrait.hidden = true;
        portrait.nextElementSibling.hidden = false;
    };
    portrait.addEventListener('error', fallback);
    if (portrait.complete && !portrait.naturalWidth) fallback();
}

const form = document.querySelector('[data-profile-form]');
if (form && globalThis.createImageBitmap && globalThis.DataTransfer) {
    const photo = form.elements.namedItem('photo');
    const preview = form.querySelector('[data-photo-preview]');
    const button = form.querySelector('button[type="submit"], button:not([type])');
    const status = form.querySelector('[data-photo-status]');
    const container = form.querySelector('[data-preview-container]');
    const remove = form.elements.namedItem('remove_photo');
    const resetSelection = () => {
        photo.value = '';
        photo.dispatchEvent(new Event('change'));
    };
    form.querySelector('[data-cancel-photo]').addEventListener('click', resetSelection);
    remove?.addEventListener('change', () => { if (remove.checked) resetSelection(); });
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
        container.hidden = !file;
        if (!file) return;
        if (remove) remove.checked = false;
        status.textContent = 'Preparing photo…';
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
            status.textContent = 'Save profile to use this photo.';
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
