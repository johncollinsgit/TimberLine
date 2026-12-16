import './marketplace-notice-counts.js';
import './marketplace-event-crops.js';
import './marketplace-story-actions.js';

if (document.querySelector('[data-share-post]')) import('./marketplace-feed.js');

for (const menu of document.querySelectorAll('[data-market-menu], [data-footer-menu], .market-options')) {
    const toggle = menu.querySelector('summary');
    menu.addEventListener('toggle', () => {
        if (!menu.open) for (const group of menu.querySelectorAll('details[open]')) group.open = false;
    });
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

if (document.querySelector('[data-home-choices]')) import('./marketplace-home.js');
