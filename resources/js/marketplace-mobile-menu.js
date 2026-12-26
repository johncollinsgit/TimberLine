import './marketplace-notice-counts.js';
import './marketplace-store-variants.js';
import './marketplace-event-crops.js';
import './marketplace-story-actions.js';
import './marketplace-choices.js';
import './marketplace-pickup-clock.js';

import {productReturn, questionReturn} from './marketplace-product-return.js';
import {mountRepeatReturn} from './marketplace-repeat-review.js';

const originLink = document.querySelector('[data-shop-origin]');
if (originLink) productReturn(originLink);
const questionLink = document.querySelector('[data-question-video]');
if (questionLink) questionReturn(questionLink);
mountRepeatReturn();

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
if (document.querySelector('[data-watch-home], .network-circle [data-watch-card]')) {
    import('./marketplace-watch-return.js').then(({mountWatchReturn}) => mountWatchReturn());
}
if (document.querySelector('[data-story-drafts]')) import('./marketplace-story-drafts-list.js');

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
