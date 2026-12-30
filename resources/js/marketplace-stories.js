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
    let returnFocus = trigger;
    const show = (source = trigger) => {
        returnFocus = source;
        compose.open = false;
        if (personal && !identity?.open) personal.open = true;
        editor.showModal();
    };
    editor.append(writing);
    const create = document.querySelector('[data-stream-create]');
    if (create) {
        create.hidden = false;
        create.addEventListener('click', () => show(create));
    }
    trigger.setAttribute('aria-haspopup', 'dialog');
    trigger.addEventListener('click', event => {
        event.preventDefault();
        show();
    });
    editor.querySelector('[data-close-editor]').addEventListener('click', () => editor.close());
    editor.addEventListener('close', () => returnFocus.focus({preventScroll:true}));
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
        const shortcut = document.createElement('button');
        shortcut.type = 'button';
        shortcut.className = 'story-start-photo';
        shortcut.setAttribute('aria-label', 'Add a photo to a personal post');
        shortcut.setAttribute('aria-haspopup', 'dialog');
        shortcut.append(trigger.querySelector(':scope > svg'));
        compose.after(shortcut);
        shortcut.addEventListener('click', () => {
            show(shortcut);
            editor.querySelector('.story-who button')?.click();
            photo.closest('details').open = true;
            photo.focus();
            photo.click();
        });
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

// Retain one set of links and a single measured ad across viewport changes.
const stream = document.querySelector('[data-community-stream] #feed');
const rail = document.querySelector('[data-community-stream] .stories-neighbors');
if (stream && rail) {
    const phone = matchMedia('(max-width:700px)');
    const dates = rail.querySelector('.stream-dates');
    const posts = stream.querySelectorAll(':scope > :is(.craft-post, .community-entry)');
    const beforeCalendar = posts[1] ?? posts[0];
    const ad = stream.querySelector(':scope > [data-local-ad]');
    const anchor = document.createComment('local placement');
    ad?.before(anchor);
    const position = () => {
        if (dates && beforeCalendar) {
            if (phone.matches) beforeCalendar.after(dates);
            else rail.prepend(dates);
        }
        if (ad) {
            if (phone.matches) anchor.after(ad);
            else rail.append(ad);
        }
    };
    position();
    phone.addEventListener('change', position);
}
