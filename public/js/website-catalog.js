window.addCatalogOptions = data => {
    const values = text => [...new Set(text.split(',').map(v => v.trim()).filter(Boolean))];
    const sizes = values(data.sizes), colors = values(data.finishes);
    if (!sizes.length && !colors.length) {
        data.notice = 'Add at least one option first.';
        return;
    }
    if (Math.max(1, sizes.length) * Math.max(1, colors.length) > 100) {
        data.notice = 'Choose up to 100 combinations.';
        return;
    }
    const rows = data.variants;
    const names = (sizes.length ? sizes : ['']).flatMap(s => (colors.length ? colors : [''])
        .map(c => [s, c].filter(Boolean).join(' / ')))
        .filter(title => !rows.some(row => row.title.toLowerCase() === title.toLowerCase()));
    const replaceDefault = rows.length === 1 && rows[0].title === 'Default' && !rows[0].id;
    if (rows.length + names.length - Number(replaceDefault) > 100) {
        data.notice = 'Your product can have up to 100 options.';
        return;
    }
    const count = names.length;
    if (replaceDefault && count) rows[0].title = names.shift();
    for (const title of names) rows.push({...rows[0], title, id: null, sku: '', inventory_quantity: 0});
    data.expanded = true;
    data.notice = count ? count + ' options created. Review before saving.' : 'Those options already exist.';
};

// Editor recovery is limited to this user's tab and exact catalog revision.
// No write, account upgrade or activation happens until the owner presses Save.
(() => {
    const form = document.querySelector('form[data-catalog-key]');
    if (!form || form.dataset.recoveryBound) return;
    form.dataset.recoveryBound = 'true';
    const prefix = 'everbranch.catalog.' + form.dataset.catalogKey + '.';
    const key = prefix + form.dataset.record;
    const status = form.querySelector('[data-catalog-status]');
    const recovery = form.querySelector('[data-catalog-recovery]');
    const revision = form.elements.namedItem('revision').value;
    let previous;
    try {
        if (form.dataset.saved) sessionStorage.removeItem(prefix + form.dataset.saved);
        previous = JSON.parse(sessionStorage.getItem(key) || 'null');
    } catch (_) {}
    const alpine = () => window.Alpine?.$data(form);
    const readPhotos = () => Array.from(form.querySelectorAll('[data-website-photo-field] input[type=hidden]'))
        .filter(el => el.name !== 'image_alt' && el.value).map(el => ({
            url: el.value, alt: form.querySelector('[name=image_alt]')?.value || ''
        }));
    let dirty = false;
    const save = () => {
        if (!dirty || !alpine()) return;
        const values = {};
        for (const [name, value] of new FormData(form)) {
            if (typeof value !== 'string' || name.startsWith('_') || name.startsWith('variants[')
                || ['revision', 'variants_json', 'status', 'image_alt', 'retained_media[]', 'image_url'].includes(name)) continue;
            (values[name] ||= []).push(value);
        }
        try {
            sessionStorage.setItem(key, JSON.stringify({ revision, values, photos: readPhotos(), variants: alpine().variants, selected: alpine().selected }));
            status.textContent = form.querySelector('input[name="images[]"]')?.files?.length
                ? 'Text saved in this tab. Save the product to keep selected files.'
                : 'Changes saved in this tab. Save to update your catalog.';
        } catch (_) { status.textContent = 'Recovery unavailable. Save before leaving.'; }
    };
    const changed = () => { dirty = true; window.clearTimeout(form.draftTimer); form.draftTimer = setTimeout(save, 350); };
    form.addEventListener('input', changed);
    form.addEventListener('change', changed);
    form.addEventListener('catalog-change', changed);
    form.addEventListener('click', e => { if (e.target.closest('[data-catalog-change]')) changed(); });
    if (previous && previous.revision === revision) {
        recovery.hidden = false;
        recovery.querySelector('[data-restore]').addEventListener('click', () => {
            const data = alpine();
            if (!data) return;
            if (previous.variants) data.variants = previous.variants;
            if (previous.selected) data.selected = previous.selected;
            for (const el of Array.from(form.elements)) {
                if (!el.name || el.type === 'hidden' || el.type === 'file' || el.name.startsWith('variants[')) continue;
                const values = previous.values[el.name] || [];
                if (el.type === 'checkbox') el.checked = values.includes(el.value);
                else if (values.length) el.value = values[values.length - 1];
                else continue;
                el.dispatchEvent(new Event('input', {bubbles: true}));
                el.dispatchEvent(new Event('change', {bubbles: true}));
            }
            if (previous.photos) form.dispatchEvent(new CustomEvent('catalog-restore-photos', {detail: previous.photos}));
            recovery.hidden = true;
            status.textContent = 'Draft recovered. Check photos and status before saving.';
        });
        recovery.querySelector('[data-discard]').addEventListener('click', () => {
            try { sessionStorage.removeItem(key); } catch (_) {}
            recovery.hidden = true;
        });
    } else if (previous) {
        status.textContent = 'This record changed elsewhere. Your older tab draft has not been applied.';
    }
    window.addEventListener('pagehide', save, {once: true});
    form.addEventListener('submit', () => {
        save();
        // A single JSON field avoids PHP truncating large option sets at max_input_vars.
        const rows = alpine()?.variants;
        if (rows) {
            form.elements.namedItem('variants_json').value = JSON.stringify(rows);
            form.querySelectorAll('[name^="variants["]').forEach(el => el.removeAttribute('name'));
        }
    });
    form.addEventListener('dragover', event => {
        if (event.target.closest('[data-catalog-drop]')) event.preventDefault();
    });
    form.addEventListener('drop', event => {
        const zone = event.target.closest('[data-catalog-drop]');
        if (!zone) return;
        event.preventDefault();
        const input = (event.target.closest('.eb-photo-field__row') || zone).querySelector('input[type=file]');
        const files = event.dataTransfer.files;
        if (!input || input.disabled || !files.length) return;
        if (!input.multiple && files.length > 1) {
            status.textContent = 'Drop one image on each photo slot.';
            return;
        }
        input.files = files;
        input.dispatchEvent(new Event('change', {bubbles: true}));
    });
})();
