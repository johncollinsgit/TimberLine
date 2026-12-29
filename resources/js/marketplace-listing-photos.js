import '../css/marketplace-product-editor.css';

// Use the same integer cents and basis-point rounding as MarketplaceRates.
// These numbers are display-only and never submitted with a listing.
function pricePreview(form) {
    const quote = form.querySelector('[data-price-quote]');
    if (!quote) return;
    const input = form.elements.namedItem('price');
    const {commission, fixed, card, order} = quote.dataset;
    const money = new Intl.NumberFormat('en-US', {style:'currency', currency:'USD'});
    const render = () => {
        const price = Math.round(input.valueAsNumber * 100);
        const valid = input.validity.valid && Number.isSafeInteger(price) && price > 0;
        const percent = bps => Math.floor((price * Number(bps) + 5000) / 10000);
        const platform = percent(commission) + Number(fixed);
        const processing = percent(card) + Number(order);
        const net = price - platform - processing;
        const fee = cents => valid ? (cents ? '−' : '') + money.format(cents / 100) : '—';
        quote.querySelector('[data-platform-fee]').textContent = fee(platform);
        quote.querySelector('[data-card-fee]').textContent = fee(processing);
        quote.querySelector('[data-maker-net]').textContent = valid && net >= 0 ? money.format(net / 100) : '—';
        quote.querySelector('[data-price-warning]').hidden = !valid || net >= 0;
    };
    input.addEventListener('input', render);
    window.addEventListener('pageshow', render);
    render();
}

// The multipart field stays authoritative. Camera shots are added to the
// same FileList as library photos, and preview URLs never leave the device.
function attachPhotos(form) {
    const input = form.querySelector('input[name="photos[]"]');
    const camera = form.querySelector('[capture]');
    const links = form.querySelector('[name=image_urls]');
    const tray = form.querySelector('.listing-thumbs');
    const error = form.querySelector('[data-file-error]');
    const delivery = form.querySelector('.listing-delivery');
    const shipping = delivery.querySelector('[name=shipping]');
    const canDeferDelivery = form.elements.namedItem('defer_delivery');
    const save = form.querySelector('[data-listing-save]');
    const setup = delivery.querySelector('[data-pickup-setup]');
    const urls = () => links.value.split(/\r?\n/).filter(line => line.trim()).length;
    const message = text => { error.textContent = text; };
    function validateDelivery() {
        const hint = setup?.isConnected ? 'Choose US shipping or check for an approved pickup location.' : 'Choose shipping or a pickup location.';
        const selected = delivery.querySelector(':checked');
        shipping.setCustomValidity(canDeferDelivery || selected ? '' : hint);
        if (canDeferDelivery) save.textContent = selected ? 'Submit listing for review' : 'Save product';
    }
    delivery.addEventListener('change', validateDelivery);
    validateDelivery();

    if (setup) {
        const check = setup.querySelector('[data-check-pickup]');
        const status = setup.querySelector('[role=status]');
        check.hidden = false;
        check.addEventListener('click', async () => {
            check.disabled = true;
            status.textContent = 'Checking pickup locations…';
            try {
                // Read only this listing’s current server-approved choices. Keep the form and FileList intact.
                const response = await fetch(location.href, {cache: 'no-store', redirect: 'error'});
                if (!response.ok) throw new Error();
                const template = document.createElement('template');
                template.innerHTML = await response.text();
                const current = template.content.getElementById(delivery.id);
                if (!current) throw new Error();
                const choices = current.querySelectorAll('input[name="pickup_location_ids[]"]');
                if (!choices.length) {
                    status.textContent = 'No pickup locations are open yet.';
                    return;
                }
                setup.replaceWith(...Array.from(choices, choice => choice.closest('label')));
                validateDelivery();
                choices[0].focus();
            } catch {
                status.textContent = 'Couldn’t check pickup locations. Try again.';
            } finally {
                check.disabled = false;
            }
        });
    }

    const cover = form.querySelector('[data-main-photo]');
    let saved = cover.getAttribute('src');
    const strip = form.querySelector('.pe-gallery-strip');
    strip?.addEventListener('click', event => {
        const button = event.target.closest('[data-show-photo]');
        if (!button) return;
        for (const item of strip.querySelectorAll('button')) item.setAttribute('aria-pressed', String(item === button));
        saved = button.querySelector('img').src;
        cover.src = saved;
        cover.parentElement.hidden = false;
    });
    cover.addEventListener('error', () => { cover.parentElement.hidden = true; });
    const selected = Array.from(input.files);
    let merge = false;
    try {
        const probe = document.createElement('input');
        probe.type = 'file';
        probe.files = new DataTransfer().files;
        merge = true;
    } catch { /* The native library picker still supports several files. */ }
    if (merge) camera.closest('label').hidden = false;
    function render() {
        tray.querySelectorAll('img').forEach(img => URL.revokeObjectURL(img.src));
        tray.replaceChildren();
        selected.forEach((file, index) => {
            const photo = document.createElement('div');
            const image = document.createElement('img');
            image.src = URL.createObjectURL(file);
            image.alt = file.name;
            photo.append(image);
            if (merge) {
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.textContent = '×';
                remove.setAttribute('aria-label', 'Remove photo ' + (index + 1));
                remove.addEventListener('click', () => {
                    selected.splice(index, 1);
                    syncInput();
                    render();
                    validateCount();
                    (tray.querySelectorAll('button')[index] || input).focus();
                });
                photo.append(remove);
            }
            tray.append(photo);
        });
        const src = tray.querySelector('img')?.src || saved;
        if (src) cover.src = src;
        else cover.removeAttribute('src');
        cover.parentElement.hidden = !src;
        if (strip) strip.hidden = !!selected.length;
    }
    function syncInput() {
        const transfer = new DataTransfer();
        selected.forEach(file => transfer.items.add(file));
        input.files = transfer.files;
    }
    function validateCount() {
        const count = input.files.length + urls();
        const reason = count > 6 ? 'Use up to six photos, including links.' :
            !count && form.hasAttribute('data-needs-photos') ? 'Add a photo or a photo link.' : '';
        input.setCustomValidity(reason);
        message(count > 6 ? reason : '');
    }
    function add(event) {
        const files = Array.from(event.target.files);
        if (event.target === camera) camera.value = '';
        const recognizedPhoto = file => {
            if (!file.type || file.type === 'application/octet-stream') {
                // Some file pickers omit the media type. Laravel still inspects the upload.
                return /\.(jpe?g|png|webp)$/i.test(file.name);
            }
            return ['image/jpeg','image/png','image/webp'].includes(file.type);
        };
        const accepted = [];
        const rejected = [];
        const advice = new Set();
        for (const file of files) {
            const issue = file.size > 8 * 1024 * 1024 ? 'Choose photos up to 8 MB each.' :
                !recognizedPhoto(file) ? 'Choose JPG, PNG or WebP photos.' : '';
            if (issue) {
                rejected.push(file.name);
                advice.add(issue);
            } else {
                accepted.push(file);
            }
        }

        const tooMany = accepted.length + (merge ? selected.length : 0) + urls() > 6;
        if (!merge) {
            selected.length = 0;
            if (tooMany || rejected.length) input.value = '';
        }
        if (!tooMany && (merge || !rejected.length)) selected.push(...accepted);
        if (merge) syncInput();
        validateCount();
        render();
        if (tooMany) {
            message('Use up to six photos, including links.');
        } else if (rejected.length) {
            const names = rejected.length === 1 ? rejected[0] : rejected.length + ' files';
            message((merge ? names + ' couldn’t be added. ' : '') + [...advice].join(' '));
        }
    }
    input.addEventListener('change', add);
    camera.addEventListener('change', add);
    links.addEventListener('input', validateCount);
    validateCount();
    render();
}

