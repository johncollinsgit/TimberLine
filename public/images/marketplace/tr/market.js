const guideTitle=document.title
const guide=document.body.dataset, isTr=guide.directory==='Tr', marketName=guide.name, prefix='#/'+guide.directory+'/'
const $=s=>document.querySelector(s), panel=$('#panel'), q=$('#q'),cat=$('#cat'),grid=$('#grid'),saved=$('#saved'),more=$('#more')
const safe=s=>String(s).replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;')
const icon=(id,cls='')=>'<svg aria-hidden="true" class="'+cls+'"><use href="#'+id+'"/></svg>'
const link=(url,text,cls='primary')=>'<a rel="noopener noreferrer" target="_blank" class="'+cls+'" href="'+safe(url)+'">'+safe(text)+''+'</a>'
const get=i=>makers.find(m=>m.i===+i)
const booth=Object.fromEntries(Object.entries(isTr?{25:72,27:52,28:40,29:95,30:86,31:64}:{}).filter(([,i])=>get(i)))
const boothOf=m=>Object.keys(booth).find(k=>booth[k]===m.i)
const photo=m=>m.photo?'<img src="'+safe(m.photo)+'" loading="lazy" alt="">':'<span class="maker-name">'+safe(m.name)+'</span>'
document.addEventListener('error',e=>{
 const img=e.target
 if(img.matches?.('.frame img,.product img')){
   const fallback=document.createElement('span')
   fallback.className='maker-name'
   fallback.textContent=img.closest('.card,.profile')?.querySelector('h3,h2')?.textContent||'Local maker'
   img.replaceWith(fallback)
 }
},true)
const motion=$('#scene-motion'), scenes=$('.market-scenes'), reduce=matchMedia('(prefers-reduced-motion: reduce)')
let slides=Array.from(scenes.querySelectorAll('img')), current=0, timer, paused=reduce.matches
function paintSlide(){
 slides.forEach((img,n)=>{
  img.classList.toggle('current',n===current)
  img.setAttribute('aria-hidden',String(n!==current))
 })
}
function motionState(stop){
 clearInterval(timer)
 paused=stop
 motion.hidden=slides.length<2
 motion.textContent=paused?'Play photos':'Pause photos'
 scenes.classList.toggle('paused',paused)
 if(!paused&&!motion.hidden&&!document.hidden){
  timer=setInterval(()=>{current=(current+1)%slides.length;paintSlide()},9500)
 }
}
function removeBroken(image){
 const index=slides.indexOf(image)
 if(index===-1)return
 if(slides.length===1){
  if(!image.dataset.fallback){
   image.dataset.fallback='yes'
   image.alt=''
   image.src=isTr?'/images/marketplace/tr/pavilion.webp':'/images/marketplace/welcome/market.webp'
  }
  return
 }
 if(index<current)current--
 image.remove()
 slides.splice(index,1)
 current%=slides.length
 slides[0].classList.replace('scene','farmer')
 paintSlide()
 motionState(paused)
}
scenes.addEventListener('error',e=>removeBroken(e.target),true)
slides.filter(img=>img.complete&&!img.naturalWidth).forEach(removeBroken)
scenes.classList.add('cycling')
paintSlide()
motionState(paused)
motion.onclick=()=>motionState(!paused)
document.addEventListener('visibilitychange',()=>motionState(paused))
reduce.addEventListener?.('change',()=>motionState(reduce.matches))
const key=guide.saveKey
let favorites=new Set(),only=false,limit=18,results=[],fromMap=false,lastFocus,active
try{favorites=new Set(JSON.parse(localStorage.getItem(key)||'[]'))}catch{}
function fav(m,long=false){let on=favorites.has(m.slug);return '<button class="fav '+(long?'outline':'')+'" data-fav="'+m.i+'" aria-label="Save '+safe(m.name)+'" aria-pressed="'+on+'">'+icon('heart')+(long?(on?'Saved':'Save'):'')+'</button>'}
const normalize=s=>s.toLowerCase().replace(/[^a-z0-9]/g,'')
const boothRoster=$('#directory').hasAttribute('data-booth-roster')
const marketDay=$('#directory').hasAttribute('data-market-day')
const boothKey=s=>normalize((s||'').replace(/^booth\s+/i,''))
function draw(){
 let term=normalize(q.value)
 results=makers.filter(m=>(!only||favorites.has(m.slug))&&(!cat.value||m.cat===cat.value)&&normalize([m.name,m.sub,m.detail,m.cat].join(' ')).includes(term))
 if(boothRoster){
  const rank=m=>term?Number(!!m.booth&&boothKey(m.booth)===boothKey(q.value))
   :Number(!!m.focused)*2+Number(marketDay&&!!m.booth&&favorites.has(m.slug))
  results.sort((a,b)=>rank(b)-rank(a))
 }
 $('#heading').textContent=only?'Saved makers':'Meet the makers'
 $('#status').textContent=results.length+' maker'+(results.length===1?'':'s')
 $('#reset').hidden=!only&&!cat.value&&!q.value
 saved.setAttribute('aria-pressed',only)
 saved.querySelector('span').textContent='Saved'+(favorites.size?' ('+favorites.size+')':'')
 more.hidden=results.length<=limit
 if(!makers.length){
  grid.innerHTML=document.body.hasAttribute('data-past-date')
    ? '<p class="empty"><a class="primary" href="/makers">Find makers</a></p>'
    : '<p class="empty">The maker lineup has yet to be announced.</p>'
  return
 }
 const visit=m=>document.body.hasAttribute('data-past-date')&&m.approved
  ? '<a class="visit-maker" href="/makers/'+encodeURIComponent(m.slug)+'" aria-label="Visit '+safe(m.name)+'">Visit maker</a>' : ''
 grid.innerHTML=results.slice(0,limit).map(m=>'<article class="card"'+(m.focused?' data-focused-maker':'')+'><a href="'+prefix+safe(m.slug)+'" data-maker="'+m.i+'"><div class="frame" aria-hidden="true">'+photo(m)+'</div><h3>'+safe(m.name)+'</h3><p>'+safe(m.sub)+'</p></a>'+fav(m)+visit(m)+'</article>').join('')||'<div class="empty">'+(only&&!favorites.size?'Tap a heart to save a maker on this device.':'No matches. Try another product or category.')+'</div>'
}
function filter(){limit=18;draw()}
function reset(on=false){only=on;q.value='';cat.value='';filter()}
q.oninput=cat.onchange=filter
saved.onclick=()=>{reset(!only);$('#directory').scrollIntoView()}
$('#reset').onclick=()=>reset()
more.onclick=()=>{let n=limit;limit+=24;draw();grid.children[n]?.querySelector('a').focus({preventScroll:true})}
const bar=text=>'<div class="bar">'+text+'<button class="close" aria-label="Close" data-close>'+icon('x')+'</button></div>'
function show(html,cls=''){
 panel.className=cls;panel.innerHTML=html
 if(!panel.open){lastFocus=document.activeElement;panel.showModal()}
 panel.scrollTop=0;panel.querySelector('.close').focus({preventScroll:true})
}
function closePanel(){
 if(panel.open){
  panel.close()
  const trigger=lastFocus
  // History navigation can restore the directory anchor after the popstate handler.
  requestAnimationFrame(()=>{if(!panel.open&&trigger?.isConnected)trigger.focus({preventScroll:true})})
 }
 document.title=guideTitle
}
function go(path,replace=panel.open){
 const hash=path?prefix+path:''
 if(!path&&history.state?.tr){history.back();return}
 history[replace?'replaceState':'pushState'](path?{tr:!!history.state?.tr||!replace}:null,'',location.href.split('#')[0]+hash)
 route()
}
const eventLinks=[...document.querySelectorAll('.event-details')]
const trEvents=eventLinks.map(a=>{
 const start=a.querySelector('time').dateTime
 const path='event-'+a.dataset.event
 const source=a.dataset.source||a.href
 const details=a.href
 a.href=prefix+path
 a.setAttribute('aria-haspopup','dialog')
 return {...a.dataset,start,path,source,details,name:a.querySelector('strong').textContent,attendance:a.nextElementSibling.outerHTML}
})
const scheduleURL=$('[data-calendar]')?.getAttribute('href')
if(trEvents.length)document.querySelectorAll('[data-calendar]').forEach(a=>{
 a.href=prefix+'calendar';a.removeAttribute('target');a.setAttribute('aria-haspopup','dialog')
})
function calendarFile(ev){
 const stamp=ms=>new Date(ms).toISOString().replace(/[-:]/g,'').split('.')[0]+'Z'
 const field=value=>value.replace(/\\/g,'\\\\').replace(/[\r\n]+/g,' ').replace(/[;,]/g,'\\$&')
 const lines=['BEGIN:VCALENDAR','VERSION:2.0','PRODID:-//Markets and Makers//Markets//EN','BEGIN:VEVENT','UID:'+ev.path+'@marketsandmakers.com','DTSTAMP:'+stamp(Date.now()),'DTSTART:'+stamp(ev.start),'DTEND:'+stamp(ev.end),'SUMMARY:'+field(marketName===ev.name?ev.name:marketName+' · '+ev.name),'LOCATION:'+field(ev.address),'URL:'+ev.source.replace(/[\r\n]/g,''),'END:VEVENT','END:VCALENDAR','']
 return 'data:text/calendar;charset=utf-8,'+encodeURIComponent(lines.map(line=>line.replace(/(.{72})(?=.)/gu,'$1\r\n ')).join('\r\n'))
}
function showCalendar(){
 const rows=trEvents.map(ev=>'<a href="'+prefix+ev.path+'" class="dateRow"><strong>'+safe(ev.label)+'</strong><span>'+safe(ev.name)+' · '+safe(ev.hours)+(ev.update?' · '+safe(ev.kind):'')+'</span></a>').join('')
 show(bar(safe(marketName))+'<div class="eventcopy"><h2 id="title">Market calendar</h2>'+rows+(scheduleURL&&scheduleURL.startsWith('https://')?link(scheduleURL,'View the official calendar','source'):'')+'</div>','events')
}
function eventDetails(ev){
 const directions='https://www.google.com/maps/search/?api=1&query='+encodeURIComponent(ev.address)
 show(bar(safe(marketName))+'<div class="eventcopy"><h2 id="title">'+safe(ev.name)+'</h2>'+
 '<div class="when">'+icon('cal')+'<div><strong>'+safe(ev.label)+'</strong><span>'+safe(ev.hours)+'</span></div></div>'+
 '<div class="when">'+icon('pin')+'<div>'+safe(ev.address)+'</div></div>'+
 (ev.update?'<div class="announcement" data-kind="'+safe(ev.type)+'"><strong>'+safe(ev.kind)+'</strong> '+safe(ev.update)+'</div>':'')+
 (ev.description?'<p>'+safe(ev.description)+'</p>':'')+
 (isTr&&ev.name==='Winter Pop-Up'?'<p>Shop winter vegetables, fresh bread, cheese, handmade soaps, candles and crafts. Stay for live music and lunch from the food trucks.</p><p>The market accepts SNAP EBT and Healthy Bucks and offers a 2-for-1 SNAP match.</p>':'')+
 (ev.type==='cancelled'?'':ev.attendance)+'<div class="actions">'+(ev.type==='cancelled'?'':'<a class="primary" download="market-'+ev.path+'.ics" href="'+safe(calendarFile(ev))+'">Add to calendar</a>')+link(directions,'Directions','outline')+'</div>'+
 '<div class="eventfoot"><a href="'+prefix+'calendar">All dates</a>'+link(ev.source,ev.source===ev.details?'Event details':'Official event listing','source')+'</div></div>','events')
}

