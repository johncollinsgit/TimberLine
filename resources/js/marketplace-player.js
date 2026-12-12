import '../css/marketplace-player.css';

export function clock(seconds) {
    const n = Number.isFinite(seconds) ? Math.max(0, Math.floor(seconds)) : 0;
    const two = value => String(value).padStart(2, '0');
    return (n >= 3600 ? Math.floor(n / 3600) + ':' : '') + (n >= 3600 ? two(Math.floor(n / 60) % 60) : Math.floor(n / 60)) + ':' + two(n % 60);
}

const shapes = {
    toggle: 'M6 4L20 12L6 20Z', pause: 'M6 4H9V20H6ZM15 4H18V20H15Z',
    back: 'M4 3V9H10M4 9A9 9 0 1 1 4 16', forward: 'M20 3V9H14M20 9A9 9 0 1 0 20 16',
    mute: 'M3 9H7L12 5V19L7 15H3ZM16 8Q20 12 16 16M19 5Q26 12 19 19',
    muted: 'M3 9H7L12 5V19L7 15H3ZM16 9L22 15M22 9L16 15',
    captions: 'M2 5H22V19H2ZM10 10A2.7 2.7 0 1 0 10 14M18 10A2.7 2.7 0 1 0 18 14',
    settings: 'M3 6H7M11 6H21M3 12H14M18 12H21M3 18H5M9 18H21M7 6a2 2 0 1 0 4 0a2 2 0 1 0 -4 0M14 12a2 2 0 1 0 4 0a2 2 0 1 0 -4 0M5 18a2 2 0 1 0 4 0a2 2 0 1 0 -4 0',
    fullscreen:'M3 9V4H9M15 4H21V9M21 15V20H15M9 20H3V15',
    exit:'M9 4V9H3M21 9H15V4M15 20V15H21M3 15H9V20',
    pip:'M2 4H22V20H2ZM12 11H19V17H12Z', theater:'M2 5H22V19H2Z',
    mini:'M5 5L12 12M5 12H12V5M12 16H21V22H12Z',
    share:'M14 9V4L22 12L14 20V15Q7 15 2 21Q2 10 14 9Z',
    next:'M5 5L16 12L5 19ZM19 5V19', close:'M5 5L19 19M19 5L5 19',
};
function icon(key) {
    return '<svg viewBox="0 0 24 24" width="22" height="22" fill="'+(['toggle','pause'].includes(key)?'currentColor':'none')+'" stroke="currentColor" stroke-width="1.85" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><path d="'+shapes[key]+'"/></svg>';
}
function button(key, label) {
    return '<button type="button" data-mm-action="'+key+'" title="'+label+'" aria-label="'+label+'">'+icon(key)+'</button>';
}
const play = video => video.play().catch(() => {});
const clamp = (n, low, high) => Math.max(low, Math.min(n, high));
let floating = null;

