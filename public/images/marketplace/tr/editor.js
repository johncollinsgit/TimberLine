(() => {
    const form = document.querySelector('#design');
    const file = form.elements.logo, remove = form.elements.remove_logo;
    const hex = form.elements.color, picker = form.querySelector('[type=color]');
    const label = form.querySelector('[data-file]'), clear = form.querySelector('[data-clear]');
    const image = document.querySelector('[data-logo]'), initial = document.querySelector('[data-initial]');
    const displayName = form.elements.display_name, title = document.querySelector('[data-title]');
    displayName.oninput = () => {
        const name = displayName.value.trim().replace(/\s+/g, ' ') || displayName.placeholder;
        title.textContent = name;
        initial.textContent = Array.from(name)[0]?.toUpperCase() || '';
    };
    displayName.oninput();
    const full = document.querySelector('[data-full-preview]');
    full.hidden = false;
    full.onclick = () => full.setAttribute('aria-expanded', String(full.getAttribute('aria-expanded') !== 'true'));
    const text = form.elements.notice_text, type = form.elements.notice_type;
    const applies = form.elements.notice_for, until = form.elements.notice_until;
    const sample = document.querySelector('[data-sample-notice]');
    function announce() {
        const empty = !text.value.trim();
        form.querySelector('[data-notice-settings]').hidden = empty;
        const cancelled = type.value === 'cancelled';
        const keepClosed = cancelled && form.elements.notice_keep_closed?.value === '1';
        if (applies) applies.required = cancelled && !empty;
        until.required = !empty && !keepClosed;
        until.disabled = empty || keepClosed;
        form.querySelector('[data-notice-expiry]').hidden = keepClosed;
        sample.hidden = empty;
        sample.dataset.kind = type.value;
        sample.querySelector('strong').textContent = type.selectedOptions[0].textContent.trim();
        sample.querySelector('span').textContent = text.value.trim();
        form.querySelector('[data-notice-warning]').textContent = keepClosed
            ? 'Applications and booth changes stay closed until you clear this notice. Manage existing bookings separately.'
            : 'Local market time. A date notice ends when the event ends.';
    }
    if (applies) applies.onchange = () => {
        until.value = applies.selectedOptions[0].dataset.end || until.min;
        announce();
    };
    text.oninput = type.onchange = announce;
    form.querySelector('[data-clear-notice]').onclick = () => { text.value = ''; announce(); text.focus(); };
    announce();
    for (const field of form.querySelectorAll('[data-visit]')) {
        const row = document.querySelector('[data-sample-visit="' + field.dataset.visit + '"]');
        field.oninput = () => {
            const value = field.value.trim() || field.placeholder;
            row.hidden = !value;
            row.querySelector('dd').textContent = value;
        };
        field.oninput();
    }
    form.addEventListener('invalid', event => {
        const box = event.target.closest('details');
        if (box) box.open = true;
    }, true);
    const message = document.querySelector('[data-welcome]');
    const swatches = form.querySelectorAll('[data-swatch]');
    const style = document.querySelector('.example').style;
    const lum = rgb => rgb.reduce((sum, v, i) => {
        const c = v / 255;
        return sum + [0.2126, 0.7152, 0.0722][i] * (c <= 0.04045 ? c/12.92 : ((c + 0.055)/1.055)**2.4);
    }, 0);
    function paint(value) {
        if (!/^#[a-f0-9]{6}$/i.test(value)) return;
        const rgb = value.slice(1).match(/../g).map(v => parseInt(v, 16));
        const tint = rgb.map(v => Math.round(255 * .92 + v * .08));
        let ink = rgb;
        while ((lum(tint) + .05) / (lum(ink) + .05) < 4.5) ink = ink.map(v => Math.floor(v * .9));
        style.setProperty('--brand', value);
        style.setProperty('--ink', 'rgb(' + ink.join(',') + ')');
        style.setProperty('--on-brand', lum(rgb) <= .18 ? '#fff' : '#000');
        style.setProperty('--soft', 'rgb(' + tint.join(',') + ')');
        form.querySelector('.choice-color').style.backgroundColor = value;
        picker.value = value;
        hex.value = value;
        for (const button of swatches) button.setAttribute('aria-pressed', String(button.dataset.swatch === value.toLowerCase()));
        picker.parentElement.classList.toggle('selected', !form.querySelector('[data-swatch][aria-pressed=true]'));
    }
    for (const button of swatches) button.onclick = () => paint(button.dataset.swatch);
    hex.oninput = picker.oninput = e => paint(e.target.value);
    form.elements.about.oninput = () => message.textContent = form.elements.about.value;
    form.elements.about.oninput();
    paint(hex.value);
    let blob;
    const original = image.getAttribute('src');
    const hasLogo = !clear.hidden;
    function preview(src) {
        image.hidden = !src;
        initial.hidden = !!src;
        if (src) image.src = src;
        else image.removeAttribute('src');
    }
    clear.onclick = () => {
        const cancel = !!file.files.length;
        if (blob) URL.revokeObjectURL(blob);
        file.value = '';
        file.setCustomValidity('');
        remove.value = cancel ? '0' : '1';
        clear.hidden = !cancel || !hasLogo;
        clear.textContent = 'Remove';
        preview(cancel ? original : image.dataset.default);
        label.textContent = cancel ? 'PNG, JPG or WebP · Up to 3 MB' : 'The default logo will appear after saving.';
    };
    file.onchange = () => {
        const selected = file.files[0];
        if (blob) URL.revokeObjectURL(blob);
        remove.value = '0';
        clear.hidden = !selected && !hasLogo;
        clear.textContent = selected ? 'Cancel upload' : 'Remove';
        const issue = selected && (!['image/png','image/jpeg','image/webp'].includes(selected.type) || selected.size > 3145728);
        file.setCustomValidity(issue ? 'Choose a PNG, JPG or WebP up to 3 MB.' : '');
        label.textContent = issue ? file.validationMessage : selected?.name || 'PNG, JPG or WebP · Up to 3 MB';
        preview(!issue && selected ? (blob = URL.createObjectURL(selected)) : original);
    };
})();
