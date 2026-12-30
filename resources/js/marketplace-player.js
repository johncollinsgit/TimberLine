import '../css/marketplace-player.css';
import {nextFilm, sendNext} from './marketplace-autoplay.js';

export function clock(seconds) {
    const n = Number.isFinite(seconds) ? Math.max(0, Math.floor(seconds)) : 0;
    const two = value => String(value).padStart(2, '0');
    return (n >= 3600 ? Math.floor(n / 3600) + ':' : '') + (n >= 3600 ? two(Math.floor(n / 60) % 60) : Math.floor(n / 60)) + ':' + two(n % 60);
}

const shapes = {
    toggle:'M6 4.8Q6 3.1 7.6 4L20 11Q21.6 12 20 13L7.6 20Q6 20.9 6 19.2Z',
    pause:'M5 5Q5 4 6 4H9Q10 4 10 5V19Q10 20 9 20H6Q5 20 5 19ZM14 5Q14 4 15 4H18Q19 4 19 5V19Q19 20 18 20H15Q14 20 14 19Z',
    mute:'M3 9H6L11 5V19L6 15H3ZM15 8.5A5 5 0 0 1 15 15.5M18 5.5A9 9 0 0 1 18 18.5',
    muted:'M3 9H6L11 5V19L6 15H3ZM15 9L21 15M21 9L15 15',
    settings:'M10 2H14L14.7 4.3L16.9 5.6L19.4 5.1L21.5 8.6L19.8 10.5V13.5L21.5 15.4L19.4 18.9L16.9 18.4L14.7 19.7L14 22H10L9.3 19.7L7.1 18.4L4.6 18.9L2.5 15.4L4.2 13.5V10.5L2.5 8.6L4.6 5.1L7.1 5.6L9.3 4.3ZM15.8 12A3.8 3.8 0 1 0 8.2 12A3.8 3.8 0 1 0 15.8 12Z',
    fullscreen:'M3 9V4H9M15 4H21V9M21 15V20H15M9 20H3V15',
    exit:'M9 4V9H3M21 9H15V4M15 20V15H21M3 15H9V20',
    close:'M6 6L18 18M18 6L6 18',
    back:'M4 4V9H9M4 9A8.5 8.5 0 1 1 4 15', forward:'M20 4V9H15M20 9A8.5 8.5 0 1 0 20 15',
    next:'M5 5L16 12L5 19ZM18 5H20V19H18Z',
    captions:'M4 5H20Q22 5 22 7V17Q22 19 20 19H4Q2 19 2 17V7Q2 5 4 5ZM10.4 10A2.6 2.6 0 1 0 10.4 14M18.4 10A2.6 2.6 0 1 0 18.4 14',
    pip:'M4 4H20Q22 4 22 6V18Q22 20 20 20H4Q2 20 2 18V6Q2 4 4 4ZM12 11H19V17H12Z',
    theater:'M3 6H21V18H3Z',
    mini:'M5 5L12 12M5 12H12V5M12 16H21V22H12Z',
    share:'M14 9V4L22 12L14 20V15Q7 15 2 21Q2 10 14 9Z',
    speed:'M18 5A9 9 0 1 0 21 12M12 12L21 5M11 12A1 1 0 1 0 13 12A1 1 0 1 0 11 12',
    quality:'M3 5H21V17H3ZM8 21H16M12 17V21',
    loop:'M4 11V9Q4 6 7 6H20L17 3M20 6L17 9M20 13V15Q20 18 17 18H4L7 21M4 18L7 15',
    bag:'M5 8H19L20 21H4ZM9 10V6A3 3 0 0 1 15 6V10',
    arrow:'M9 6L15 12L9 18',
    more:'M5 11H5.1M12 11H12.1M19 11H19.1',
};
function icon(key) {
    const filled = ['toggle','pause','settings','next'].includes(key);
    return '<svg viewBox="0 0 24 24" width="24" height="24" fill-rule="evenodd" fill="'+(filled?'currentColor':'none')+'" stroke="currentColor" stroke-width="'+(filled?0:key==='more'?3:key==='fullscreen'||key==='exit'?2.3:1.85)+'" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><path d="'+shapes[key]+'"/></svg>';
}
function button(key, label, text = '') {
    return '<button type="button" data-mm-action="'+key+'" title="'+label+'" aria-label="'+label+'">'+icon(key)+text+'</button>';
}
const play = video => video.play().catch(() => {});
const clamp = (n, low, high) => Math.max(low, Math.min(n, high));
let floating = null;

