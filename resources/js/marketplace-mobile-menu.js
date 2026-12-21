import './marketplace-notice-counts.js';
import './marketplace-store-variants.js';
import './marketplace-event-crops.js';
import './marketplace-story-actions.js';
import './marketplace-choices.js';
import './marketplace-pickup-clock.js';

// Offer a way back only when the shopper came directly from a marketplace video.
const originLink = document.querySelector('[data-shop-origin]');
if (originLink && document.referrer) {
    const source = new URL(document.referrer);
    const shorts = source.pathname === '/watch' && source.searchParams.get('format') === 'short' && !source.searchParams.has('q');
    if (source.origin === location.origin && (shorts || /^\/watch\/(?:clips|[1-9]\d*)$/.test(source.pathname))) {
        originLink.textContent = 'Back to video';
        originLink.classList.add('button', 'compact', 'secondary');
        originLink.href = source.href;
        originLink.addEventListener('click', event => {
            if (event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            const nav = window.navigation;
            const previous = nav?.entries()[nav.currentEntry?.index - 1];
            if (previous?.url?.split('#')[0] !== source.href) return;
            event.preventDefault();
            history.back();
        });
    }
}

// Failed storefront photos can fail before this module or after lazy loading.
for (const photo of document.querySelectorAll('.shop-maker-photo > img:not(.shop-card-mark)')) {
    const fallback = () => {
        photo.classList.add('shop-card-mark');
        photo.removeAttribute('srcset');
        photo.removeAttribute('sizes');
        photo.alt = '';
        photo.src = '/images/marketplace/markets-makers-mark.png?v=tent';
    };
    if (photo.complete && !photo.naturalWidth) fallback();
    else photo.addEventListener('error', fallback, { once: true });
}

if (document.querySelector('[data-share-post], [data-local-ad]')) import('./marketplace-feed.js');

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