function route(){
 let path=location.hash.split('/')[2],m=makers.find(x=>x.slug===path)
 const ev=trEvents.find(o=>o.path===path||path==='winter-'+o.start.slice(0,10))
 if(ev)return eventDetails(ev)
 if(path==='calendar')return showCalendar()
 if(path==='info'){
 const content=$('.sidewrap').cloneNode(true)
 const visitButton=content.querySelector('#visit')
 if(visitButton){visitButton.removeAttribute('id');visitButton.setAttribute('data-map','')}
 show(bar('Market information')+'<div class="sidewrap">'+content.innerHTML+'</div>','drawer')
 panel.querySelector('h1').id='title'
}else if(isTr&&path==='map')marketMap()
 else if(path==='visit'&&$('#visit-plan'))visit()
 else if(m)profile(m)
 else{fromMap=false;closePanel()}
}
window.onpopstate=route
panel.oncancel=e=>{e.preventDefault();go('')}
panel.addEventListener('click',e=>{if(e.target===panel){let r=panel.getBoundingClientRect();if(e.clientX<r.left||e.clientX>r.right||e.clientY<r.top||e.clientY>r.bottom)go('')}})
if($('#visit'))$('#visit').onclick=()=>{active=null;go('map')}
$('#park').onclick=$('#marketInfo').onclick=()=>{active=null;go('info')}
function profile(m){
 active=m
 let list=fromMap?Object.values(booth).map(get).filter(Boolean):results.includes(m)?results:makers
 const n=list.indexOf(m),b=boothOf(m)
 document.title=m.name+' · '+marketName
 let dateInfo=!isTr?'':m.dates.length?'Listed for '+m.dates.length+' market date'+(m.dates.length===1?'':'s')+' in 2026.':''
 let venue=b?'<button class="textlink" data-map>April 25, 2026 · Booth '+b+' on map</button>':'<small>'+dateInfo+'</small>'
 let heading=fromMap?'<button data-map>'+''+' Market map</button>':safe(marketName)
 show(bar(heading)+'<div class="profile"><div class="product">'+photo(m)+'</div><div class="copy"><p class="label">'+safe(m.sub)+'</p><h2 id="title">'+safe(m.name)+'</h2><p>'+safe(m.detail)+'</p>'+venue+'<div class="actions">'+(m.url?link(m.url,/facebook\.com|fb\.com/.test(m.url)?'Facebook':'Visit website'):'')+fav(m,true)+'</div>'+(m.unclaimed?'<p class="unsigned">This maker hasn&#39;t joined yet.</p><div class="tr-connect"><a href="/Tr/connect/'+m.id+'">Notify me</a><a href="/Tr/connect/'+m.id+'#invite">Invite</a><a class="textlink" href="/Tr/claim/'+m.id+'">Claim this profile</a></div>':m.approved?'<a class="textlink" href="/makers/'+encodeURIComponent(m.slug)+'">View maker page</a>':isTr?'<a class="textlink" href="/Tr/connect/'+m.id+'">Notify me when this shop opens</a>':'')+'</div></div>'+(list.length>1?'<div class="pager"><button data-maker="'+list[(n+list.length-1)%list.length].i+'">'+''+'Previous</button><span>'+(n+1)+' of '+list.length+'</span><button data-maker="'+list[(n+1)%list.length].i+'">Next maker'+''+'</button></div>':''))
 const contact=document.getElementById('market-chat-'+m.id)
 if(contact)panel.querySelector('.profile .actions')?.append(contact.content.cloneNode(true))
}
function visit(){
 show(bar('Plan your visit')+$('#visit-plan').innerHTML,'small')
}
document.addEventListener('click',e=>{
 const b=e.target.closest('button,a');if(!b)return
 const d=b.dataset
 if('findBooth' in d&&!e.metaKey&&!e.ctrlKey){
  reset()
  if(panel.open){
   e.preventDefault()
   history.replaceState(null,'',b.href)
   closePanel()
   requestAnimationFrame(()=>{$('#directory').focus({preventScroll:true});$('#directory').scrollIntoView()})
  }
  return
 }
 if(b.matches('a')&&(b.hash?.startsWith(prefix+'event-')||b.hash===prefix+'calendar')){
  if(e.metaKey||e.ctrlKey)return
  e.preventDefault();go(b.hash.split('/')[2]);return
 }
 if('close' in d)go('')
 if('map' in d)go('map')
 if('plan' in d)go('visit')
 if('maker' in d){
  if(e.metaKey||e.ctrlKey)return
  e.preventDefault()
  if(!panel.open)b.focus({preventScroll:true})
  if(d.row)fromMap=true
  go(get(d.maker)?.slug)
 }

 if('fav' in d){let m=get(d.fav);favorites.has(m.slug)?favorites.delete(m.slug):favorites.add(m.slug);try{localStorage.setItem(key,JSON.stringify([...favorites]))}catch{}
 draw();if(panel.open){b.outerHTML=fav(m,true);panel.querySelector('.fav').focus({preventScroll:true})}else grid.querySelector('[data-fav="'+m.i+'"]')?.focus({preventScroll:true})}
})
function hint(){q.placeholder=boothRoster?'Maker or booth':!isTr?'Search makers':innerWidth<360?'Search':innerWidth<1000?'Search makers':'Search makers or products'}
window.addEventListener('resize',hint);hint();draw();route()

