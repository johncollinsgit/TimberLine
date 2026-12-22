<script>
(() => {
    const form = document.querySelector('[data-studio-post]');
    if (!form) return;
    const fields = form.elements;
    const input = name => fields.namedItem(name);
    const {body, photo, alt} = fields;
    const keptPhoto = form.querySelector('[data-kept-photo]');
    const remove = form.querySelector('[data-remove-photo]');
    const skip = form.querySelector('[data-skip-photo]');
    const expected = input('photo_expected');
    const createShort = form.querySelector('.studio-tools a');
    const recapPicker = form.querySelector('[data-recap-picker]');
    const recapOptions = [...form.querySelectorAll('[data-recap-maker]')];
    const selectedMakers = () => recapOptions.filter(option => option.checked).map(option => option.value);
    let missingLinks = recapPicker?.hasAttribute('data-missing-makers') ?? false;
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
        if (recapPicker) {
            const count = selectedMakers().length;
            recapPicker.querySelector('[data-recap-count]').textContent = count ? count + ' selected' : 'Optional';
            for (const option of recapOptions) option.disabled = !option.checked && count >= Number(recapPicker.dataset.recapPicker);
        }
        body.rows = journal ? 7 : 3;
        body.maxLength = journal ? 12000 : 3000;
        body.required = journal || (!keptPhoto && !photo?.files.length);
        body.setCustomValidity(body.value.length > body.maxLength ? 'Shorten your post to 3,000 characters or choose Studio journal.' : '');
        const label = form.querySelector('[data-market-label]');
        if (label) {
            const details = input('market').selectedOptions[0]?.dataset.label || '';
            label.textContent = details.replace(/ · (?=\d{1,2}:)/, ' at\u00a0').replaceAll(' · ', '\u00a0· ');
        }
    }

    function preview() {
        if (!photo) return format();
        const file = photo.files[0];
        const recovering = !file && expected.value === '1';
        if (file) expected.value = '1';
        photo.required = recovering;
        photo.setAttribute('aria-describedby', recovering ? 'draft-status photo-rules' : 'photo-rules');
        skip.hidden = !recovering;
        if (createShort) createShort.hidden = recovering;
        if (image.src) URL.revokeObjectURL(image.src);
        image.removeAttribute('src');
        image.hidden = remove.hidden = form.querySelector('[data-photo-fields]').hidden = !file;
        alt.disabled = !file;
        alt.required = Boolean(file);
        form.querySelector('[data-pick-label]').textContent = file ? 'Change photo' : recovering ? 'Reattach' : 'Add photo';
        photo.setCustomValidity(recovering ? 'Reattach your photo or choose Skip photo.' : file && file.size > 4 * 1024 * 1024 ? 'Choose a photo up to 4 MB.' : '');
        if (file) image.src = URL.createObjectURL(file);
        format();
    }

    // Keep one text draft in this tab. Never store an image, file name, CSRF token or contact details from the account.
    function save() {
        if (!input('story_format')) return;
        try {
            const values = Object.fromEntries(names.filter(input).map(name => [name, input(name).value]));
            const makers = selectedMakers();
            if (makers.length) values.vendors = makers;
            const hadPhoto = expected?.value === '1' || Boolean(photo?.files.length);
            if (!Object.entries(values).some(([name, value]) => name !== 'story_format' && value) && !hadPhoto) {
                sessionStorage.removeItem(storageKey);
                return;
            }
            sessionStorage.setItem(storageKey, JSON.stringify({
                values, key: input('request_key').value, hadPhoto, time: Date.now(),
            }));
        } catch {}
    }

    function showRecovery(restored = false) {
        const missingPhoto = expected?.value === '1' && !photo.files.length;
        const message = missingPhoto ? 'Your draft is missing its photo.' : restored ? 'Draft restored.' : '';
        notice([message, missingLinks ? 'Check your links and post type.' : ''].filter(Boolean).join(' '));
    }

    function restore() {
        if (form.hasAttribute('data-retry')) {
            if (alt?.value) expected.value = '1';
            showRecovery();
            return;
        }
        if (!input('story_format')) return;
        try {
            const draft = JSON.parse(sessionStorage.getItem(storageKey));
            if (!draft) return;
            if (Date.now() - draft.time > 86400000) {
                sessionStorage.removeItem(storageKey);
                return;
            }
            for (const name of names) {
                if (name === 'vendor' && recapPicker && draft.values.story_format === 'recap') continue;
                const value = draft.values[name];
                if (typeof value !== 'string') continue;
                const field = input(name);
                if (!field || (field.type === 'hidden' && field.value !== value) ||
                    (field.options && !Array.from(field.options).some(o => o.value === value))) {
                    missingLinks = true;
                    continue;
                }
                field.value = value;
                if (field.value !== value) missingLinks = true;
            }
            if (draft.values.story_format === 'recap') {
                const selected = Array.isArray(draft.values.vendors) ? draft.values.vendors :
                    [draft.values.vendor].filter(Boolean);
                for (const option of recapOptions) option.checked = selected.includes(option.value);
                missingLinks ||= selectedMakers().length !== selected.length;
            }
            input('request_key').value = draft.key;
            if (expected && draft.hadPhoto) expected.value = '1';
            showRecovery(true);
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
    photo?.addEventListener('change', () => { preview(); showRecovery(); });
    function clearPhoto() {
        photo.value = alt.value = '';
        expected.value = '0';
        preview();
        showRecovery();
        save();
        photo.focus();
    }
    remove?.addEventListener('click', clearPhoto);
    skip?.addEventListener('click', clearPhoto);
    form.addEventListener('submit', save);
})();
</script>
