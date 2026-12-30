// Older browsers need to measure imported text when its step first becomes visible.
if (!CSS.supports('field-sizing', 'content')) {
    for (const story of document.querySelectorAll('.guide-profile-fields textarea[name="story"]')) {
        const fit = () => {
            if (!story.clientWidth) return;
            story.style.height = 'auto';
            const border = story.offsetHeight - story.clientHeight;
            story.style.height = story.scrollHeight + border + 'px';
        };
        let width;
        new ResizeObserver(() => {
            if (width === story.clientWidth) return;
            width = story.clientWidth;
            fit();
        }).observe(story);
        story.addEventListener('input', fit);
        fit();
    }
}

// Keep Enter in the short form from submitting a partially completed application.
const fastForm = document.querySelector('.maker-quick-start form');
if (fastForm) {
    const fields = [...fastForm.querySelectorAll('.guide-profile-fields input, .guide-profile-fields textarea')];
    fields.forEach((field, index) => {
        field.addEventListener('input', () => {
            field.setCustomValidity(field.value && !field.value.trim() ? 'Enter more than spaces.' : '');
        });
        if (!fields[index + 1]) return;
        field.addEventListener('keydown', event => {
            if (event.key !== 'Enter' || event.isComposing || event.defaultPrevented) return;
            event.preventDefault();
            if (field.reportValidity()) fields[index + 1].focus();
        });
    });
}

