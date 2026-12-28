(() => {
'use strict';
const root = document.querySelector('#mm-ops-atlas');
const el = key => root.querySelector(key);
const all = key => Array.from(root.querySelectorAll(key));
const node = (tag, text, cls) => {
    const x = document.createElement(tag);
    if (text != null) x.textContent = text;
    if (cls) x.className = cls;
    return x;
};
const button = (title, click, cls) => {
    const x = node('button', title, cls);
    x.type = 'button';
    x.onclick = click;
    return x;
};
const dollars = value => new Intl.NumberFormat('en-US', {style:'currency', currency:'USD'}).format(value/100);
const value = (key, n) => n == null ? '—' : key.endsWith('_cents') ? dollars(n) : n.toLocaleString('en-US');
const town = a => a.name + ', ' + a.state;
const base = root.dataset.base;
const source = document.getElementById('watch-data');
let data = JSON.parse(source.textContent);
source.remove();
let method='', drill='', moneyView=Boolean(data.current.orders || data.current.revenue_cents), estimates=false;
const moneyLines=[
    {key:'gross_sales_cents',title:'Gross sales',color:'#65efd6',dash:''},
    {key:'revenue_cents',title:'Our take',color:'#ffc16c',dash:'9 4'},
    {key:'cost_cents',title:'Our costs',color:'#ddadff',dash:'2 4'}
];
const shown=new Set(moneyLines.map(s=>s.key));
let tab = 'overview', metric = 'sales_cents', layer = 'commission_cents', place = '', day = data.days;
let expired=false;
let playing, mapInit, mapReady = false, snapshot = 0, active, token, waiting;
const world = el('.world'), pins = el('.pins');
const messages = el('#notice');
function notice(text) { messages.textContent = text; messages.hidden = !text; }
function row(label, amount, url) {
    const x = node(url ? 'a' : 'div', label, 'line');
    if (url) x.href = url;
    if (amount !== '') x.append(node('b', amount));
    return x;
}
const names = {
    split_cents:'Pickup vs shipping',
    items:'Items sold',active_makers:'Active makers',active_markets:'Active markets',active:'Active sessions · 5 min',visits:'Daily sessions',bags:'Bag additions',members:'New members',
    makers:'New makers',approvals:'First approvals',first_sales:'First sales',markets:'Markets added',applications:'Applications',
    saves:'Market saves',posts:'Posts',comments:'Comments',circles:'New Circles',messages:'Maker messages',likes:'Video likes',
    orders:'Orders',pickups:'Pickups',subscriptions:'Paid Plus invoices',captured_cents:'Captured',sales_cents:'Net merchandise',
    tax_cents:'Order tax',shipping_cents:'Shipping',refunds_cents:'Refunds',maker_cents:'Maker share',organizer_cents:'Organizer share',
    commission_cents:'Commission',plus_cents:'Maker Plus',plus_tax_cents:'Plus tax',hosted_cents:'Shopify fees',revenue_cents:'Platform revenue'
};
const fields = {money:['revenue_cents','commission_cents','plus_cents','hosted_cents','maker_cents','organizer_cents','tax_cents','plus_tax_cents','refunds_cents'],
    social:['members','posts','comments','circles','messages','likes'],
    markets:['markets','applications','saves','makers','approvals','first_sales'],
    shopping:['orders','pickups','sales_cents','captured_cents','shipping_cents','subscriptions']};
const purchaseKeys={orders:'Orders',items:'Items',sales_cents:'Net sales',active_makers:'Active makers',active_markets:'Active markets'};
const path = new URL(location.href);
const clock = iso => new Date(iso).toLocaleTimeString('en-US',{hour:'numeric',minute:'2-digit',timeZone:'America/New_York'});
const problems = d => d.held > 0 || d.missing_fees > 0;
function go(name, save = true) {
    stop();
    tab = ['overview','map','missions'].includes(name) ? name : 'overview';
    root.dataset.tab=tab;
    all('[data-page]').forEach(x => x.hidden = x.dataset.page !== tab);
    all('[data-tab]').forEach(x => x.setAttribute('aria-pressed', String(x.dataset.tab === tab)));
    if (save) {
        history.replaceState(null, '', '#'+tab);
        window.scrollTo(0,0);
    }
    if (tab === 'map') { showArea(); loadMap(); }
    if (tab === 'overview') chart();
}
const shortDate = s => s.includes('-') ? new Date(s+'T12:00:00Z').toLocaleDateString('en-US',{month:'short',day:'numeric',timeZone:'UTC'}) : s;
function lineChart(host,points,key,compact=false,lines=null,heading='') {
    const ns='http://www.w3.org/2000/svg';
    const make=(tag,attrs,parent)=>{
        const e=document.createElementNS(ns,tag);
        for(const [k,v] of Object.entries(attrs))e.setAttribute(k,v);
        parent.append(e);return e;
    };
    const width=Math.max(180,Math.floor(host.clientWidth||280));
    const small=width<510;
    const height=compact?100:small?184:224;
    const inks=lines||[{color:'#65efd6',dash:''},{color:'#87a7bd',dash:'4 5'}];
    const overlaid=Boolean(lines);
    const layers=inks.map((ink,i)=>i+1);
    const money=key.endsWith('_cents');
    const readings=points.flatMap(p=>p.slice(1,1+inks.length)).filter(Number.isFinite);
    if(points.length===1&&!overlaid) {
        const [date,now,prev]=points[0];
        const spot=node('div',null,'spot');
        spot.append(row(shortDate(date),value(key,now)),row('Yesterday by this time',value(key,prev)));
        host.replaceChildren(spot);return;
    }
    const hi=Math.max(...readings,0),lo=Math.min(...readings,0);
    const axis = n=> new Intl.NumberFormat('en-US',{notation:'compact',maximumFractionDigits:2,...(money ? {style:'currency',currency:'USD',minimumFractionDigits:0} : {})}).format(money?n/100:n);
    const raw=Math.max(1,(hi-lo)/(small?3:4)), scale=Math.pow(10,Math.floor(Math.log10(raw)));
    const step=scale*[1,2,2.5,5,10].find(n=>n*scale>=raw&&Number.isInteger(n*scale));
    const high=Math.max(step,Math.ceil(hi/step)*step), low=Math.floor(lo/step)*step;
    const left=compact?5:Math.max(26,12+Math.max(axis(low).length,axis(high).length)*7);
    const right=width-(compact?5:14),bottom=height-(compact?10:30),top=compact?9:13;
    const x=i=>left+(right-left)*i/Math.max(1,points.length-1);
    const y=n=>top+(high-n)*(bottom-top)/(high-low);
    host.replaceChildren();
    if(!readings.length){
        host.append(node('div','No readings in this period.','quiet'));return;
    }
    const svg=make('svg',{viewBox:'0 0 '+width+' '+height,role:'img','aria-label':(heading||names[key]||'Activity')+' over time',class:'trend'},host);
    const id=compact?'mini-fill':'trend-fill';
    const grad=make('linearGradient',{id,x1:0,x2:0,y1:0,y2:1},make('defs',{},svg));
    make('stop',{offset:0,'stop-color':'#45dfca','stop-opacity':'.23'},grad);
    make('stop',{offset:1,'stop-color':'#45dfca','stop-opacity':'.012'},grad);
    for(let n=low;n<=high;n+=step){
        make('path',{d:'M'+left+' '+y(n)+'H'+right,stroke:n===0?'#45606a':'#264049','stroke-dasharray':n===0?'':'3 5'},svg);
        if(!compact)make('text',{x:left-9,y:y(n)+4,'text-anchor':'end'},svg).textContent=axis(n);
    }
    if(!compact) {
        const marks=Math.min(points.length,small?3:7);
        for(let j=0;j<marks;j++){
            const i=Math.round(j*(points.length-1)/Math.max(1,marks-1));
            make('text',{x:x(i),y:height-6,'text-anchor':j===0?'start':j===marks-1?'end':'middle'},svg).textContent=shortDate(points[i][0]);
        }
    }
    // Draw each observed segment independently so missing intervals remain visible.
    for(const k of compact?[1]:overlaid?layers:[2,1]) {
        const ink=inks[k-1];
        let segment=[];
        const flush=()=>{
            if(!segment.length)return;
            const start=segment[0],end=segment[segment.length-1];
            const d='M'+segment.map(([i,n])=>x(i)+','+y(n)).join('L');
            if(k===1&&!overlaid)make('path',{d:d+'L'+x(end[0])+','+y(0)+'L'+x(start[0])+','+y(0)+'Z',fill:'url(#'+id+')'},svg);
            make('path',{d,fill:'none',stroke:ink.color,'stroke-linejoin':'round','stroke-linecap':'round','stroke-width':k===1||overlaid?2.35:1.5,'stroke-dasharray':ink.dash},svg);
            if(segment.length===1 || k===1 || overlaid)make('circle',{cx:x(end[0]),cy:y(end[1]),r:compact?3:4,fill:ink.color,stroke:'#0b2029','stroke-width':1.5},svg);
            segment=[];
        };
        points.forEach((p,i)=>{if(Number.isFinite(p[k]))segment.push([i,p[k]]);else flush();});
        flush();
    }
    if(compact)return;
    const line=make('line',{y1:top,y2:bottom,stroke:'#9bc6c5','stroke-opacity':'.75',visibility:'hidden'},svg);
    const dots=inks.map(({color})=>make('circle',{r:4.8,fill:color,stroke:'#10343c','stroke-width':2,visibility:'hidden'},svg));
    const box=node('div',null,'probe');box.hidden=true;host.append(box);
    const read=node('input');read.type='range';read.className='scrub';read.min=0;read.max=points.length-1;read.step=1;read.value=points.length-1;
    read.setAttribute('aria-label','Explore '+(heading||names[key])+' by date');host.append(read);
    function probe(i) {
        const [date,v,prev,priorDate]=points[i];
        const text=shortDate(date)+'  ·  '+(v==null?'No data':value(key,v));
        const before=(typeof priorDate==='string'?shortDate(priorDate):'Yesterday')+'  ·  '+(prev==null?'Unavailable':value(key,prev));
        if(overlaid){
            const label=(key==='money_cents'&&el('#basis').value==='total'?'Through ':'')+shortDate(date);
            const rows=inks.map(({title,color},n)=>{
                const dollars=points[i][n+1];
                const detail=node('span',title+'  '+(dollars==null?'Incomplete':value(key,dollars)));
                detail.style.color=color;
                return detail;
            });
            box.replaceChildren(node('strong',label),...rows);
            read.setAttribute('aria-valuetext',[label,...rows.map(r=>r.textContent)].join(', '));
        }else{
            box.replaceChildren(node('strong',text),node('span',before));
            read.setAttribute('aria-valuetext',text+' versus '+before);
        }
        box.hidden=false;
        const side=x(i)<width/2?x(i)+12:x(i)-box.offsetWidth-12;
        box.style.left=Math.max(0,Math.min(width-box.offsetWidth,side))+'px';
        line.setAttribute('x1',x(i));line.setAttribute('x2',x(i));line.setAttribute('visibility','visible');
        dots.forEach((dot,j)=>{
            const n=points[i][j+1];
            dot.setAttribute('cx',x(i));dot.setAttribute('cy',y(n??0));dot.setAttribute('visibility',n==null?'hidden':'visible');
        });
    }
    read.oninput=read.onfocus=()=>probe(+read.value);
    read.onpointermove=read.onpointerdown=e=>{
        const px=e.clientX-host.getBoundingClientRect().left;
        read.value=Math.round((points.length-1)*(px-left)/(right-left));probe(+read.value);
    };
    const hide=()=>{box.hidden=true;line.setAttribute('visibility','hidden');dots.forEach(dot=>dot.setAttribute('visibility','hidden'));};
    read.onblur=hide;
    read.onpointerleave=e=>{if(e.pointerType==='mouse')hide();};
    read.ontouchend=()=>{read.focus({preventScroll:true});probe(+read.value);};
}
// Use the same 30-day allocation as Sales overview. Round cumulative cents first,
// so a daily series and its period summary always reconcile.
function overhead(days) {
    const m=data.monthly_estimates;
    return Math.round(m.overhead_cents*days/30)+Math.round(m.codex_cents*days/30);
}
function financialValue(row,key,allocation=0){
    if(row.held>0 || !Number.isFinite(row[key]))return null;
    if(key==='revenue_cents' && row.missing_fees)return null;
    if(key==='cost_cents'){
        if(row.missing_costs)return null;
        return row[key]+(estimates?allocation:0);
    }
    return row[key];
}
const legend=el('#money-series');
for(const {key,title,color} of moneyLines){
    const toggle=button(null,()=>{
        if(shown.has(key)){
            if(shown.size===1)return;
            shown.delete(key);
        }else shown.add(key);
        chart();
    });
    toggle.dataset.line=key;
    toggle.style.setProperty('--ink-line',color);
    toggle.append(node('span',title),node('strong'));
    legend.append(toggle);
}
function moneyChart(){
    const d=data.current, host=el('#graph'), caption=el('.graph-caption');
    const budget=overhead(data.days);
    const running=el('#basis').value==='total';
    const visible=moneyLines.filter(l=>shown.has(l.key)).map(s=>s.key==='cost_cents'&&estimates?{...s,title:'Est. costs'}:s);
    const through=key=>financialValue(d,key,budget);
    for(const {key,title} of moneyLines){
        const toggle=el('[data-line="'+key+'"]');
        const total=through(key),enabled=shown.has(key);
        toggle.setAttribute('aria-pressed',String(enabled));
        toggle.setAttribute('aria-disabled',String(enabled&&shown.size===1));
        toggle.querySelector('span').textContent=key==='cost_cents'&&estimates?'Est. costs':title;
        toggle.querySelector('strong').textContent=total===null?'Incomplete':dollars(total);
    }
    const alerts=[];
    if(d.held)alerts.push('Orders under review');
    if(d.missing_fees)alerts.push('Commission pending');
    if(d.missing_costs)alerts.push('Missing cost data');
    const warning=el('#money-warning');
    warning.hidden=!alerts.length;
    warning.textContent=alerts.length?alerts.join(' · ')+(running?' · Totals stop at the first gap.':' · Gaps mean incomplete data.'):'';
    const period=data.days===1?'Today':shortDate(data.from)+' – '+shortDate(data.to);
    caption.replaceChildren(node('span','All channels · '+period),node('span',estimates?'Costs include estimates':'Recorded costs only'));
    el('#cost-lines').replaceChildren(
        row('Recorded processing',(d.held||d.missing_costs)&&!d.processing_cost_cents?'Incomplete':value('processing_cost_cents',d.processing_cost_cents)),
        row('Shipping covered',value('shipping_cost_cents',d.shipping_cost_cents))
    );
    const option=el('#estimates');
    option.hidden=!overhead(30);
    option.textContent=estimates?'Exclude estimate':'Include estimate';
    option.setAttribute('aria-pressed',String(estimates));
    el('#basis-note').textContent=overhead(30)?
        'Development and overhead · '+dollars(budget)+' for this period at current monthly rates.':'Development and overhead are unset.';
    if(data.days===1){
        const table=node('div',null,'one-day');
        table.append(node('span',''),node('span','Today'),node('span','Yesterday'));
        for(const {key,title,color} of visible){
            const name=node('span',title);
            name.style.color=color;
            const fmt=n=>n==null?'—':dollars(n);
            table.append(name,node('strong',fmt(through(key))),node('span',fmt(financialValue(data.previous,key,budget))));
        }
        host.replaceChildren(table,node('small','Compared through '+clock(data.generated_at)+' ET.'));
        return;
    }
    if(!d.held&&!d.missing_fees&&!d.missing_costs&&!d.orders&&!d.subscriptions&&!data.series.some(day=>day.hosted_cents)&&!(budget&&estimates)){
        host.replaceChildren(node('div','No recorded sales or costs for this period.','quiet'));
        return;
    }
    const sums=visible.map(()=>0);
    const points=data.series.map((day,i)=>[day.date,...visible.map(({key},slot)=>{
        const n=financialValue(day,key,overhead(i+1)-overhead(i));
        if(!running)return n;
        sums[slot]=n===null || sums[slot]===null ? null : sums[slot]+n;
        return sums[slot];
    })]);
    lineChart(host,points,'money_cents',false,visible,visible.map(s=>s.title).join(', '));
}
el('#basis').onchange=()=>chart();
el('#estimates').onclick=()=>{estimates=!estimates;shown.add('cost_cents');chart();};
all('[data-chart]').forEach(b=>b.onclick=()=>{
    moneyView=b.dataset.chart==='money';
    drill=''; if(moneyView)method='';
    purchases();chart();
});
function compareMethods(){
    const split=[
        {key:'pickup_sales_cents',color:'#65efd6',dash:'',title:'Pickup'},
        {key:'shipping_sales_cents',color:'#ffc16c',dash:'8 4',title:'Shipping'}
    ];
    const caption=el('.graph-caption'),host=el('#graph');
    caption.replaceChildren(...split.map(({title,key},i)=>node('span',title+'  '+dollars(data.current[key]),i?'ship-label':'current-label')));
    if(data.current.unknown_orders)caption.append(node('span','Unclassified '+dollars(data.current.unknown_sales_cents),'warning'));
    if(data.current.held)caption.append(node('span','Orders under review','warning'));
    if(data.days===1){
        const table=node('div',null,'one-day');
        table.append(node('span',''),node('span','Today'),node('span','Yesterday'));
        for(const {key,title} of split)table.append(node('span',title),node('strong',dollars(data.current[key])),node('span',dollars(data.previous[key])));
        host.replaceChildren(table,node('small','Net sales through '+clock(data.generated_at)+' ET.'));
        return;
    }
    const points=data.series.map(r=>[r.date,...split.map(s=>r.held?null:r[s.key])]);
    lineChart(host,points,'split_cents',false,split,'Pickup and shipping net sales');
}
function chart() {
    if(tab!=='overview')return;
    for(const b of all('[data-chart]'))b.setAttribute('aria-pressed',String(b.dataset.chart===(moneyView?'money':'activity')));
    el('#measure').hidden=moneyView;
    el('#basis').hidden=!moneyView||data.days===1;
    legend.hidden=el('#money-foot').hidden=!moneyView;
    if(moneyView){moneyChart();return;}
    if(metric==='split_cents'){compareMethods();return;}
    const seriesKey = (Object.hasOwn(purchaseKeys,metric)?method:'')+metric;
    const live=metric==='active',traffic=['visits','bags'].includes(metric);
    const points = live ? data.traffic.trend.map(x=>[x.time,x.today,x.yesterday]) : data.series.map((x,i)=>{
        const p=data.comparison[i];
        return [x.date, traffic?data.traffic.history[x.date]?.[metric]:x[seriesKey], traffic?data.traffic.history[p.date]?.[metric]:p[seriesKey],p.date];
    });
    const total=traffic?data.traffic[metric]:live?data.traffic.active:data.current[seriesKey];
    const label=node('strong',value(metric,total)+(live?' active now':traffic?' today':''),'reading');
    const chartLegend=node('div',null,'row');
    chartLegend.append(node('span',live?'Last 30 min':data.days===1?'Today':data.days+' days','current-label'),node('span',live?'Yesterday':data.days===1?'Yesterday':'Prior '+data.days+' days','prior-label'));
    const caption=el('.graph-caption');
    const delta=total-data.previous[seriesKey];
    const summary=node('div',null,'row');
    summary.append(label);
    if(!traffic&&!live)summary.append(node('span',(delta>0?'+':'')+value(metric,delta)+' vs prior',delta<0?'warning':'up'));
    caption.replaceChildren(summary,chartLegend);
    if ((traffic||live) && points.some(x=>x[1]==null||x[2]==null))caption.append(node('small','Gaps indicate unavailable history.'));
    if(metric.endsWith('_cents') && (problems(data.current)||problems(data.previous)))caption.append(node('small','Incomplete amounts · Ledger review required.','warning'));
    lineChart(el('#graph'),points,metric);
}
function setOptions(select, opts, selected) {
    if (document.activeElement===select) return;
    const last = selected ?? select.value;
    select.replaceChildren(...opts.map(([key,name])=>new Option(name,key)));
    if (opts.some(([k])=>String(k)===String(last))) select.value=last;
}
function purchases() {
    const cur=data.current;
    for(const b of all('[data-method]'))b.setAttribute('aria-pressed',String(b.dataset.method===method));
    const list=el('#sellers');
    list.hidden=!drill;
    list.replaceChildren();
    const facts=el('.purchase-facts');
    const lead=method==='pickup_'?'Pickup':method==='shipping_'?'Shipping':'All';
    facts.replaceChildren(...Object.entries(purchaseKeys).map(([k,title])=>{
        const key=method+k;
        const b=button(null,()=>{
            drill=k.startsWith('active_') && drill!==k?k:'';
            moneyView=false;metric=k;el('#measure').value=k;chart();purchases();
        });
        b.append(node('span',title),node('strong',value(key,cur[key])));
        b.setAttribute('aria-pressed',String(!moneyView&&metric===k));
        if(k.startsWith('active_')){b.setAttribute('aria-expanded',String(drill===k));b.setAttribute('aria-controls','sellers');}
        b.setAttribute('aria-label',lead+' · '+title+' '+value(key,cur[key]));
        return b;
    }));
    const copy=method==='shipping_'?'Items ordered for shipping.':method==='pickup_'?'Market and local pickup items.':'Mixed orders count once.';
    el('#mixed-note').textContent=copy+' Active means a sale in this period.'+(cur.unknown_orders?' '+cur.unknown_orders+' orders have unclassified lines.':'');
    if(drill){
        const shops=drill==='active_makers';
        const ranking=(shops?data.selling_makers:data.selling_markets).filter(x=>x[method+'orders']>0);
        const top=node('div',null,'row apart');
        top.append(node('h3',shops?'Makers with sales':'Markets with sales'),button('Close',()=>{drill='';purchases();}));
        list.append(top);
        for (const item of ranking.sort((a,b)=>b[method+'sales_cents']-a[method+'sales_cents'])){
            list.append(row(item.name,item[method+'orders']+(item[method+'orders']===1?' order · ':' orders · ')+dollars(item[method+'sales_cents'])));
        }
        if(ranking.length>1)list.append(node('small', 'One order can include multiple '+(shops?'shops.':'markets.')));
        if(!ranking.length)list.append(node('small',method==='shipping_'&&!shops?'Shipping is tracked separately from market pickups.':'No matching sales in this period.'));
    }
    el('#markets .upcoming-makers')?.remove();
    const confirmed=row('Pickup makers · next 30 days',data.upcoming_makers);
    confirmed.classList.add('upcoming-makers');el('#markets > div').prepend(confirmed);
}
all('[data-method]').forEach(b=>b.onclick=()=>{
    moneyView=false;method=b.dataset.method;
    if(!Object.hasOwn(purchaseKeys,metric))metric='sales_cents';
    el('#measure').value=metric;
    chart();purchases();
});
function measures() {
    const d=data.current;
    const stats = [['revenue_cents','Platform revenue',d.revenue_cents,problems(d)?'Incomplete totals':data.days===1?'Today':data.days+' days'],
        ['commission_cents','Mapped commission',d.revenue_cents-data.unmapped_cents,data.areas.length+' market areas'],
        ['other_cents','Other revenue',data.unmapped_cents,'Outside the map'],
        ['active','Active sessions',data.traffic.active,'Last 5 minutes']];
    el('.stats').replaceChildren(...stats.map(([key,title,amount,sub])=>{
        const item=node('div');
        const b=button(null,()=>{
            if (['commission_cents','other_cents'].includes(key)) { layer='commission_cents'; go('map'); return; }
            moneyView=key==='revenue_cents';if(moneyView)method='';go('overview'); metric=key; drill=''; el('#measure').value=key; chart(); purchases();
        });
        b.setAttribute('aria-label',title+' '+value(key,amount));
        b.append(node('strong', value(key,amount)));
        item.append(node('small',title),b,node('small',sub,sub.includes('Incomplete')?'warning':''));
        return item;
    }));
    for (const [id,keys] of Object.entries(fields)) {
        const host=el('#'+id+' > div');
        host.replaceChildren(...keys.map(k=>row(names[k],value(k,d[k]))));
    }
    if (problems(d)) el('#money > div').prepend(node('p','Some amounts are held or awaiting fees.','warning'));
    el('#markets > div').prepend(row('Next 30 days',data.upcoming+' dates'));
    el('#shopping > div').prepend(row('Added to bag today',value('bags',data.traffic.bags)));
    el('#delivery > div').append(row('Dot · calls today',data.usage.calls),row('Dot · failures',data.usage.failed));
    all('[data-queue]').forEach(x=>x.textContent=data.attention[x.dataset.queue]);
    const list = (sel, items, empty)=>el(sel).replaceChildren(...(items.length?items:[node('small',empty)]));
    list('#makers > div',data.makers.map(m=>row(m.name,m.status+' · '+(m.date||'—'),m.url)),'No maker applications yet.');
    list('#topics',data.topics.map(t=>row(t.title||'Open post',t.comments+' replies',t.url)),'No public discussions in this period.');
    el('#delivery > div').replaceChildren(...Object.entries(data.checks).map(([k,v])=>row(k,v?'On':'Paused')));
    list('#issues',data.deliveries.map(v=>row(v.channel+' · '+v.state,v.updated_at+' UTC')),'No pending or failed alerts.');
    el('#urgent').replaceChildren(...data.urgent.map(e=>row(e.label,'Open case',e.url)));
    el('.count').textContent=data.goals.length||'';
    if(el('#dot').hidden) insight(data.dot);
    if (data.traffic.last_sample) {
        el('.stamp').title='Last traffic sample · '+data.traffic.last_sample+' ET';
        const current = data.traffic.trend.slice(-5).some(x=>x.today!=null);
        if(!current) el('#delivery > div').append(row('Traffic sampling','Last '+data.traffic.last_sample));
    }
    chart();
}
function insight(a) {
    el('#mode').textContent=a.mode || 'Local analysis';
    el('.insight').textContent=a.fact+' '+a.recommendation;
    el('#explain').replaceChildren(node('small',a.from+' – '+a.to+' · '+clock(a.as_of)+' ET'),
        ...a.evidence.map(x=>node('div',x)),button('Show evidence',()=>{
            if(a.target==='map'||a.metric==='saves') {layer='saves';go('map');el('.layers').scrollIntoView();}
            else {if(a.target==='trends')el('[data-chart="money"]').click();go('overview'); const t=el('#'+a.target);t.hidden=false;t.scrollIntoView({block:'center'});}
        }));
}
async function api(key, params, method='POST') {
    if(expired)throw Error('Session expired');
    const response=await fetch(base+'/'+key+(method==='GET'?'?days='+params.days:''),{
        method,credentials:'same-origin',cache:'no-store',redirect:'error',
        headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content},
        body:method==='GET'?undefined:JSON.stringify({days:data.days,...params})
    });
    if ([401,403,419].includes(response.status)) {expired=true;stop();root.replaceChildren(node('p','Access expired. Sign in again.'));clearInterval(active);throw Error('Session expired');}
    if(!response.ok) throw Error(response.status===409?'This changed. Review it again.':'Could not complete the request. Please try again.');
    return response.json();
}
function draw() {
    el('.stamp').textContent=clock(data.generated_at)+' ET';
    el('.stamp').classList.remove('stale');
    all('[data-days]').forEach(x=>x.setAttribute('aria-pressed',String(+x.dataset.days===data.days)));
    if(!data.areas.some(a=>town(a)===place)) place=data.areas.length?town(data.areas[0]):'';
    const places=data.areas.map(a=>[town(a),town(a)]);
    setOptions(el('#town'),places,place);
    all('[name=town]').forEach(s=>setOptions(s,places));
    setOptions(el('[name=maker]'),data.recipients.map(m=>[m.id,m.name+(m.city?' · '+m.city:'')]));
    el('#invitation button[type=submit]').disabled=!places.length || !data.recipients.length;
    el('#goal button').disabled=!places.length;
    measures();purchases();missions(); if(tab==='map')showArea();
}
async function refresh(days=data.days) {
    if(expired)return;
    const id=++snapshot;
    try {
        const next=await api('activity',{days},'GET');
        if(expired||id!==snapshot)return;
        if(days!==data.days){stop();day=days;path.searchParams.set('days',days);history.replaceState(null,'',path.pathname+path.search+location.hash);}
        data=next;draw();
    } catch {
        el('.stamp')?.classList.add('stale');
        if(el('.stamp')) el('.stamp').textContent='Last update '+clock(data.generated_at)+' ET · Offline';
    }
}

// Relief is a local elevation grid with Web Mercator bounds. No visitor location requests.
let atlas, context;
function project(lon, lat) {
    return [((lon+180)*65536/360-atlas.x)/atlas.width,
        ((1-Math.asinh(Math.tan(lat*Math.PI/180))/Math.PI)*32768-atlas.y)/atlas.height];
}
async function loadMap() {
    if(mapInit) { if(mapReady) position();return; }
    mapInit = true;
    try {
        const response=await fetch('/images/marketplace/night/terrain.json?v=1');
        atlas=await response.json();
        const c=el('canvas'),w=atlas.width,h=atlas.height;
        context=c.getContext('2d');
        const heights=Uint8Array.from(atob(atlas.dem),s=>s.charCodeAt(0));
        c.width=w;c.height=h;
        const frame=context.createImageData(w,h),p=frame.data;
        for(let i=0;i<w*h;i++){
            const n=heights[i],dx=(heights[i+1]??n)-(heights[i-1]??n),dy=(heights[i+w]??n)-(heights[i-w]??n);
            const lit=Math.max(-.65,Math.min(1.4,(dx+dy*.65)/15));
            const level=(.14+n/184)*(.81+lit*.85);
            const line=Math.min(1,Math.abs(dx+dy)/9)*(n%17<2?.19:0);
            p[4*i]=5+25*level+17*line;p[4*i+1]=23+54*level+70*line;p[4*i+2]=32+61*level+85*line;p[4*i+3]=255;
        }
        context.putImageData(frame,0,0);
        const ns='http://www.w3.org/2000/svg',svg=document.createElementNS(ns,'svg');
        svg.setAttribute('viewBox','0 0 '+w+' '+h);svg.setAttribute('preserveAspectRatio','none');
        atlas.border.forEach((lines,i)=>{
            const border=document.createElementNS(ns,'path');
            border.setAttribute('fill','none');border.setAttribute('stroke',i?'#adcbd2':'#7ab7be');
            border.setAttribute('stroke-opacity',i?'.75':'.26');
            if(i) border.setAttribute('stroke-dasharray','5 3');
            border.setAttribute('d',lines.map(line=>'M'+line.map(pt=>{
                const [x,y]=project(...pt);return (x*w).toFixed(1)+','+(y*h).toFixed(1);
            }).join('L')).join(''));
            svg.append(border);
        });
        el('.borders').replaceChildren(svg);
        mapReady=true;position();
        new ResizeObserver(()=>requestAnimationFrame(position)).observe(world);
    } catch {world.hidden=true;notice('Terrain is unavailable. Select a town in the list below.');}
}
function amount(a) {
    if(layer==='makers') return a.makers;
    return a.series.slice(0,day).reduce((s,x)=>s+x[layer],0);
}
function selectedArea(name) {
    place=name;el('#town').value=name;showArea();
}
function position() {
    if(expired||!mapReady||tab!=='map'||!world.clientWidth)return;
    const w=world.clientWidth,h=world.clientHeight,placed=[];
    const sorted=[...data.areas].sort((a,b)=> Number(town(b)===place)-Number(town(a)===place)||amount(b)-amount(a)||b.markets-a.markets);
    const focus=document.activeElement?.dataset.pin;
    pins.replaceChildren();
    const points=sorted.slice(0,w<530?7:15).map(a=>{const [u,v]=project(a.lng,a.lat); return [w*u,h*v];});
    for (const a of sorted) {
        const name=town(a),[u,v]=project(a.lng,a.lat),x=w*u,y=h*v;
        const pin=button(null,()=>selectedArea(name),'pin');
        pin.dataset.pin=name;
        const caption=node('span',a.name,'place');
        caption.append(node('b',value(layer,amount(a))));
        pin.append(node('span','','leader'),node('span','','beacon'),caption);
        pin.setAttribute('aria-pressed',String(name===place));
        pin.setAttribute('aria-label',name+' '+names[layer]+' '+value(layer,amount(a)));
        pins.append(pin);
        const cw=caption.offsetWidth,ch=caption.offsetHeight;
        const locations=[];
        for(let step=0; step<7;step++) {
            const off=step*(ch+10);
            for(const z of step?[off,-off]:[0]) {
                for(const dx of [22,-cw-22,-cw/2]) {
                    const l=Math.max(6,Math.min(w-cw-6,x+dx)),t=Math.max(6,Math.min(h-ch-6,y+z-ch/2));
                    if(Math.abs(x-l-cw/2)<cw/2 && Math.abs(y-t-ch/2)<ch/2+8)continue;
                    if(points.some(([px,py])=>px>l-17&&px<l+cw+17&&py>t-17&&py<t+ch+17))continue;
                    if(placed.every(r=>l+cw+8<r.l||r.l+r.w+8<l||t+ch+10<r.t||r.t+r.h+10<t))locations.push({l,t});
                }
            }
            if(locations.length)break;
        }
        if(!locations.length || placed.length>=(w<530?7:15)) {
            pin.remove();continue;
        }
        const {l,t}=locations[0],ox=l+cw/2,oy=t+ch/2;
        placed.push({l,t,w:cw,h:ch});
        pin.style.left=ox+'px';pin.style.top=oy+'px';
        for(const [key,val] of Object.entries({tx:22-cw/2,ty:22-ch/2,dist:Math.hypot(ox-x,oy-y),size:name===place?13:8}))pin.style.setProperty('--'+key,val+'px');
        pin.style.setProperty('--angle',Math.atan2(oy-y,ox-x)+'rad');
        for(const part of pin.querySelectorAll('.beacon,.leader')){part.style.left=(22+x-ox)+'px';part.style.top=(22+y-oy)+'px';}
        if(focus===name)pin.focus({preventScroll:true});
    }
}
function progress(n,goal) {
    const p=node('progress');p.max=goal;p.value=Math.min(n,goal);p.setAttribute('aria-label',n+' of '+goal+' shops');return p;
}
function showArea() {
    all('[data-layer]').forEach(x=>x.setAttribute('aria-pressed',String(layer===x.dataset.layer)));
    el('.playhead').hidden=data.days<2||layer==='makers'||!data.areas.length;
    const range=el('.playhead input');range.max=data.days;range.value=day;
    el('.readtime').textContent=data.series[day-1]?.date || '';
    const a=data.areas.find(x=>town(x)===place);
    const aside=el('.aside');
    const mapped=data.current.revenue_cents-data.unmapped_cents;
    el('#reconcile').textContent=dollars(mapped)+' mapped + '+dollars(data.unmapped_cents)+' outside the map = '+dollars(data.current.revenue_cents)+' total for '+data.days+' days.';
    if(!a){aside.replaceChildren(node('p','No market areas in this period.'));pins.replaceChildren();el('#areas').replaceChildren();return;}
    const saved=data.goals.find(g=>g.town===place);
    const title=node('div');
    title.append(node('div',a.state+' · '+a.markets+(a.markets===1?' upcoming date':' upcoming dates'),'cap'),node('h2',a.name));
    const amountBox=node('div',null,'series');
    amountBox.append(node('small',layer==='commission_cents'?'Mapped commission':layer==='makers'?'Pickup makers · Next 30 days':'Market saves'),node('b',value(layer,amount(a)),'value'));
    if(layer!=='makers'){
        const mini=node('div',null,'mini-trend');
        amountBox.append(mini,node('small','Through '+data.series[day-1].date));
    }
    const figures=node('div',null,'figures');
    figures.append(row('Saves · '+data.days+' days',a.saves),row('Pickup makers',a.makers));
    const objective=node('div',null,'objective');
    objective.append(node('div','Pickup mission','cap'));
    if(saved) objective.append(node('div',a.makers+' of '+saved.goal+' shops','goal'),progress(a.makers,saved.goal),node('small','Due '+saved.deadline));
    objective.append(button(saved?'View mission':'Set goal',()=>{go('missions');el('#goal select').value=place;el('#goal input').value=saved?.goal||5;el('#invitation [name=town]').value=place;invalidateDraft();},'cta'));
    for(const date of a.dates ?? []){
        figures.append(row(date.name,date.date,date.url));
    }
    aside.replaceChildren(title,amountBox,figures,objective);
    if(layer!=='makers')lineChart(el('.mini-trend'),a.series.map((p,i)=>[p.date,i<day?p[layer]:null]),layer,true);
    const areas=el('#areas');
    areas.replaceChildren(...[...data.areas].sort((a,b)=>amount(b)-amount(a)).map(area=>{
        const b=button(town(area),()=>{selectedArea(town(area));el('.layers').scrollIntoView({block:'start'});},'line');
        b.append(node('b',value(layer,amount(area))));return b;
    }));
    position();
}
function stop(){clearInterval(playing);playing=null;if(el('.play'))el('.play').textContent='Replay';}
el('.play').onclick=()=>{
    if(playing||data.days<2){stop();return;}
    if(day>=data.days)day=1;
    showArea();el('.play').textContent='Pause';
    playing=setInterval(()=>{day++;if(day>=data.days)stop();showArea();},640);
};
el('.playhead input').oninput=e=>{stop();day=+e.target.value;showArea();};
el('#town').onchange=e=>selectedArea(e.target.value);
all('[data-layer]').forEach(b=>b.onclick=()=>{stop();layer=b.dataset.layer;showArea();});

const inv = el('#invitation');
function invalidateDraft(){
    token = null;
    inv.querySelector('.review').textContent='';
    inv.querySelector('[type=submit]').textContent='Review draft';
}
function missions(){
    const items = data.goals.map(g=>{
        const area=data.areas.find(x=>town(x)===g.town),count=area?.makers ?? 0;
        const card=node('article');
        card.append(node('div',g.deadline<data.to?'Ended '+g.deadline:'Due '+g.deadline,'cap'),
            node('h3',g.town),node('p',count+' / '+g.goal+' pickup makers'+(count>=g.goal?' · Goal reached':'')),
            progress(count,g.goal));
        const actions=node('div',null,'row');
        if(area) actions.append(button('Map',()=>{selectedArea(g.town);go('map');}),button('Edit goal',()=>{
            el('#goal select').value=g.town;el('#goal input').value=g.goal;el('#goal input').focus();
        }));
        actions.append(button('Archive',()=>saveGoal({town:g.town,goal:0})));card.append(actions);return card;
    });
    el('#missions').replaceChildren(...(items.length?items:[node('small',data.areas.length?'Pick a town and track confirmed shops offering pickup.':'No areas with upcoming dates or activity yet.')]));
    el('#drafts').replaceChildren(...data.drafts.map(d=>{
        const details=node('details');details.append(node('summary',d.name+' · '+d.town+' · Saved draft'), node('p',d.body));
        details.append(button('Copy message',async e=>{try {await navigator.clipboard.writeText(d.body);e.target.textContent='Copied';} catch {e.target.textContent='Select the message to copy';}}));
        return details;
    }));
}
async function saveGoal(p) {
    try {await api('missions',p);await refresh();notice(p.goal?'Mission saved.':'Mission archived.');}
    catch(e){notice(e.message);}
}
el('#goal').onsubmit=e=>{e.preventDefault();saveGoal(Object.fromEntries(new FormData(e.target)));};
inv.onreset=invalidateDraft;
inv.oninput=e=>{
    if(e.target.name!=='body') inv.elements.body.value='';
    invalidateDraft();
};
inv.onsubmit=async e=>{
    e.preventDefault();
    const b=inv.querySelector('[type=submit]');b.disabled=true;
    const p=Object.fromEntries(new FormData(inv));
    if(token)p.token=token;
    try {
        const r=await api('drafts',p);
        if(r.saved){inv.reset();await refresh();inv.querySelector('.review').textContent='Saved privately. No message sent.';return;}
        if(inv.elements.maker.value!==String(r.maker)||inv.elements.town.value!==r.town||p.body!==inv.elements.body.value)return;
        inv.elements.body.value=r.body;token=r.token;
        inv.querySelector('.review').textContent='For '+r.name+' · '+r.town+'\n'+r.body;
        b.textContent='Approve and save';
    } catch(error){invalidateDraft();inv.querySelector('.review').textContent=error.message;}
    finally {b.disabled=false;}
};
async function ask(question) {
    if(expired||waiting)return;
    waiting=true;el('#mode').textContent='Analyzing…';
    try {insight(await api('dot',{question}));}
    catch {if(expired)return;insight(data.dot);el('#mode').textContent='Local analysis · Unable to refresh';}
    finally {waiting=false;}
}
el('#question').onsubmit=e=>{e.preventDefault();ask(e.target.elements.question.value);};
all('[data-ask]').forEach(x=>x.onclick=()=>ask(x.dataset.ask));
el('.ask').onclick=e=>{
    const panel=el('#dot');panel.hidden=!panel.hidden;
    e.target.textContent=panel.hidden?'Ask Dot':'Close';e.target.setAttribute('aria-expanded',String(!panel.hidden));
    if(panel.hidden)insight(data.dot);
    root.classList.toggle('asking',!panel.hidden);
};
el('#draft-link').onclick=()=>{
    go('missions');inv.elements.town.value=place;inv.elements.body.value='';invalidateDraft();inv.elements.maker.focus();
};
function customize() {
    const scope='mm:watch:panels';
    let hidden=[];
    try {hidden=JSON.parse(localStorage.getItem(scope)||'[]');if(!Array.isArray(hidden))hidden=[];} catch {}
    for(const id of ['money','social','markets','makers','shopping','delivery']) {
        const a=el('#'+id), label=node('label',a.querySelector('h3').textContent),check=node('input');
        check.type='checkbox';check.checked=!hidden.includes(id);a.hidden=!check.checked;
        check.onchange=()=>{
            a.hidden=!check.checked;
            hidden=all('.panels article[hidden]').map(n=>n.id);
            try{localStorage.setItem(scope,JSON.stringify(hidden));}catch{}
        };
        label.prepend(check); el('#options div').append(label);
    }
    el('a[href="#delivery"]').onclick=e=>{e.preventDefault();el('#delivery').hidden=false;el('#delivery').scrollIntoView();};
}
if(!data.current.orders && !data.previous.orders){
    metric=['members','posts','makers','markets','saves'].find(k=>data.current[k]||data.previous[k]) || metric;
}
setOptions(el('#measure'),Object.entries(names),metric);
el('#measure').onchange=e=>{moneyView=false;metric=e.target.value;if(metric==='split_cents')method='';drill='';chart();purchases();};
all('[data-days]').forEach(x=>x.onclick=()=>refresh(+x.dataset.days));
el('#refresh').onclick=()=>refresh();
all('[data-tab],[data-goto]').forEach(x=>x.onclick=()=>go(x.dataset.tab||x.dataset.goto));
customize();draw();go(location.hash.slice(1),false);
let graphWidth=0;
new ResizeObserver(()=>requestAnimationFrame(()=>{
    const w=el('#graph')?.clientWidth;
    if(w&&w!==graphWidth&&!expired){graphWidth=w;chart();}
})).observe(el('#graph'));
active=setInterval(()=>{if(!document.hidden && !playing)refresh();},60000);
window.addEventListener('pageshow',e=>{if(e.persisted)location.reload();});
window.addEventListener('pagehide',()=>{clearInterval(active);stop();root.hidden=true;});
document.addEventListener('visibilitychange',()=>{if(expired)return;if(document.hidden) stop();else refresh();});
})();
