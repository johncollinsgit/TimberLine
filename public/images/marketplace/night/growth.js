// Aggregate owner view. Browser-session counts, page loads and paid orders have different denominators.
window.NightWatchGrowth = (root, go) => {
    'use strict';
    const el = s => root.querySelector(s);
    const all = s => [...root.querySelectorAll(s)];
    const make = (tag, label, cls) => {
        const element = document.createElement(tag);
        if (label != null) element.textContent = label;
        if (cls) element.className = cls;
        return element;
    };
    const btn = (label, handler, cls) => {
        const b = make('button', label, cls);
        b.type = 'button';
        b.onclick = handler;
        return b;
    };
    const select = (button, on) => button.setAttribute('aria-pressed', String(on));
    const number = n => n == null ? '—' : n.toLocaleString('en-US');
    const percent = (n, total) => total ? (n / total * 100).toLocaleString('en-US', {maximumFractionDigits: 1}) + '%' : '—';
    const duration = s => s == null ? '—' : s < 60 ? Math.round(s)+'s' : s < 3600 ? Math.round(s/60)+' min' :
        s < 86400 ? +(s/3600).toFixed(1)+' hr' : +(s/86400).toFixed(1)+' days';
    const stamp = (day, year = false) => new Date(day+'T12:00:00').toLocaleDateString('en-US', {
        month:'short', day:'numeric', year:year ? 'numeric' : undefined
    });
    const line = (title, value, action) => {
        const item = action ? btn(null, action, 'nw-line') : make('div', null, 'nw-line');
        item.append(make('span', title), make('b', typeof value === 'number' ? number(value) : value));
        return item;
    };
    const sum = (rows, key) => {
        const valid = rows.filter(r => r[key] != null);
        return valid.length ? valid.reduce((a, r) => a + r[key], 0) : null;
    };
    const actions = {link:'Links', button:'Buttons', search:'Search', join:'Join', plus:'Maker Plus', bag:'Bag', checkout:'Checkout', media:'Media'};
    const clicks = p => Object.keys(actions).reduce((n, key) => n + (p?.[key] || 0), 0);
    const network = window.NightWatchNetwork({el, all, make, btn, select, number, line, stamp, clicks});
    const screen = el('#nw-growth');
    let panel, data, series, range, page, day, metric = 'visits', milestone = 'abandoned';

    function summaries(id, stats, selected, action) {
        const parent = el('#'+id);
        const buttons = stats.map(([key, name, value, caption]) => {
            const b = parent.querySelector('[data-stat="'+key+'"]') || btn(null, () => action(key), 'nw-stat');
            b.dataset.stat = key;
            b.replaceChildren(make('span', name), make('strong', value), make('small', caption));
            if (selected != null) select(b, selected === key);
            return b;
        });
        if (!parent.childElementCount) parent.append(...buttons);
    }

    function trafficDays(d) {
        return d.series.map(s => {
            const r = d.traffic.history[s.date];
            const pages = r?.pages;
            const entries = Object.values(pages || {});
            return {date:s.date, visits:r?.visits, pages, orders:s.orders, items:s.items, sales:s.sales_cents,
                pickup:s.pickup_orders, shipping:s.shipping_orders, unknown:s.unknown_orders,
                clicks:pages ? entries.reduce((n,p) => n+clicks(p), 0) : null,
                views:pages ? entries.reduce((n,p) => n+(p.views || 0), 0) : null};
        });
    }
    function ranked(days, key) {
        const pages = new Map();
        for (const d of days) {
            for (const [name,p] of Object.entries(d.pages || {})) {
                const row = pages.get(name) || {name, views:0, clicks:0, events:{}};
                row.views += p.views || 0;
                row.clicks += clicks(p);
                for (const k of Object.keys(actions)) row.events[k] = (row.events[k] || 0) + (p[k] || 0);
                pages.set(name, row);
            }
        }
        return [...pages.values()].sort((a,b) => b[key]-a[key] || a.name.localeCompare(b.name));
    }
    function trafficStats() {
        const top = ranked(series,'views').find(p => p.views);
        const dates = series.filter(d => d.pages);
        const coverage = dates.length ? (dates.length < series.length ? 'Since '+stamp(dates[0].date) : 'On tracked pages') : 'Awaiting page data';
        return [
            ['visits', 'Visits', number(sum(series,'visits')), 'Daily browser sessions'],
            ['clicks', 'Clicks', number(sum(series,'clicks')), coverage],
            ['orders', 'Purchases', number(data.current.orders), number(data.current.items)+(data.current.items === 1 ? ' item' : ' items')],
            ['views', 'Most visited page', top?.name ?? '—', top ? number(top.views)+' views' : coverage]
        ];
    }
    function choose(key) {
        metric = key;
        day = page = null;
        if (panel !== 'traffic') go('growth/traffic');
        else traffic();
    }
    const titles = {visits:'Visits', clicks:'Clicks', orders:'Purchases', views:'Page views'};
    function traffic() {
        summaries('nw-traffic', trafficStats(), metric, choose);
        const trend = el('#nw-trend');
        const ranking = el('#nw-ranking');
        const order = metric === 'orders';
        const sort = metric === 'clicks' ? 'clicks' : 'views';
        const rows = ranked(day ? series.filter(d => d.date === day) : series, sort);
        const selected = rows.find(r => r.name === page);
        if (!selected && page && !ranked(series,sort).some(r=>r.name === page)) page = null;
        const key = page ? sort : metric;
        const points = series.map(d => {
            const p = d.pages?.[page];
            return {date:d.date, value:!page ? d[key] : !d.pages ? null : key === 'views' ? p?.views || 0 : clicks(p)};
        });
        const title = titles[key]+(page ? ' · '+page : '');
        const label = make('header',null,'nw-subhead');
        label.append(make('h3',title));
        if (page || day) label.append(btn('Reset', () => choose(metric), 'nw-link'));
        trend.replaceChildren(label);
        const value = make('strong',number(sum(points,'value')),'nw-reading');
        const summary = make('span',range);
        const reading = make('div',null,'nw-legend');
        reading.append(value,summary);
        trend.append(reading);
        const detail = make('div');
        function detailForDay() {
            const selectedDay = series.find(d => d.date === day);
            const days = selectedDay ? [selectedDay] : series;
            detail.replaceChildren();
            if (selectedDay) detail.append(line(stamp(day,true), 'All days', () => {day = null; traffic();}));
            if (order) {
                const amount = sum(days,'sales');
                detail.append(line('Net merchandise', (amount/100).toLocaleString('en-US',{style:'currency',currency:'USD'})),
                    line('Pickup orders',sum(days,'pickup')), line('Shipping orders',sum(days,'shipping')));
                if (sum(days,'unknown')) detail.append(line('Other orders',sum(days,'unknown')));
                detail.append(btn('Explore orders for '+range, () => {
                    go('overview');
                    el('[data-fact="orders"]').click();
                },'nw-link'));
            } else {
                const pages = ranked(days,sort);
                const slice = page ? pages.filter(p => p.name === page) : pages;
                if (!page) detail.append(line('Visits',number(sum(days,'visits'))));
                const measured = days.some(d => d.pages);
                detail.append(line('Page views', measured ? sum(slice,'views') || 0 : '—'), line('Clicks',measured ? sum(slice,'clicks') || 0 : '—'));
                for (const [event, name] of Object.entries(actions)) {
                    const count = slice.reduce((n,p) => n+p.events[event],0);
                    if (count) detail.append(line(name,count));
                }
                const first = series.find(d => d.pages);
                if (!first) detail.append(make('small','No page data yet.'));
                else if (first.date !== data.from) detail.append(make('small','Page tracking from '+stamp(first.date)));
                const node = page && data.growth.network.nodes.find(n=>n.page === page || n.dates?.some(t=>t.page === page));
                if (node) detail.append(btn('Open '+node.name,()=>{network.locate(node.key);go('growth');},'nw-link'));
            }
        }
        plot(trend, points, (p) => {
            value.textContent = number(p.value);
            summary.textContent = p.date ? stamp(p.date,true) : range;
        }, p => {
            day = p.date;
            traffic();
        });
        if (day) {
            value.textContent = number(points.find(d => d.date === day)?.value);
            summary.textContent = stamp(day,true);
        }
        detailForDay();
        trend.append(detail);
        ranking.replaceChildren(make('h3',order ? 'Purchases by maker' : sort === 'clicks' ? 'Clicks by page' : 'Most visited pages'));
        ranking.append(make('small',!order && day ? stamp(day,true) : range));
        const list = make('div',null,'nw-list');
        ranking.append(list);
        if (order) {
            for (const shop of data.selling_makers) {
                const node = data.growth.network.nodes.find(n => n.key === 's'+shop.id);
                list.append(line(shop.name, shop.orders, node ? () => {network.locate(node.key); go('growth');} : null));
            }
            if (!list.children.length) list.append(make('p','No makers with purchases in this period.'));
        } else {
            for (const r of rows) {
                if (!r[sort]) continue;
                const b = line(r.name,r[sort],() => {
                    page = r.name === page ? null : r.name;
                    traffic();
                    el('#nw-trend').scrollIntoView({block:'nearest'});
                });
                select(b, page === r.name);
                list.append(b);
            }
            if (!list.children.length) list.append(make('p',sort === 'views' ? 'No page views recorded.' : 'No clicks recorded.'));
        }
    }

    function plot(target, points, read, focus) {
        if (!points.some(p => p.value != null)) return;
        const chart = make('div',null,'nw-chart');
        const svg = document.createElementNS('http://www.w3.org/2000/svg','svg');
        svg.setAttribute('viewBox','0 0 800 170');
        svg.setAttribute('preserveAspectRatio','none');
        svg.setAttribute('aria-hidden','true');
        const peak = Math.max(1,...points.map(p => p.value || 0));
        const step = 780 / Math.max(1,points.length-1);
        const x = i => points.length === 1 ? 400 : 10+i*step;
        const y = p => 158-142*p.value/peak;
        let start = true, path = '';
        points.forEach((p,i) => {
            if (p.value == null) {start=true;return;}
            path += (start?'M':'L')+x(i)+' '+y(p)+' ';
            start = false;
            const dot = make('i');
            dot.style.left = x(i)/8+'%';
            dot.style.top = y(p)/1.7+'%';
            if (p.date === day) dot.className = 'nw-picked';
            chart.append(dot);
        });
        const trace = document.createElementNS(svg.namespaceURI,'path');
        trace.setAttribute('d',path);
        trace.setAttribute('vector-effect','non-scaling-stroke');
        svg.append(trace);
        chart.append(svg);
        const input = make('input');
        input.type = 'range';
        input.min = 0;
        input.max = points.length - 1;
        input.value = day ? points.findIndex(p => p.date === day) : points.length - 1;
        input.setAttribute('aria-label','Inspect day');
        const cursor = make('b');
        const inspect = () => {
            const p = points[input.value];
            cursor.style.left = x(+input.value)/8+'%';
            input.setAttribute('aria-valuetext',stamp(p.date,true)+' · '+number(p.value));
            read(p);
        };
        input.oninput = inspect;
        input.onblur = () => input.onpointerleave();
        const seek = e => {
            input.value = Math.round(Math.max(0, Math.min(1, (e.clientX-input.getBoundingClientRect().left)/input.offsetWidth))*(points.length-1));
            inspect();
        };
        input.onpointermove = e => { if (e.pointerType === 'mouse' && !e.buttons) seek(e); };
        input.onpointerup = e => {
            if (e.pointerType !== 'mouse') {seek(e); focus(points[input.value]);}
        };
        input.onpointerleave = () => {
            input.value = day ? points.findIndex(p => p.date === day) : points.length-1;
            cursor.style.left = '-2px';
            if (day) read(points.find(p=>p.date===day));
            else read({date:null, value:sum(points,'value')});
        };
        input.onfocus = inspect;
        input.onclick = () => focus(points[input.value]);
        input.onkeydown = e => { if(e.key === 'Enter') focus(points[input.value]); };
        chart.append(cursor,input);
        const axis = make('div',null,'nw-axis');
        axis.append(make('span',stamp(points[0].date)),make('span',points.length === 1 ? 'Today' : stamp(points.at(-1).date)));
        target.append(chart,axis);
    }

    function makers() {
        const {signups, milestones} = data.growth;
        const shop = milestones.current, prior = milestones.previous;
        const email = signups.current, before = signups.previous;
        const rates = {
            abandoned: c => percent(c.abandoned,c.matured), product: c => duration(c.median_product_seconds),
            plus: c => percent(c.plus_paid,c.shops), sale: c => percent(c.first_sale,c.shops)
        };
        const stats = [
            ['abandoned','Signup abandonment',rates.abandoned(email),signups.enabled ? email.abandoned+' of '+email.matured+' after 24 hours' : 'Measurement off'],
            ['product','Time to first product',rates.product(shop),'Median · '+shop.first_product+' shops'],
            ['plus','Maker Plus conversion',rates.plus(shop),shop.plus_paid+' of '+shop.shops+' paid'],
            ['sale','First sale',rates.sale(shop),shop.first_sale+' of '+shop.shops+' shops']
        ];
        summaries('nw-milestones',stats,milestone,key => {milestone = key; makers();});
        const detail = el('#nw-detail');
        const funnel = el('#nw-funnel');
        const current = stats.find(r=>r[0] === milestone);
        detail.replaceChildren(make('h3',current[1]),make('strong',current[2],'nw-reading'),
            make('small',range+' · Previous period '+rates[milestone](milestone === 'abandoned' ? before : prior)));
        const rows = {
            abandoned: [['Signup emails sent','started'],['Email confirmed','verified'],['Application submitted','submitted'],['Still within 24 hours','pending'],['Unfinished after 24 hours','abandoned']],
            product: [['New shops','shops'],['Saved a first product','first_product']],
            plus: [['New shops','shops'],['Stripe checkouts issued','plus_checkouts'],['Paid through checkout','plus_checkout_paid'],['Paid Plus members','plus_paid']],
            sale: [['New shops','shops'],['Made a first sale','first_sale']]
        };
        const counts = milestone === 'abandoned' ? email : shop;
        const previous = milestone === 'abandoned' ? before : prior;
        const head = make('div',null,'nw-pair');
        head.append(make('span',''), make('span','Current'),make('span','Prior'));
        detail.append(head);
        for (const [label,field] of rows[milestone]) {
            const pair = make('div',null,'nw-pair');
            pair.append(make('span',label),make('b',number(counts[field])),make('span',number(previous[field])));
            detail.append(pair);
        }
        if (milestone === 'plus') detail.append(line('Checkout to paid',percent(shop.plus_checkout_paid,shop.plus_checkouts)));
        if (milestone === 'sale') detail.append(line('Median time to first sale',duration(shop.median_sale_seconds)));
        const scope = {abandoned:'Resends grouped',product:'Includes imports and drafts.',sale:'Excludes fully refunded orders.'};
        if (scope[milestone]) detail.append(make('small',scope[milestone]));
        funnel.replaceChildren(make('h3','New shop progress'));
        for (const [label,key,field] of [['First product','product','first_product'],['Paid Maker Plus','plus','plus_paid'],['First sale','sale','first_sale']]) {
            const b = line(label,shop[field]+' / '+shop.shops,() => {milestone = key; makers();});
            const meter = make('meter');
            meter.min = 0;
            meter.max = shop.shops || 1;
            meter.value = shop[field];
            meter.setAttribute('aria-label', label);
            b.append(meter);
            funnel.append(b);
        }
        const event = {product:'Products added',plus:'Plus payments',sale:'Orders'}[milestone];
        if (event) {
            const list = make('div',null,'nw-list');
            for (const node of data.growth.network.nodes) {
                if (node.type !== 'maker' || !node.since || node.since<data.from || node.since>data.to) continue;
                const first = Object.keys(node.events).filter(d=>node.events[d][event]).sort()[0];
                if (first) list.append(line(node.name,stamp(first),()=>{network.locate(node.key);go('growth');}));
            }
            if (list.childElementCount) detail.append(list);
        }
        funnel.append(btn('See maker network',() => {network.locate(null,'maker');go('growth');},'nw-link'));
    }

    function show() {
        if (!panel) return;
        el('#nw-when').textContent = range + ' · '+new Date(data.generated_at).toLocaleTimeString('en-US',{hour:'numeric',minute:'2-digit',timeZone:'America/New_York'})+' ET';
        if (panel === 'network') network.draw(data);
        if (panel === 'traffic') traffic();
        if (panel === 'makers') makers();
    }
    screen.querySelectorAll('[data-panel]').forEach(b => b.onclick = () => go('growth/'+b.dataset.panel));
    el('#nw-refresh').onclick = () => el('#refresh').click();
    document.addEventListener('visibilitychange',() => { if (document.hidden) network.stop(); });
    return {
        open(tab, requested, save) {
            network.stop();
            panel = tab !== 'growth' ? null : ['traffic','makers'].includes(requested) ? requested : 'network';
            if (!panel) return;
            if (save) history.replaceState(null,'','#growth'+(panel === 'network' ? '' : '/'+panel));
            all('[data-panel]').forEach(b=>select(b,b.dataset.panel === panel));
            all('[data-growth]').forEach(p=>p.hidden = p.dataset.growth !== panel);
            show();
        },
        update(d) {
            if (d.from !== data?.from || d.to !== data?.to) page = day = null;
            data = d;
            series = trafficDays(d);
            range = d.days === 1 ? stamp(d.to,true) : stamp(d.from)+' – '+stamp(d.to);
            summaries('nw-overview',trafficStats(),null,choose);
            show();
        },
        stop:network.stop
    };
};