function saveNewProduct(form) {
    const feedback = form.querySelector('[data-listing-save-feedback]');
    if (!feedback || !window.fetch) return;

    const title = feedback.querySelector('strong');
    const list = feedback.querySelector('ul');
    const reopen = feedback.querySelector('[data-listing-reopen]');
    const signIn = feedback.querySelector('[data-listing-sign-in]');
    const status = form.querySelector('[data-listing-save-progress]');
    const reviewButton = form.querySelector('[data-listing-save]');
    const productPath = new URL(form.action).pathname.replace(/\/listings$/, '');
    let pending = false;
    let retry;
    let active;
    let saveLabel;
    let locked = [];
    let refreshSession = false;

    function show(heading, messages = [], canReopen = false) {
        title.textContent = heading;
        list.replaceChildren(...messages.map(text => {
            const item = document.createElement('li');
            item.textContent = text;
            return item;
        }));
        list.hidden = messages.length === 0;
        reopen.hidden = !canReopen;
        signIn.hidden = !refreshSession;
        feedback.hidden = false;
        feedback.focus();
    }

    function sessionChanged() {
        refreshSession = true;
        show('Sign in to continue.', ['Your product and photos are still here. Sign in, then return to this tab and retry.']);
    }

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (pending) return;
        const chosen = event.submitter || reviewButton;
        if (retry && chosen !== active) return;
        if (!retry) {
            active = chosen;
            saveLabel = active.textContent;
            retry = new FormData(form);
            retry.set('listing_action', active.value);
            if (active.value === 'draft') retry.delete('submission_id');
            locked = [...form.elements].filter(control =>
                control !== active && !control.disabled && ['INPUT', 'SELECT', 'TEXTAREA', 'BUTTON'].includes(control.tagName));
            locked.forEach(control => { control.disabled = true; });
        }
        const button = active;
        const draft = button.value === 'draft' || (retry.has('defer_delivery') && !retry.has('shipping') && !retry.has('pickup_location_ids[]'));
        pending = button.disabled = true;
        let navigating = false;
        feedback.hidden = true;
        status.textContent = draft ? 'Saving your private draft…' : 'Saving your product…';
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 60000);
        try {
            if (refreshSession) {
                const current = await fetch(reopen.href, {
                    mode: 'same-origin', redirect: 'manual', cache: 'no-store', signal: controller.signal,
                });
                if (!current.ok) return sessionChanged();
                const currentPage = document.createElement('template');
                currentPage.innerHTML = await current.text();
                const refreshed = currentPage.content.querySelector('[data-listing-entry]:has([name=submission_id]) [name=_token]')?.value;
                if (!refreshed) return sessionChanged();
                retry.set('_token', refreshed);
                form.elements.namedItem('_token').value = refreshed;
                refreshSession = false;
            }
            const response = await fetch(form.action, {
                method: 'POST', mode: 'same-origin', redirect: 'error',
                headers: {Accept: 'application/json'}, body: retry, signal: controller.signal,
            });
            if (response.ok) {
                const {url} = await response.json();
                const next = new URL(url, location.origin);
                if (next.origin !== location.origin || next.pathname !== productPath
                    || !/^#(?:edit-)?product-\d+$/.test(next.hash)) throw new Error();
                // Saving an open draft can return its existing URL. A fragment
                // navigation alone would leave the old revision and controls here.
                if (next.pathname === location.pathname && next.search === location.search) {
                    history.replaceState(history.state, '', next.href);
                    location.reload();
                } else {
                    location.assign(next.href);
                }
                navigating = true;
                return;
            }
            if (response.status === 422) {
                const {errors, message} = await response.json();
                const messages = [...new Set(Object.values(errors || {}).flat())].filter(text => typeof text === 'string');
                const alreadySaved = Boolean(errors?.submission_id);
                retry = null;
                show(alreadySaved ? 'Check Products before saving again.' : 'Check your product. Your photos are still here.',
                    messages.length ? messages : [message || 'Check the product details.'], alreadySaved);
            } else if (response.status === 413) {
                retry = null;
                show('The photos are too large together.', ['Remove a photo or choose smaller files.']);
            } else if (response.status === 409) {
                retry = null;
                show('Check the product in Products.', ['The product may have changed. Your selected photos are still here.'], true);
            } else if ([401, 403, 419].includes(response.status)) {
                sessionChanged();
            } else {
                throw new Error();
            }
        } catch {
            show('Couldn’t confirm the save.', [draft ? 'Retry to save the same private draft and photos.' : 'Retry to submit the same product and photos.'], true);
        } finally {
            clearTimeout(timeout);
            if (!navigating) {
                pending = button.disabled = false;
                status.textContent = '';
                if (!retry) locked.forEach(control => { control.disabled = false; });
                button.textContent = retry ? (draft ? 'Retry private draft' : 'Retry save') : saveLabel;
            }
        }
    });
}

