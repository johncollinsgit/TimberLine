const guide = document.querySelector('[data-maker-guide]');
if (guide) {
    const panels = new Map([...guide.querySelectorAll('[data-guide-step]')].map(el => [el.dataset.guideStep, el]));
    const application = guide.querySelector('[data-maker-form]');
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
    let step = guide.dataset.makerGuide;
    let previous;
    let transitioning = false;

    function show(next, focus) {
        for (const [name, panel] of panels) panel.hidden = name !== next;
        // Only the visible submit action may receive an implicit Enter.
        if (application) {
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
            application.elements.namedItem('website').value = '';
            application.querySelector('[data-website-preview]')?.remove();
        }
        go(next === 'return' ? previous : next);
    });
    guide.addEventListener('keydown', event => {
        if (event.key === 'Escape' && step === 'fees') go(previous);
        if (step === 'profile' && event.key === 'Enter' && !event.isComposing && event.target.matches('input')) {
            event.preventDefault();
            if (profileValid()) go('review');
        }
    });

    if (application) {
        // Without JS this remains one ordinary server-validated form. In guided
        // mode validate the active panel, including implicit submits via Enter.
        application.noValidate = true;
        application.addEventListener('input', event => event.target.setCustomValidity?.(''));
        application.addEventListener('submit', event => {
            if (transitioning) return event.preventDefault();
            if (step === 'website') {
                const url = application.elements.namedItem('website');
                if (!url.value.trim()) url.setCustomValidity('Add a shop link or enter details by hand.');
                if (!url.reportValidity() || event.submitter?.name !== 'permission') event.preventDefault();
                return;
            }
            if (step === 'profile') {
                event.preventDefault();
                if (profileValid()) go('review');
                return;
            }
            if (step !== 'review' || event.submitter?.name === 'permission' ||
                !profileValid() || !application.elements.namedItem('maker_promise').reportValidity()) event.preventDefault();
        });
    }
    // Old shared signup links still open the first question in place.
    if (step === 'welcome' && location.hash === '#creator-start') step = 'email';
    show(step, false);
    guide.classList.add('is-ready');
}
