import './marketplace-story-discussion.js';
import './marketplace-story-finds.js';
import '../css/marketplace-story-finds.css';

// The same native form works without JS, including validation redirects and the
// existing #personal-post deep link. Keep its draft in place when dismissed.
const compose = document.querySelector('[data-community-stream] .story-compose');
const editor = document.querySelector('dialog.story-editor');
if (compose && editor?.showModal) {
    const trigger = compose.querySelector('summary');
    const writing = compose.querySelector('.story-writing');
    const identity = writing.querySelector('.story-identities');
    const personal = writing.querySelector('#personal-post');
    const show = () => {
        compose.open = false;
        if (personal && !identity?.open) personal.open = true;
        editor.showModal();
    };
    editor.append(writing);
    trigger.setAttribute('aria-haspopup', 'dialog');
    trigger.addEventListener('click', event => {
        event.preventDefault();
        show();
    });
    editor.querySelector('[data-close-editor]').addEventListener('click', () => editor.close());
    editor.addEventListener('close', () => trigger.focus({preventScroll:true}));
    if (personal && identity) {
        const chooser = document.createElement('div');
        chooser.className = 'story-who';
        chooser.setAttribute('role', 'group');
        chooser.setAttribute('aria-label', 'Post as');
        const options = [[personal, 'Personal'], [identity, 'Shop or market']];
        function select(section) {
            options.forEach(([item], index) => {
                item.open = item === section;
                item.hidden = !item.open;
                chooser.children[index].setAttribute('aria-pressed', String(item.open));
            });
        }
        options.forEach(([item, label]) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = label;
            button.addEventListener('click', () => select(item));
            chooser.append(button);
        });
        writing.prepend(chooser);
        select(personal);
    }
    for (const section of [personal, identity]) {
        if (section) section.querySelector('summary').hidden = true;
    }
    const photo = editor.querySelector('input[type=file]');
    if (photo) {
        const alt = editor.querySelector('[name=alt]');
        const preview = document.createElement('img');
        preview.className = 'story-photo-preview';
        preview.alt = '';
        preview.hidden = true;
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.textContent = 'Remove photo';
        remove.hidden = true;
        photo.closest('label').after(preview, remove);
        const update = () => {
            const file = photo.files[0];
            if (preview.src) URL.revokeObjectURL(preview.src);
            preview.hidden = remove.hidden = !file;
            if (file) preview.src = URL.createObjectURL(file);
            else preview.removeAttribute('src');
            alt.required = Boolean(file);
            editor.querySelector('[name=feature_consent]').checked = false;
            photo.setCustomValidity(file?.size > 4194304 ? 'Choose a photo under 4 MB.' : '');
            if (file) photo.reportValidity();
        };
        photo.addEventListener('change', update);
        remove.addEventListener('click', () => {
            photo.value = '';
            alt.value = '';
            update();
            photo.focus();
        });
        editor.querySelector('form').addEventListener('invalid', event => {
            const section = event.target.closest('details');
            if (section) section.open = true;
        }, true);
    }
    if (compose.open) show();
}
