// Only trusted control activations. Send a fixed category, never text, links or form values.
(() => {
    'use strict';
    const endpoint = document.currentScript?.dataset.engagement;
    if (!endpoint || !crypto.randomUUID || navigator.doNotTrack === '1' || navigator.globalPrivacyControl) return;
    document.addEventListener('click', event => {
        if (!event.isTrusted || document.hidden || event.button !== 0) return;
        const target = event.target.closest?.('a[href],button,summary,[role="button"],input[type=submit]');
        if (!target || target.matches(':disabled,[aria-disabled=true]')) return;
        const path = target.getAttribute('href') || target.form?.getAttribute('action') || '';
        let kind = target.matches('a') ? 'link' : 'button';
        if (/\/(join|sell)(\/|$|\?)/.test(path)) kind = 'join';
        else if (/\/(maker-plus|upcoming-markets|plus\/checkout)(\/|$|\?)/.test(path)) kind = 'plus';
        else if (/\/checkout(\/|$|\?)/.test(path)) kind = 'checkout';
        else if (/\/cart(\/|$|\?)/.test(path)) kind = 'bag';
        else if (/\/watch(\/|$|\?)/.test(path)) kind = 'media';
        else if (target.closest('[role=search]') || target.form?.querySelector('input[type=search]')) kind = 'search';
        fetch(endpoint, {method:'POST', credentials:'omit', referrerPolicy:'origin', mode:'same-origin', keepalive:true,
            headers:{'Content-Type':'application/json', Accept:'application/json'}, body:JSON.stringify({event:crypto.randomUUID(),kind})}).catch(()=>{});
    }, {capture:true,passive:true});
})();
