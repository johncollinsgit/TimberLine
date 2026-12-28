const desk = document.querySelector('[data-application-desk]');
if (desk) {
    for (const search of desk.querySelectorAll('[data-date-search]')) {
        search.addEventListener('input', () => {
            for (const item of search.nextElementSibling.children) {
                item.hidden = !item.textContent.toLowerCase().includes(search.value.trim().toLowerCase());
            }
        });
    }
    const answers = desk.querySelector('[data-answers]');
    const status = desk.querySelector('[data-save-status]');
    let dirty = false,
        timer,
        saving,
        change = 0;
    const save = async () => {
        clearTimeout(timer);
        if (saving) return (await saving) && save();
        if (!dirty) return true;
        const version = change;
        status.textContent = 'Saving…';
        saving = (async () => {
            try {
                // Only text answers are here. Keep document uploads on their separate forms.
                const body = new URLSearchParams(new FormData(answers));
                const res = await fetch(answers.getAttribute('action'), {
                    method: 'POST',
                    body,
                    keepalive: body.toString().length < 48000,
                    headers: { Accept: 'application/json' },
                });
                const result = await res.json();
                if (!res.ok || !result.version) {
                    status.textContent = result.message || 'Check your answers and retry.';
                    return false;
                }
                desk.querySelectorAll('input[name=version]').forEach(
                    (input) => (input.value = result.version),
                );
                dirty = version !== change;
                status.textContent = dirty ? 'Saving…' : 'Saved privately';
                return true;
            } catch {
                status.textContent = 'Not saved. Check your connection and retry.';
                return false;
            } finally {
                saving = null;
            }
        })();
        const ok = await saving;
        return ok && (!dirty || save());
    };
    function remember(target) {
        if (!status) return;
        const id = target.closest('[data-id]')?.dataset.id;
        if (!id) return;
        answers.elements.cursor.value = id;
        dirty = true;
        status.textContent = 'Saving…';
        change++;
        clearTimeout(timer);
        timer = setTimeout(save, 850);
    }
    function conditions(target) {
        const yes = desk.querySelector('#a-demo_yes'),
            no = desk.querySelector('#a-demo_no');
        if (yes && no && (target === yes || target === no) && target.checked) {
            (target === yes ? no : yes).checked = false;
        }
        for (const item of desk.querySelectorAll('[data-requires]')) {
            const required = document.getElementById('a-' + item.dataset.requires)?.checked === true;
            const input = item.querySelector('textarea,select');
            if (!input) continue;
            input.setAttribute('aria-required', String(required));
            item.querySelector('[data-condition]')?.classList.toggle(
                'ap-warn',
                required && !input.value.trim(),
            );
        }
    }
    conditions();
    answers?.addEventListener('input', (e) => {
        conditions(e.target);
        remember(e.target);
        const share = desk.querySelector('[data-share] button');
        if (share) share.textContent = 'Review updated answers';
    });
    for (const button of desk.querySelectorAll('[data-copy]')) {
        button.hidden = false;
        button.addEventListener('click', async () => {
            const field = button.closest('[data-id]').querySelector('textarea,select');
            if (status && answers.elements.cursor.value !== button.closest('[data-id]').dataset.id)
                remember(button);
            try {
                await navigator.clipboard.writeText(field.value);
                button.textContent = 'Copied';
            } catch {
                if (field.select) {
                    field.focus();
                    field.select();
                } else {
                    const range = document.createRange();
                    range.selectNodeContents(field.selectedOptions[0]);
                    window.getSelection().removeAllRanges();
                    window.getSelection().addRange(range);
                }
                button.textContent = 'Copy manually';
            }
            setTimeout(() => (button.textContent = 'Copy'), 2500);
        });
    }
    if (status) {
        const warn = () => {
            status.scrollIntoView({ block: 'center' });
        };
        desk.addEventListener('submit', async (event) => {
            if (event.target.matches('[data-share]') && change) {
                event.preventDefault();
                if (await save()) location.reload();
                else warn();
                return;
            }
            if (!dirty && !saving) return;
            event.preventDefault();
            if (await save()) {
                if (event.target !== answers) event.target.requestSubmit(event.submitter);
                else location.reload();
            } else warn();
        });
        desk.querySelectorAll('[data-saved-link]').forEach((link) =>
            link.addEventListener('click', async (e) => {
                if (!dirty && !saving) return;
                e.preventDefault();
                if (await save()) location.assign(link.href);
                else warn();
            }),
        );
        desk.querySelectorAll('[data-leave]').forEach((link) =>
            link.addEventListener('click', (e) => {
                if (dirty || saving) {
                    e.preventDefault();
                    save().then((ok) => {
                        if (!ok) warn();
                        else location.assign(link.href);
                    });
                }
            }),
        );
        document.addEventListener('visibilitychange', () => {
            if (document.hidden && dirty) save();
        });
        addEventListener('pagehide', () => {
            if (dirty && !saving) void save();
        });
        addEventListener('beforeunload', (e) => {
            if (dirty) {
                e.preventDefault();
                e.returnValue = true;
            }
        });
    }
}
