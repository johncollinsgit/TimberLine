import '../css/marketplace-clips.css';
import {shareWatchLink} from './marketplace-share.js';
import {shortsPager} from './marketplace-shorts-scroll.js';
import {mountStoryActions} from './marketplace-story-actions.js';
import {mountShare} from './marketplace-feed.js';
import {mountFilm} from './marketplace-film.js';
import {mountTranscript} from './marketplace-transcript.js';
import {shortsPlayback} from './marketplace-shorts-playback.js';
import {rememberClipLogin, watchArrival} from './marketplace-product-return.js';
import {bindProductTag, openClipShop, rememberClipProduct, takeClipProduct} from './marketplace-clip-products.js';
import {restoreClipComment} from './marketplace-clip-community.js';

const icons = {
    share:'M14 9V4L22 12L14 20V15Q7 15 2 21Q2 10 14 9Z',
    save:'M6 4q0-1 1-1h10q1 0 1 1v17l-6-4-6 4Z',
    shop:'M4 8h16l1 13H3L4 8Zm4 1V6a4 4 0 0 1 8 0v3',
    info:'M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0ZM12 11v6m0-10v.5',
    more:'M5 11a1 1 0 1 1 0 2a1 1 0 1 1 0-2Zm7 0a1 1 0 1 1 0 2a1 1 0 1 1 0-2Zm7 0a1 1 0 1 1 0 2a1 1 0 1 1 0-2Z',
    prev:'m5 15 7-7 7 7', next:'m5 9 7 7 7-7',
};
const icon = name => '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round"><path d="'+icons[name]+'"/></svg>';
const button = (name,label) => {
    const el = document.createElement('button');
    el.type='button'; el.title=label; el.setAttribute('aria-label',label);
    el.className='clip-round clip-'+name;
    el.innerHTML=icon(name);
    return el;
};

// A referrer alone cannot prove that going back one history entry is safe.
// Only traverse when the previous visible entry matches the same-site source.
function bindBack(link) {
    if (!link || !document.referrer || history.length < 2) return;
    const source = new URL(document.referrer);
    if (source.origin !== location.origin || source.pathname === '/watch/clips'
        || source.pathname + source.search === location.pathname + location.search) return;
    const previous = () => {
        const nav = window.navigation;
        const entry = nav?.entries()[nav.currentEntry?.index - 1];
        return entry?.url?.split('#')[0] === source.href ? entry : null;
    };
    if (window.navigation && !previous()) return;
    // WebKit without the Navigation API follows the checked link itself.
    link.href = source.href;
    link.title = 'Back';
    link.setAttribute('aria-label', 'Back');
    link.addEventListener('click', event => {
        if (event.button || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey || !previous()) return;
        event.preventDefault();
        history.back();
    });
}

function focusProduct(sheet, hash) {
    // The shop may render its cards immediately or after the dialog opens.
    const focus = () => {
        const row=sheet.querySelector(hash);
        if (!row || !sheet.open) return false;
        const control=row.querySelector('button,a[href]') || row;
        if (control.tabIndex<0) control.tabIndex=-1;
        control.focus({preventScroll:true});
        row.scrollIntoView({block:'nearest'});
        return true;
    };
    if (focus()) return;
    const observer=new MutationObserver(()=>{ if (focus()) observer.disconnect(); });
    observer.observe(sheet,{childList:true,subtree:true});
    sheet.addEventListener('close',()=>observer.disconnect(),{once:true});
}