const guide = document.querySelector('[data-maker-guide]');
if (guide) {
    const panels = new Map([...guide.querySelectorAll('[data-guide-step]')].map(el => [el.dataset.guideStep, el]));
    const application = guide.querySelector('[data-maker-form]');
    const quick = application?.querySelector('[data-quick-link]');
    const promise = quick?.querySelector('.maker-promise');
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
    let step = guide.dataset.makerGuide;
    let previous;
    let transitioning = false;
    const scope = application?.dataset.profileDraft;
    const draftKey = scope && ['mm-maker-profile', scope, application.elements.namedItem('application_market')?.value].join('/');
    const profileFields = ['name', 'city', 'story', 'category'];

    // Only a first, manually entered profile can resume. Never replay a consent,
    // import selection, shop connection or application for a different market.
    function rememberProfile() {
        if (!draftKey || !['profile', 'review'].includes(step)) return;
        const fields = application.elements;
        try {
            if (fields.namedItem('connect_shopify').value === '1' || fields.namedItem('connect_squarespace')?.value === '1') {
                sessionStorage.removeItem(draftKey);
                return;
            }
            const values = Object.fromEntries(profileFields.map(name => [name, fields.namedItem(name).value]));
            if (!Object.values(values).some(value => value.trim())) sessionStorage.removeItem(draftKey);
            else sessionStorage.setItem(draftKey, JSON.stringify({step, values, expires: Date.now() + 3600000}));
        } catch { /* Storage may be unavailable in a private tab. */ }
    }

    if (draftKey && step === 'website' && !guide.parentElement.querySelector('.notice.error')) {
        try {
            const saved = JSON.parse(sessionStorage.getItem(draftKey));
            if (saved && saved.expires > Date.now() && profileFields.every(name => {
                const field = application.elements.namedItem(name);
                return !field.value && typeof saved.values?.[name] === 'string' && saved.values[name].length <= field.maxLength;
            })) {
                for (const name of profileFields) application.elements.namedItem(name).value = saved.values[name];
                if (saved.values.category) application.querySelector('[data-import-category]').open = true;
                step = saved.step === 'review' && profileValid() ? 'review' : 'profile';
            } else if (saved) sessionStorage.removeItem(draftKey);
        } catch { /* Start normally when a draft is unreadable. */ }
    }

    function show(next, focus) {
        for (const [name, panel] of panels) panel.hidden = name !== next;
        // Only the visible submit action may receive an implicit Enter.
        if (application) {
            const shopify = application.elements.namedItem('connect_shopify');
            if (next === 'website' && shopify) shopify.value = '0';
            const squarespace = application.elements.namedItem('connect_squarespace');
            if (next === 'website' && squarespace) squarespace.value = '0';
            for (const hint of application.querySelectorAll('[data-squarespace-next]')) {
                hint.hidden = squarespace?.value !== '1';
            }
            if (quick) {
                if (next === 'website') quick.dataset.detached = '1';
                const active = shopify.value === '1' && !quick.dataset.detached;
                quick.hidden = quick.disabled = !active;
                application.querySelector('[data-guide-go="review"]').hidden = active;
                application.querySelector('[data-import-category]').hidden = active;
                if (active) quick.querySelector('legend').after(promise);
                else application.querySelector('[data-review-promise]').append(promise);
            }
            for (const hint of application.querySelectorAll('[data-shopify-next]')) {
                hint.hidden = shopify?.value !== '1';
            }
            for (const button of application.querySelectorAll('button[type=submit]')) {
                button.disabled = button.closest('[data-guide-step]').hidden;
            }
        }
        step = next;
        guide.dataset.makerGuide = next;
        if (next === 'review') {
            const review = guide.querySelector('.guide-review');
            for (const field of ['name', 'city', 'story']) {
                review.querySelector('[data-guide-' + field + ']').textContent = application.elements.namedItem(field).value.trim();
            }
            const selection = application.querySelector('[data-selection-count]');
            review.querySelector('[data-review-count]').textContent = !selection ? '' : application.querySelector('[name="selected[]"]:checked') ? selection.textContent : 'Add products later';
            review.hidden = false;
        }
        if (focus) {
            const heading = panels.get(next).querySelector('h1');
            heading.tabIndex = -1;
            heading.focus({preventScroll: true});
            if (heading.getBoundingClientRect().top < 0) {
                guide.scrollIntoView({behavior: 'instant', block: 'start'});
            }
        }
    }

    async function go(next) {
        if (!panels.has(next) || next === step || transitioning) return;
        transitioning = true;
        const current = panels.get(step);
        const animate = !reduced.matches && current.animate;
        if (next === 'fees') previous = step;
        if (animate) {
            await current.animate([{opacity: 1}, {opacity: 0}], {duration: 115, easing: 'ease-in'}).finished.catch(() => {});
        }
        show(next, true);
        rememberProfile();
        transitioning = false;
        if (animate) {
            panels.get(next).animate([{opacity: 0, transform: 'translateY(7px)'}, {opacity: 1, transform: 'translateY(0)'}],
                {duration: 210, easing: 'ease-out'});
        }
    }

    function profileValid() {
        for (const field of panels.get('profile').querySelectorAll('input, textarea')) {
            if (field.required && !field.value.trim()) field.setCustomValidity('Please fill out this field.');
            if (!field.checkValidity()) {
                show('profile', false);
                const details = field.closest('details');
                if (details) details.open = true;
                field.reportValidity();
                return false;
            }
        }
        return true;
    }

    guide.addEventListener('click', event => {
        const link = event.target.closest('[data-guide-go]');
        if (!link || event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        if (transitioning) return;
        const next = link.dataset.guideGo;
        if (next === 'review' && !profileValid()) return;
        if (link.hasAttribute('data-skip-website')) {
            const shopify = application.elements.namedItem('connect_shopify');
            if (shopify) shopify.value = link.hasAttribute('data-connect-shopify') ? '1' : '0';
            const squarespace = application.elements.namedItem('connect_squarespace');
            if (squarespace) squarespace.value = link.hasAttribute('data-connect-squarespace') ? '1' : '0';
            application.elements.namedItem('website').value = '';
            application.elements.namedItem('file').value = '';
            application.querySelector('[data-product-picker]')?.remove();
            application.querySelector('[data-selection-count]')?.remove();
            application.querySelector('[data-guide-csv]').hidden = true;
            application.querySelector('[name=permission]').hidden = false;
            panels.get('profile').querySelector('h1').textContent = 'Tell us about your work.';
            application.querySelector('[data-website-preview]')?.remove();
        }
        go(next === 'return' ? previous : next);
    });
    guide.addEventListener('keydown', event => {
        if (event.key === 'Escape' && step === 'fees') go(previous);
        if (step === 'profile' && event.key === 'Enter' && !event.isComposing && event.target.matches('input')) {
            event.preventDefault();
            if (event.target.matches('[type=search], [type=checkbox]')) return;
            if (!quick || quick.hidden) {
                if (profileValid()) go('review');
            } else if (profileValid()) {
                quick.querySelector('button[type=submit]').focus();
            }
        }
    });

    if (application) {
        // Without JS this remains one ordinary server-validated form. In guided
        // mode validate the active panel, including implicit submits via Enter.
        application.noValidate = true;
        const file = application.elements.namedItem('file');
        application.elements.namedItem('website').addEventListener('input', () => {
            if (file.files.length) {
                file.value = '';
                application.querySelector('[name=permission]').hidden = false;
                application.querySelector('[data-guide-csv]').hidden = true;
            }
        });
        file.addEventListener('change', () => {
            const url = application.elements.namedItem('website');
            url.setCustomValidity('');
            if (file.files.length) url.value = '';
            application.querySelector('[name=permission]').hidden = !!file.files.length;
            application.querySelector('[data-guide-csv]').hidden = !file.files.length;
        });
        const picker = application.querySelector('[data-product-picker]');
        if (picker) {
            for (const photo of picker.querySelectorAll('img')) {
                if (photo.complete && !photo.naturalWidth && photo.loading !== 'lazy') photo.hidden = true;
                photo.addEventListener('error', () => {photo.hidden = true;});
            }
            const search = picker.querySelector('[data-filter-products]');
            const all = picker.querySelector('[data-select-visible]');
            const tally = application.querySelector('[data-selection-count]');
            const groups = [...picker.querySelectorAll('.guide-product')].map(card => ({
                card, check: card.querySelector('[data-select-group]'),
                rows: card.querySelector('.guide-option-rows'),
                inputs: [...card.querySelectorAll('input[name="selected[]"]')],
                label: card.querySelector('[data-option-label]'),
                options: card.querySelector('[data-select-options]'),
                words: [...card.querySelectorAll('strong, label span')].map(el => el.textContent.trim().toLowerCase()).join(' '),
            }));
            const visible = () => groups.filter(group => !group.card.hidden);
            const refresh = () => {
                let products = 0, options = 0;
                for (const group of groups) {
                    const n = group.inputs.filter(item => item.checked).length;
                    if (n) products++;
                    options += n;
                    const total = group.inputs.length;
                    group.check.setAttribute('aria-pressed', n === total ? 'true' : n ? 'mixed' : 'false');
                    group.label.textContent = n ? n + ' of ' + total + ' chosen' : total + (total === 1 ? ' option' : ' options');
                    if (group.options) group.options.textContent = n === total ? 'Clear selection' : 'Select all options';
                }
                const count = products + (products === 1 ? ' product' : ' products') + ' · ' + options + (options === 1 ? ' option' : ' options');
                tally.textContent = products ? count : '';
                tally.hidden = !products;
                const review = tally.parentElement.querySelector('[data-guide-go="review"]');
                review.textContent = products ? 'Review my page' : 'Choose products later';
                review.classList.toggle('guide-later', !products);
                const end = picker.querySelector('.guide-grid-end');
                if (end) {
                    end.hidden = visible().length < 7 || !products;
                    end.querySelector('[data-end-count]').textContent = count;
                }
                const shown = visible();
                picker.querySelector('[data-match-count]').textContent = shown.length;
                picker.querySelector('[data-no-products]').hidden = !!shown.length;
                if (all) {
                    all.disabled = !shown.length;
                    const clear = shown.length && shown.every(group => group.inputs.every(item => item.checked));
                    all.textContent = shown.length < groups.length ? (clear ? 'Clear shown' : 'Select shown') : (clear ? 'Clear all' : 'Select all');
                }
            };
            const toggle = set => {
                const inputs = set.flatMap(group => group.inputs);
                const check = inputs.some(item => !item.checked);
                for (const item of inputs) item.checked = check;
                refresh();
            };
            search?.addEventListener('input', () => {
                const words = search.value.trim().toLowerCase().split(/\s+/);
                for (const group of groups) group.card.hidden = !words.every(word => group.words.includes(word));
                refresh();
            });
            all?.addEventListener('click', () => toggle(visible()));
            // Blurring search can fire change between pointerdown and click in WebKit.
            // Replacing the button text there cancels the maker's first tap.
            picker.addEventListener('change', event => {
                if (event.target.matches('input[name="selected[]"]')) refresh();
            });
            for (const group of groups) {
                group.check.addEventListener('click', () => toggle([group]));
                group.options?.addEventListener('click', () => toggle([group]));
                const dialog = group.card.querySelector('dialog');
                if (!dialog.showModal) continue;
                const details = group.card.querySelector('details');
                const summary = details.querySelector('summary');
                const done = dialog.querySelector('[data-done-options]');
                summary.setAttribute('aria-haspopup', 'dialog');
                summary.addEventListener('click', event => {
                    event.preventDefault();
                    dialog.insertBefore(group.rows, done);
                    dialog.showModal();
                });
                done.addEventListener('click', () => dialog.close());
                dialog.addEventListener('close', () => {
                    details.append(group.rows);
                    summary.focus({preventScroll: true});
                });
            }
            refresh();
        }
        application.addEventListener('input', event => event.target.setCustomValidity?.(''));
        application.addEventListener('input', rememberProfile);
        let importing;
        window.addEventListener('pageshow', () => {
            if (!importing) return;
            importing.removeAttribute('aria-busy');
            importing.textContent = importing.dataset.idleText;
            importing = null;
        });
        application.addEventListener('submit', event => {
            if (transitioning) return event.preventDefault();
            if (step === 'website') {
                const url = application.elements.namedItem('website');
                if (!url.value.trim() && !file.files.length) url.setCustomValidity('Add a shop link or enter details by hand.');
                if (importing || !url.reportValidity() || event.submitter?.name !== 'permission') {
                    event.preventDefault();
                    return;
                }
                // Keep the permission submitter enabled so its value is sent with the form.
                importing = event.submitter;
                importing.dataset.idleText = importing.textContent;
                importing.setAttribute('aria-busy', 'true');
                importing.textContent = 'Finding products…';
                return;
            }
            if (step === 'profile' && quick && !quick.hidden) {
                if (event.submitter?.name !== 'submit_link' || !profileValid()) event.preventDefault();
                return;
            }
            if (step === 'profile') {
                event.preventDefault();
                if (profileValid()) go('review');
                return;
            }
            if (step !== 'review' || event.submitter?.name === 'permission' ||
                !profileValid() || !application.elements.namedItem('maker_promise').reportValidity()) event.preventDefault();
            if (draftKey && !event.defaultPrevented) {
                try { sessionStorage.removeItem(draftKey); } catch { /* Storage unavailable. */ }
            }
        });
    }
    // Old shared signup links still open the first question in place.
    if (step === 'welcome' && location.hash === '#creator-start') step = 'email';
    show(step, false);
    guide.classList.add('is-ready');
}
