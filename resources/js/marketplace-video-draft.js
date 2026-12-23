const prefix = 'mm:video-draft:';
const lifetime = 24 * 60 * 60 * 1000;
const names = new Set([
    'title', 'description', 'format', 'theme', 'market_id', 'playlist', 'keywords', 'language',
    'recorded_on', 'location', 'trim_start', 'trim_end', 'captions', 'related', 'children',
    'comments', 'paid', 'altered', 'visibility', 'timing', 'publish_at', 'remove_cover',
]);
const productField = /^tags\[(\d{1,2})\]\[(?:key|start|end)\]$/;

export function mountVideoDraft(form, addTagRow) {
    const key = prefix + form.dataset.draftScope;
    const fields = form.elements;
    const panel = form.querySelector('[data-draft-resume]');
    const notice = panel.querySelector('[role="status"]');
    const keep = panel.querySelector('[data-keep-video]');
    const skipThumbnail = panel.querySelector('[data-keep-thumbnail]');
    const sourceTitle = form.querySelector('[data-source-title]');
    const defaultSourceTitle = sourceTitle.textContent;
    const controls = () => [...fields].filter(field => names.has(field.name) || productField.test(field.name));
    let restored = false;
    let missingChoice = false;
    let hadSource = Boolean(fields.source.files.length);
    let hadCover = Boolean(fields.cover.files.length);
    let upload;

    function display() {
        const sourceMissing = hadSource && !fields.source.files.length && !fields.source_upload_id.value;
        const coverMissing = hadCover && !fields.cover.files.length;
        form.toggleAttribute('data-needs-source', sourceMissing);
        sourceTitle.textContent = sourceMissing ? 'Reselect video' : defaultSourceTitle;
        keep.hidden = !sourceMissing || !form.dataset.videoId;
        skipThumbnail.hidden = !coverMissing;
        notice.textContent = [
            restored ? 'Draft details restored.' : '',
            sourceMissing ? 'Select the same video to continue.' : '',
            coverMissing ? 'Reattach or skip the new thumbnail.' : '',
            missingChoice ? 'Review your product and event selections.' : '',
        ].filter(Boolean).join(' ');
        panel.hidden = !notice.textContent;
        return {sourceMissing, coverMissing};
    }

    function save() {
        try {
            const values = Object.fromEntries(controls()
                .filter(field => field.type !== 'radio' || field.checked)
                .map(field => [field.name, field.type === 'checkbox' ? field.checked : field.value]));
            sessionStorage.setItem(key, JSON.stringify({time: Date.now(), values, hadSource, hadCover, upload}));
        } catch { /* Video editing and upload still work when storage is unavailable. */ }
    }

    try {
        if (form.dataset.draftSaved) sessionStorage.removeItem(prefix + form.dataset.draftSaved);
        const draft = JSON.parse(sessionStorage.getItem(key));
        if (draft && Date.now() - draft.time <= lifetime) {
            hadSource ||= draft.hadSource === true;
            hadCover ||= draft.hadCover === true;
            upload = draft.upload;
            if (!form.hasAttribute('data-draft-validation')) {
                const keys = Object.keys(draft.values);
                const tagCount = Math.min(12, Math.max(0, ...keys.map(name => Number(name.match(productField)?.[1] ?? -1) + 1)));
                const list = form.querySelector('[data-tag-list]');
                while (list.children.length < tagCount) addTagRow();
                for (const field of controls()) {
                    const value = draft.values[field.name];
                    if (field.type === 'checkbox') {
                        if (typeof value === 'boolean') field.checked = value;
                    } else if (typeof value === 'string') {
                        if (field.type === 'radio') field.checked = field.value === value;
                        else if (!field.options || [...field.options].some(option => option.value === value)) field.value = value;
                        else missingChoice = true;
                    }
                }
                restored = true;
            }
        } else if (draft) {
            sessionStorage.removeItem(key);
        }
    } catch { /* A tab can lose its saved details without affecting a server draft. */ }

    fields.source.addEventListener('change', () => {
        hadSource = Boolean(fields.source.files.length);
        display();
        save();
    });
    fields.cover.addEventListener('change', () => {
        hadCover = Boolean(fields.cover.files.length);
        display();
        save();
    });
    form.addEventListener('input', save);
    form.addEventListener('change', save);
    keep.addEventListener('click', () => {
        hadSource = false;
        upload = null;
        display();
        save();
    });
    skipThumbnail.addEventListener('click', () => {
        hadCover = false;
        display();
        save();
    });
    form.addEventListener('submit', event => {
        const {sourceMissing, coverMissing} = display();
        if (sourceMissing || coverMissing) {
            event.preventDefault();
            if (sourceMissing) {
                form.querySelector('[data-step="0"]').click();
                fields.source.focus();
            } else {
                skipThumbnail.focus();
            }
        }
        save();
    }, true);
    display();

    return {
        savedUploadToken() {
            return upload?.token;
        },
        takeUpload(fingerprint, legacyKey) {
            if (upload?.fingerprint === fingerprint) return upload.token;
            try {
                const legacy = sessionStorage.getItem(legacyKey);
                if (legacy) sessionStorage.removeItem(legacyKey);
                return legacy;
            } catch { return null; }
        },
        rememberUpload(fingerprint, token) {
            upload = token ? {fingerprint, token} : null;
            save();
        },
    };
}
