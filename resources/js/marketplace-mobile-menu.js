import './marketplace-welcome-tail.js';
import './marketplace-pickup-drafts.js';
import './marketplace-home-picker.js';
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

// Move the same controls so follow and invitation state survive a resize.
const friendWidget = document.querySelector('.stories-shortcuts > [data-friend-widget]');
if (friendWidget) {
    const menu = friendWidget.parentElement;
    const layout = menu.closest('.stories-layout');
    const stream = layout.querySelector('#feed, [data-community-stream]');
    const directory = layout.querySelector('.people-directory');
    const narrow = matchMedia('(max-width: 1000px)');
    function placeFriends() {
        if (!narrow.matches) {
            const shortcuts = menu.querySelector('.stream-links');
            const slot = layout.querySelector('[data-suggestions-slot]');
            if (slot && friendWidget.hasAttribute('data-nearby-shoppers')) slot.after(friendWidget);
            else if (shortcuts) shortcuts.after(friendWidget);
            else menu.prepend(friendWidget);
        }
        else if (directory) (directory.querySelector('.people-search') || directory.querySelector('.people-title')).after(friendWidget);
        else if (stream) {
            const first = stream.querySelector(':scope > article');
            if (first) first.after(friendWidget);
            else stream.prepend(friendWidget);
        }
    }
    placeFriends();
    narrow.addEventListener('change', placeFriends);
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

if (document.querySelector('[data-showroom] .sr-viewer')) {
    import('./marketplace-stave-open.js');
}