export function mountClips(root, recordPlay) {
    rememberClipLogin(root);
    const list=root.querySelector('.clip-stack');
    const nav=root.querySelector('.clip-nav');
    const notice=root.querySelector('.clip-note');
    const reduced=matchMedia('(prefers-reduced-motion: reduce)');
    const automatic=()=>!reduced.matches && !navigator.connection?.saveData;
    const playback=shortsPlayback();
    const frames=[], ids=new Set(), players=new Map(), counted=new WeakSet();
    const params=new URL(location.href).searchParams;
    let current=-1, timer, scrollTimer, resume=false;
    let collapseActions, loading, prepared;
    const announce = text => {
        clearTimeout(timer); notice.textContent=text;
        timer=setTimeout(()=>notice.textContent='',2500);
    };
    bindBack(root.querySelector('.clip-back:not([data-watch-back])'));
    const previous=button('prev','Previous clip'), next=button('next','Next clip');
    const more=list.querySelector(':scope > .clip-more');
    let nextUrl=more?.querySelector('a[href]')?.href;
    const visited=new Set();
    // The fallback anchor is a full-height slide for browsers without JS.
    // Keep it out of the pager so it can never become an active video.
    more?.remove();
    const page=shortsPager(list,frames,reduced,loadPage,()=>Boolean(nextUrl));
    const move = n => { if (frames[n]) page(0,n); };
    previous.onclick=()=>page(-1);
    next.onclick=()=>page(1);
    const pictures=document.createElement('div');
    pictures.className='clip-picks';
    nav.append(previous,pictures,next);

    function navigation() {
        nav.hidden=frames.length<2 && !nextUrl;
        previous.disabled=current<=0;
        next.disabled=current>=frames.length-1 && !nextUrl;
        for (const [i,pick] of [...pictures.children].entries()) {
            pick.setAttribute('aria-current',String(current===i));
            pick.hidden=frames.length>4 && Math.abs(current-i)>1;
        }
    }

    async function appendPage() {
        list.setAttribute('aria-busy','true');
        try {
            // A cursor may lead through an empty batch if some films were removed.
            while (nextUrl) {
                const url=nextUrl;
                if (visited.has(url) || new URL(url).origin!==location.origin) {
                    nextUrl=null;
                    throw new Error();
                }
                const response=await fetch(url,{
                    credentials:'same-origin',redirect:'error',cache:'no-store',headers:{Accept:'text/html'},
                });
                if (!response.ok) throw new Error();
                const doc=new DOMParser().parseFromString(await response.text(),'text/html');
                const stream=doc.querySelector('[data-clips] .clip-stack');
                const href=doc.querySelector('.clip-more a[href]')?.getAttribute('href');
                if (!stream && doc.querySelector('.shorts-empty')) {
                    nextUrl=null;
                    break;
                }
                if (!stream && !href) throw new Error();
                const added=[];
                for (const node of stream?.querySelectorAll(':scope > [data-clip]') ?? []) {
                    if (ids.has(node.dataset.clipId)) continue;
                    const frame=document.importNode(node,true);
                    frame.querySelectorAll('script').forEach(script=>script.remove());
                    register(frame);
                    frame.querySelectorAll('[data-share-post]').forEach(mountShare);
                    mountTranscript(frame);
                    added.push(frame);
                }
                visited.add(url);
                nextUrl=href ? new URL(href,url).href : null;
                if (nextUrl && visited.has(nextUrl)) nextUrl=null;
                if (added.length) {
                    list.append(...added);
                    root.dispatchEvent(new CustomEvent('mm:watch-cards',{detail:{items:added}}));
                    warmNext();
                    break;
                }
            }
        } catch {
            announce('Couldn’t load more clips. Swipe or press Next to retry.');
        } finally {
            list.removeAttribute('aria-busy');
            navigation();
        }
    }
    function loadPage() {
        if (nextUrl && !loading) loading=appendPage().finally(()=>{loading=null;});
        return loading;
    }

    // Keep a single detached native video. It cannot take focus, start a view
    // or compete for sound. Reuse its media request when the viewer advances.
    function discardPrepared() {
        if (!prepared) return;
        prepared.video.removeAttribute('src');
        prepared.video.load();
        prepared=undefined;
    }
    function warmNext() {
        const frame=frames[current+1];
        const active=frames[current]?.querySelector('video[data-watch-player]');
        if (!frame || prepared || players.has(frame) || !active || active.paused || active.readyState<3
            || !automatic() || document.hidden || root.querySelector('dialog[open]')
            || ['slow-2g','2g','3g'].includes(navigator.connection?.effectiveType)) return;
        const source=frame.querySelector('template[data-video-template]')?.content.firstElementChild;
        if (!source || frame.querySelector('[data-watch-position]:not([hidden])')) return;
        const video=document.importNode(source,true);
        video.preload='metadata';
        video.load();
        prepared={frame,video};
    }
    function prepare(frame, start) {
        const stage=frame.querySelector('[data-film-stage]');
        if (!stage) return; // YouTube covers link out. Never play or count them here.
        if (!players.has(frame)) {
            const original=stage.cloneNode(true);
            const warmed=prepared?.frame === frame && !prepared.video.error && automatic() ? prepared.video : null;
            if (warmed) prepared=undefined;
            const player=mountFilm(stage,()=>{
                if (counted.has(frame)) return;
                counted.add(frame);
                recordPlay(stage);
            },{playback,start,warmed});
            if (!player) return;
            players.set(frame,{player,original,stage});
        }
        const video=stage.querySelector('video[data-watch-player]');
        if (video) playback.apply(video);
        return players.get(frame).player;
    }
    function rememberAddress(frame) {
        const url=new URL(location.href);
        const canonical=new URL(frame.dataset.shareUrl || url, url);
        if (canonical.origin===url.origin && /^\/watch\/\d+$/.test(canonical.pathname)
            && /^\/watch(?:\/(?:clips|\d+))?$/.test(url.pathname)) {
            if (url.pathname !== canonical.pathname) url.searchParams.delete('story_revision');
            url.pathname=canonical.pathname;
            url.searchParams.delete('cursor');
        }
        for (const key of ['t','comments','comments_page','answer','first']) url.searchParams.delete(key);
        url.hash=frame.id;
        try { history.replaceState(history.state,'',url); } catch { /* A rapid swipe may hit a browser limit. */ }
    }
    function activate(n) {
        const frame=frames[n];
        if (!frame || n===current) return;
        const prior=frames[current];
        collapseActions?.();
        if (prior) {
            const video=prior.querySelector('video[data-watch-player]');
            if (video) { playback.remember(video); video.pause(); }
            if (prior.contains(document.activeElement)) list.focus({preventScroll:true});
            prior.removeAttribute('data-current');
            prior.inert=true;
            rememberAddress(frame);
        }
        current=n;
        resume=false;
        frame.setAttribute('data-current','');
        frame.inert=false;
        root.dataset.currentFilm=frame.dataset.clipId;
        root.style.setProperty('--clip-art','url("'+frame.querySelector('.film-cover img').src+'")');
        navigation();
        // Release old decoders and downloads while retaining adjacent clips for a reverse swipe.
        for (const [item,{player,original,stage}] of players) {
            if (item===frame || item===frames[n-1] || item===frames[n+1]) continue;
            stage.replaceWith(original);
            player.release();
            players.delete(item);
            item.classList.remove('clip-playing');
        }
        const visit = !prior && takeClipProduct(frame);
        const {panel, playback:position} = !prior && !visit ? watchArrival() : {};
        const saved = panel && position?.clip === frame.dataset.clipId && position.edition === frame.dataset.clipEdition
            && Number.isFinite(position.time) && position.time >= 0 ? position : null;
        const player=prepare(frame,prior ? null : visit?.time ?? saved?.time ?? params.get('t'));
        discardPrepared();
        if (visit || panel === 'shop') {
            if (!visit) rememberAddress(frame);
            const sheet = frame.querySelector('[data-sheet="shop"]');
            sheet.showModal();
            openClipShop(sheet, visit?.tag ?? saved?.tag);
            if (automatic() && !document.hidden) player?.loadPaused();
            const resumeFromShop = Boolean((visit ?? saved)?.resume);
            sheet.toggleAttribute('data-resume-tag', resumeFromShop);
            sheet.addEventListener('close', () => {
                sheet.removeAttribute('data-resume-tag');
                if (resumeFromShop && automatic() && !document.hidden && frames[current] === frame) player?.play();
            }, {once:true});
        } else if (panel) {
            // Return to the requested control without posting, liking or sending a report.
            rememberAddress(frame);
            if (panel === 'comments') frame.querySelector('[data-sheet="comment"]')?.showModal();
            if (panel === 'report') {
                const details = frame.querySelector('[data-sheet="more"]');
                details?.showModal();
                const report = details?.querySelector('details.report-concern');
                if (report) {
                    details.setAttribute('data-report-return', '');
                    report.open = true;
                    const label = details.getAttribute('aria-label');
                    details.setAttribute('aria-label', 'Report this video');
                    details.addEventListener('close', () => {
                        details.removeAttribute('data-report-return');
                        details.setAttribute('aria-label', label);
                        report.open = false;
                    }, {once:true});
                }
            }
            if (panel === 'like') {
                frame.querySelector('.clip-more[aria-expanded="false"]')?.click();
                // Fragment navigation can clear focus during page load.
                const focusLike = () => requestAnimationFrame(() => {
                    const like = frame.querySelector('[data-video-like]');
                    if (document.activeElement === document.body && frame.hasAttribute('data-current')) {
                        like?.focus({preventScroll:true});
                    }
                });
                if (document.readyState === 'complete') focusLike();
                else window.addEventListener('pageshow', focusLike, {once:true});
            }
            if (panel === 'follow' && frame.querySelector('.clip-quick [data-clip-choice] [aria-pressed="true"]')) {
                announce('Following '+frame.querySelector('.clip-maker strong').textContent.trim());
            }
            if (automatic() && !document.hidden) {
                if (saved?.paused || frame.querySelector('dialog[open]')) player?.loadPaused();
                else player?.play();
            }
        } else if (automatic() && !document.hidden) player?.play();
        if (n>=frames.length-2 && !navigator.connection?.saveData) loadPage();
    }

    function register(frame) {
        mountStoryActions(frame);
        restoreClipComment(frame);
        const i=frames.length;
        ids.add(frame.dataset.clipId);
        frames.push(frame);
        frame.inert=true;
        const card=frame.querySelector('.clip-tools');
        const poster=frame.querySelector('.film-cover img');
        const portrait=()=>frame.querySelector('.market-film-stage')?.classList.toggle('is-vertical',poster.naturalHeight>poster.naturalWidth);
        if (poster.complete) portrait(); else poster.addEventListener('load',portrait,{once:true});
        frame.addEventListener('timeupdate',event=>{
            const v=event.target;
            if (v.matches('[data-watch-player]') && v.duration>0) v.closest('[data-film-stage]').style.setProperty('--played',100*v.currentTime/v.duration+'%');
        },true);
        const picker=document.createElement('button'), image=new Image();
        image.loading='lazy'; image.src=poster.src; image.alt='';
        picker.type='button';picker.title=frame.querySelector('.clip-name').textContent.trim();
        picker.setAttribute('aria-label','Play '+picker.title); picker.append(image);
        picker.onclick=()=>move(i);pictures.append(picker);
        const open = (which, productId) => {
            const panel=frame.querySelector('[data-sheet="'+which+'"]');
            if(!panel)return;
            panel.showModal();
            // Keep the active clip in place when native focus scrolls its parent.
            if (list.scrollTop !== frame.offsetTop) list.scrollTop = frame.offsetTop;
            if (which==='shop') {
                const video = frame.querySelector('video[data-watch-player]');
                const playing = Boolean(video && !video.paused);
                if (playing) video.pause();
                panel.toggleAttribute('data-resume-tag', playing);
                panel.addEventListener('close', () => {
                    panel.removeAttribute('data-resume-tag');
                    if (playing && frames[current] === frame && !document.hidden) video.play().catch(() => {});
                }, {once:true});
                openClipShop(panel, productId);
            }
            return panel;
        };
        bindProductTag(frame,open);
        frame.querySelector('[data-open-shop]')?.addEventListener('click', () => open('shop'));
        frame.querySelectorAll('[data-ask-clip]').forEach(button => button.addEventListener('click', () => {
            button.closest('dialog')?.close();
            open('comment');
        }));
        const actions=document.createElement('div');
        actions.id='clip-actions-'+frame.dataset.clipId;
        actions.className='clip-actions';
        actions.setAttribute('role','group');
        actions.setAttribute('aria-label','Clip actions');
        actions.inert=true;
        actions.append(...card.querySelectorAll(':scope > :not(.clip-quick)'));
        const toggle=button('more','Show actions');
        toggle.setAttribute('aria-expanded','false');
        toggle.setAttribute('aria-controls',actions.id);
        card.append(toggle,actions);
        function setExpanded(expanded) {
            if (!expanded && actions.contains(document.activeElement)) toggle.focus({preventScroll:true});
            toggle.setAttribute('aria-expanded',String(expanded));
            toggle.title=expanded?'Hide actions':'Show actions';
            toggle.setAttribute('aria-label',toggle.title);
            // Keep the buttons stationary while the playback controls auto-hide.
            const screen = frame.querySelector('.clip-screen');
            screen.style.setProperty('--clip-bottom', expanded ? getComputedStyle(card.closest('.clip-label')).paddingBottom : '');
            actions.inert=!expanded;
            // Focus can scroll More to the top of the stack and hide its own menu.
            if (expanded && i===current && !list.hasAttribute('data-scrolling') && list.scrollTop!==frame.offsetTop) {
                list.scrollTop=frame.offsetTop;
            }
            collapseActions=expanded?()=>setExpanded(false):undefined;
        }
        toggle.onclick=()=>setExpanded(actions.inert);
        const comments=actions.querySelector('[data-video-comment]');
        comments?.addEventListener('click', event=>{
            event.preventDefault();
            open('comment');
        });
        for(const [which,title] of [['shop','Shop and market dates'],['more','Video details']]){
            if(!frame.querySelector('[data-sheet="'+which+'"]')) continue;
            const action=button(which==='more'?'info':which,title);
            action.onclick=()=>open(which);
            actions.append(action);
        }
        const share=button('share','Share video');
        frame.querySelector('.clip-top').prepend(share);
        share.onclick=async()=>{
            if (frame.querySelector('[data-sheet="share"]')) return open('share');
            const url=frame.dataset.shareUrl;
            if (!url) return;
            const result=await shareWatchLink(picker.title,url);
            if (result==='copied') announce('Link copied');
            if (result==='blocked') window.prompt('Copy video link',url);
        };
        frame.querySelector('[data-clip-open]').onclick=()=>open('more');
        const openLibrary=frame.querySelector('[data-open-library]');
        if(openLibrary)openLibrary.onclick=()=>{
            openLibrary.closest('dialog').close();
            root.querySelector('[data-clip-library]').showModal();
        };
        const save=card.querySelector('[data-watch-save]');
        if(save){
            save.addEventListener('click',()=>{
                const before=save.getAttribute('aria-pressed');
                queueMicrotask(()=>{
                    const saved=save.getAttribute('aria-pressed');
                    if(saved===before) return;
                    announce(saved==='true'?'Saved for later':'Removed from saved');
                    if(!reduced.matches && saved==='true')save.animate([{transform:'scale(.8)'},{transform:'scale(1.25)'},{transform:'scale(1)'}],280);
                });
            },true);
        }
        frame.addEventListener('volumechange',e=>{
            if(current===i && e.target.matches('[data-watch-player]')) playback.rememberSound(e.target);
        },true);
        frame.addEventListener('playing',event=>{
            if (i===current && event.target.matches('[data-watch-player]')) warmNext();
        },true);
        frame.addEventListener('play',e=>{
            if(!e.target.matches('[data-watch-player]'))return;
            if(i!==current || document.hidden){e.target.pause();return;}
            frame.classList.add('clip-playing');
        },true);
        frame.addEventListener('pause',e=>{
            if(e.target.matches('[data-watch-player]'))frame.classList.remove('clip-playing');
        },true);
        frame.addEventListener('ended',e=>{
            if(!e.target.matches('[data-watch-player]') || i!==current || !automatic() || collapseActions
                || list.hasAttribute('data-scrolling') || document.hidden || document.fullscreenElement || root.querySelector('dialog[open]'))return;
            if (i+1<frames.length || nextUrl) page(1,i);
        },true);
        frame.addEventListener('click',event=>{
            const jump=event.target.closest('.watch-guide-jump, [data-seek]');
            if(jump)jump.closest('dialog')?.close();
            const product=event.target.closest('.watch-guide-product a');
            if (product && /^#watch-product-\d+$/.test(product.hash) && frame.querySelector('[data-sheet="shop"]')) {
                event.preventDefault();
                product.closest('dialog')?.close();
                focusProduct(open('shop'),product.hash);
            }
        });
    }
    for (const frame of list.querySelectorAll(':scope > [data-clip]')) {
        if (ids.has(frame.dataset.clipId)) frame.remove();
        else register(frame);
    }
    if (!frames.length) return;
    root.addEventListener('click',event=>{
        if(!event.target.closest('.clip-tools,dialog')) collapseActions?.();
        const dialog=event.target;
        if (!dialog.matches('dialog')) return;
        const box=dialog.getBoundingClientRect();
        if(event.clientX<box.left||event.clientX>box.right||event.clientY<box.top||event.clientY>box.bottom)dialog.close();
    });
    const shortcut=e=>!e.defaultPrevented && !e.ctrlKey && !e.altKey && !e.metaKey && !document.fullscreenElement
        && (e.target===document.body || root.contains(e.target))
        && !e.target.closest('input,textarea,select,[contenteditable],.mm-settings') && !root.querySelector('dialog[open]');
    document.addEventListener('keydown',e=>{
        if (!shortcut(e)) return;
        if (['ArrowUp','ArrowDown','PageUp','PageDown'].includes(e.key)) {
            e.preventDefault();
            e.stopPropagation();
            page(e.key.endsWith('Up')?-1:1);
        }
    },true);
    document.addEventListener('keydown',e=>{
        if (!shortcut(e)) return;
        if(e.key==='Escape' && collapseActions){e.preventDefault();collapseActions();return;}
        if(e.target.closest('.mm-ready'))return;
        const frame=frames[current];
        if(e.key.toLowerCase()==='m') frame.querySelector('[data-mm-action=mute]')?.click();
        if(e.target.matches('button,a,summary'))return;
        if(e.code==='Space'||e.key.toLowerCase()==='k'){
            e.preventDefault();
            frame.querySelector('button[data-mm-action=toggle],.film-cover:not([hidden])')?.click();
        }
    });
    list.addEventListener('mm:settled',event=>activate(event.detail));
    list.addEventListener('scroll',()=>{
        clearTimeout(scrollTimer);
        const active = frames[current];
        if (active?.querySelector('dialog[open]')) {
            if (Math.abs(list.scrollTop - active.offsetTop) > 1) list.scrollTop = active.offsetTop;
            return;
        }
        if (list.hasAttribute('data-scrolling')) return;
        scrollTimer=setTimeout(()=>{
            if (list.hasAttribute('data-scrolling')) return;
            const n=Math.round(list.scrollTop/list.clientHeight);
            if(!frames[n]) return;
            if(Math.abs(list.scrollTop-frames[n].offsetTop)>1) move(n);
            else activate(n);
        },75);
    },{passive:true});
    function suspend() {
        discardPrepared();
        const video=frames[current]?.querySelector('video[data-watch-player]');
        if (!video || video.paused) return;
        resume=true;
        video.pause();
    }
    reduced.addEventListener('change',discardPrepared);
    navigator.connection?.addEventListener?.('change',discardPrepared);
    function restore() {
        if (!document.hidden && resume) {
            resume=false;
            players.get(frames[current])?.player.play();
        }
    }
    document.addEventListener('visibilitychange',()=>document.hidden?suspend():restore());
    window.addEventListener('pagehide',suspend);
    window.addEventListener('pageshow', event => {
        if (event.persisted) {
            const frame = frames[current];
            const visit = takeClipProduct(frame, true);
            const sheet = frame?.querySelector('[data-sheet="shop"][open]');
            if (visit && sheet) openClipShop(sheet, visit.tag);
        }
        restore();
    });
    root.classList.add('clip-enhanced');
    // The first measurement can arrive after a native swipe but before its
    // scroll event settles. Only a change in slide height needs realignment.
    let slideHeight=list.clientHeight;
    const sizeObserver=new ResizeObserver(()=>{
        const height=list.clientHeight;
        if (!height || height===slideHeight) return;
        slideHeight=height;
        const item=frames[current];
        if (!item || list.hasAttribute('data-scrolling')) return;
        clearTimeout(scrollTimer);
        list.scrollTop=item.offsetTop;
    });
    sizeObserver.observe(list);
    const comments=params.get('comments');
    const selected=location.hash.match(/^#(?:clip-|video-comments-)(\d+)$/)?.[1] || comments || params.get('first');
    const initial=Math.max(0,frames.findIndex(frame=>frame.dataset.clipId===selected));
    list.scrollTop=frames[initial].offsetTop;
    rememberClipProduct(root);
    activate(initial);
    if (!root.querySelector('dialog[open]') && comments===frames[initial].dataset.clipId) frames[initial].querySelector('[data-sheet="comment"]')?.showModal();
}