function leadNext(feature, automatic = false) {
    const card = feature?.querySelector('.cinema-up-next .cinema-video');
    const link = card?.querySelector('.cinema-meta h2 a');
    const external = automatic && !card?.querySelector('[data-watch-actions][data-external="0"]');
    return nextFilm(location, link, [], external) ? link : null;
}

// Reduced motion and data saver keep the poster until the viewer asks to play.
// Do not attach a media source, start a download or record a view just to show controls.
export function posterControls(stage, cover, load) {
    const feature = stage.closest('.watch-channel');
    const queue = feature?.querySelector('[data-queue-auto]');
    if (queue && leadNext(feature, true)) {
        queue.querySelector('input').checked = false;
        queue.hidden = false;
    }
    const length = (cover.querySelector('.film-duration')?.textContent || '')
        .split(':').reduce((seconds, part) => seconds * 60 + Number(part), 0);
    const next = leadNext(feature);
    const bar = document.createElement('div');
    bar.className = 'mm-controls mm-poster';
    bar.innerHTML = `<div class="mm-bottom">
        ${length ? `<div class="mm-line"><div class="mm-track"><b></b></div>
            <input data-mm-progress type="range" aria-label="Seek" min="0" max="${length}" value="0" step="0.1"></div>` : ''}
        <div class="mm-buttons">
            ${button('toggle','Play')}
            ${next ? button('next','Next video') : ''}
            <span class="mm-time"></span>
            <button type="button" data-mm-action="settings" aria-label="Playback settings">1×</button>
            ${button('theater','Theater mode')}
            ${stage.requestFullscreen || stage.querySelector('template')?.content.querySelector('video')?.webkitEnterFullscreen ? button('fullscreen','Full screen') : ''}
        </div></div>`;
    const seek = bar.querySelector('input');
    const time = bar.querySelector('.mm-time');
    const update = () => {
        time.textContent = clock(+seek.value) + ' / ' + clock(length);
        seek.setAttribute('aria-valuetext', time.textContent);
        bar.style.setProperty('--played', 100 * seek.value / length + '%');
    };
    if (seek) {
        update();
        seek.oninput = update;
        seek.onchange = () => {
            const start = +seek.value;
            cover.click();
            const player = load();
            const jump = () => { player.currentTime = Math.min(start, Math.max(0, player.duration - .1)); };
            if (player.readyState) jump();
            else player.addEventListener('loadedmetadata', jump, {once:true});
        };
    }
    bar.onclick = event => {
        const control = event.target.closest('button');
        if (!control) return;
        const key = control.dataset.mmAction;
        if (key === 'toggle') return cover.click();
        if (key === 'next') return next.click();
        if (key === 'theater') {
            const wide = stage.closest('.cinema-lineup').classList.toggle('mm-theater');
            control.setAttribute('aria-pressed', String(wide));
            if (wide) stage.scrollIntoView({block:'center'});
            return;
        }
        load();
        stage.focus({preventScroll:true});
        stage.querySelector('[data-mm-action="' + key + '"]')?.click();
    };
    stage.append(bar);
    return bar;
}

