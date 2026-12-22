<script>
(() => {
    const form = document.querySelector('[data-studio-post]');
    if (!form) return;
    const fields = form.elements;
    const input = name => fields.namedItem(name);
    const {body, photo, alt} = fields;
    const keptPhoto = form.querySelector('[data-kept-photo]');
    const remove = form.querySelector('[data-remove-photo]');
    const image = form.querySelector('[data-photo-preview]');
    const resume = form.querySelector('[data-resume]');
    const storageKey = 'mm:story:' + input('draft_scope').value;
    const names = ['story_format', 'heading', 'body', 'market', 'product', 'vendor'];
    const notice = text => {
        resume.textContent = text;
        resume.hidden = !text;
    };

    function format() {
        const kind = input('story_format')?.value;
        const journal = kind === 'journal';
        if (input('heading')) {
            form.querySelector('[data-heading]').hidden = input('heading').disabled = !journal;
            input('heading').required = journal;
        }
        if (input('vendor')) input('vendor').required = kind === 'introduction';
        body.rows = journal ? 7 : 3;
        body.maxLength = journal ? 12000 : 3000;
        body.required = journal || (!keptPhoto && !photo?.files.length);
        body.setCustomValidity(body.value.length > body.maxLength ? 'Shorten your post to 3,000 characters or choose Studio journal.' : '');
        const label = form.querySelector('[data-market-label]');
        if (label) label.textContent = input('market').selectedOptions[0]?.dataset.label || '';
    }

    function preview() {
        if (!photo) return format();
        const file = photo.files[0];
        if (image.src) URL.revokeObjectURL(image.src);
        image.removeAttribute('src');
        image.hidden = remove.hidden = form.querySelector('[data-photo-fields]').hidden = !file;
        alt.disabled = !file;
        alt.required = Boolean(file);
        form.querySelector('[data-pick-label]').textContent = file ? 'Change photo' : 'Add photo';
        photo.setCustomValidity(file && file.size > 4 * 1024 * 1024 ? 'Choose a photo up to 4 MB.' : '');
        if (file) image.src = URL.createObjectURL(file);
        format();
    }

    // Keep one text draft in this tab. Never store an image, file name, CSRF token or contact details from the account.
    function save() {
        if (!input('story_format')) return;
        try {
            const values = Object.fromEntries(names.filter(input).map(name => [name, input(name).value]));
            if (!Object.values(values).some(v => v && v !== values.story_format) && !photo?.files.length) {
                sessionStorage.removeItem(storageKey);
                return;
            }
            sessionStorage.setItem(storageKey, JSON.stringify({
                values, key: input('request_key').value, hadPhoto: !!photo?.files.length, time: Date.now(),
            }));
        } catch {}
    }

    function restore() {
        if (!input('story_format') || form.hasAttribute('data-retry')) {
            if (alt?.value) notice('Choose your photo again before sending.');
            return;
        }
        try {
            const draft = JSON.parse(sessionStorage.getItem(storageKey));
            if (!draft) return;
            if (Date.now() - draft.time > 86400000) {
                sessionStorage.removeItem(storageKey);
                return;
            }
            let missing = false;
            for (const name of names) {
                const value = draft.values[name];
                if (typeof value !== 'string') continue;
                const field = input(name);
                if (!field || (field.type === 'hidden' && field.value !== value) ||
                    (field.options && !Array.from(field.options).some(o => o.value === value))) {
                    missing = true;
                    continue;
                }
                field.value = value;
                if (field.value !== value) missing = true;
            }
            input('request_key').value = draft.key;
            notice('Draft restored.' + (draft.hadPhoto ? ' Choose your photo again.' : '') + (missing ? ' Check your links and post type.' : ''));
        } catch {}
    }

    restore();
    const original = form.querySelector('[data-original]');
    if (original) {
        original.hidden = !body.value;
        notice('');
        form.addEventListener('submit', event => event.preventDefault());
        return;
    }
    preview();
    form.addEventListener('input', () => { format(); save(); });
    form.addEventListener('change', () => { format(); save(); });
    photo?.addEventListener('change', () => { preview(); notice(''); });
    remove?.addEventListener('click', () => {
        photo.value = alt.value = '';
        preview();
        save();
        photo.focus();
    });
    form.addEventListener('submit', save);
})();
</script>