export function attachPlayer(stage, video, detail) {
    const host = stage.closest('[data-film]');
    const bar = document.createElement('div');
    bar.className = 'mm-controls';
    bar.innerHTML = `
        <div class="mm-top"><span class="mm-film-title"></span>
            ${button('share', 'Share from this moment')}${button('mini','Mini player')}${button('close','Close mini player')}
        </div>
        <div class="mm-toast" role="status" hidden></div>
        <div class="mm-captions" aria-hidden="true" hidden></div>
        <button type="button" class="mm-shop-now" hidden></button>
        <div class="mm-bottom">
            <div class="mm-line">
                <div class="mm-track"><i></i><b></b></div>
                <input type="range" min="0" max="1" step="0.05" value="0" aria-label="Seek" data-mm-progress>
                <div class="mm-tooltip" hidden><span></span></div>
            </div>
            <div class="mm-buttons">
                ${button('toggle','Play (K)')}${button('back','Back 10 seconds (J)')}${button('forward','Forward 10 seconds (L)')}${button('next','Next video')}
                ${button('mute','Mute (M)')}<input type="range" min="0" max="1" step="0.02" value="1" data-mm-volume aria-label="Volume">
                <span class="mm-time"></span><span class="mm-label"></span>
                ${button('captions','Captions (C)')}${button('settings','Playback settings')}
                ${button('pip','Picture in picture (P)')}${button('theater','Theater mode (T)')}${button('fullscreen','Full screen (F)')}
            </div>
        </div>
        <div class="mm-settings" role="group" aria-label="Playback settings" hidden>
            <label>Speed <select data-mm-rate>${[.25,.5,.75,1,1.25,1.5,1.75,2,2.5,3].map(rate=>'<option value="'+rate+'"'+(rate===1?' selected':'')+'>'+rate+'×</option>').join('')}</select></label>
            <label>Quality <select data-mm-quality><option value="0">Original</option></select></label>
            <label>Loop <input type="checkbox" data-mm-action="loop"></label>
            <label class="mm-auto">Autoplay next <input type="checkbox" data-mm-action="autoplay"></label>
            <label>Fit <select data-mm-fit><option value="contain">Fit video</option><option value="cover">Fill frame</option></select></label>
            <label class="mm-sub-size">Caption size <select data-mm-sub><option value="1">Normal</option><option value="1.3">Large</option><option value="1.6">Larger</option></select></label>
            <div class="mm-narrow"></div>
            <details><summary>Keyboard controls</summary><p>Space or K to play and pause. J and L skip 10 seconds. Arrows seek or adjust volume. 0–9 jumps through the film. M mutes. C toggles captions. F opens full screen. T toggles theater mode. P opens picture in picture. Shift + &lt; or &gt; changes speed. Comma and period step while paused.</p></details>
        </div>`;
    const find = s => bar.querySelector(s);
    const action = k => find('[data-mm-action="'+k+'"]');
    const time = find('.mm-time'), timeline = find('[data-mm-progress]'), volume = find('[data-mm-volume]');
    const line = find('.mm-line'), tip = find('.mm-tooltip'), toast = find('.mm-toast');
    const panel = find('.mm-settings'), rate = find('[data-mm-rate]'), quality = find('[data-mm-quality]');
    const textTracks = [...video.textTracks].filter(t=>['subtitles','captions'].includes(t.kind));
    const title = video.getAttribute('aria-label') || 'Maker video';
    const feature = detail?.closest('.watch-channel');
    const address = host?.querySelector('[data-share-post] input[type="url"]')?.value || location.href;
    const next = () => {
        const queue = feature?.querySelector('[data-watch-next]:not([hidden]) [data-watch-next-link][href]');
        const more = feature?.querySelector('.watch-suggestions .film-links a[href]');
        const target = queue || more;
        if (!target || target.origin !== location.origin || !/^\/watch\/\d+\/?$/.test(target.pathname)) return null;
        return target;
    };
    const chapterList = [...(detail?.querySelectorAll('[data-mm-chapter]') || [])].map(el=>({time:Number(el.dataset.seconds),title:el.dataset.label})).filter(c=>Number.isFinite(c.time)&&c.time>=0).sort((a,b)=>a.time-b.time);
    const products = [...(detail?.querySelectorAll('[data-tag-start]') || [])].filter(el=>el.dataset.tagStart !== '' && el.querySelector('form'));
    const shop = find('.mm-shop-now');
    const setIcon = (key, glyph, name) => {
        const b = action(key);
        b.title = name;
        b.setAttribute('aria-label', name);
        b.innerHTML = icon(glyph);
    };
    find('.mm-film-title').textContent = title;
    let timeout, messageTimer, waitingTimer, scrub = false, preview, previewTimer, currentProduct;
    const canPip = document.pictureInPictureEnabled && !!video.requestPictureInPicture;
    action('pip').hidden = !canPip;
    action('fullscreen').hidden = !stage.requestFullscreen && !video.webkitEnterFullscreen;
    action('theater').hidden = !detail;
    action('captions').hidden = find('.mm-sub-size').hidden = !textTracks.length;
    action('mini').hidden = !detail;
    action('settings').setAttribute('aria-expanded','false');
    const nextAvailable = () => {
        action('next').hidden = !next();
        find('.mm-auto').hidden = !next();
    };
    nextAvailable();
    if (feature?.querySelector('[data-watch-next]')) {
        new MutationObserver(nextAvailable).observe(feature.querySelector('[data-watch-next]'),{attributes:true,subtree:true});
    }
    function flash(text) {
        clearTimeout(messageTimer);
        toast.textContent = text;
        toast.hidden = false;
        messageTimer = setTimeout(()=>toast.hidden=true,1550);
    }
    function reveal() {
        clearTimeout(timeout);
        stage.classList.remove('mm-sleep');
        if (video.paused || !panel.hidden || scrub) return;
        timeout=setTimeout(()=>{
            if (!video.paused && panel.hidden && !scrub && !bar.querySelector(':focus-visible')) stage.classList.add('mm-sleep');
        },2700);
    }
    function settings(open) {
        panel.hidden = !open;
        action('settings').setAttribute('aria-expanded',String(open));
        if (open) panel.scrollTop=0;
        reveal();
    }
    const duration = () => Number.isFinite(video.duration) ? video.duration : 0;
    function jump(value) {
        if (!duration()) return;
        video.currentTime = clamp(value,0,duration());
        reveal();
    }
    function skip(value) {jump(video.currentTime + value); flash(Math.abs(value)<1 ? clock(video.currentTime) : (value>0?'+':'')+value+' s');}
    function changeVolume(n) {video.volume=clamp(n,0,1);video.muted=!video.volume;}
    function refreshVolume() {
        const quiet = video.muted || !video.volume;
        volume.value = quiet ? 0 : video.volume;
        setIcon('mute',quiet?'muted':'mute',quiet?'Unmute (M)':'Mute (M)');
    }
    const overlay=find('.mm-captions');
    let nativeCaptions=false;
    function showCues(){
        const active=textTracks.find(t=>t.mode!=='disabled');
        overlay.textContent = active && !nativeCaptions ? [...(active.activeCues||[])].map(c=>c.getCueAsHTML?.().textContent??c.text).join('\n') : '';
        overlay.hidden = !overlay.textContent;
    }
    function subtitles() {
        const enabled=textTracks.find(t=>t.mode!=='disabled');
        if (enabled && !nativeCaptions && enabled.mode==='showing') enabled.mode='hidden';
        action('captions').setAttribute('aria-pressed', String(!!enabled));
        showCues();
    }
    function useNative(value){
        nativeCaptions=value;
        for (const track of textTracks) if(track.mode!=='disabled')track.mode=value?'showing':'hidden';
        showCues();
    }
    for(const t of textTracks)t.addEventListener('cuechange', showCues);
    for(const e of ['webkitbeginfullscreen','enterpictureinpicture'])video.addEventListener(e,()=>useNative(true));
    for(const e of ['webkitendfullscreen','leavepictureinpicture'])video.addEventListener(e,()=>useNative(false));
    function toggleCaptions() {
        if (!textTracks.length) return;
        const enable = !textTracks.some(t=>t.mode!=='disabled');
        textTracks.forEach((track,i)=>track.mode = enable&&i===0?'showing':'disabled');
        subtitles();flash(enable?'Captions on':'Captions off');
    }
    function toggle(){if(video.paused)play(video);else video.pause();}
    function resizeFrame(){
        const ratio=video.videoWidth && video.videoHeight ? video.videoWidth/video.videoHeight : 16/9;
        stage.style.setProperty('--mm-ratio',String(ratio));
        stage.classList.toggle('mm-portrait-film',ratio<1);
        stage.style.setProperty('--mm-cc-size',Math.max(15,Math.min(stage.clientWidth*.04,30))*Number(find('[data-mm-sub]').value)+'px');
        const narrow = stage.clientWidth < 490;
        for(const key of ['back','forward','next','captions','pip','theater']) {
            const btn=action(key),row=narrow ? find('.mm-narrow') : find('.mm-buttons');
            if(btn.parentElement===row)continue;
            if(narrow)row.append(btn);
            else row.insertBefore(btn,action(['back','forward','next'].includes(key)?'mute':key==='captions'?'settings':'fullscreen'));
        }
    }
    function mark(){
        const track=find('.mm-track');
        track.querySelectorAll('em').forEach(n=>n.remove());
        if(!duration())return;
        for(const c of [...chapterList,...products.map(el=>({time:Number(el.dataset.tagStart),product:true}))]){
            if(c.time<=0||c.time>=duration())continue;
            const dot=document.createElement('em');
            dot.style.left=(100*c.time/duration())+'%';
            if(c.product)dot.className='mm-tag-dot';
            track.append(dot);
        }
    }
    const chapter = at => chapterList.filter(c=>c.time<=at).at(-1)?.title || '';
    function paint() {
        const d = duration(), now = scrub ? +timeline.value : video.currentTime;
        timeline.max = d||1;
        timeline.disabled = !d;
        if (!scrub) timeline.value = now;
        time.textContent=clock(now)+' / '+clock(d);
        const label=chapter(now);
        find('.mm-label').textContent=label;
        timeline.setAttribute('aria-valuetext',clock(now)+' of '+clock(d)+' '+label);
        line.style.setProperty('--played',(d ? now/d*100 : 0)+'%');
        currentProduct=products.find(el=>now>=Number(el.dataset.tagStart)&&now<(Number(el.dataset.tagEnd)||Number(el.dataset.tagStart)+9));
        shop.hidden=!currentProduct || !panel.hidden;
        if(currentProduct)shop.textContent='Shop · '+currentProduct.querySelector('h3').textContent;
    }
    function updateBuffer() {
        let end=0;
        for(let i=0;i<video.buffered.length;i++)if(video.buffered.start(i)<=video.currentTime+.25)end=video.buffered.end(i);
        line.style.setProperty('--loaded',(duration()?end/duration()*100:0)+'%');
    }
    function sync(){
        clearTimeout(waitingTimer);
        stage.classList.remove('mm-loading');
        setIcon('toggle',video.paused?'toggle':'pause',video.paused?'Play (K)':'Pause (K)');
        reveal();paint();
    }
    function theater(){
        if(!detail)return;
        if(floating)floating();
        const wide=detail.classList.toggle('mm-theater');
        action('theater').setAttribute('aria-pressed',String(wide));
        if (wide) stage.scrollIntoView({block:'center'});
    }
    async function fullscreen(){
        try{
            if(document.fullscreenElement)await document.exitFullscreen();
            else if(stage.requestFullscreen){ if(floating)floating(); await stage.requestFullscreen(); }
            else video.webkitEnterFullscreen?.();
        }catch{flash('Full screen is unavailable here');}
    }
    async function pip(){
        if(!canPip)return;
        try{if(document.pictureInPictureElement)await document.exitPictureInPicture();else await video.requestPictureInPicture();}
        catch{flash('Picture in picture is unavailable');}
    }
    function dock(){
        if(!detail)return;
        if(floating){const other=floating;other();if(other===undock)return;}
        const h=stage.offsetHeight;
        host.style.setProperty('--mm-slot',h+'px');
        host.classList.add('mm-docked');
        floating=undock;
        action('mini').setAttribute('aria-pressed','true');
        reveal();
    }
    function undock(){host.classList.remove('mm-docked');floating=null;action('mini').setAttribute('aria-pressed','false');}
    async function share(){
        const url=new URL(address, location.href);
        url.searchParams.set('t',Math.floor(video.currentTime));
        try{if(navigator.share)await navigator.share({title,url:url.href});else{await navigator.clipboard.writeText(url.href);flash('Link copied at '+clock(video.currentTime));}}
        catch(e){if(e.name!=='AbortError')window.prompt('Copy this moment',url.href);}
    }
    function goNext(automatic=false) {
        const target=next();
        if(!target)return;
        const url=new URL(target.href);
        if(automatic)url.searchParams.set('play','next');
        location.assign(url.href);
    }
    const actions={toggle,back:()=>skip(-10),forward:()=>skip(10),next:()=>goNext(),mute:()=>{if(!video.volume){video.volume=1;video.muted=false;}else video.muted=!video.muted;},captions:toggleCaptions,settings:()=>settings(panel.hidden),pip,theater,fullscreen,share,mini:dock,close:()=>{video.pause();undock();}};
    for(const [key,cmd] of Object.entries(actions))action(key).onclick=()=>{cmd();reveal();};
    shop.onclick=async()=>{
        if(!currentProduct)return;
        video.pause();
        if(document.fullscreenElement)await document.exitFullscreen().catch(()=>{});
        if(floating)floating();
        currentProduct.scrollIntoView({block:'center',behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth'});
        currentProduct.querySelector('button[type=submit],form button')?.focus({preventScroll:true});
    };
    action('loop').onchange=()=>video.loop=action('loop').checked;
    rate.onchange=()=>video.playbackRate=Number(rate.value);
    find('[data-mm-fit]').onchange=e=>video.style.objectFit=e.target.value;
    find('[data-mm-sub]').onchange=resizeFrame;
    volume.oninput=()=>changeVolume(Number(volume.value));
    timeline.oninput=()=>{qualityGeneration++;jump(Number(timeline.value));paint();};
    timeline.onpointerdown=()=>scrub=true;
    timeline.onlostpointercapture=timeline.onchange=()=>{scrub=false;paint();reveal();};
    timeline.onpointercancel=timeline.onpointerup=()=>{scrub=false;reveal();};
    function previewAt(e) {
        if(!duration()||e.pointerType==='touch')return;
        const {left,width}=line.getBoundingClientRect();
        const position=clamp(e.clientX-left,0,width), at=duration()*position/width;
        tip.style.left=clamp(position,Math.min(83,width/2),Math.max(width-83,width/2))+'px';
        tip.hidden=false;
        tip.querySelector('span').textContent=[clock(at),chapter(at)].filter(Boolean).join(' · ');
        clearTimeout(previewTimer);
        if(width<490 || navigator.connection?.saveData || !video.currentSrc)return;
        previewTimer=setTimeout(()=>{
            if(!preview){
                preview=document.createElement('video');
                preview.muted=true;preview.playsInline=true;preview.preload='metadata';
                preview.setAttribute('aria-hidden','true');
                preview.onerror=()=>{preview.hidden=true;};
                preview.src=video.currentSrc;tip.prepend(preview);
            }
            preview.currentTime=at;
        },110);
    }
    line.onpointermove=previewAt;
    line.onpointerleave=()=>{clearTimeout(previewTimer);tip.hidden=true;};
    const original=video.querySelector('source')?.src||video.src;
    const versions=[original];
    try{
        for(const entry of JSON.parse(video.dataset.qualityOptions||'[]')){
            const url=new URL(entry.url,location.href);
            if(url.origin!==location.origin||!/^\d+p$/.test(entry.label))continue;
            quality.add(new Option(entry.label,String(versions.length)));
            versions.push(url.href);
        }
    }catch{/* An older upload can still play in original quality. */}
    quality.disabled=versions.length===1;
    let switching, qualityGeneration=0;
    function changeQuality(to){
        qualityGeneration++;
        switching ||= {time:video.currentTime, rate:video.playbackRate, resume:!video.paused, captions:textTracks[0]?.mode};
        quality.value=String(to);
        video.preload='auto';
        video.src=versions[to];
        video.load();
    }
    quality.onchange=()=>changeQuality(Number(quality.value));
    function failed() {
        if(+quality.value>0){
            flash('Returning to original quality');
            changeQuality(0);
            return;
        }
        if(floating===undock)undock();
        stage.classList.remove('mm-ready','mm-loading','mm-sleep');
        bar.hidden=true;
        if(document.fullscreenElement===stage)document.exitFullscreen().catch(()=>{});
        detail?.classList.remove('mm-theater');
        const cover = stage.querySelector('[data-load-film]');
        cover.hidden=false;
        cover.setAttribute('aria-label','Open original video');
        cover.dataset.fallback='true';
        const label=cover.querySelector('.film-play');
        if(label)label.textContent='Open';
        video.hidden=true;
    }
    video.addEventListener('error',failed);
    const sourceNodes=video.querySelectorAll('source');
    sourceNodes[sourceNodes.length-1]?.addEventListener('error',()=>{if(!video.getAttribute('src'))failed();});
    video.addEventListener('loadedmetadata',()=>{
        if(!+quality.value && video.videoHeight)quality.options[0].textContent='Original · '+Math.min(video.videoWidth,video.videoHeight)+'p';
        if(switching){
            const previous=switching, generation=qualityGeneration;
            // Safari may accept a seek at metadata time, then reset it when decoding the first frame.
            const restore = () => {
                if(previous!==switching)return;
                switching=null;
                if(Math.abs(video.currentTime-previous.time)>.45)jump(previous.time);
                video.playbackRate=previous.rate;
                if(previous.resume)play(video);
                // WebKit can report the requested offset until the first decoded frame replaces it.
                // Retry only a reset to zero, and never override a later source change or user seek.
                const verify = () => {
                    if(generation!==qualityGeneration || previous.time<1 || video.currentTime>.6 || scrub || video.ended)return;
                    if(!video.seeking)jump(previous.time);
                };
                setTimeout(verify,120);
                setTimeout(verify,360);
            };
            video.addEventListener('loadeddata',restore,{once:true});
            jump(previous.time);
            video.playbackRate=previous.rate;
            if(textTracks[0]&&previous.captions)textTracks[0].mode=previous.captions;
            if(video.readyState>=2)restore();
        }
        resizeFrame();mark();sync();subtitles();
    });
    for(const event of ['play','playing','pause','canplay','seeked'])video.addEventListener(event,sync);
    video.addEventListener('waiting',()=>{
        clearTimeout(waitingTimer);
        waitingTimer=setTimeout(()=>{if(!video.paused && video.readyState<3)stage.classList.add('mm-loading');},450);
    });
    video.addEventListener('ended',()=>{sync();if(action('autoplay').checked && !document.hidden)goNext(true);});
    video.addEventListener('volumechange',refreshVolume);
    video.addEventListener('ratechange',()=>rate.value=String(video.playbackRate));
    video.addEventListener('timeupdate',paint);
    video.addEventListener('progress',updateBuffer);
    video.addEventListener('durationchange',mark);
    video.textTracks.addEventListener('change',subtitles);
    stage.addEventListener('fullscreenchange',()=>{
        const full=document.fullscreenElement===stage;
        setIcon('fullscreen',full?'exit':'fullscreen',full?'Exit full screen (F)':'Full screen (F)');
        resizeFrame();reveal();
    });
    stage.addEventListener('keydown',e=>{
        if(e.altKey||e.metaKey||e.ctrlKey)return;
        if(e.key==='Escape'){
            if(!panel.hidden){settings(false);action('settings').focus();}
            else if(floating===undock)undock();
            else if(detail?.classList.contains('mm-theater'))theater();
            return;
        }
        if(e.target.matches('input,select,textarea,summary') || (e.target.closest('button') && [' ','Enter'].includes(e.key)))return;
        const key=e.key.toLowerCase();
        const step=by=>{rate.selectedIndex=clamp(rate.selectedIndex+by,0,rate.length-1);rate.onchange();flash(rate.selectedOptions[0].textContent);};
        const keys={' ':toggle,k:toggle,j:()=>skip(-10),l:()=>skip(10),arrowleft:()=>skip(-5),arrowright:()=>skip(5),
            arrowup:()=>changeVolume(video.volume+.05),arrowdown:()=>changeVolume(video.volume-.05),m:actions.mute,
            f:fullscreen,c:toggleCaptions,t:theater,p:pip,'>':()=>step(1),'<':()=>step(-1),'.':()=>{if(video.paused)skip(1/30);},',':()=>{if(video.paused)skip(-1/30);},
            home:()=>jump(0),end:()=>jump(duration())};
        if(/^\d$/.test(key))jump(duration()*Number(key)/10);
        else if(Object.hasOwn(keys,key)){if(!e.repeat||key.startsWith('arrow')||['j','l',',','.'].includes(key))keys[key]();}
        else return;
        e.preventDefault();reveal();
    });
    let tap, previous=0, lastZone='', pressed;
    video.addEventListener('click',e=>{
        if(!panel.hidden){settings(false);return;}
        const rect=video.getBoundingClientRect();
        const x=(e.clientX-rect.left)/rect.width;
        const zone=x<.33?'left':x>.67?'right':'middle';
        const touch=pressed==='touch';
        const now=performance.now();
        clearTimeout(tap);
        if(previous&&now-previous<320&&lastZone===zone){
            previous=0;
            if(touch&&zone!=='middle')skip(zone==='left'?-10:10);
            else fullscreen();
        }else{
            previous=now;lastZone=zone;
            const asleep=stage.classList.contains('mm-sleep');
            tap=setTimeout(()=>{
                if(touch&&(asleep||zone!=='middle'))reveal();
                else toggle();
            },280);
        }
        stage.focus({preventScroll:true});
    });
    video.addEventListener('pointerdown',e=>pressed=e.pointerType);
    stage.addEventListener('pointermove',e=>{if(e.pointerType!=='touch')reveal();});
    stage.addEventListener('focusin',reveal);
    stage.addEventListener('focusout',e=>{if(!stage.contains(e.relatedTarget)&&!panel.hidden)settings(false);});
    stage.classList.add('mm-ready');
    stage.tabIndex=0;
    stage.setAttribute('role','group');
    stage.setAttribute('aria-label',title+' video controls');
    stage.append(bar);
    video.tabIndex=-1;
    video.controls=false;
    let resized;
    new ResizeObserver(()=>{
        cancelAnimationFrame(resized);
        resized=requestAnimationFrame(resizeFrame);
    }).observe(stage);
    resizeFrame();refreshVolume();subtitles();sync();
    return {failed};
}
