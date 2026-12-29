// This view only reflects draft inputs. Publishing and role checks stay on the server.
(() => {
    const form = document.querySelector('[data-profile-form]');
    if (!form) return;
    const field = name => form.elements.namedItem(name);
    const target = name => form.querySelector('[data-profile-' + name + ']');
    const portrait = target('portrait');
    const saved = portrait.getAttribute('src');
    const details = form.querySelector('#profile-details');
    const card = form.querySelector('.profile-sample');
    const pending = form.querySelector('[data-changes]');
    const checked = name => form.querySelector('input[type=checkbox][name="' + name + '"]')?.checked;
    let localPhoto;
    function render() {
        const name = field('public_name').value.trim();
        const published = checked('discoverable');
        target('name').textContent = name || 'Your public name';
        target('initial').textContent = Array.from(name)[0]?.toUpperCase() || '?';
        target('town').textContent = field('public_town')?.value.trim() || '';
        target('intro').textContent = field('public_intro').value.trim();
        target('status').textContent = published ? 'Public' : 'Only you';
        const post = field('spotlight_id');
        target('pin').textContent = post.value ? 'Pinned · ' + post.selectedOptions[0].textContent : '';
        target('pin').hidden = !post.value;
        const cover = form.querySelector('[name=cover_subject]:checked')?.closest('label').querySelector('img');
        if (cover && target('cover').src !== cover.src) target('cover').src = cover.src;
        const src = localPhoto || (!checked('remove_portrait') && saved);
        if (src && portrait.getAttribute('src') !== src) portrait.src = src;
        portrait.hidden = !src;
        target('initial').hidden = Boolean(src);
        const roles = new Set([...form.querySelectorAll('[name="affiliations[]"]:checked')].map(input => input.value));
        for (const badge of form.querySelectorAll('[data-profile-role]')) badge.hidden = !roles.has(badge.dataset.profileRole);
        for (const section of form.querySelectorAll('[data-profile-section]')) section.hidden = !checked(section.dataset.profileSection);
        form.querySelector('[value="preview"]').hidden = !published || target('main').hidden;
        field('public_name').required = published || checked('recognition');
    }

    function revealEditor() {
        details.open = true;
        field('public_name').focus({preventScroll:true});
        field('public_name').scrollIntoView({block:'center'});
    }
    target('edit').hidden = false;
    target('edit').addEventListener('click', revealEditor);
    form.addEventListener('input', () => { pending.textContent = 'Unsaved changes'; render(); });
    field('public_portrait').addEventListener('change', event => {
        if (localPhoto) URL.revokeObjectURL(localPhoto);
        const file = event.target.files[0];
        localPhoto = file && file.size <= 4194304 && ['image/jpeg','image/png','image/webp'].includes(file.type)
            ? URL.createObjectURL(file) : null;
        if (localPhoto && field('remove_portrait')) field('remove_portrait').checked = false;
        render();
    });
    form.addEventListener('change', event => {
        if (event.target.name === 'remove_portrait' && event.target.checked && localPhoto) {
            URL.revokeObjectURL(localPhoto);
            localPhoto = null;
            field('public_portrait').value = '';
        }
        render();
    });
    form.addEventListener('invalid', event => {
        if (!target('main').contains(event.target)) return;
        if (target('main').hidden) document.querySelector('.network-switch [href="#preferences"]').click();
        if (details.contains(event.target)) details.open = true;
    }, true);
    new MutationObserver(render).observe(target('main'), {attributes:true, attributeFilter:['hidden']});
    window.addEventListener('pageshow', render);
    render();
    const start = document.querySelector('[data-start-circle]');
    if (start) {
        start.hidden = false;
        start.addEventListener('click', () => {
            const creator = document.querySelector('.circle-create');
            creator.open = true;
            creator.scrollIntoView({block:'center'});
            creator.querySelector('input[name=name],a')?.focus({preventScroll:true});
        });
    }
    const jump = document.createElement('button');
    jump.type = 'button';
    jump.className = 'studio-jump';
    jump.textContent = 'See preview';
    jump.hidden = true;
    pending.after(jump);
    jump.addEventListener('click', () => {
        card.scrollIntoView({block:'center'});
        card.focus({preventScroll:true});
    });
    if ('IntersectionObserver' in window) new IntersectionObserver(([entry]) => {
        jump.hidden = entry.isIntersecting || target('main').hidden;
    }).observe(card);
    new MutationObserver(() => { if (target('main').hidden) jump.hidden = true; })
        .observe(target('main'), {attributes:true, attributeFilter:['hidden']});
})();
