export function initInquiry() {
    const modal = document.getElementById('modal');
    const find = (selector) => modal.querySelector(selector);
    const contacts = JSON.parse(modal.dataset.contacts);
    const form = find('#inquiry');
    const draft = find('#draft');
    const message = find('#message');
    const subject = find('#subject');
    const title = find('#modalTitle');
    const response = find('#response');
    const send = find('#send');
    const fallback = find('#delivery-help');
    const drafts = new Map();
    let state = null;
    let busy = false;

    function show(panel, heading) {
        title.textContent = heading;
        for (const id of ['chooser', 'inquiry', 'received']) find('#' + id).hidden = panel !== id;
        if (!modal.open) modal.showModal();
        modal.scrollTop = 0;
        title.focus({ preventScroll: true });
    }

    function remember() {
        if (!state || form.hidden) return;
        drafts.set(state.id, {
            subject: subject.value,
            message: message.value,
            note: draft.value,
            original: state.original,
            review: !draft.disabled,
        });
    }

    function makeNote() {
        const context = [subject.value.trim(), state.summary || state.contact.name].filter(Boolean).join(' · ');
        const signature = [form.elements.name.value.trim(), form.elements.email.value.trim()].join('\n');
        return [message.value.trim(), context, signature].filter(Boolean).join('\n\n');
    }

    function emailLink() {
        const link = find('#email');
        if (!draft.value.trim()) link.removeAttribute('href');
        else
            link.href =
                'mailto:' +
                modal.dataset.email +
                '?subject=' +
                encodeURIComponent('Evergrove · ' + state.contact.name) +
                '&body=' +
                encodeURIComponent(draft.value.trim());
    }

    function present(review) {
        fallback.hidden = true;
        response.textContent = '';
        draft.disabled = !review;
        find('#package').hidden = review || !state.summary;
        find('#compose').hidden = review;
        find('#review').hidden = !review;
        if (review) {
            const original = makeNote();
            if (state.original !== original) draft.value = original;
            state.original = original;
            emailLink();
        }
        show('inquiry', review ? 'Review your note' : state.contact.ask);
    }

    function open(trigger) {
        const key = trigger.dataset.contact || 'general';
        const contact = contacts[key];
        const payload = trigger.hasAttribute('data-estimate')
            ? document.querySelector('[data-calc-payload]').value
            : '';
        let summary = trigger.dataset.package || '';
        if (payload) {
            const estimate = JSON.parse(payload);
            const estimateType = estimate.tool === 'project_estimate'
                ? estimate.labels.plan || estimate.labels.service
                : document.querySelector('[data-evergrove-calculator] h2').textContent;
            summary = [estimateType, estimate.price].filter(Boolean).join(' · ');
        }
        const id = JSON.stringify([key, summary, payload]);
        const saved = drafts.get(id);
        state = { id, contact, summary, payload, original: saved?.original };
        find('#package').textContent = summary;
        find('#context').hidden = key === 'general';
        find('#context span').textContent = contact.field;
        find('#prompt').textContent = contact.question;
        subject.placeholder = contact.example;
        subject.value = saved?.subject || '';
        message.value = saved?.message || '';
        draft.value = saved?.note || '';
        present(saved?.review || false);
    }

    document.addEventListener('click', (event) => {
        if (busy) return;
        const trigger = event.target.closest('[data-contact]');
        if (trigger) open(trigger);
        else if (event.target.closest('#help')) show('chooser', 'What do you need?');
    });
    modal.addEventListener('cancel', (event) => {
        if (busy) event.preventDefault();
    });
    modal.addEventListener('close', remember);
    modal.addEventListener('click', (event) => {
        if (busy) return;
        const rect = modal.getBoundingClientRect();
        if (
            event.target === modal &&
            (event.clientX < rect.left ||
                event.clientX > rect.right ||
                event.clientY < rect.top ||
                event.clientY > rect.bottom)
        )
            modal.close();
    });
    find('.close').onclick = find('#done').onclick = () => {
        if (!busy) modal.close();
    };
    find('#edit').onclick = () => present(false);
    find('#copy').onclick = async () => {
        try {
            await navigator.clipboard.writeText(draft.value);
            response.textContent = 'Copied.';
        } catch {
            draft.select();
            response.textContent = 'Select Copy on your device to copy this note.';
        }
    };
    draft.addEventListener('input', emailLink);
    for (const field of [form.elements.name, message, draft]) {
        field.addEventListener('input', () => field.setCustomValidity(''));
    }
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy) return;
        for (const field of [form.elements.name, message, draft]) {
            if (!field.disabled && !field.value.trim()) {
                field.setCustomValidity('Please enter a value.');
                field.reportValidity();
                return;
            }
        }
        if (draft.disabled) return present(true);
        const data = new FormData(form);
        if (state.payload) data.set('calculator_payload', state.payload);
        busy = send.disabled = find('#edit').disabled = draft.readOnly = true;
        fallback.hidden = true;
        response.textContent = 'Sending…';
        try {
            const res = await fetch(form.action, {
                method: 'POST',
                body: data,
                headers: { Accept: 'application/json' },
                signal: AbortSignal.timeout(15000),
            });
            const result = await res.json();
            if (res.status === 201 && result.saved) {
                drafts.delete(state.id);
                state = null;
                form.reset();
                show('received', 'Thanks for your note.');
            } else {
                fallback.hidden = res.status === 422;
                response.textContent =
                    res.status === 422
                        ? Object.values(result.errors || {})
                              .flat()
                              .join(' ') || 'Check your details.'
                        : 'Your note wasn’t saved. Try again or send it by email.';
            }
        } catch {
            fallback.hidden = false;
            response.textContent = 'Delivery couldn’t be confirmed. You can still copy or email your note.';
        } finally {
            busy = send.disabled = find('#edit').disabled = draft.readOnly = false;
        }
    });
}
