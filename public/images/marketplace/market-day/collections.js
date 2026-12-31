(() => {
    const drawer = document.querySelector('#shop-categories');
    const button = document.querySelector('[aria-controls="shop-categories"]');
    if (!drawer || !button) return;
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');
    const grid = document.querySelector('.collection-stage, .day-scene, #all-products');
    let closing = false;
    button.onclick = () => {
        drawer.showModal();
        button.setAttribute('aria-expanded', 'true');
    };
    drawer.onclose = () => {
        button.setAttribute('aria-expanded', 'false');
        drawer.classList.remove('leaving');
        closing = false;
    };
    function dismiss(url) {
        if (closing) return;
        closing = true;
        drawer.classList.add('leaving');
        const navigate = () => {
            drawer.close();
            if (url) location.assign(url);
        };
        if (reduced.matches) return navigate();
        if (url) grid?.animate?.([{opacity:1}, {opacity:0}], {duration:180, delay:80});
        setTimeout(navigate, 260);
    }
    drawer.oncancel = event => {
        event.preventDefault();
        dismiss();
    };
    drawer.onclick = event => {
        if (event.target.closest('button') || (event.target === drawer && event.clientX >= drawer.getBoundingClientRect().right)) {
            dismiss();
            return;
        }
        const link = event.target.closest('a');
        if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button) return;
        event.preventDefault();
        dismiss(link.href);
    };
})();
