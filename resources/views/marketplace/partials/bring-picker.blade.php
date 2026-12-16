<script>
(() => {
    const form = document.querySelector('#bring-picker');
    if (!form) return;
    const find = selector => form.querySelector(selector);
    const search = find('#bring-search'), category = find('#bring-collection'), filter = find('#bring-show');
    const future = find('[name=future]'), undo = find('#bring-undo'), status = find('#bring-status');
    const cards = Array.from(form.querySelectorAll('.bring-card'), el => ({
        el,
        name: el.querySelector('.bring-title').textContent.toLowerCase(),
        categories: JSON.parse(el.dataset.categories),
        group: el.querySelector('[data-group]'),
        options: Array.from(el.querySelectorAll('.bring-option input'))
    }));
    const all = cards.flatMap(card => card.options);
    const selected = () => all.filter(input => input.checked).map(input => input.value);
    let matches = [], previous = null, timer, running = Promise.resolve(), dirty = false, stale = false;

    function render() {
        matches = [];
        const needle = search.value.trim().toLowerCase();
        for (const card of cards) {
            const collection = !category.value || card.categories.includes(category.value);
            const visible = card.options.filter(input => {
                const found = card.name.includes(needle) || input.parentElement.textContent.toLowerCase().includes(needle);
                const shown = collection && found && (!filter.value || (filter.value === 'yes') === input.checked);
                input.parentElement.hidden = !shown;
                return shown;
            });
            card.el.hidden = visible.length === 0;
            card.visible = visible;
            card.group.hidden = false;
            card.group.checked = visible.length > 0 && visible.every(input => input.checked);
            card.group.indeterminate = !card.group.checked && visible.some(input => input.checked);
            card.group.setAttribute('aria-label', 'All visible options of ' + card.name);
            matches.push(...visible);
        }
        const count = selected().length;
        find('#bring-count').textContent = count + ' of ' + all.length + ' chosen';
        find('#bring-matches').textContent = matches.length ? matches.length + ' matching' : 'No matches. Try another filter.';
        const toggle = find('#bring-all');
        toggle.disabled = !matches.length;
        toggle.checked = !!matches.length && matches.every(input => input.checked);
        toggle.indeterminate = !toggle.checked && matches.some(input => input.checked);
        find('[value=review]').disabled = count === 0;
        if (future) {
            future.disabled = count === 0;
            if (!count) future.checked = false;
        }
        undo.disabled = !previous;
    }

    let saving = false, waiting = false, submitting = false;
    function save() {
        clearTimeout(timer);
        running = running.then(async () => {
            if (!dirty || stale || submitting) return;
            saving = true;
            dirty = false;
            const data = new FormData(form);
            const controller = new AbortController();
            const timeout = setTimeout(() => controller.abort(), 12000);
            try {
                const response = await fetch(form.action, {method:'POST', body:data, headers:{Accept:'application/json'}, signal:controller.signal});
                stale = response.status === 409;
                if (!response.ok) throw new Error();
                const result = await response.json();
                if (!result.revision) throw new Error();
                document.querySelectorAll('.bring input[name=revision]').forEach(el => el.value = result.revision);
                if (!dirty) status.textContent = 'Saved privately';
            } catch {
                dirty = true;
                status.setAttribute('role','alert');
                status.textContent = stale ? 'Changed in another tab. Reload to continue.' : 'Unsaved. Check your connection and retry.';
            } finally {
                saving = false;
                clearTimeout(timeout);
            }
        });
        return running;
    }

    let current = new Set(selected());
    function changed(remember = true) {
        if (remember) previous = current;
        current = new Set(selected());
        dirty = true;
        if (stale) return render();
        status.removeAttribute('role');
        status.textContent = 'Saving…';
        clearTimeout(timer);
        timer = setTimeout(save, 450);
        render();
    }
    function set(inputs, value) {
        inputs.forEach(input => input.checked = value);
        changed();
    }
    for (const card of cards) {
        card.group.addEventListener('change', () => set(card.visible, card.group.checked));
        card.options.forEach(input => input.addEventListener('change', () => changed()));
    }
    find('#bring-all').addEventListener('change', event => set(matches, event.target.checked));
    undo.addEventListener('click', () => {
        all.forEach(input => input.checked = previous.has(input.value));
        previous = null;
        changed(false);
    });
    future?.addEventListener('change', () => changed(false));
    search.addEventListener('input', render);
    search.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
    [category,filter].forEach(el => el.addEventListener('change',render));
    find('[data-filters]').hidden = false;
    document.querySelector('.bring').addEventListener('submit', async e => {
        clearTimeout(timer);
        if (submitting || waiting || stale) return e.preventDefault();
        // Let a normal submit through. A second requestSubmit() inside the same
        // submit event is ignored by browsers, even after an already-resolved Promise.
        if (!saving) {
            submitting = true;
            return;
        }
        e.preventDefault();
        waiting = true;
        await running;
        waiting = false;
        if (!stale && e.target.isConnected) e.target.requestSubmit(e.submitter);
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden && dirty && !submitting) save();
    });
    window.addEventListener('pageshow', () => { submitting = false; render(); });
    render();
})();
</script>
