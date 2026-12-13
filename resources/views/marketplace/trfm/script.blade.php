<script>
(() => {
    const vendors = @js($vendors);
    const applications = @js($applications);
    const key = @js($sampleKey);
    const map = window.trfmMap;
    const el = id => document.getElementById(id);
    const record = el('record');
    const fee = 50;
    const ledger = {opening: 100, cash: 250, counted: 350, tokens: 180, redeemed: 165, direct: 120};
    const stateKey = 'trfm-desk-v1-' + key;
    const money = n => n.toLocaleString('en-US', {style: 'currency',currency: 'USD',minimumFractionDigits: 0,maximumFractionDigits: 2});
    const node = (tag, text, cls = '') => {
        const item = document.createElement(tag);
        if (text != null) item.textContent = text;
        if (cls) item.className = cls;
        return item;
    };
    const button = (label, click, cls = 'btn') => {
        const item = node('button', label, cls);
        item.addEventListener('click', click);
        return item;
    };
    function initial() {
        return {
            people: vendors.map((v,i) => ({
                stage: v.booth ? 'Accepted' : 'New',
                paid: !!v.booth && i % 7 !== 1,
                form: !!v.booth && i % 9 !== 5,
                license: !!v.booth && i % 11 !== 4,
                here: !!v.booth && i % 4 !== 0 && v.name !== 'Modern Forestry',
            })),
            ledger: {...ledger},
        };
    }
    function load() {
        try {
            const saved = JSON.parse(sessionStorage.getItem(stateKey));
            if (saved?.people?.length === vendors.length && saved.people.every(p =>
                ['New','Accepted','Waitlisted','Declined'].includes(p?.stage) &&
                ['paid','form','license','here'].every(k => typeof p[k] === 'boolean')
            ) && Object.keys(ledger).every(k => Number.isFinite(saved.ledger[k]))) return saved;
        } catch {}
        return initial();
    }
    let state = load();
    const messageKey = stateKey + '-messages';
    let messages;
    try { messages = JSON.parse(sessionStorage.getItem(messageKey)); } catch {}
    if (!messages || typeof messages !== 'object' || Array.isArray(messages)) messages = {};
    let thread = 'Modern Forestry';
    function renderMessages() {
        const names = ['Modern Forestry', 'Bridge City Coffee', 'Halo Dips'];
        el('threads').replaceChildren(...names.map(name => button(name, () => { thread = name; renderMessages(); }, 'task')));
        el('thread-title').textContent = thread;
        const example = thread === 'Modern Forestry' ? 'Looking forward to the market! Is booth 32 still in the front and center area?' : 'Thanks for organizing the market. Looking forward to Saturday!';
        const history = Array.isArray(messages[thread]) ? messages[thread].filter(x => typeof x === 'string').slice(-30) : [];
        el('conversation').replaceChildren(node('p', example), ...history.map(text => node('p', 'You · ' + text)));
    }
    el('compose').addEventListener('submit', event => {
        event.preventDefault();
        const input = el('message-text');
        const value = input.value.trim();
        if (!value) return;
        if (!Array.isArray(messages[thread])) messages[thread] = [];
        messages[thread].push(value);
        try { sessionStorage.setItem(messageKey, JSON.stringify(messages)); } catch {}
        input.value = '';
        renderMessages();
    });
    renderMessages();
    let timer;
    let booths = map.getBooths();
    const people = vendors.map((v,i) => ({...v, index: i}));
    const info = v => state.people[v.index];
    const active = () => people.filter(v => info(v).stage === 'Accepted');
    const find = v => booths.find(b => b.vendor === v.name);
    const requirements = {paid:'Booth fee', form:'Signed vendor agreement', license:'Business license'};
    const open = v => Object.keys(requirements).filter(k => !info(v)[k]);
    const filters = {
        all: () => true, arriving: v => !info(v).here, here: v => info(v).here,
        unplaced: v => !find(v), due: v => !info(v).paid,
        missing: v => !info(v).form || !info(v).license,
    };
    function notice(text) {
        el('notice').textContent = text;
        clearTimeout(timer);
        timer = setTimeout(() => { el('notice').textContent = ''; }, 2800);
    }
    function save() {
        try { sessionStorage.setItem(stateKey, JSON.stringify(state)); }
        catch { notice('Browser storage unavailable. Changes last until reload.'); }
    }
    function show() {
        const view = ['map','vendors','messages','review','fees'].includes(location.hash.slice(1)) ? location.hash.slice(1) : 'today';
        document.querySelectorAll('[data-view]').forEach(item => item.hidden = item.dataset.view !== view);
        document.querySelectorAll('[data-section]').forEach(link => {
            if (link.dataset.section === view) link.setAttribute('aria-current','page');
            else link.removeAttribute('aria-current');
        });
        window.scrollTo(0,0);
    }
    function go(view, filter = 'all') {
        if (view === 'vendors') {
            el('filter').value = filter;
            el('search').value = '';
            renderRoster();
        }
        if (record.open) record.close();
        if (location.hash !== '#' + view) location.hash = view;
        else show();
    }
    function metric(label, value, view, filter) {
        const entry = button(null, () => go(view, filter), 'total');
        entry.append(node('strong',value), node('span',label,'meta'));
        return entry;
    }
    function task(count, label, view, filter) {
        const item = button(null, () => go(view, filter), 'task');
        item.append(node('span',count,'tag' + (count ? '' : ' done')),node('span',label),node('span','→'));
        return item;
    }
    function overview() {
        const count = key => active().filter(filters[key]).length;
        const pending = state.people.filter(p => p.stage === 'New').length;
        const placed = booths.filter(b => b.vendor).length;
        const paid = active().length - count('due');
        el('totals').replaceChildren(
            metric('Booths assigned',placed + ' / ' + booths.length,'map'),
            metric('Checked in',count('here') + ' / ' + active().length,'vendors','here'),
            metric('Fees received',money(paid * fee),'fees'),
            metric('New applications',pending,'review')
        );
        el('tasks').replaceChildren(
            task(count('unplaced'),'Vendors needing a booth','vendors','unplaced'),
            task(pending,'Applications to review','review'),
            task(count('missing'),'Vendors missing forms','vendors','missing'),
            task(count('due'),'Unpaid booth fees','vendors','due')
        );
        el('money').replaceChildren(
            metric('Received',money(paid * fee),'vendors'),
            metric('Outstanding',money(count('due') * fee),'vendors','due'),
            metric('Fees due',count('due'),'vendors','due'),
            metric('Forms missing',count('missing'),'vendors','missing')
        );
    }
    function viewOnMap(v) {
        go('map');
        show();
        map.selectVendor(v.name);
    }
    function row(v, billing = false) {
        const item = node('div',null,'row');
        const booth = find(v);
        const p = info(v);
        const label = button(null, () => details(v), 'vendor');
        label.append(node('b',v.name),node('span',billing ? open(v).map(k => requirements[k]).join(' · ') : v.category + (booth ? ' · ' + booth.zone : ''),'meta'));
        const jump = button(booth ? '#' + booth.id : 'Assign', () => booth ? viewOnMap(v) : details(v), 'btn booth');
        jump.setAttribute('aria-label',v.name + (booth ? ' · Booth ' + booth.id : ' · Assign booth'));
        item.append(jump,label);
        if (billing) item.append(button('Review', () => details(v)));
        else item.append(button(p.here ? 'Checked in ✓' : 'Check in', () => {
            p.here = !p.here;
            save();
            render();
            notice(v.name + (p.here ? ' checked in' : ' check-in undone'));
        }, 'btn ' + (p.here ? 'done' : 'solid')));
        return item;
    }
    function renderRoster() {
        const q = el('search').value.trim().toLowerCase();
        const matches = active().filter(filters[el('filter').value]).filter(v => {
            const booth = find(v);
            return [v.name,v.category,booth?.zone,booth ? '#' + booth.id : ''].join(' ').toLowerCase().includes(q);
        });
        el('result').textContent = matches.length + ' of ' + active().length + ' vendors · Tap a name to manage fees and forms.';
        el('roster').replaceChildren(...(matches.length ? matches.map(v => row(v)) : [node('p','No vendors match. Try another filter or search.')]));
    }
    function display(...items) {
        el('detail').replaceChildren(...items);
        if (!record.open) record.showModal();
    }
    function reminder(list) {
        const text = list.map(v => {
            const booth = find(v);
            return node('p','Hello ' + v.name + ', please complete the items for your Christmas Market space' +
                (booth ? ' (#' + booth.id + ')' : '') + ' at Trailblazer Park. Still needed — ' +
                open(v).map(k => k === 'paid' ? money(fee) + ' booth fee' : requirements[k].toLowerCase()).join(', ') + '. Thank you!');
        });
        display(node('h2','Reminder preview'),node('p',list.length + ' individual previews · Nothing will be sent.'),...text,button('Done', () => record.close()));
    }
    function details(v) {
        const booth = find(v);
        const p = info(v);
        const form = node('div');
        for (const [key,label] of Object.entries({...requirements,here:'Checked in'})) {
            const line = node('label');
            const check = node('input');
            check.type = 'checkbox';
            check.checked = p[key];
            check.addEventListener('change', () => {
                p[key] = check.checked;
                save();
                render();
                form.querySelector('[data-reminder]').hidden = !open(v).length;
            });
            line.append(check,node('span',key === 'paid' ? money(fee) + ' fee received' : label));
            form.append(line);
        }
        const preview = button('Preview reminder', () => reminder([v]));
        preview.dataset.reminder = '';
        preview.hidden = !open(v).length;
        const controls = node('div',null,'buttons');
        if (booth) controls.append(button('View on map', () => viewOnMap(v),'btn solid'));
        else {
            const choices = node('select');
            choices.setAttribute('aria-label','Available booths');
            booths.filter(b => !b.vendor).forEach(b => choices.add(new Option('#' + b.id + ' · ' + b.zone,b.id)));
            if (choices.options.length) controls.append(choices,button('Assign booth', () => {
                if (map.assign(choices.value,v.name)) details(v);
                else notice('Choose an open booth.');
            }, 'btn solid'));
            else controls.append(button('Create space on map', () => go('map')));
        }
        controls.append(preview,button('Done', () => record.close()));
        form.append(controls);
        display(node('h2',v.name),node('p',booth ? 'Booth ' + booth.id + ' · ' + booth.zone + (booth.tent ? ' · White tent and table' : '') : 'Needs a booth'),node('small','Sample records only. No payments are processed.'),form);
    }
    function renderApplications() {
        el('applications').replaceChildren(...applications.map(applicant => {
            const v = people.find(item => item.name === applicant.name);
            const p = info(v);
            const card = node('article',null,'panel');
            const actions = node('div',null,'buttons');
            if (p.stage === 'Accepted') actions.append(button(find(v) ? 'Open vendor' : 'Assign booth', () => details(v),'btn solid'));
            else for (const [stage,label] of Object.entries({Accepted:'Accept',Waitlisted:'Waitlist',Declined:'Decline'})) {
                if (stage !== p.stage) actions.append(button(label, () => {
                    p.stage = stage;
                    save();
                    map.setVendors(active());
                    render();
                    notice(v.name + ' · ' + stage.toLowerCase());
                },stage === 'Accepted' ? 'btn solid' : 'btn'));
            }
            card.append(node('h2',v.name),node('small',v.category + ' · ' + p.stage),node('p',applicant.story),actions);
            return card;
        }));
    }
    function closeout(fill) {
        const l = state.ledger;
        const fields = [...document.querySelectorAll('[data-balance]')];
        if (fill) fields.forEach(input => input.value = l[input.dataset.balance]);
        if (fields.some(input => !input.validity.valid || !input.value)) {
            el('balance').textContent = 'Enter a nonnegative amount for each total.';
            return;
        }
        fields.forEach(input => l[input.dataset.balance] = input.valueAsNumber);
        const cents = key => Math.round(l[key] * 100);
        const expected = cents('opening') + cents('cash');
        el('balance').textContent = 'Expected drawer ' + money(expected / 100) + ' · Difference ' + money((cents('counted') - expected) / 100) +
            ' · Net tokens ' + money((cents('tokens') - cents('redeemed')) / 100) + ' · Direct EBT ' + money(l.direct);
        save();
    }
    function render() {
        overview();
        renderRoster();
        renderApplications();
        const needs = active().filter(v => open(v).length);
        el('attention').replaceChildren(...(needs.length ? needs.map(v => row(v,true)) : [node('p','Every fee and form is in.')]));
        el('remind').hidden = !needs.length;
        el('remind').onclick = () => reminder(needs);
    }
    document.addEventListener('trfm:map', event => {
        booths = event.detail.booths;
        render();
    });
    el('filter').addEventListener('change',renderRoster);
    el('search').addEventListener('input',renderRoster);
    document.querySelectorAll('[data-balance]').forEach(input => input.addEventListener('input',() => closeout(false)));
    el('lock').addEventListener('submit', () => {
        try { sessionStorage.removeItem(stateKey); sessionStorage.removeItem(messageKey); sessionStorage.removeItem('trfm-map-v1-' + key); } catch {}
    });
    el('reset').addEventListener('click', () => {
        if (!confirm('Reset all booth changes, applications, check-ins and sample fees for this tab?')) return;
        state = initial();
        messages = {};
        try { sessionStorage.removeItem(messageKey); } catch {}
        renderMessages();
        map.reset();
        map.setVendors(active());
        save();
        closeout(true);
        go('today');
        notice('December roster restored');
    });
    window.addEventListener('hashchange',show);
    window.addEventListener('pageshow',event => { if (event.persisted) location.reload(); });
    map.setVendors(active());
    closeout(true);
    render();
    show();
})();
</script>
