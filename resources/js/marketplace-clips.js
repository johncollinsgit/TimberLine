import '../css/marketplace-clips.css';
import {shortsPager} from './marketplace-shorts-scroll.js';

const icons = {
    save:'M6 4q0-1 1-1h10q1 0 1 1v17l-6-4-6 4Z',
    comment:'M21 11.5a9 8.5 0 1 1-17 4L3 21l5.5-1.8A9 8.5 0 1 1 21 11.5ZM8 10h8m-8 4h5',
    shop:'M4 8h16l1 13H3L4 8Zm4 1V6a4 4 0 0 1 8 0v3',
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
        for(const [which,title] of [['comment','Comments'],['shop','Shop and market dates'],['more','Video details']]){
            if(!frame.querySelector('[data-sheet="'+which+'"]')) continue;
            const action=button(which,title);
            action.onclick=()=>open(which);
            if(which==='comment')card.prepend(action);
            else card.append(action);
        }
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
            if(!e.target.matches('[data-watch-player]') || i!==current || reduced || list.hasAttribute('data-scrolling') || document.hidden || root.querySelector('dialog[open]'))return;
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
    document.addEventListener('keydown',e=>{
        if (e.defaultPrevented || e.ctrlKey || e.altKey || e.metaKey || root.querySelector('dialog[open]') || document.fullscreenElement || e.target.closest('input,textarea,select,.mm-settings'))return;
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
    list.addEventListener('scroll',()=>{
        clearTimeout(scrollTimer);
        if (list.hasAttribute('data-scrolling')) return;
        scrollTimer=setTimeout(()=>{
            if (list.hasAttribute('data-scrolling')) return;
            const n=Math.round(list.scrollTop/list.clientHeight);
            if(n>=0 && n<list.children.length)activate(n,true);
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
