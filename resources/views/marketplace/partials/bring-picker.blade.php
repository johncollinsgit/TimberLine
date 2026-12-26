<script>
(() => {
    const form = document.querySelector('#bring-picker');
    if (!form) return;
    const direct = form.hasAttribute('data-direct-product');
    const find = selector => form.querySelector(selector);
    const search = find('#bring-search'), filter = find('#bring-show'), bulk = find('#bring-all');
    const future = find('[name=future]'), undo = find('#bring-undo'), status = find('#bring-status');
    const source = find('[data-source]');
    const searchButton = document.querySelector('.bring-picker-head [data-search-toggle]');
    const collections = new Map(Array.from(form.querySelectorAll('[data-collection]'), row => [row.dataset.collection, {
        row,
        title: row.querySelector('strong').textContent,
        tally: row.querySelector('[data-products]'),
        check: row.querySelector('[data-collection-check]'),
        label: row.querySelector('[data-chosen]'),
        panel: row.querySelector('details'),
        grid: row.querySelector('.bring-grid'),
        products: [],
        entries: [],
    }]));
    // One form field per variant. Collections sharing a product mirror the same checked state.
    const all = Array.from(source.querySelectorAll('input[name="selected[]"]'));
    if (!direct) {
        for (const card of source.querySelectorAll('.bring-card')) {
            const options = Array.from(card.querySelectorAll('.bring-option input'));
            const product = {card, options, text:card.textContent.toLowerCase()};
            for (const key of JSON.parse(card.dataset.categories)) {
                const collection = collections.get(key);
                collection.products.push(product);
            }
        }
    }
    const selected = () => all.filter(input => input.checked).map(input => input.value);
    let matches = [], previous = null, timer, running = Promise.resolve(), dirty = false, stale = false;

    function sync(input, options) {
        const picked = options.filter(option => option.checked).length;
        input.checked = picked > 0 && picked === options.length;
        input.indeterminate = picked > 0 && !input.checked;
        return picked;
    }

    function populate(collection) {
        if (collection.views) return;
        collection.views = collection.products.map(product => {
            const el = product.card.cloneNode(true);
            const check = el.querySelector('[data-group]');
            check.hidden = false;
            check.addEventListener('change', () => set(product.options, check.checked));
            const choices = Array.from(el.querySelectorAll('.bring-option input'));
            choices.forEach((input, index) => {
                input.removeAttribute('name');
                input.addEventListener('change', () => set([product.options[index]], input.checked));
            });
            const trigger = el.querySelector('.bring-variants summary');
            if (typeof HTMLDialogElement !== 'undefined' && HTMLDialogElement.prototype.showModal) trigger.setAttribute('aria-haspopup', 'dialog');
            trigger.addEventListener('mm-variants', event => {
                product.options.forEach((input, i) => input.checked = event.detail[i]);
                changed();
            });
            collection.grid.appendChild(el);
            return {el, check, choices, label: el.querySelector('[data-option-count]')};
        });
    }

    function render() {
        if (direct) return renderActions();
        const visible = new Set();
        const needle = search.value.trim().toLowerCase();
        let rows = 0;
        for (const collection of collections.values()) {
            const {check, panel, label, entries, products, row, title} = collection;
            // A collection checkbox may only change the options matching the current filters.
            entries.length = 0;
            const collectionMatches = title.toLowerCase().includes(needle);
            if (panel.open) populate(collection);
            let shown = 0;
            products.forEach((product, index) => {
                const {options, text} = product;
                const matching = !collectionMatches && !text.includes(needle) ? [] :
                    filter.value ? options.filter(input => input.checked === (filter.value === 'yes')) : options;
                const found = matching.length > 0;
                if (found) {
                    shown++;
                    entries.push(...matching);
                    if (dialogs) matching.forEach(input => visible.add(input));
                }
                if (!panel.open) return;
                const view = collection.views[index];
                view.el.hidden = !found;
                if (!found) return;
                const chosen = sync(view.check, options);
                view.label.textContent = chosen ? chosen + ' of ' + options.length + ' chosen'
                    : options.length + (options.length === 1 ? ' option' : ' options');
                matching.forEach(input => visible.add(input));
                options.forEach((input, i) => {
                    view.choices[i].checked = input.checked;
                });
            });
            const picked = sync(check, entries);
            const filtered = !!needle || !!filter.value;
            collection.tally.textContent = filtered ? shown + (shown === 1 ? ' match' : ' matches')
                : shown + (shown === 1 ? ' product' : ' products');
            check.setAttribute('aria-label', (filtered ? 'Matching options in ' : 'All products and options in ') + title);
            label.textContent = picked ? ' · ' + picked + ' chosen' : '';
            row.hidden = !shown;
            if (shown) rows++;
        }
        matches = Array.from(visible);
        const expanded = [...collections.values()].some(c => c.panel.open);
        find('.bring-filter').hidden = !expanded && !search.value && !filter.value && !searchButton.matches('[aria-expanded=true]');
        find('#bring-matches').hidden = !!rows;
        find('#bring-matches').textContent = rows ? rows + (rows === 1 ? ' collection' : ' collections') : 'No matches. Try another search.';
        bulk.parentElement.hidden = !matches.length;
        if (dialogs) {
            find('[data-all-label]').textContent = needle || filter.value ? 'Select all matches' : 'Select all products';
        }
        sync(bulk, matches);
        renderActions();
    }

    function renderActions() {
        const count = selected().length;
        find('#bring-count').textContent = count + ' chosen';
        find('.bring-rail').hidden = !direct && !count && !previous && !dirty && !stale;
        undo.hidden = !previous;
        find('[value=review]').disabled = count === 0;
        if (future) {
            find('[data-auto]').hidden = !count && !future.checked;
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
                document.querySelector('.bring [data-discard]')?.removeAttribute('hidden');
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
    // Shopify collections are a single editing step. Only Done commits to the original form.
    function chooseProducts(collection, trigger) {
        const available = new Set(collection.entries);
        const products = collection.products.filter(p => p.options.some(option => available.has(option)));
        if (!products.length) return;
        const single = products.length === 1;
        const dialog = document.createElement('dialog');
        dialog.className = 'mm-option-modal';
        dialog.setAttribute('aria-labelledby', 'bring-options-heading');
        dialog.innerHTML = '<div class="mv-heading"><h2 id="bring-options-heading"></h2><button type="button" data-dismiss aria-label="Cancel changes"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M6 18 18 6"/></svg></button></div>'
            + '<input class="mv-search" type="search" aria-label="Search products" placeholder="Search products" hidden>'
            + '<label class="mv-all"><input type="checkbox"><span></span></label>'
            + '<div class="mv-list"><div class="mv-empty" hidden>No matching products</div></div>'
            + '<div class="mv-actions"><span role="status"></span><button type="button" data-done>Done</button></div>';
        const heading = dialog.querySelector('h2');
        heading.textContent = single ? products[0].card.querySelector('.bring-title').textContent : collection.title;
        const list = dialog.querySelector('.mv-list');
        const query = dialog.querySelector('.mv-search');
        const selectAll = dialog.querySelector('.mv-all input');
        const choices = [];
        const rows = products.map(({card, options, text}) => {
            const group = document.createElement('div');
            const name = document.createElement('strong');
            name.className = 'mv-product';
            name.textContent = card.querySelector('.bring-title').textContent;
            if (!single) group.append(name);
            const photo = card.querySelector('.bring-photo img')?.cloneNode();
            if (photo) {
                photo.alt = '';
                photo.addEventListener('error', () => photo.remove(), {once:true});
                (single ? heading.parentElement : name).prepend(photo);
            }
            for (const original of options) {
                if (!available.has(original)) continue;
                const label = original.closest('label').cloneNode(true);
                label.className = '';
                const input = label.querySelector('input');
                input.removeAttribute('name');
                input.checked = original.checked;
                choices.push({input, original, group});
                group.append(label);
            }
            list.append(group);
            return {group, text};
        });
        query.hidden = products.length < 5;
        function update() {
            for (const row of rows) row.group.hidden = !row.text.includes(query.value.trim().toLowerCase());
            const shown = choices.filter(item => !item.group.hidden).map(item => item.input);
            selectAll.parentElement.hidden = shown.length < 2;
            selectAll.nextElementSibling.textContent = query.value ? 'All matches' : single ? 'All variants' : 'Select all products';
            sync(selectAll, shown);
            list.querySelector('.mv-empty').hidden = !!shown.length;
            dialog.querySelector('[role=status]').textContent = choices.filter(item => item.input.checked).length + ' of ' + choices.length + ' chosen';
        }
        selectAll.onchange = () => {
            for (const item of choices) if (!item.group.hidden) item.input.checked = selectAll.checked;
            update();
        };
        query.oninput = () => { update(); list.scrollTop = 0; };
        list.onchange = update;
        dialog.querySelector('[data-dismiss]').onclick = () => dialog.close();
        dialog.querySelector('[data-done]').onclick = () => {
            if (choices.some(({input, original}) => input.checked !== original.checked)) {
                for (const {input, original} of choices) original.checked = input.checked;
                changed();
            }
            dialog.close();
        };
        dialog.addEventListener('close', () => {
            dialog.remove();
            if (!collection.row.hidden) trigger.focus({preventScroll:true});
            else search.focus({preventScroll:true});
        }, {once:true});
        update();
        document.body.append(dialog);
        dialog.showModal();
    }
    const dialogs = form.hasAttribute('data-store-picker') && typeof HTMLDialogElement !== 'undefined' && HTMLDialogElement.prototype.showModal;
    for (const collection of collections.values()) {
        if (dialogs) {
            const trigger = collection.panel.querySelector('summary');
            trigger.setAttribute('aria-haspopup','dialog');
            trigger.addEventListener('click', e => {
                e.preventDefault();
                chooseProducts(collection, trigger);
            });
        }
        collection.panel.addEventListener('toggle', render);
        collection.check.addEventListener('change', () => set(collection.entries, collection.check.checked));
    }
    bulk?.addEventListener('change', event => set(matches, event.target.checked));
    undo.addEventListener('click', () => {
        all.forEach(input => input.checked = previous.has(input.value));
        previous = null;
        changed(false);
    });
    future?.addEventListener('change', () => changed(false));
    if (direct) {
        all.forEach(input => input.addEventListener('change', () => changed()));
    } else {
        search.addEventListener('input', render);
        search.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
        filter.addEventListener('change', render);
        searchButton.hidden = false;
        searchButton.onclick = () => {
            const open = searchButton.getAttribute('aria-expanded') === 'false';
            searchButton.setAttribute('aria-expanded',String(open));
            if (!open) { search.value = ''; filter.value = ''; }
            render();
            if (open) search.focus();
        };
        source.hidden = true;
        find('[data-filters]').hidden = false;
    }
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
    if (dialogs && collections.size === 1 && find('[name=initial_store]')) {
        const collection = collections.values().next().value;
        chooseProducts(collection, collection.panel.querySelector('summary'));
    }
})();
</script>
