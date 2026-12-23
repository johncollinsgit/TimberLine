export function mountVideoStudio(form) {
    const find = selector => form.querySelector(selector);
    const steps = [...form.querySelectorAll('[data-step]')];
    if (!steps.length) return;
    const fields = form.elements;
    const panes = [...form.querySelectorAll('[data-pane]')];
    const next = find('[data-next-step]');
    const previous = find('[data-prev-step]');
    const warning = find('[data-studio-warning]');
    const preview = find('[data-source-preview]');
    const source = fields.source;
    const screen = find('[data-screen]');
    const cover = find('[data-cover-preview]');
    const frame = find('[data-frame]');
    const remove = find('[data-remove-cover]');
    const coverNote = find('[data-cover-note]');
    const chapter = find('[data-chapter]');
    const time = seconds => Math.floor(seconds / 60) + ':' + String(Math.floor(seconds % 60)).padStart(2, '0');
    let current = 0;
    let autoTitle;
    let coverUrl;
    let converting = false;
    let generation = 0;

    function warn(message = '') {
        warning.textContent = message;
        warning.hidden = !message;
    }
    function change(index, move = true) {
        current = index;
        steps.forEach((button, i) => {
            panes[i].hidden = i !== index;
            if (i === index) button.setAttribute('aria-current', 'step');
            else button.removeAttribute('aria-current');
        });
        previous.hidden = current === 0;
        next.hidden = current === steps.length - 1;
        find('[data-release]').hidden = !next.hidden;
        refresh();
        if (move) {
            steps[index].focus({preventScroll: true});
            // Keep the new panel still while the maker taps its first control.
            find('.studio-steps').scrollIntoView({block: 'start', behavior: 'instant'});
        }
    }
    function refresh() {
        const selected = source.files[0];
        const duration = Number.isFinite(preview.duration) ? preview.duration : null;
        const schedule = fields.timing.value === 'schedule';
        const title = fields.title.value.trim();
        const validTrim = (!fields.trim_end.value || Number(fields.trim_end.value) > Number(fields.trim_start.value))
            && (!duration || (Number(fields.trim_start.value) < duration && Number(fields.trim_end.value) <= Math.ceil(duration)));
        find('[data-preview-title]').textContent = title || 'Video preview';
        if (selected || duration) find('[data-file-label]').textContent = [
            duration ? time(duration) : '', selected ? (selected.size / 1048576).toFixed(1) + ' MB' : '',
            fields.format.value === 'short' ? 'Short' : 'Long video',
        ].filter(Boolean).join(' · ');
        find('[data-publish-date]').hidden = !schedule;
        const publish = find('[data-publish]');
        if (publish) publish.textContent = schedule ? 'Schedule' : 'Publish now';
        fields.comments.disabled = fields.children.checked || fields.visibility.value === 'unlisted';
        const checks = [
            [!!selected || form.dataset.hasSource === '1' || fields.source_upload_id.value, 'Source attached', 'Attach your video'],
            [!!title, 'Title ready', 'Add a title'],
            [validTrim, 'Trim times in order', 'Check the start and end times'],
            [!!fields.captions.value.trim(), 'Captions added', 'Captions optional'],
            [!!fields.description.value.trim(), 'Description added', 'Description optional'],
        ];
        find('[data-checks]').replaceChildren(...checks.map(([ok, ready, missing]) => {
            const row = document.createElement('li');
            row.classList.toggle('complete', Boolean(ok));
            row.textContent = ok ? ready : missing;
            return row;
        }));
        const lines = fields.description.value.split('\n').filter(line => /^\d{1,3}:\d\d(?:\:\d\d)?\s+./.test(line));
        find('[data-chapter-list]').replaceChildren(...lines.map(line => {
            const p = document.createElement('small');
            p.textContent = line;
            return p;
        }));
    }
    find('.studio-steps').hidden = false;
    steps.forEach((button, index) => button.addEventListener('click', () => change(index)));
    next.addEventListener('click', () => change(current + 1));
    previous.addEventListener('click', () => change(current - 1));
    form.addEventListener('input', refresh);
    form.addEventListener('change', refresh);
    form.addEventListener('invalid', event => {
        if (event.target === source) change(0);
        const pane = event.target.closest('[data-pane]');
        if (pane && pane.hidden) change(panes.indexOf(pane));
        const section = event.target.closest('details');
        if (section) section.open = true;
    }, true);
    form.addEventListener('submit', event => {
        if (converting) {
            event.preventDefault();
            warn('Wait for the thumbnail preview to finish.');
        } else if (event.submitter?.value !== 'draft' && !source.files.length && !fields.source_upload_id.value && form.dataset.hasSource !== '1') {
            event.preventDefault();
            change(0);
            warn('Attach the original video before sending this draft.');
            source.focus();
        } else if (event.submitter?.value !== 'draft' && fields.rights && !fields.rights.checked) {
            event.preventDefault();
            change(2);
            fields.rights.focus();
            warn('Confirm that you can publish the footage, artwork and music.');
        } else if (event.submitter?.value !== 'draft' && fields.timing.value === 'schedule' && !fields.publish_at.value) {
            event.preventDefault();
            change(3);
            fields.publish_at.focus();
            warn('Choose a date and time for release.');
        } else {
            warn();
        }
    }, true);

    source.addEventListener('change', () => {
        const selected = source.files[0];
        if (!selected) return;
        warn();
        // Let imports set their verified title first.
        queueMicrotask(() => {
            if (!fields.title.value.trim() || fields.title.value === autoTitle) {
                autoTitle = selected.name.replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ').trim().slice(0, 160);
                fields.title.value = autoTitle;
                fields.title.dispatchEvent(new Event('input', {bubbles: true}));
            }
            refresh();
        });
    });
    preview.addEventListener('loadedmetadata', refresh);
    preview.addEventListener('loadeddata', () => { frame.hidden = !window.DataTransfer; });
    preview.addEventListener('emptied', () => { frame.hidden = true; });
    preview.addEventListener('error', () => warn('This browser can’t preview the source. Check that it plays on your device before submitting.'));
    for (const button of form.querySelectorAll('[data-trim]')) button.addEventListener('click', refresh);
    if (window.DataTransfer) {
        screen.addEventListener('dragover', event => { event.preventDefault(); screen.classList.add('is-over'); });
        screen.addEventListener('dragleave', () => screen.classList.remove('is-over'));
        screen.addEventListener('drop', event => {
            event.preventDefault();
            screen.classList.remove('is-over');
            if (source.disabled) return;
            const files = event.dataTransfer.files;
            if (files.length !== 1 || !/\.(mov|mp4|webm)$/i.test(files[0].name)) {
                warn('Drop one MP4, MOV or WebM video.');
                return;
            }
            source.files = files;
            source.dispatchEvent(new Event('change', {bubbles:true}));
        });
    }
    chapter.hidden = false;
    chapter.querySelector('button').addEventListener('click', () => {
        const input = chapter.querySelector('input');
        const name = input.value.trim();
        if (!name) return input.focus();
        const at = Math.max(0, preview.currentTime - Number(fields.trim_start.value));
        const value = (fields.description.value.trimEnd() + '\n' + time(at) + ' ' + name).trim();
        if (value.length > 5000) return warn('Shorten the description before adding another chapter.');
        fields.description.value = value;
        input.value = '';
        fields.description.dispatchEvent(new Event('input', {bubbles: true}));
    });
    if (fields.remove_cover.value === '1') cover.hidden = true;
    remove.hidden = cover.hidden;
    function clearCover() {
        generation++;
        converting = false;
        if (coverUrl) URL.revokeObjectURL(coverUrl);
        cover.hidden = remove.hidden = true;
        cover.removeAttribute('src');
        fields.cover.value = '';
        fields.remove_cover.value = '1';
        coverNote.textContent = 'An automatic frame will be used.';
        fields.cover.dispatchEvent(new Event('change', {bubbles: true}));
    }
    remove.addEventListener('click', clearCover);
    async function thumbnail(file) {
        const version = ++generation;
        converting = true;
        coverNote.textContent = 'Preparing image…';
        let image = preview;
        try {
            if (file) {
                if (!['image/png','image/jpeg','image/webp'].includes(file.type) || file.size > 12 * 1048576) throw Error();
                image = await createImageBitmap(file);
            }
            const w = file ? image.width : preview.videoWidth;
            const h = file ? image.height : preview.videoHeight;
            const scale = Math.min(1, 1280 / Math.max(w, h));
            const canvas = document.createElement('canvas');
            canvas.width = Math.round(w * scale);
            canvas.height = Math.round(h * scale);
            if (canvas.width < 120 || canvas.height < 90) throw Error();
            canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);
            const jpeg = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', .84));
            if (version !== generation) return;
            if (!jpeg || jpeg.size > 750 * 1024) throw Error();
            const files = new DataTransfer();
            files.items.add(new File([jpeg], 'thumbnail.jpg', {type:'image/jpeg'}));
            fields.cover.files = files.files;
            fields.remove_cover.value = '0';
            if (coverUrl) URL.revokeObjectURL(coverUrl);
            cover.src = coverUrl = URL.createObjectURL(jpeg);
            cover.hidden = remove.hidden = false;
            coverNote.textContent = file ? 'Custom thumbnail' : 'Frame at ' + time(preview.currentTime);
        } catch {
            if (version !== generation) return;
            fields.cover.value = '';
            cover.hidden = true;
            coverNote.textContent = 'Couldn’t use this image. Choose another JPG, PNG or WebP.';
        } finally {
            if (file && image !== preview) image.close();
            if (version === generation) converting = false;
        }
    }
    frame.addEventListener('click', () => thumbnail(null));
    fields.cover.addEventListener('change', () => {
        if (fields.cover.files[0]) thumbnail(fields.cover.files[0]);
    });
    change(0, false);
}
