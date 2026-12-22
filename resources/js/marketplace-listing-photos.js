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
    const setup = delivery.querySelector('[data-pickup-setup]');
    const urls = () => links.value.split(/\r?\n/).filter(line => line.trim()).length;
    const message = text => { error.textContent = text; };
    function validateDelivery() {
        const hint = setup?.isConnected ? 'Choose US shipping or check for an approved pickup location.' : 'Choose shipping or a pickup location.';
        shipping.setCustomValidity(delivery.querySelector(':checked') ? '' : hint);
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
        const reason = files.some(file => file.size > 8 * 1024 * 1024) ? 'Choose photos up to 8 MB each.' :
            files.some(file => !['image/jpeg','image/png','image/webp'].includes(file.type)) ? 'Choose JPG, PNG or WebP photos.' :
            files.length + (merge ? selected.length : 0) + urls() > 6 ? 'Use up to six photos, including links.' : '';
        if (!merge) {
            selected.length = 0;
            if (reason) input.value = '';
        }
        if (!reason) selected.push(...files);
        if (merge) syncInput();
        validateCount();
        render();
        message(reason);
    }
    input.addEventListener('change', add);
    camera.addEventListener('change', add);
    links.addEventListener('input', validateCount);
    validateCount();
    render();
}

document.querySelectorAll('[data-listing-entry]').forEach(attachPhotos);