export function attachPlayer(stage, video, detail, visited = null) {
    const host = stage.closest('[data-film]');
    const bar = document.createElement('div');
    bar.className = 'mm-controls';
    bar.innerHTML = `
        <div class="mm-top">${button('close','Close mini player')}</div>
        <div class="mm-toast" role="status" hidden></div>
        <div class="mm-captions" aria-hidden="true" hidden></div>
        <div class="mm-bottom">
            <div class="mm-line">
                <div class="mm-track"><i></i><b></b></div>
                <input type="range" min="0" max="1" step="0.05" value="0" aria-label="Seek" data-mm-progress>
                <div class="mm-tooltip" hidden><span></span></div>
            </div>
            <div class="mm-buttons">
                ${button('toggle','Play (K)')}
                <div class="mm-sound">
                    ${button('mute','Mute (M)')}<input type="range" min="0" max="1" step="0.02" value="1" data-mm-volume aria-label="Volume">
                </div>
                <span class="mm-time"></span>
                <button type="button" class="mm-shop-now" hidden>${icon('bag')}</button>
                ${button('settings','Playback settings')}${button('fullscreen','Full screen (F)')}
            </div>
        </div>
        <div class="mm-settings" role="group" aria-label="Playback settings" hidden>
            <div class="mm-main-options">
                ${button('captions','Captions (C)','Captions<span class="mm-switch"></span>')}
                <label>${icon('speed')}Speed<select aria-label="Speed" data-mm-rate>${[.25,.5,.75,1,1.25,1.5,1.75,2,2.5,3].map(rate=>'<option value="'+rate+'"'+(rate===1?' selected':'')+'>'+(rate===1?'Normal':rate+'×')+'</option>').join('')}</select></label>
                <label>${icon('quality')}Quality<select aria-label="Quality" data-mm-quality><option value="0">Original</option></select></label>
                <label>${icon('loop')}Loop <input type="checkbox" data-mm-action="loop"></label>
                <label class="mm-auto">${icon('next')}Autoplay next <input type="checkbox" data-mm-action="autoplay"></label>
                ${button('share','Share from this moment','Share this moment')}
                <button type="button" data-mm-more>${icon('more')}More options${icon('arrow')}</button>
            </div>
            <div class="mm-more-options" hidden>
                <button type="button" data-mm-return>${icon('arrow')}Playback settings</button>
                ${button('back','Back 10 seconds (J)','Back 10 seconds')}
                ${button('forward','Forward 10 seconds (L)','Forward 10 seconds')}
                ${button('next','Next video','Next video')}
                ${button('mini','Mini player','Mini player')}${button('pip','Picture in picture (P)','Picture in picture')}${button('theater','Theater mode (T)','Theater mode')}
                <label>Fit <select data-mm-fit><option value="contain">Fit video</option><option value="cover">Fill frame</option></select></label>
                <label class="mm-sub-size">Caption size <select data-mm-sub><option value="1">Normal</option><option value="1.3">Large</option><option value="1.6">Larger</option></select></label>
                <details><summary>Keyboard controls</summary><p>Space or K to play and pause. J and L skip 10 seconds. Arrows seek or adjust volume. 0–9 jumps through the film. M mutes. C toggles captions. F opens full screen. T toggles theater mode. P opens picture in picture. Shift + &lt; or &gt; changes speed. Comma and period step while paused.</p></details>
            </div>
        </div>`;
    const find = s => bar.querySelector(s);
    const action = k => find('[data-mm-action="'+k+'"]');
    const time = find('.mm-time'), timeline = find('[data-mm-progress]'), volume = find('[data-mm-volume]');
    const line = find('.mm-line'), tip = find('.mm-tooltip'), toast = find('.mm-toast');
    const panel = find('.mm-settings'), rate = find('[data-mm-rate]'), quality = find('[data-mm-quality]');
    const textTracks = [...video.textTracks].filter(t=>['subtitles','captions'].includes(t.kind));
    const title = video.getAttribute('aria-label') || 'Maker video';
    const lead = stage.closest('[data-watch-lead]');
    const feature = (detail || lead)?.closest('.watch-channel');
    const frame = detail || lead?.closest('.cinema-lineup');
    const queueSwitch = lead && feature?.querySelector('[data-queue-auto]');
    const emblem = stage.querySelector('.cinema-tent');
    let tent;
    if (emblem) {
        tent = document.createElement('button');
        tent.type = 'button';
        tent.className = 'cinema-resume';
        tent.setAttribute('aria-label', 'Play ' + title);
        tent.append(emblem.cloneNode(true));
        tent.onclick = () => {
            stage.focus({preventScroll:true});
            play(video);
        };
        bar.append(tent);
        // Fade only the artwork. The Play button stops accepting input immediately.
        video.addEventListener('play', () => {
            if (video.paused || video.muted || !emblem.animate || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            const mark = emblem.cloneNode(true);
            mark.classList.add('cinema-release');
            bar.append(mark);
            const fade = mark.animate([{opacity:1}, {opacity:0}], {duration:190, easing:'ease-out'});
            fade.onfinish = fade.oncancel = () => mark.remove();
        });
        video.addEventListener('pause', () => bar.querySelector('.cinema-release')?.remove());
    }
    const clip = stage.closest('[data-clip]');
    const address = clip?.dataset.shareUrl || (lead || host)?.querySelector('[data-share-post] input[type="url"]')?.value || location.href;
    if (clip && !clip.dataset.shareUrl) action('share').hidden = true;
    const next = (automatic = false) => {
        if (!feature) return null;
        if (lead) return leadNext(feature, automatic);
        const queue = feature.querySelector('[data-watch-next]');
        if (queue && queue.dataset.queue !== 'empty') {
            const link = !queue.hidden && queue.querySelector('[data-watch-next-link][href]');
            return nextFilm(location, link, visited || [], automatic && link?.dataset?.external !== '0') ? link : null;
        }
        for (const link of feature.querySelectorAll('.watch-suggestions .film-links a[href]')) {
            if (!nextFilm(location, link, visited || [])) continue;
            const native = link.closest('[data-film]')?.querySelector('[data-video-template]');
            return automatic && !native ? null : link;
        }
        return null;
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
    let timeout, messageTimer, waitingTimer, scrub = false, preview, previewTimer, currentProduct;
    const canPip = document.pictureInPictureEnabled && !!video.requestPictureInPicture;
    action('pip').hidden = !canPip;
    action('fullscreen').hidden = !stage.requestFullscreen && !video.webkitEnterFullscreen;
    action('theater').hidden = !frame;
    action('captions').hidden = find('.mm-sub-size').hidden = !textTracks.length;
    action('mini').hidden = !detail;
    action('settings').setAttribute('aria-expanded','false');
    action('autoplay').checked = Boolean(visited);
    video.addEventListener('mm:blocked', () => { reveal(); flash('Press play to continue'); });
    const nextAvailable = () => {
        action('next').hidden = !next();
        find('.mm-auto').hidden = !next(true);
    };
    nextAvailable();
    if (queueSwitch && next(true)) {
        const checkbox = queueSwitch.querySelector('input');
        const autoplay = action('autoplay');
        queueSwitch.hidden = false;
        autoplay.checked = checkbox.checked;
        checkbox.onchange = () => { autoplay.checked = checkbox.checked; };
        autoplay.onchange = () => { checkbox.checked = autoplay.checked; };
    }
    if (lead) {
        const buttons = find('.mm-buttons');
        if (next()) {
            action('next').replaceChildren(icon('next'));
            action('toggle').after(action('next'));
        }
        action('theater').setAttribute('aria-pressed', String(frame?.classList.contains('mm-theater')));
        action('theater').replaceChildren(icon('theater'));
        buttons.insertBefore(action('theater'), action('fullscreen'));
    }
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
    const primary = find('.mm-main-options'), more = find('.mm-more-options');
    function menuPage(advanced, focus = true) {
        primary.hidden = advanced;
        more.hidden = !advanced;
        if (focus) find(advanced ? '[data-mm-return]' : '[data-mm-more]').focus();
        panel.scrollTop = advanced || !focus ? 0 : panel.scrollHeight;
    }
    find('[data-mm-more]').onclick = () => menuPage(true);
    find('[data-mm-return]').onclick = () => menuPage(false);
    function settings(open) {
        panel.hidden = !open;
        action('settings').setAttribute('aria-expanded',String(open));
        if (open) menuPage(false, false);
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
        // The frame can switch between a portrait crop and a full image on rotation.
        find('[data-mm-fit]').value = getComputedStyle(video).objectFit === 'cover' ? 'cover' : 'contain';
        stage.style.setProperty('--mm-cc-size',Math.max(15,Math.min(stage.clientWidth*.04,30))*Number(find('[data-mm-sub]').value)+'px');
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
        timeline.setAttribute('aria-valuetext',clock(now)+' of '+clock(d)+' '+label);
        line.style.setProperty('--played',(d ? now/d*100 : 0)+'%');
        currentProduct=products.find(el=>now>=Number(el.dataset.tagStart)&&now<(Number(el.dataset.tagEnd)||Number(el.dataset.tagStart)+9));
        shop.hidden = !currentProduct;
        if (currentProduct) {
            const productName = 'Shop ' + currentProduct.querySelector('h3').textContent;
            shop.title = productName;
            shop.setAttribute('aria-label', productName);
        }
    }
    function updateBuffer() {
        let end=0;
        for(let i=0;i<video.buffered.length;i++)if(video.buffered.start(i)<=video.currentTime+.25)end=video.buffered.end(i);
        line.style.setProperty('--loaded',(duration()?end/duration()*100:0)+'%');
    }
    function sync(){
        clearTimeout(waitingTimer);
        stage.classList.remove('mm-loading');
        if (tent) tent.hidden = !video.paused;
        setIcon('toggle',video.paused?'toggle':'pause',video.paused?'Play (K)':'Pause (K)');
        reveal();paint();
    }
    function theater(){
        if(!frame)return;
        if(floating)floating();
        const wide=frame.classList.toggle('mm-theater');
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
        if (clip && !clip.dataset.shareUrl) return;
        const url=new URL(address, location.href);
        url.searchParams.set('t',Math.floor(video.currentTime));
        try{if(navigator.share)await navigator.share({title,url:url.href});else{await navigator.clipboard.writeText(url.href);flash('Link copied at '+clock(video.currentTime));}}
        catch(e){if(e.name!=='AbortError')window.prompt('Copy this moment',url.href);}
    }
    function goNext(automatic=false) {
        const target=next(automatic);
        if(!target)return;
        const url=new URL(target.href);
        if (action('autoplay').checked && target === next(true)) {
            const scope = feature.querySelector('[data-watch-tools]')?.dataset.scope;
            let sent = false;
            try { sent = sendNext(sessionStorage, scope, location, url, visited || [], lead?.querySelector('[data-watch-actions]')?.dataset.id); }
            catch { /* Access to session storage may be restricted. */ }
            if (!sent && automatic) { flash('Press Next to continue'); return; }
        }
        location.assign(url.href);
    }
    const actions={toggle,back:()=>skip(-10),forward:()=>skip(10),next:()=>goNext(),mute:()=>{if(!video.volume){video.volume=1;video.muted=false;}else video.muted=!video.muted;},captions:toggleCaptions,settings:()=>settings(panel.hidden),pip,theater,fullscreen,share,mini:dock,close:()=>{video.pause();undock();}};
    for (const [key,cmd] of Object.entries(actions)) action(key).onclick = () => {
        if (!panel.hidden && !['settings','captions','back','forward'].includes(key)) {
            settings(false);
            if (panel.contains(action(key))) action('settings').focus({preventScroll:true});
        }
        cmd();
        reveal();
    };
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
    quality.closest('label').hidden = quality.disabled = versions.length === 1;
    let switching, qualityGeneration=0;
    function changeQuality(to){
        qualityGeneration++;
        switching ||= {time:video.currentTime, rate:video.playbackRate, resume:!video.paused, captions:textTracks[0]?.mode};
        quality.value=String(to);
        video.preload='auto';
        video.src=versions[to];
        video.load();
    }
    // A portrait master uses the short edge, as do the stored quality variants.
    function labelMaster() {
        if (quality.value !== '0') return;
        const size = Math.min(video.videoWidth, video.videoHeight);
        if (size > 0) quality.options[0].textContent = size+'p';
    }
    video.addEventListener('loadedmetadata', labelMaster);
    labelMaster();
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
        if (queueSwitch) queueSwitch.hidden = true;
        if(document.fullscreenElement===stage)document.exitFullscreen().catch(()=>{});
        frame?.classList.remove('mm-theater');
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
    video.addEventListener('resize',resizeFrame);
    video.textTracks.addEventListener('change',subtitles);
    stage.addEventListener('fullscreenchange',()=>{
        const full=document.fullscreenElement===stage;
        setIcon('fullscreen',full?'exit':'fullscreen',full?'Exit full screen (F)':'Full screen (F)');
        resizeFrame();reveal();
    });
    stage.addEventListener('keydown',e=>{
        if(e.altKey||e.metaKey||e.ctrlKey)return;
        if(e.key==='Escape'){
            if(!panel.hidden && !more.hidden)menuPage(false);
            else if(!panel.hidden){settings(false);action('settings').focus();}
            else if(floating===undock)undock();
            else if(frame?.classList.contains('mm-theater'))theater();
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
    let tap, previous=0, lastZone='', pressed, controlsHidden;
    video.addEventListener('click',e=>{
        if(!panel.hidden){settings(false);return;}
        const rect=video.getBoundingClientRect();
        const x=(e.clientX-rect.left)/rect.width;
        const zone=x<.33?'left':x>.67?'right':'middle';
        const touch=pressed==='touch';
        const now=performance.now();
        clearTimeout(tap);
        if (touch && zone === 'middle') {
            // A second tap immediately after waking the controls must still pause.
            previous = 0;
            if (controlsHidden) reveal();
            else toggle();
        } else if (previous && now - previous < 320 && lastZone === zone) {
            previous = 0;
            if (touch) skip(zone === 'left' ? -10 : 10);
            else fullscreen();
        } else {
            previous = now;
            lastZone = zone;
            if (touch) reveal();
            else tap = setTimeout(toggle, 320);
        }
        stage.focus({preventScroll:true});
    });
    video.addEventListener('pointerdown', e => {
        pressed = e.pointerType;
        // Focusing the stage can reveal controls before the click arrives.
        controlsHidden = stage.classList.contains('mm-sleep');
    });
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
