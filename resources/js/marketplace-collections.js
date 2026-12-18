// A collection is a way to select existing options. Only the reviewed IDs go to checkout setup.
const host = document.querySelector('[data-catalog-collections]');
if (host && typeof HTMLDialogElement !== 'undefined' && HTMLDialogElement.prototype.showModal) setupCatalog(host);

function setupCatalog(root) {
    const find = selector => root.querySelector(selector);
    const form = find('form');
    const dialog = find('dialog');
    const limit = Number(root.dataset.limit);
    const picked = new Set();
    const variants = new Map();
    const sections = [];
    const consent = form.elements.confirm_collection;
    const send = dialog.querySelector('[type=submit]');
    const review = find('[data-check]');
    let previous, busy = 0;

    function el(tag, text, className) {
        const node = document.createElement(tag);
        if (text) node.textContent = text;
        if (className) node.className = className;
        return node;
    }
    function button(text, fn) {
        const node = el('button', text);
        node.type = 'button';
        node.addEventListener('click', fn);
        return node;
    }
    function check(label, onChange) {
        const box = el('input');
        box.type = 'checkbox';
        box.setAttribute('aria-label', label);
        box.addEventListener('change', () => onChange(box.checked));
        return box;
    }
    function state(box, ids) {
        const count = ids.filter(id => picked.has(id)).length;
        box.checked = count > 0 && count === ids.length;
        box.indeterminate = count > 0 && count < ids.length;
        box.disabled = !ids.length;
        return count;
    }
    function choose(ids, value) {
        previous = new Set(picked);
        for (const id of ids) {
            if (value) picked.add(id);
            else picked.delete(id);
        }
        update();
    }
    function summary() {
        const products = new Set([...picked].map(id => variants.get(id).product)).size;
        return products + (products === 1 ? ' product' : ' products') + ' · ' + picked.size + (picked.size === 1 ? ' variant' : ' variants');
    }
    function update() {
        for (const section of sections) section.refresh?.();
        find('[data-picked]').textContent = picked.size > limit ? 'Choose up to ' + limit + ' variants per review' : picked.size + ' chosen';
        form.hidden = !picked.size && !previous;
        find('[data-undo]').disabled = !previous;
        find('[data-undo]').hidden = !previous;
        find('[data-clear]').hidden = !picked.size;
        find('[data-clear]').disabled = !picked.size;
        review.disabled = !picked.size || busy > 0 || picked.size > limit;
    }
    function productCard(product, token, parent) {
        const card = el('article', '', 'mc-item');
        const row = el('label', '', 'mc-product');
        const ids = product.variants.filter(v => !v.shared).map(v => v.id);
        const all = check('Choose all variants of ' + product.title, checked => choose(ids, checked));
        const title = el('span');
        const price = el('small');
        const min = Math.min(...product.variants.map(v => Number(v.price)));
        const varies = product.variants.some(v => Number(v.price) !== min);
        price.textContent = (varies ? 'From ' : '') + '$' + min.toFixed(2);
        if (!product.variants.some(v => v.available)) price.textContent += ' · Sold out';
        const initial = el('span', product.title.charAt(0), 'mc-photo');
        if (product.photo) {
            const img = el('img', '', 'mc-photo');
            img.alt = '';
            img.loading = 'lazy';
            img.referrerPolicy = 'no-referrer';
            img.addEventListener('error', () => img.replaceWith(initial));
            img.src = product.photo;
            row.append(img);
        } else row.append(initial);
        const more = el('details', '', 'mc-options');
        const label = el('summary');
        label.setAttribute('aria-haspopup', 'dialog');
        more.append(label);
        const inputs = [];
        for (const v of product.variants) {
            const desc = v.title === 'Default Title' ? '' : v.title;
            if (!v.shared && !variants.has(v.id)) {
                variants.set(v.id, {token, product:product.id, title:product.title, option:desc, price:v.price});
            }
            const option = el('label');
            if (!v.shared) {
                const box = check(product.title + ' ' + desc, checked => choose([v.id], checked));
                option.append(box);
                inputs.push([box, v.id]);
            }
            option.append(el('span', (desc || 'Standard') + (!v.available ? ' · Sold out' : '')), el('small', v.shared ? 'Already shared' : '$' + v.price));
            more.append(option);
        }
        label.addEventListener('mm-variants', event => {
            previous = new Set(picked);
            inputs.forEach(([, id], i) => {
                if (event.detail[i]) picked.add(id);
                else picked.delete(id);
            });
            update();
        });
        title.append(el('strong', product.title), price);
        if (product.variants.length === 1 && product.variants[0].title !== 'Default Title') title.append(el('small', product.variants[0].title));
        if (!ids.length) title.append(el('small','Already shared'));
        row.append(title, all);
        card.append(row);
        if (product.variants.length > 1) card.append(more);
        parent.append(card);
        return {card, ids, title:product.title.toLowerCase(), refresh() {
            const n = state(all, ids);
            label.textContent = n && n < ids.length ? n + ' of ' + ids.length + ' chosen' : product.variants.length + ' variants';
            card.classList.toggle('mc-picked', n > 0);
            inputs.forEach(([box, id]) => box.checked = picked.has(id));
        }};
    }
    for (const section of root.querySelectorAll('[data-group-id]')) {
        const key = section.dataset.groupId;
        const toggle = section.querySelector('[data-expand]');
        const whole = section.querySelector('[data-entire]');
        const fullLabel = whole?.getAttribute('aria-label');
        const inside = section.querySelector('[data-inside]');
        const status = section.querySelector('[data-feedback]');
        const total = section.querySelector('[data-total]');
        const shopCount = parseInt(total.textContent, 10);
        const entry = {section, name:toggle.querySelector('strong').textContent.toLowerCase()};
        sections.push(entry);
        const products = new Map();
        let loaded = false, loading = false, cursor = null, incomplete = false;
        const search = el('input');
        search.type = 'search';
        search.placeholder = 'Find a product';
        search.setAttribute('aria-label', 'Find a product in ' + entry.name);
        const options = el('div', '', 'mc-tools');
        options.hidden = true;
        const matching = el('label');
        const shown = () => [...products.values()].filter(item => !item.card.hidden).flatMap(item => item.ids);
        const selectShown = check('Select all shown on this page', checked => choose(shown(), checked));
        matching.append(selectShown, 'Select all shown on this page');
        options.append(search, matching);
        const grid = el('div', '', 'mc-products');
        const note = el('p');
        note.hidden = true;
        const loadMore = button('Load more products', () => load(false));
        loadMore.className = 'mc-more';
        loadMore.hidden = true;
        inside.append(options, grid, note, loadMore);
        function refresh() {
            const term = search.value.toLowerCase().trim();
            for (const item of products.values()) {
                item.card.hidden = !item.title.includes(term);
                item.refresh();
            }
            const visible = shown();
            const n = whole ? state(whole, visible) : visible.filter(id => picked.has(id)).length;
            if (whole) {
                whole.disabled = loading || !visible.length || !!cursor || incomplete;
                whole.setAttribute('aria-label', term ? 'Matching products in ' + entry.name : fullLabel);
            }
            const matches = [...products.values()].filter(item => !item.card.hidden).length;
            const count = term ? matches + (matches === 1 ? ' match' : ' matches') :
                cursor ? products.size + ' loaded' :
                shopCount > products.size ? products.size + ' of ' + shopCount + ' published' :
                products.size + (products.size === 1 ? ' product' : ' products');
            total.textContent = count + (n ? ' · ' + n + ' chosen' : '');
            state(selectShown, visible);
            options.hidden = !products.size;
            loadMore.hidden = !cursor;
            note.textContent = incomplete ? 'Some products have too many variants for a single review. Choose from the products shown.' :
                cursor ? 'More products are available. Load the rest to choose the whole collection.' :
                !products.size ? 'No published products available here.' :
                !grid.querySelector('article:not([hidden])') ? 'No matching products. Clear the search to see everything.' : '';
            note.hidden = !note.textContent;
        }
        search.addEventListener('input', refresh);
        async function load(select) {
            if (loading) return;
            loading = true;
            busy++;
            review.disabled = true;
            status.hidden = false;
            status.textContent = 'Loading products…';
            loadMore.disabled = true;
            if (whole) whole.disabled = true;
            try {
                const url = new URL(root.dataset.source, location.href);
                url.searchParams.set('picker', '1');
                if (key !== 'catalog') url.searchParams.set('collection', key);
                if (cursor) url.searchParams.set('after', cursor);
                const response = await fetch(url, {headers:{Accept:'application/json'}, signal:AbortSignal.timeout(30000)});
                if (!response.ok) throw new Error('collection');
                const page = await response.json();
                if (!Array.isArray(page.products) || !page.review || !section.isConnected) throw new Error('page');
                for (const product of page.products) {
                    if (!products.has(product.id)) products.set(product.id, productCard(product, page.review, grid));
                }
                cursor = page.next;
                incomplete ||= !!page.oversize.length;
                loaded = true;
                entry.refresh = refresh;
                status.hidden = true;
                if (select && !cursor && !incomplete && products.size) {
                    choose([...products.values()].flatMap(p => p.ids), true);
                } else if (select) expand(true);
            } catch {
                if (whole) {whole.checked = false; whole.disabled = false;}
                status.replaceChildren('Could not load products. ', button('Try again', () => load(false)));
                status.hidden = false;
            } finally {
                busy--;
                loading = false;
                loadMore.disabled = false;
                update();
            }
        }
        function expand(open) {
            toggle.setAttribute('aria-expanded', String(open));
            inside.hidden = !open;
            if (open && !loaded) load(false);
        }
        whole?.addEventListener('change', () => {
            if (!loaded) return load(true);
            choose(shown(), whole.checked);
        });
        toggle.addEventListener('click', () => expand(inside.hidden));
        if (root.dataset.open === key || (key === 'catalog' && sections.length === 1)) expand(true);
    }
    find('[data-find-group]').addEventListener('input', event => {
        const text = event.target.value.toLowerCase().trim();
        for (const g of sections) g.section.hidden = !g.name.includes(text);
        find('[data-zero]').hidden = sections.some(g => !g.section.hidden);
    });
    find('[data-undo]').onclick = () => {
        if (!previous) return;
        picked.clear();
        previous.forEach(id => picked.add(id));
        previous = null;
        update();
    };
    find('[data-clear]').onclick = () => choose([...picked], false);
    const searchToggle = find('[data-search-toggle]');
    searchToggle.hidden = false;
    searchToggle.onclick = () => {
        const filters = find('[data-group-filters]');
        filters.hidden = !filters.hidden;
        searchToggle.setAttribute('aria-expanded', String(!filters.hidden));
        const input = find('[data-find-group]');
        if (filters.hidden) {
            input.value = '';
            input.dispatchEvent(new Event('input'));
        } else input.focus();
    };
    const size = find('[data-size]');
    function enlarge(expanded) {
        root.classList.toggle('mc-wide', expanded);
        size.textContent = expanded ? 'Done' : 'Expand workspace';
        size.setAttribute('aria-pressed', String(expanded));
        root.scrollIntoView({block:'start'});
    }
    size.onclick = () => enlarge(!root.classList.contains('mc-wide'));
    root.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !dialog.open && root.classList.contains('mc-wide')) enlarge(false);
    });
    review.onclick = () => {
        const list = dialog.querySelector('ul');
        list.replaceChildren();
        const rows = new Map();
        for (const id of picked) {
            const v = variants.get(id);
            if (!rows.has(v.product)) {
                const row = el('li');
                row.append(el('strong',v.title));
                list.append(row);
                rows.set(v.product,row);
            }
            rows.get(v.product).append(el('span',(v.option ? v.option + ' · ' : '') + '$' + v.price));
        }
        dialog.querySelector('h2').textContent = summary();
        consent.checked = false;
        send.disabled = true;
        dialog.showModal();
        list.scrollTop = 0;
    };
    consent.onchange = () => send.disabled = !consent.checked;
    find('[data-close]').onclick = () => dialog.close();
    form.addEventListener('submit', event => {
        if (!dialog.open || !consent.checked || review.disabled) return event.preventDefault();
        send.disabled = true;
    });
    form.addEventListener('formdata', event => {
        if (!dialog.open || !consent.checked || !picked.size) return;
        event.formData.append('share', '1');
        const tokens = new Set();
        for (const id of picked) {
            tokens.add(variants.get(id).token);
            event.formData.append('variants[]', id);
        }
        for (const token of tokens) event.formData.append('reviews[]', token);
    });
    window.addEventListener('pageshow', () => {if (dialog.open) dialog.close();update();});
    update();
    document.querySelector('[data-static-chooser]').hidden = true;
    root.hidden = false;
}
