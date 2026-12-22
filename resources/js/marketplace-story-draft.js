import {forgetPhoto, keepPhoto, loadPhoto, newPhotoReference, prunePhotos} from './marketplace-story-photo.js';

const prefix = 'mm:story:';
const receipt = document.querySelector('[data-story-receipt]');
if (receipt) {
    try {
        for (const name of Object.keys(sessionStorage).filter(key => key.startsWith(prefix))) {
            const draft = JSON.parse(sessionStorage.getItem(name));
            if (draft?.key !== receipt.dataset.storyReceipt) continue;
            sessionStorage.removeItem(name);
            forgetPhoto(draft.photoRef);
        }
    } catch { /* The post is already saved. */ }
}

const form = document.querySelector('[data-studio-post]');
if (form) watchDraft(form);

function watchDraft(form) {
    const input = name => form.elements.namedItem(name);
    const {body, photo, alt} = form.elements;
    const keptPhoto = form.querySelector('[data-kept-photo]');
    const remove = form.querySelector('[data-remove-photo]');
    const skip = form.querySelector('[data-skip-photo]');
    const expected = input('photo_expected');
    const createShort = form.querySelector('.studio-tools a');
    const recapPicker = form.querySelector('[data-recap-picker]');
    const recapOptions = [...form.querySelectorAll('[data-recap-maker]')];
    const selectedMakers = () => recapOptions.filter(option => option.checked).map(option => option.value);
    const image = form.querySelector('[data-photo-preview]');
    const resume = form.querySelector('[data-resume]');
    const scope = input('draft_scope').value;
    const storageKey = prefix + scope;
    const names = ['story_format', 'heading', 'body', 'market', 'product', 'video_ref', 'vendor', 'alt'];
    let missingLinks = recapPicker?.hasAttribute('data-missing-makers') ?? false;
    const unavailable = {
        product: 'Product unavailable. Choose another or post without it.',
        video_ref: 'Video unavailable. Choose another or post without it.',
    };
    const missingChoices = new Set();
    let restoringPhoto = false;
    let photoRef;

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
        if (file) expected.value = '1';
        const recovering = !file && expected.value === '1';
        photo.required = recovering;
        photo.setAttribute('aria-describedby', recovering ? 'draft-status photo-rules' : 'photo-rules');
        skip.hidden = !recovering || restoringPhoto;
        if (createShort) createShort.hidden = recovering;
        if (image.src) URL.revokeObjectURL(image.src);
        image.removeAttribute('src');
        image.hidden = remove.hidden = form.querySelector('[data-photo-fields]').hidden = !file;
        alt.disabled = !file;
        alt.required = Boolean(file);
        form.querySelector('[data-pick-label]').textContent = file ? 'Change photo' : recovering && !restoringPhoto ? 'Reattach' : 'Add photo';
        photo.setCustomValidity(
            restoringPhoto ? 'Wait for your draft photo to reopen.' :
            recovering ? 'Reattach your photo or choose Skip photo.' :
            file && file.size > 4 * 1024 * 1024 ? 'Choose a photo up to 4 MB.' : '',
        );
        if (file) image.src = URL.createObjectURL(file);
        format();
    }

    function save() {
        if (!input('story_format')) return false;
        try {
            const values = Object.fromEntries(names.filter(input).map(name => [name, input(name).value]));
            const makers = selectedMakers();
            if (makers.length) values.vendors = makers;
            const hadPhoto = expected?.value === '1' || Boolean(photo?.files.length);
            if (!Object.entries(values).some(([name, value]) => name !== 'story_format' && value) && !hadPhoto) {
                sessionStorage.removeItem(storageKey);
                return true;
            }
            sessionStorage.setItem(storageKey, JSON.stringify({
                values, key: input('request_key').value, hadPhoto, photoRef, time: Date.now(),
            }));
            return true;
        } catch { return false; }
    }

    function showRecovery(message = '') {
        const missingPhoto = expected?.value === '1' && !photo.files.length && !restoringPhoto;
        resume.textContent = [missingPhoto ? 'Your draft is missing its photo.' : message,
            missingLinks ? 'Check your links and post type.' : '',
            ...Array.from(missingChoices, name => unavailable[name])].filter(Boolean).join(' ');
        resume.hidden = !resume.textContent;
    }

    function recoverFields() {
        try {
            const draft = JSON.parse(sessionStorage.getItem(storageKey));
            if (draft && Date.now() - draft.time > 86400000) {
                sessionStorage.removeItem(storageKey);
                forgetPhoto(draft.photoRef);
                return false;
            }
            if (form.hasAttribute('data-retry')) {
                if (expected?.value === '1' && draft?.key === input('request_key').value) photoRef = draft.photoRef;
                return false;
            }
            if (!draft || !input('story_format')) return false;
            for (const name of names) {
                if (name === 'vendor' && recapPicker && draft.values.story_format === 'recap') continue;
                const value = draft.values[name];
                if (typeof value !== 'string') continue;
                const field = input(name);
                if (!field || (field.type === 'hidden' && field.value !== value) ||
                    (field.options && !Array.from(field.options).some(option => option.value === value))) {
                    if (Object.hasOwn(unavailable, name)) {
                        if (value) missingChoices.add(name);
                    } else {
                        missingLinks = true;
                    }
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
            if (expected && draft.hadPhoto) {
                expected.value = '1';
                photoRef = draft.photoRef;
            }
            return true;
        } catch { return false; }
    }

    async function restorePhoto(reference) {
        restoringPhoto = true;
        preview();
        showRecovery('Restoring photo…');
        try {
            const file = await loadPhoto(scope, reference);
            if (photoRef !== reference) return;
            if (!file) throw new Error('No stored photo');
            const transfer = new DataTransfer();
            transfer.items.add(file);
            photo.files = transfer.files;
        } catch {
            if (photoRef !== reference) return;
            photoRef = undefined;
            forgetPhoto(reference);
            save();
        }
        restoringPhoto = false;
        preview();
        showRecovery('Draft restored.');
    }

    async function selectedPhoto() {
        const file = photo.files[0];
        const previous = photoRef;
        restoringPhoto = false;
        photoRef = undefined;
        forgetPhoto(previous);
        preview();
        showRecovery();
        if (!file || file.size > 4 * 1024 * 1024) {
            save();
            return;
        }

        let reference;
        try {
            reference = newPhotoReference();
            photoRef = reference;
            if (!save()) throw new Error('Tab storage unavailable');
            showRecovery('Saving draft photo…');
            await keepPhoto(scope, reference, file);
            if (photoRef === reference) showRecovery('Photo kept in this tab.');
            else forgetPhoto(reference);
        } catch {
            if (photoRef !== reference) return;
            photoRef = undefined;
            save();
            showRecovery('Keep this page open to send your photo.');
        }
    }

    function clearPhoto() {
        forgetPhoto(photoRef);
        photoRef = undefined;
        restoringPhoto = false;
        photo.value = alt.value = '';
        expected.value = '0';
        preview();
        showRecovery();
        save();
        photo.focus();
    }

    const restored = recoverFields();
    const original = form.querySelector('[data-original]');
    if (original) {
        original.hidden = !body.value;
        form.addEventListener('submit', event => event.preventDefault());
        return;
    }
    if (photo) {
        prunePhotos();
        if (photo.files.length) selectedPhoto();
        else if (photoRef) restorePhoto(photoRef);
        else {
            preview();
            showRecovery(restored ? 'Draft restored.' : '');
        }
    } else {
        format();
        showRecovery(restored ? 'Draft restored.' : '');
    }
    const changed = event => {
        if (event.target === photo) return;
        if (missingChoices.delete(event.target.name)) showRecovery();
        format();
        save();
    };
    form.addEventListener('input', changed);
    form.addEventListener('change', changed);
    photo?.addEventListener('change', selectedPhoto);
    remove?.addEventListener('click', clearPhoto);
    skip?.addEventListener('click', clearPhoto);
    form.addEventListener('submit', save);
}