function attachVariants(form) {
    const editor = form.querySelector('[data-variant-editor]');
    if (!editor) return;
    const add = editor.querySelector('[data-add-variant]');
    const template = editor.querySelector('template');
    const rows = editor.querySelector('[data-variant-rows]');
    const first = form.elements.namedItem('variant_label');
    const hint = editor.querySelector('[data-variant-help]');
    function update() {
        hint.hidden = rows.childElementCount === 0;
        first.required = !hint.hidden || Boolean(editor.querySelector('a'));
        const labels = [first];
        [...rows.children].forEach((row, index) => {
            const [label, price] = row.querySelectorAll('input');
            label.name = 'additional_variants[' + index + '][label]';
            price.name = 'additional_variants[' + index + '][price]';
            row.querySelector('button').setAttribute('aria-label', 'Remove variant ' + (index + 2));
            labels.push(label);
        });
        const seen = new Set();
        for (const input of labels) {
            const value = input.value.trim().replace(/\s+/g, ' ').toLowerCase();
            input.setCustomValidity(value && seen.has(value) ? 'Choose a different variant name.' : '');
            seen.add(value);
        }
        add.hidden = rows.childElementCount >= 20;
    }
    function append(values) {
        const row = template.content.firstElementChild.cloneNode(true);
        const [label, price] = row.querySelectorAll('input');
        label.value = values?.label || '';
        price.value = values?.price ?? form.elements.namedItem('price').value;
        row.querySelector('button').addEventListener('click', () => {
            row.remove();
            update();
            add.focus();
        });
        rows.append(row);
        update();
        if (!values) (first.value.trim() ? label : first).focus();
    }
    first.addEventListener('input', update);
    rows.addEventListener('input', update);
    add.addEventListener('click', () => append());
    for (const value of JSON.parse(template.dataset.restore)) append(value);
    update();
}

document.querySelectorAll('[data-listing-entry]').forEach(form => {
    attachVariants(form);
    pricePreview(form);
    attachPhotos(form);
    saveNewProduct(form);
});
