import './marketplace-event-crops.js';

for (const menu of document.querySelectorAll('[data-market-menu], [data-footer-menu]')) {
    const toggle = menu.querySelector('summary');
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && menu.open) {
            menu.open = false;
            toggle.focus();
        }
    });
    document.addEventListener('click', event => {
        if (menu.open && !menu.contains(event.target)) menu.open = false;
    });
    menu.addEventListener('focusout', event => {
        if (event.relatedTarget && !menu.contains(event.relatedTarget)) menu.open = false;
    });
}

if (document.querySelector('[data-photo-group], [data-product-photo], [data-product-photos] img')) {
    import('./marketplace-gallery.js');
}
