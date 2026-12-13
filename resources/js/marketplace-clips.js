import '../css/marketplace-clips.css';
import {shareWatchLink} from './marketplace-share.js';
import {shortsPager} from './marketplace-shorts-scroll.js';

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
export function mountClips(root) {
    const frames=[...root.querySelectorAll('[data-clip]')];
    const list=root.querySelector('.clip-stack');
    const nav=root.querySelector('.clip-nav');
    const notice=root.querySelector('.clip-note');
    const reduced=matchMedia('(prefers-reduced-motion: reduce)').matches;
    let muted=true, current=-1, timer, scrollTimer;
    let collapseActions;
    const announce = text => {
        clearTimeout(timer); notice.textContent=text;
        timer=setTimeout(()=>notice.textContent='',1650);
    };
    const previous=button('prev','Previous clip'), next=button('next','Next clip');
    const page=shortsPager(list,list.children,matchMedia('(prefers-reduced-motion: reduce)'));
    const move = n => { if (list.children[n]) page(0,n); };
    previous.onclick=()=>page(-1);
    next.onclick=()=>page(1);
    const pictures=document.createElement('div');
    pictures.className='clip-picks';
    nav.append(previous,pictures,next);
    nav.hidden=list.children.length<2;
    const frameByHash=frames.findIndex(f=>'#'+f.id===location.hash);
    const initial=frameByHash<0?0:frameByHash;
    function activate(n,manual=false){
        if (n===current) return;
        collapseActions?.();
        current=n;
        previous.disabled=n<=0;
        next.disabled=n>=list.children.length-1;
        for (const [i,frame] of frames.entries()) {
            const active=i===n;
            frame.toggleAttribute('data-current',active);
            frame.inert=!active;
            const video=frame.querySelector('video');
            if(!active && video) video.pause();
            const pick=pictures.children[i];
            pick.setAttribute('aria-current',String(active));
            pick.hidden=frames.length>4 && Math.abs(n-i)>1;
        }
        const frame=frames[n];
        if (!frame) return;
        root.dataset.currentFilm=frame.dataset.clipId;
        root.style.setProperty('--clip-art','url("'+frame.querySelector('.film-cover img').src+'")');
        if (manual) {
            try{history.replaceState(history.state,'','#'+frame.id);}catch{}
        }
        if(document.hidden || (!manual && (reduced || navigator.connection?.saveData)))return;
        frame.querySelector('[data-film-stage]').dispatchEvent(new CustomEvent('mm:clip-play',{detail:{muted}}));
    }
    for(const [i,frame] of frames.entries()){
        const stage=frame.querySelector('[data-film-stage]');
        const card=frame.querySelector('.clip-tools');
        const poster=frame.querySelector('.film-cover img');
        const portrait=()=>stage.classList.toggle('is-vertical',poster.naturalHeight>poster.naturalWidth);
        if (poster.complete) portrait(); else poster.addEventListener('load',portrait,{once:true});
        frame.addEventListener('timeupdate',event=>{
            const v=event.target;
            if (v.matches('[data-watch-player]') && v.duration>0) stage.style.setProperty('--played',100*v.currentTime/v.duration+'%');
        },true);
        const picker=document.createElement('button'), image=new Image();
        image.src=frame.querySelector('.film-cover img').src; image.alt='';
        picker.type='button';picker.title=frame.querySelector('.clip-name').textContent.trim();
        picker.setAttribute('aria-label','Play '+picker.title); picker.append(image);
        picker.onclick=()=>move(i);pictures.append(picker);
        const open = which => {
            const panel=frame.querySelector('[data-sheet="'+which+'"]');
            if(!panel)return;
            panel.showModal();
            panel.dispatchEvent(new Event('clip:open'));
        };
        const actions=document.createElement('div');
        actions.id='clip-actions-'+frame.dataset.clipId;
        actions.className='clip-actions';
        actions.setAttribute('role','group');
        actions.setAttribute('aria-label','Clip actions');
        actions.inert=true;
        actions.append(...card.children);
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
            card.style.bottom=expanded?getComputedStyle(card).bottom:'';
            actions.inert=!expanded;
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
        for (const [index,item] of [...actions.children].entries()) {
            item.style.setProperty('--step',actions.children.length-index);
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
                    if(!reduced && saved==='true')save.animate([{transform:'scale(.8)'},{transform:'scale(1.25)'},{transform:'scale(1)'}],280);
                });
            },true);
        }
        frame.addEventListener('volumechange',e=>{
            if(current===i && e.target.matches('[data-watch-player]')) muted=e.target.muted;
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
            if(!e.target.matches('[data-watch-player]') || i!==current || reduced || collapseActions || list.hasAttribute('data-scrolling') || document.hidden || root.querySelector('dialog[open]'))return;
            if(i+1<frames.length)move(i+1);
        },true);
        frame.addEventListener('click',event=>{
            const jump=event.target.closest('.watch-guide-jump');
            if(jump)jump.closest('dialog')?.close();
        });
        stage.addEventListener('keydown', e=>{
            if(['ArrowDown','ArrowUp'].includes(e.key) && e.target===stage) {
                e.preventDefault();e.stopImmediatePropagation();page(e.key==='ArrowUp'?-1:1);
            }
        },true);
    }
    for(const dialog of root.querySelectorAll('dialog')){
        dialog.addEventListener('click',e=>{
            if(e.target!==dialog)return;
            const box=dialog.getBoundingClientRect();
            if(e.clientX<box.left||e.clientX>box.right||e.clientY<box.top||e.clientY>box.bottom)dialog.close();
        });
    }
    root.addEventListener('click',event=>{
        if(!event.target.closest('.clip-tools,dialog')) collapseActions?.();
    });
    document.addEventListener('keydown',e=>{
        if (e.defaultPrevented || e.ctrlKey || e.altKey || e.metaKey || root.querySelector('dialog[open]') || document.fullscreenElement || e.target.closest('input,textarea,select,.mm-settings'))return;
        if(e.key==='Escape' && collapseActions){e.preventDefault();collapseActions();return;}
        if(e.key==='ArrowDown'||e.key==='ArrowUp'){e.preventDefault();page(e.key==='ArrowDown'?1:-1);}
        if(e.target.matches('button,a,summary')||e.target.closest('.mm-ready'))return;
        if(e.code==='Space'||e.key.toLowerCase()==='k'){
            e.preventDefault();
            const frame=frames[current];
            frame?.querySelector('button[data-mm-action=toggle],.film-cover:not([hidden])')?.click();
        }
        if(e.key.toLowerCase()==='m')frames[current]?.querySelector('[data-mm-action=mute]')?.click();
    });
    list.addEventListener('mm:settled',event=>activate(event.detail,true));
    // Keep the same clip aligned when the address bar, viewport, or orientation changes.
    const sizeObserver=new ResizeObserver(()=>{
        const item=list.children[current];
        if (!item || list.hasAttribute('data-scrolling')) return;
        clearTimeout(scrollTimer);
        list.scrollTop=item.offsetTop;
    });
    sizeObserver.observe(list);
    list.addEventListener('scroll',()=>{
        clearTimeout(scrollTimer);
        if (list.hasAttribute('data-scrolling')) return;
        scrollTimer=setTimeout(()=>{
            if (list.hasAttribute('data-scrolling')) return;
            const n=Math.round(list.scrollTop/list.clientHeight);
            if(n<0 || n>=list.children.length) return;
            if(Math.abs(list.scrollTop-list.children[n].offsetTop)>1) move(n);
            else activate(n,true);
        },75);
    },{passive:true});
    document.addEventListener('visibilitychange',()=>{
        if(document.hidden)frames[current]?.querySelector('video')?.pause();
    });
    root.classList.add('clip-enhanced');
    list.scrollTop=frames[initial].offsetTop;
    activate(initial);
    const comments = new URL(location.href).searchParams.get('comments');
    if (comments && comments===frames[initial].dataset.clipId) frames[initial].querySelector('[data-sheet="comment"]')?.showModal();
}
