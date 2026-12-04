/* The same search control and matcher used by the campus demo and Teams. */
(() => {
    const host = document.getElementById('packing-search');
    const engine = window.EverbranchSearch;
    if (!host || !engine) return;

    const { order, endpoint, tenant, slug, user } = host.dataset;
    const documents = [];
    const localTargets = new Map();
    const orderTitle = 'Order #' + order;

    function add(id, type, title, body, node, action, identifier) {
        if (!node) return;
        documents.push({ id, type, title, body, identifier, context: type === 'order' ? host.dataset.source : orderTitle });
        localTargets.set(id, { node, action });
    }

    add('order', 'order', orderTitle, host.dataset.status, document.getElementById('order-title'), 'focus', order);
    document.querySelectorAll('.items-panel .item-list > .item').forEach((item, index) => {
        const title = item.querySelector('.item-title').textContent.trim();
        const variant = item.querySelector('.item-meta')?.textContent.trim();
        const choices = Array.from(item.querySelectorAll('.choices dd'), value => value.textContent.trim());
        add('line-' + index, 'item', title, [variant, ...choices].filter(Boolean).join(' · '), item, 'focus');
    });
    add('slip', 'command', 'View packing slip', 'Packing list with quantities and bundle choices',
        document.querySelector('[data-dialog="slip-dialog"]'), 'click');
    const shipping = document.querySelector('.ship-body .button');
    if (shipping) add('shipping', 'command', shipping.textContent.replace('↗', '').trim(),
        document.querySelector('.ship-note')?.textContent.trim() || 'Shipping and labels', shipping, 'click');
    const test = document.querySelector('[data-dialog="printer-dialog"], .ship-body a[target="_blank"]');
    if (test && /test/i.test(test.textContent)) add('test', 'command', 'Test the 4 × 6 printer', 'DYMO calibration · No postage', test, 'click');
    add('postage', 'command', 'Compare postage', 'Cheapest shipping rates · EasyPost · Shopify · Pirate Ship',
        document.querySelector('#postage > summary'), 'details');
    add('jar', 'reference', '16 oz jar dimensions', 'Finished candle · Bare glass · Supplier case',
        document.querySelector('.vessel-reference summary'), 'details');

    function destination(raw) {
        if (typeof raw !== 'string' || !raw || raw === '#') return null;
        try {
            const url = new URL(raw, location.origin);
            if (url.origin !== location.origin || !['http:', 'https:'].includes(url.protocol) || url.username || url.password) return null;
            if (url.searchParams.has('tenant') && ![tenant, slug].includes(url.searchParams.get('tenant'))) return null;
            url.searchParams.set('tenant', tenant);
            return url.href;
        } catch { return null; }
    }

    async function workspace(q, signal) {
        const url = new URL(endpoint, location.origin);
        url.searchParams.set('q', q);
        url.searchParams.set('limit', '20');
        const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store', signal });
        if (!response.ok) throw new Error('Workspace search is unavailable.');
        const payload = await response.json();
        if (String(payload.audience?.user_id) !== user || String(payload.audience?.tenant_id) !== tenant) {
            throw new Error('Your workspace changed. Reopen the order to search it.');
        }
        return (payload.results || []).flatMap(row => {
            const href = destination(row.url);
            if (!href || !row.title || row.action) return [];
            return [{ id: 'workspace-' + href, type: row.type, title: row.title, snippet: row.subtitle,
                context: 'Workspace', target: { kind: 'app', url: href } }];
        });
    }

    const palette = engine.palette({
        host, id: 'packing-desk', scope: ['packing', user, tenant, host.dataset.source, order].join(':'),
        filterKeys: [],
        inputDelay: 0,
        beforeOpen() {
            if (window.matchMedia('(min-width: 651px)').matches && host.getBoundingClientRect().top < 0) {
                host.scrollIntoView({ block: 'start', behavior: 'instant' });
            }
        },
        remember: row => localTargets.has(row.id),
        async search({ q, recent, limit, cursor, signal, onProgress }) {
            const number = /^#?(\d+)$/.exec(q.trim());
            const matches = number ? documents.filter(doc => doc.type === 'order' && order.startsWith(number[1])) :
                q.trim() ? engine.search(documents, q) :
                [...new Set([...recent.map(id => documents.find(doc => doc.id === id)).filter(Boolean),
                    ...documents.filter(doc => doc.type === 'order' || doc.type === 'command')])];
            const offset = Number(cursor) || 0;
            const page = rows => ({ items: rows.slice(offset, offset + limit),
                next_cursor: rows.length > offset + limit ? String(offset + limit) : null });
            if (!endpoint || q.trim().length < 2 || q.trim().startsWith('>')) return page(matches);
            if (!cursor && matches.length && onProgress?.(page(matches)) === false) return page(matches);
            try {
                // Paint the current order immediately and coalesce typing before querying the workspace.
                if (!cursor) await new Promise(resolve => setTimeout(resolve, 110));
                if (signal.aborted) throw new DOMException('Search changed', 'AbortError');
                const remote = await workspace(q, signal);
                const byUrl = new Map();
                for (const row of remote) {
                    if (new URL(row.target.url).pathname !== location.pathname && !byUrl.has(row.target.url)) {
                        byUrl.set(row.target.url, row);
                    }
                }
                return page([...matches, ...byUrl.values()]);
            } catch (error) {
                if (signal.aborted) throw error;
                return { ...page(matches), partial_notice: error.message.includes('workspace changed') ? error.message :
                    'Workspace results could not load. You can still search this order.' };
            }
        },
        async open(row, current) {
            if (!current()) return false;
            const local = localTargets.get(row.id);
            if (local) {
                if (local.action === 'click') local.node.click();
                else {
                    if (local.action === 'details') local.node.closest('details').open = true;
                    local.node.dataset.packingFocus = '';
                    local.node.tabIndex = -1;
                    local.node.focus({ preventScroll: true });
                    local.node.scrollIntoView({ block: 'center' });
                }
                return true;
            }
            const href = destination(row.target?.url);
            if (!href) return false;
            location.assign(href);
            return true;
        },
    });
    const label = endpoint ? 'Search this order and workspace' : 'Search this order';
    palette.input.placeholder = label;
    palette.input.maxLength = 120;
    palette.input.setAttribute('aria-label', label);
    palette.input.setAttribute('autocapitalize', 'none');
    palette.panel.querySelector('.eb-search-head strong').textContent = label;
    palette.input.addEventListener('click', () => { if (palette.panel.hidden) palette.show(); });
    window.addEventListener('pagehide', () => palette.close(false));
})();
