// Identity stays fixed by key. The directory remains usable without the diagram or motion.
window.NightWatchNetwork = ({el, all, make, btn, select, number, line, stamp, clicks}) => {
    const orbit = el('.nw-orbit'), viewport = el('.nw-viewport'), search = el('#nw-search');
    const slider = el('#nw-day'), play = el('#nw-play'), directory = el('#nw-directory');
    let data, key, period, previous, timer, date, nodes, links;
    const pending = el('#nw-pending');
    pending.onclick = () => {
        locate(null,kind === 'pending' ? 'all' : 'pending');
        travel(+slider.max,true);
        search.focus({preventScroll:true});
    };
    let kind = 'all', zoom = 1, follow = true, refocus = true;
    const link = (name,url) => {
        const a = make('a',name,'nw-link');
        a.href = url;
        return a;
    };
    const stop = () => {
        clearInterval(timer);
        timer = null;
        play.textContent = 'Replay';
    };
    const travel = (index, live = false) => {
        slider.value = index;
        follow = live;
        render();
    };
    slider.oninput = () => {stop(); travel(+slider.value);};
    el('#nw-now').onclick = () => {stop(); travel(+slider.max, true);};
    play.onclick = () => {
        if (timer) return stop();
        if (+slider.value === +slider.max) travel(1);
        play.textContent = 'Pause';
        timer = setInterval(() => {
            const next = +slider.value+1;
            if (next >= +slider.max) stop();
            travel(next,next >= +slider.max);
        }, Math.max(350,Math.min(1100,21000/data.days)));
    };
    const locate = (id,filter='all') => {
        stop();
        key = id;
        kind = filter;
        search.value = '';
        refocus = follow = true;
    };
    const center = () => {
        viewport.scrollTo((orbit.offsetWidth-viewport.clientWidth)/2, (orbit.offsetHeight-viewport.clientHeight)/2);
    };
    function resize(n) {
        zoom = Math.max(1,Math.min(4,n));
        el('#nw-minus').disabled = zoom === 1;
        el('#nw-plus').disabled = zoom === 4;
        el('#nw-fit').textContent = Math.round(zoom*100)+'%';
        orbit.style.width = orbit.style.height = zoom*100+'%';
        center();
    }
    el('#nw-minus').onclick = () => resize(zoom-.5);
    el('#nw-plus').onclick = () => resize(zoom+.5);
    el('#nw-fit').onclick = () => resize(1);
    all('.nw-key [data-kind]').forEach(b => b.onclick = () => {
        stop();
        kind = b.dataset.kind;
        search.value = '';
        refocus = true;
        render();
    });
    search.oninput = () => {stop(); refocus = true; render();};
    function pick(id) {
        stop();
        key = id;
        refocus = true;
        render();
        orbit.querySelector('[aria-pressed=true]')?.focus({preventScroll:true});
        if (window.matchMedia('(max-width: 780px)').matches) el('#nw-selection').scrollIntoView({block:'nearest'});
    }
    function prepare(d) {
        return d.growth.network.nodes.map(item => {
            const events = Object.fromEntries(Object.entries(item.events).map(([when,c]) => [when,{...c}]));
            const paths = item.page ? [item.page] : (item.dates || []).flatMap(t => [t.page,t.page.replace('Market / ','Market shop / ')]);
            for (const {date:when} of d.series) {
                const pages = d.traffic.history[when]?.pages;
                if (!pages) continue;
                for (const path of paths) {
                    const p = pages[path];
                    if (!p) continue;
                    const stats = events[when] ||= {};
                    if (p.views) stats['Page views'] = (stats['Page views'] || 0)+p.views;
                    const taps = clicks(p);
                    if (taps) stats.Clicks = (stats.Clicks || 0)+taps;
                }
            }
            return {...item,events};
        });
    }
    function activity(item) {
        const stats = {};
        let recent = '', total = 0;
        for (const [when,counts] of Object.entries(item.events)) {
            if (when > date) continue;
            if (when > recent) recent = when;
            for (const [title,count] of Object.entries(counts)) {
                stats[title] = (stats[title] || 0)+count;
                total += count;
            }
        }
        return {...item,stats,recent,total};
    }

    function drawField(items, connections, focus, lit) {
        const keys = new Set(connections.map(c=>c.key));
        const entries = items.filter(n=>n!==focus).sort((a,b)=>Number(keys.has(b.key))-Number(keys.has(a.key)) || a.key.localeCompare(b.key));
        const points = new Map([[focus.key,[50,50]]]);
        // Ring capacity grows with radius, leaving the middle free for the selection.
        const rings = Math.max(1,Math.ceil((Math.sqrt(1+entries.length)-1)/2));
        let pos = 0;
        for (let r=1; r<=rings; r++) {
            const count = Math.min(8*r,entries.length-pos);
            const radius = 43 * (0.26+0.74*r/rings);
            for (let i=0; i<count; i++) {
                const angle = i*2*Math.PI/count - Math.PI/2 + (r%2?0.22:0);
                points.set(entries[pos++].key,[50+radius*Math.cos(angle),50+radius*Math.sin(angle)]);
            }
        }
        const svg = document.createElementNS('http://www.w3.org/2000/svg','svg');
        svg.setAttribute('viewBox','0 0 100 100');
        svg.setAttribute('preserveAspectRatio','none');
        svg.setAttribute('aria-hidden','true');
        for (const edge of links) {
            const a = points.get(edge.shop), b = points.get(edge.market);
            if (!a || !b) continue;
            const path = document.createElementNS(svg.namespaceURI,'path');
            path.setAttribute('d','M'+a.join(' ')+' L'+b.join(' '));
            path.setAttribute('vector-effect','non-scaling-stroke');
            if (edge.shop === focus.key || edge.market === focus.key) path.classList.add('nw-connected');
            svg.append(path);
        }
        const buttons = items.map(n => {
            const b = btn(null,()=>pick(n.key),'nw-point nw-'+n.type);
            const [x,y] = points.get(n.key);
            const label = n.name+' · '+n.type+' · '+number(n.total)+' actions';
            b.setAttribute('aria-label',label);
            b.title = label;
            b.dataset.key = n.key;
            select(b,n === focus);
            b.classList.toggle('nw-new',lit.has(n.key));
            b.classList.toggle('nw-close',keys.has(n.key));
            b.classList.toggle('nw-quiet',n.total === 0);
            b.style.left = x+'%';
            b.style.top = y+'%';
            b.style.setProperty('--size', Math.min(22,9+Math.log2(1+n.total)*2)+'px');
            b.append(make('i'));
            const tag = make('span',n.name);
            tag.classList.toggle('nw-left',x<24);
            tag.classList.toggle('nw-right',x>76);
            tag.classList.toggle('nw-above',y>75);
            if (items.length <= 10) tag.classList.add('nw-visible');
            b.append(tag);
            return b;
        });
        orbit.replaceChildren(svg,...buttons);
        if (refocus) resize(zoom);
        refocus = false;
    }

    function showSelection(focus, connections) {
        const card = el('#nw-selection');
        const keep = card.dataset.selected === focus?.key;
        const open = keep ? [...card.querySelectorAll('details')].map(d=>d.open) : [];
        const y = keep ? card.scrollTop : 0;
        card.replaceChildren();
        card.dataset.selected = focus?.key || '';
        if (!focus) return;
        const dates = (focus.dates || []).filter(t=>t.since<=date);
        const heading = [focus.type, focus.city,focus.status].filter(Boolean).join(' · ');
        card.append(make('small',heading),make('h3',focus.name));
        if (focus.url) card.append(link(focus.status === 'pending' ? 'Review shop' : 'Open maker',focus.url));
        if (dates.length) {
            const details = make('details');
            details.append(make('summary',dates.length === 1 ? '1 market date' : dates.length+' market dates'));
            for (const d of dates) details.append(link(stamp(d.date,true),d.url));
            card.append(details);
        }
        if (connections.length) {
            const connected = make('details');
            connected.append(make('summary', (focus.type==='maker'?'Markets':'Makers')+' on current rosters · '+connections.length));
            for (const n of connections) connected.append(line(n.name,n.count,()=>{kind='all';search.value='';pick(n.key);}));
            card.append(connected);
        }
        if (focus.recent) {
            card.append(make('small','Latest activity · '+stamp(focus.recent)));
            for (const [label,n] of Object.entries(focus.stats)) card.append(line(label,n));
        } else card.append(make('small','No recorded activity in this range.'));
        card.querySelectorAll('details').forEach((d,i)=>{d.open = Boolean(open[i]);});
        card.scrollTop = y;
    }

    function render() {
        if (!data) return;
        date = data.series[+slider.value-1].date;
        slider.setAttribute('aria-valuetext',stamp(date,true));
        const through = nodes.filter(n=>!n.since || n.since <= date).map(activity);
        const makers = through.filter(n=>n.type==='maker').length;
        const markets = through.length - makers;
        const query = search.value.trim().toLocaleLowerCase();
        const waiting = nodes.filter(n=>n.status === 'pending').length;
        pending.hidden = waiting === 0;
        pending.textContent = waiting === 1 ? '1 pending shop' : number(waiting)+' pending shops';
        select(pending,kind === 'pending');
        const visible = through.filter(n => (kind === 'all' || n.type === kind || (kind === 'pending' && n.status === 'pending'))
            && (n.name+' '+(n.city||'')+' '+(n.status||'')).toLocaleLowerCase().includes(query));
        visible.sort((a,b)=>b.recent.localeCompare(a.recent)||b.total-a.total||a.name.localeCompare(b.name));
        const focus = visible.find(n=>n.key===key) || visible[0];
        if (focus && (!key || (!timer && follow))) key = focus.key;
        const status = el('#nw-status');
        all('.nw-key [data-kind]').forEach(b=>select(b,b.dataset.kind===kind));
        el('#nw-counts').textContent = number(makers)+' makers · '+number(markets)+' markets';
        const lit = new Set();
        for (const n of through) {
            const before = previous?.get(n.key);
            if (previous && ((before==null && (n.since===date || follow)) || (before && (n.total>before.total ||
                (follow && n.latest>before.latest))))) lit.add(n.key);
        }
        previous = new Map(through.map(n=>[n.key,n]));
        status.textContent = stamp(date,true)+(follow ? ' · Latest' : '')+(lit.size ? ' · '+lit.size+' changed' : '');
        const entries = visible.map(n => {
            const b = line(n.name,number(n.total),()=>pick(n.key));
            select(b,n === focus);
            b.classList.add('nw-'+n.type);
            b.title = n.type+' · '+number(n.total)+' actions';
            return b;
        });
        const scroll = directory.scrollTop;
        directory.replaceChildren(...entries);
        directory.scrollTop = scroll;
        if (!focus) {
            orbit.replaceChildren(make('p',query ? 'No matches.' : 'No records for this date.'));
            showSelection(null,[]);
            return;
        }
        const connections = new Map();
        links = [];
        for (const l of data.growth.network.links) {
            const count = l.dates.filter(d=>d<=date).length;
            if (!count) continue;
            links.push(l);
            if (l.shop === focus.key) connections.set(l.market,count);
            if (l.market === focus.key) connections.set(l.shop,count);
        }
        const neighbors = through.filter(n=>connections.has(n.key)).map(n=>({...n,count:connections.get(n.key)}));
        drawField(visible,neighbors,focus,lit);
        showSelection(focus, neighbors);
    }
    return {locate,stop,draw(d) {
        const id = d.from+'_'+d.to;
        if (id !== period) {
            period = id;
            previous = null;
            stop();
            follow = true;
        }
        data = d;
        nodes = prepare(d);
        slider.max = d.series.length;
        if (follow) slider.value = slider.max;
        slider.disabled = play.disabled = d.series.length === 1;
        render();
    }};
};