function marketMap(){
 const roof='/images/marketplace/tr/pavilion.webp',lawn='/images/marketplace/tr/lawn.webp'
 const pin=(id,x,y,t)=>'<button class="zone" data-zone="'+id+'" style="left:'+x+'%;top:'+y+'%">'+t+'</button>'
 const tents=(x,y,count,dx,dy)=>Array.from({length:count},(_,i)=>'<use href="#tent" x="'+(x+i*dx)+'" y="'+(y+i*dy)+'"/>').join('')
 const map='<div class="plan"><svg viewBox="0 0 520 388" aria-hidden="true"><defs><g id="tent" stroke="#a7ad9c" stroke-width="1"><rect width="21" height="21" rx="2" fill="#fffdf6"/><path d="M0 0 21 21M21 0 0 21"/></g></defs><rect width="520" height="388" fill="#e4e3dd"/><g fill="#c9dbbb"><path d="M0 46Q50 12 129 16H220Q245 17 245 51V281Q245 306 212 306H30Q0 306 0 269Z"/><rect x="318" y="47" width="142" height="264" rx="26"/><path d="M0 0H520V26H283Q268 26 254 0Z"/></g><g fill="none" stroke="#fbfaf5" stroke-width="10"><path d="M0 306H231Q251 306 251 280V46Q251 9 210 9H110Q50 9 0 40"/><path d="M250 287H520M389 48V347M5 332H236Q275 332 275 293V78Q275 42 312 42H520"/></g><g stroke="white" stroke-width="2">'+Array.from({length:20},(_,i)=>'<path d="M'+(i*27)+' 349v38"/>').join('')+'</g><rect x="339" y="87" width="100" height="146" rx="3" fill="#426959"/><path d="M389 87H439V233H389" fill="#36594e"/><path d="M389 87V233" stroke="#8baba0"/>'+tents(22,51,8,25,0)+tents(22,76,8,0,23)+tents(22,262,7,25,0)+tents(283,99,4,0,31)+tents(476,91,5,0,30)+tents(334,297,4,29,0)+tents(325,238,1,0,0)+tents(325,262,1,0,0)+tents(430,238,1,0,0)+tents(430,262,1,0,0)+'<g text-anchor="middle" fill="#374b3b" font-family="DM" font-weight="600" font-size="15"><text x="340" y="20">Restrooms</text><text x="389" y="70">11–13</text><text x="389" y="252">Info</text><text x="389" y="378">Customer parking</text><text x="123" y="368">Trailblazer Park</text></g></svg>'+pin('lawn',23,43,'Festival Lawn')+pin('roof',74.8,41,'Pavilion')+pin('front',74.8,75,'Front tents')+'</div>'
 show(bar('Trailblazer Park <button id="directions">Plan a visit '+''+'</button>')+'<div class="mapbody"><h2 id="title">Market map</h2><div class="mapgrid"><div>'+map+'<small>View from customer parking · Approximate layout</small></div><section id="zoneinfo" aria-live="polite"></section></div></div>','mapdialog')
 $('#directions').onclick=()=>go('visit')
 function pick(which){
 let plan=panel.querySelector('.plan')
 panel.querySelector('.near')?.remove()
 plan.hidden=which==='front'
 if(plan.hidden){
 const num=k=>booth[k]?'<button class="stall s'+k+(active?.i===booth[k]?' marked':'')+'" aria-label="Booth '+k+', '+safe(get(booth[k]).name)+'" data-maker="'+booth[k]+'" data-row="1">'+k+'</button>':'<span class="stall s'+k+'">'+k+'</span>'
 plan.insertAdjacentHTML('afterend','<div class="near"><div class="roof">Pavilion</div><span class="info">Info</span>'+[24,25,26,27,28,29,30,31].map(num).join('')+'<span class="lane"></span><span class="parking">Customer parking</span><button id="wide">'+''+' Full map</button></div>')
 $('#wide').onclick=()=>pick('roof')
 }

 panel.querySelectorAll('[data-zone]').forEach(b=>b.setAttribute('aria-pressed',b.dataset.zone===which))
 let info=$('#zoneinfo')
 if(which==='front'){
 let list=Object.entries(booth).map(([k,i])=>'<button data-maker="'+i+'" data-row="1"><b>'+k+'</b>'+safe(get(i).name)+''+'</button>').join('')
 info.innerHTML='<h3>Front tents</h3><p>April 25, 2026 · Selected booths</p><div class="booths">'+list+'</div><small>Booth assignments change each week.</small>'
 }else{
 let left=which==='lawn'
 info.innerHTML='<img class="place" alt="'+(left?'White tents lining the festival lawn':'Makers at the pavilion entrance')+'" src="'+(left?lawn:roof)+'"><h3>'+(left?'Festival Lawn':'Pavilion')+'</h3><p>'+(left?'Look left from the pavilion entrance. The white tents form a horseshoe that opens toward the pavilion.':'From the information table, booths 1–10 run along the left side and 23–14 along the right. Restrooms are past the far end.')+'</p><button class="textlink" id="row">See the front tents '+''+'</button>'
 $('#row').onclick=()=>pick('front')
 }
 }
 panel.querySelectorAll('[data-zone]').forEach(b=>b.onclick=()=>pick(b.dataset.zone))
 pick(fromMap||boothOf(active||{})?'front':'roof')
}
