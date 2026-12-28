// Only the selected shop's private report is fetched. History holds controls, never orders.
const dashboard = document.querySelector('[data-shop-activity]');
if (dashboard) mount(dashboard);

function mount(root) {
    const $ = (selector) => root.querySelector(selector);
    const all = (selector) => Array.from(root.querySelectorAll(selector));
    const { today, endpoint, base } = root.dataset;
    const plot = $('[data-plot]'),
        tip = $('.md-tip'),
        modal = $('[data-popup]'),
        body = $('[data-body]');
    const money = (cents) => (cents / 100).toLocaleString('en-US', { style: 'currency', currency: 'USD' });
    const date = (day) => new Date(day + 'T12:00:00Z');
    const shift = (day, n) => new Date(+date(day) + n * 86400000).toISOString().slice(0, 10);
    const format = (day, year = false) =>
        date(day).toLocaleDateString('en-US', {
            month: 'short',
            day: 'numeric',
            year: year ? 'numeric' : undefined,
            timeZone: 'UTC',
        });
    const labels = {
        views: 'Shop views',
        sales: 'Net sales',
        pickups: 'Pickups',
        shipments: 'Shipped',
        unconfirmed: 'Unconfirmed fulfillment',
    };
    const colors = { views: '#226b9f', sales: '#11694f', pickups: '#b45625', shipments: '#6757a8' };
    const number = (n, key) => (n === null ? '—' : key === 'sales' ? money(n) : n.toLocaleString('en-US'));
    const series = (rows) =>
        rows.length === 1 ? format(rows[0].day) : format(rows[0].day) + ' – ' + format(rows.at(-1).day);
    const total = (rows, key) =>
        rows.every((r) => r[key] === null) ? null : rows.reduce((a, r) => a + (r[key] || 0), 0);
    const el = (tag, text, cls) => {
        const node = document.createElement(tag);
        if (text != null) node.textContent = text;
        if (cls) node.className = cls;
        return node;
    };
    function button(label, click) {
        const item = el('button', label);
        item.type = 'button';
        item.onclick = click;
        return item;
    }
    function row(parent, label, value, url) {
        const item = el(url ? 'a' : 'div', null, 'md-row');
        if (url) item.href = url;
        item.append(el('span', label), el('strong', value));
        parent.append(item);
        return item;
    }
    const state = {
        from: shift(today, -29),
        to: today,
        metric: 'sales',
        compare: 'previous',
        step: 1,
        ...history.state?.activity,
    };
    let current = [],
        previous = [],
        tracking,
        groups = [],
        index = -1,
        prepared = false,
        request;
    const remember = () => history.replaceState({ ...history.state, activity: { ...state } }, '');
    function popup(label) {
        $('#md-label').textContent = label;
        body.replaceChildren();
        if (!modal.open) modal.showModal();
        modal.scrollTop = 0;
    }
    $('[data-close]').onclick = () => modal.close();
    modal.addEventListener('click', (e) => {
        if (
            e.target === modal &&
            (e.clientX < modal.getBoundingClientRect().left ||
                e.clientX > modal.getBoundingClientRect().right ||
                e.clientY < modal.getBoundingClientRect().top ||
                e.clientY > modal.getBoundingClientRect().bottom)
        )
            modal.close();
    });
    modal.addEventListener('close', () => {
        delete state.detail;
        remember();
    });
    $('[data-dates]').onclick = () => {
        popup('Date range');
        const presets = el('div', null, 'md-presets');
        for (const n of [7, 30, 90])
            presets.append(button(n + ' days', () => changeDates(shift(today, 1 - n), today)));
        const form = el('form');
        const dates = ['from', 'to'].map((k) => {
            const label = el('label', k === 'from' ? 'From' : 'Through');
            const input = el('input');
            input.type = 'date';
            input.value = state[k];
            input.required = true;
            input.max = today;
            input.min = '2000-01-01';
            label.append(input);
            form.append(label);
            return input;
        });
        const error = el('small', 'Up to 90 days');
        error.setAttribute('role', 'status');
        form.append(error, el('button', 'Apply dates', 'md-green'));
        form.onsubmit = (e) => {
            e.preventDefault();
            const [start, end] = dates.map((field) => field.value);
            if (start > end || shift(start, 89) < end) {
                error.textContent = 'Choose 1 to 90 days in order.';
                return;
            }
            changeDates(start, end);
        };
        body.append(presets, form);
    };
    function changeDates(from, to) {
        modal.close();
        Object.assign(state, { from, to });
        index = -1;
        remember();
        load();
    }
    $('[data-compare]').onclick = () => {
        popup('Compare');
        const choices = [
            ['previous', 'Previous period'],
            ['pair', 'Pickups and shipping together'],
            ['none', 'No comparison'],
        ];
        for (const [key, label] of choices) {
            const choice = button(label, () => {
                state.compare = key;
                if (key === 'pair' && !['shipments', 'pickups'].includes(state.metric))
                    state.metric = 'pickups';
                modal.close();
                render();
            });
            choice.setAttribute('aria-pressed', String(state.compare === key));
            body.append(choice);
        }
    };
    for (const btn of all('[data-metric]'))
        btn.onclick = () => {
            state.metric = btn.dataset.metric;
            if (state.compare === 'pair' && !['pickups', 'shipments'].includes(state.metric))
                state.compare = 'previous';
            render();
        };
    for (const btn of all('[data-step]'))
        btn.onclick = () => {
            state.step = +btn.dataset.step;
            render();
        };
    function report(key, point = -1) {
        const rows = point >= 0 ? groups[point].rows : current;
        if (!rows?.length) return;
        popup(labels[key]);
        state.detail = { key, point };
        remember();
        const keys =
            state.compare === 'pair' && ['pickups', 'shipments'].includes(key)
                ? ['pickups', 'shipments']
                : [key];
        body.append(el('small', series(rows) + ' · ' + rows.at(-1).day.slice(0, 4)));
        for (const k of keys) {
            row(body, labels[k], number(total(rows, k), k));
            if (k === 'views') {
                const sources = new Map();
                for (const r of rows)
                    for (const [name, n] of Object.entries(r.sources))
                        sources.set(name, (sources.get(name) || 0) + n);
                for (const [name, n] of [...sources].sort((a, b) => b[1] - a[1]))
                    row(body, name, n.toLocaleString());
                body.append(
                    el(
                        'small',
                        tracking ? 'Tracking began ' + format(tracking, true) : 'No measured visits yet.',
                    ),
                );
                continue;
            }
            const count = rows.reduce((n, r) => n + r.order_counts[k], 0);
            const shown = rows.reduce((n, r) => n + r.orders[k].length, 0);
            if (!shown) body.append(el('small', 'No matching orders.'));
            if (count > shown)
                body.append(el('small', 'Showing ' + shown + ' of ' + count + ' · up to 25 per day.'));
            for (const r of [...rows].reverse())
                for (const order of r.orders[k]) {
                    const url = order.line_id
                        ? base +
                          '?tab=orders&detail=line-' +
                          Number(order.line_id) +
                          '#line-' +
                          Number(order.line_id)
                        : null;
                    row(
                        body,
                        order.label + ' · ' + format(r.day),
                        k === 'sales' ? money(order.net_cents) : url ? 'Open order' : 'Shopify',
                        url,
                    );
                }
        }
        if (point < 0 && groups.length > 1) {
            const details = el('details');
            details.append(el('summary', state.step === 1 ? 'Daily figures' : 'Weekly figures'));
            groups.forEach((g, i) =>
                details.append(button(series(g.rows) + ' · ' + number(g.a, key), () => report(key, i))),
            );
            body.append(details);
        } else if (point >= 0) body.append(button('Full period', () => report(key)));
    }
    $('[data-report]').onclick = () => report(state.metric);
    $('[data-unknown]').onclick = () => report('unconfirmed');
    function path(values, x, y) {
        let result = '';
        values.forEach((value, i) => {
            if (value === null) return;
            const px = x(i),
                py = y(value);
            if (i === 0 || values[i - 1] === null) result += 'M' + px + ',' + py + 'h0.01';
            else {
                const mid = (px + x(i - 1)) / 2;
                result += 'C' + mid + ',' + y(values[i - 1]) + ' ' + mid + ',' + py + ' ' + px + ',' + py;
            }
        });
        return result;
    }
    function render() {
        if (!current.length) return;
        remember();
        const { metric, step, compare } = state;
        const pair = compare === 'pair',
            second = pair ? (metric === 'pickups' ? 'shipments' : 'pickups') : metric;
        const reference = pair ? current : previous;
        for (const btn of all('[data-metric]')) {
            const k = btn.dataset.metric;
            const n = total(current, k),
                prev = total(previous, k);
            const known = k !== 'views' || previous[0].views !== null;
            const change = known && prev ? (n - prev) / prev : null;
            btn.setAttribute('aria-pressed', String(k === metric));
            btn.style.setProperty('--color', colors[k]);
            const main = btn.querySelector('strong'),
                hint = btn.querySelector('small');
            main.textContent = number(n, k);
            main.title = main.textContent;
            main.classList.toggle('md-long', main.textContent.length >= 10);
            hint.textContent =
                change === null
                    ? n === null
                        ? 'No data'
                        : known
                          ? ''
                          : 'Partial period'
                    : change.toLocaleString('en-US', {
                          style: 'percent',
                          maximumFractionDigits: 1,
                          signDisplay: 'exceptZero',
                      });
            hint.title = 'Compared with the previous period';
            hint.classList.toggle('md-fall', change < 0);
            const max = Math.max(...current.map((r) => r[k]), 1);
            const points = path(
                current.map((r) => r[k]),
                (i) => 2 + (i * 91) / Math.max(1, current.length - 1),
                (v) => 25 - (22 * v) / max,
            );
            btn.querySelector('.md-spark').innerHTML =
                '<path d="' +
                points +
                '" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" fill="none"/>';
        }
        for (const btn of all('[data-step]'))
            btn.setAttribute('aria-pressed', String(+btn.dataset.step === step));
        $('[data-compare]').setAttribute('aria-pressed', String(compare !== 'none'));
        $('[data-dates] span').textContent = series(current);
        $('[data-title]').textContent = pair ? 'Fulfillment' : labels[metric];
        $('[data-subtitle]').textContent = pair
            ? 'Completed orders'
            : {
                  sales: 'After discounts and refunds',
                  views: tracking ? 'Tracking since ' + format(tracking, true) : 'No view history yet',
                  pickups: 'Collected by shoppers',
                  shipments: 'Handed to a carrier',
              }[metric];
        groups = [];
        for (let i = 0; i < current.length; i += step) {
            const rows = current.slice(i, i + step),
                other = reference.slice(i, i + step);
            groups.push({ rows, other, a: total(rows, metric), b: total(other, second), second });
        }
        const legend = $('[data-legend]');
        legend.replaceChildren();
        for (const [name, color] of [
            [pair ? labels[metric] : series(current), colors[metric]],
            [pair ? labels[second] : series(previous), pair ? colors[second] : '#74869a'],
        ].slice(0, compare === 'none' ? 1 : 2)) {
            const tag = el('span', name);
            tag.style.setProperty('--color', color);
            legend.append(tag);
        }
        const unknown = total(current, 'unconfirmed');
        $('[data-unknown]').hidden = !unknown;
        $('[data-unknown]').textContent = 'Unconfirmed fulfillment · ' + unknown;
        index = -1;
        tip.hidden = true;
        plot.setAttribute('aria-valuemax', groups.length);
        draw();
    }
    let graph;
    function draw() {
        if (!groups.length || !plot.clientWidth) return;
        const width = plot.clientWidth,
            height = plot.clientHeight;
        const { metric, compare } = state,
            paired = compare === 'pair';
        const a = groups.map((g) => g.a),
            b = groups.map((g) => g.b);
        const max = Math.max(...a, ...(compare === 'none' ? [] : b), 0);
        const unit = metric === 'sales' ? 100 : 1;
        const raw = Math.max(max / unit / 4, 1);
        const magnitude = 10 ** Math.floor(Math.log10(raw));
        const tick = Math.ceil(raw / magnitude) * magnitude;
        const left = metric === 'sales' ? 60 : 40,
            range = width - left - 14;
        const x = (i) => left + range * (groups.length === 1 ? 0.5 : i / (groups.length - 1));
        const y = (v) => height - 30 - ((height - 47) * v) / (4 * tick * unit);
        graph = { x, y, left, range };
        const empty = $('.md-empty');
        empty.hidden = !!max;
        empty.textContent =
            metric === 'views'
                ? 'No recorded views in this period'
                : 'No ' +
                  (paired
                      ? 'completed orders'
                      : { sales: 'net sales', pickups: 'completed pickups', shipments: 'shipments' }[
                            metric
                        ]) +
                  ' in this period';
        let svg = '';
        for (let t = 0; t <= 4; t++) {
            const yy = y(t * tick * unit);
            const label =
                (metric === 'sales' ? '$' : '') +
                (tick * t).toLocaleString('en-US', { notation: 'compact', maximumSignificantDigits: 3 });
            svg +=
                '<path d="M' +
                left +
                ',' +
                yy +
                'H' +
                (width - 14) +
                '" stroke="#e6e7dc" stroke-dasharray="3 4"/><text x="' +
                (left - 8) +
                '" y="' +
                (yy + 4) +
                '" text-anchor="end">' +
                label +
                '</text>';
        }
        const marks = Math.min(groups.length, Math.max(2, Math.floor(range / 76)));
        for (let m = 0; m < marks; m++) {
            const i = Math.round((m * (groups.length - 1)) / Math.max(1, marks - 1));
            const anchor = m === 0 ? 'start' : m === marks - 1 ? 'end' : 'middle';
            svg +=
                '<text x="' +
                x(i) +
                '" y="' +
                (height - 6) +
                '" text-anchor="' +
                anchor +
                '">' +
                format(groups[i].rows[0].day) +
                '</text>';
        }
        const color = colors[metric];
        const line = path(a, x, y),
            start = a.findIndex((v) => v !== null);
        if (line && max)
            svg +=
                '<defs><linearGradient id="mdWash" x2="0" y2="1"><stop stop-color="' +
                color +
                '" stop-opacity=".17"/><stop offset="1" stop-color="' +
                color +
                '" stop-opacity="0"/></linearGradient></defs><path d="' +
                line +
                'L' +
                x(a.length - 1) +
                ',' +
                y(0) +
                'H' +
                x(start) +
                'Z" fill="url(#mdWash)"/>';
        if (compare !== 'none')
            svg +=
                '<path d="' +
                path(b, x, y) +
                '" fill="none" stroke="' +
                (paired ? colors[groups[0].second] : '#8297a6') +
                '" stroke-width="2" stroke-dasharray="5 5" stroke-linecap="round"/>';
        svg +=
            '<path d="' +
            line +
            '" fill="none" stroke="' +
            color +
            '" stroke-width="2.6" stroke-linecap="round"/>';
        if (a.at(-1) !== null)
            svg +=
                '<circle cx="' +
                x(a.length - 1) +
                '" cy="' +
                y(a.at(-1)) +
                '" r="4" fill="' +
                color +
                '" stroke="white" stroke-width="2"/>';
        plot.innerHTML =
            svg + '<line data-marker y1="6" y2="' + (height - 30) + '" stroke="#456555" opacity="0"/>';
        select(index < 0 ? groups.length - 1 : index, index >= 0);
    }
    function select(i, visible = true) {
        index = Math.max(0, Math.min(groups.length - 1, i));
        const g = groups[index];
        const x = graph.x(index);
        const marker = $('[data-marker]');
        marker.setAttribute('x1', x);
        marker.setAttribute('x2', x);
        marker.setAttribute('opacity', visible ? 1 : 0);
        const text = series(g.rows) + ' · ' + labels[state.metric] + ' ' + number(g.a, state.metric);
        tip.replaceChildren(el('strong', text));
        if (state.compare !== 'none')
            tip.append(
                el(
                    'span',
                    (state.compare === 'pair' ? labels[g.second] : series(g.other)) +
                        ' · ' +
                        number(g.b, g.second),
                ),
            );
        plot.setAttribute('aria-valuenow', index + 1);
        plot.setAttribute('aria-valuetext', tip.innerText || text);
        tip.hidden = !visible;
        tip.style.left =
            Math.max(0, Math.min(plot.clientWidth - tip.offsetWidth, x - tip.offsetWidth / 2)) + 'px';
        if (!visible) index = -1;
    }
    const hit = (e) =>
        Math.round(
            ((e.clientX - plot.getBoundingClientRect().left - graph.left) / graph.range) *
                (groups.length - 1),
        );
    plot.onpointermove = (e) => {
        if (e.pointerType !== 'touch' && graph) select(hit(e));
    };
    plot.onpointerleave = () => {
        if (index >= 0) select(index, false);
    };
    plot.onclick = (e) => {
        if (graph) {
            select(hit(e));
            report(state.metric, index);
        }
    };
    plot.onkeydown = (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            report(state.metric, index < 0 ? groups.length - 1 : index);
        }
        if (['ArrowRight', 'ArrowLeft', 'Home', 'End'].includes(e.key)) {
            e.preventDefault();
            select(
                e.key === 'Home'
                    ? 0
                    : e.key === 'End'
                      ? groups.length - 1
                      : index < 0
                        ? 0
                        : index + (e.key === 'ArrowRight' ? 1 : -1),
            );
        }
    };
    plot.onblur = () => {
        if (index >= 0) select(index, false);
    };
    new ResizeObserver(draw).observe(plot);
    function prepare() {
        if (prepared) return;
        prepared = true;
        const tasks = root.nextElementSibling,
            lead = tasks.querySelector('.mb-maker-next');
        const priorities = $('[data-priorities]');
        if (root.dataset.urgent === '1') {
            lead.classList.add('md-priority');
            root.before(lead);
        } else priorities.append(lead);
        const queue = tasks.querySelector('.mb-maker-queue');
        if (queue) priorities.append(queue);
        tasks.hidden = true;
        $('[data-operations]').hidden = false;
    }
    async function load() {
        const started = (request = new AbortController());
        root.hidden = false;
        $('[data-results]').hidden = true;
        $('[data-products]').closest('section').hidden = true;
        $('[data-load]').hidden = false;
        $('[data-load]').textContent = 'Loading shop activity…';
        try {
            const url = new URL(endpoint);
            url.searchParams.set('from', state.from);
            url.searchParams.set('to', state.to);
            const res = await fetch(url, {
                headers: { Accept: 'application/json' },
                signal: started.signal,
                cache: 'no-store',
            });
            if (!res.ok) throw Error();
            const data = await res.json();
            if (request !== started) return;
            const days = Object.entries(data.days).map(([day, row]) => ({ day, ...row }));
            current = days.slice(days.length / 2);
            previous = days.slice(0, days.length / 2);
            tracking = data.tracking;
            $('[data-results]').hidden = false;
            $('[data-load]').hidden = true;
            const items = $('[data-products]');
            items.replaceChildren();
            items.closest('section').hidden = false;
            if (!data.products.length) items.append(el('small', 'No marketplace items sold in this period.'));
            else
                for (const product of data.products.slice(0, 4))
                    row(
                        items,
                        product.title + ' · ' + product.units + ' sold',
                        money(product.net),
                        base + '?tab=products' + (product.id ? '&detail=product-' + product.id : '#products'),
                    );
            render();
            prepare();
            if (state.detail) report(state.detail.key, state.detail.point);
        } catch {
            if (request !== started) return;
            $('[data-load]').hidden = false;
            $('[data-load]').replaceChildren('Activity unavailable. ', button('Try again', load));
        }
    }
    load();
}
