import '../css/marketplace-sales.css';
import '../css/marketplace-organizer-desk.css';
import { recordDialogs } from './marketplace-record-dialog.js';

const directory = document.querySelector('[data-desk-records]');
if (directory) recordDialogs(directory);

function followDeskLink() {
    const target = document.getElementById(location.hash.slice(1));
    if (target?.matches('#reminders')) target.open = true;
    if (target && directory?.contains(target)) {
        const row = target.closest('details[data-mm-detail]');
        if (row && !row.open) row.querySelector('summary').click();
    }
    const map = document.querySelector('[data-desk="map"]');
    const checkIn = document.querySelector('[data-desk="check-in"]');
    if (map && (map.hasAttribute('aria-current') || checkIn.hasAttribute('aria-current'))) {
        (target?.id === 'check-in' ? checkIn : map).setAttribute('aria-current', 'page');
        (target?.id === 'check-in' ? map : checkIn).removeAttribute('aria-current');
    }
}
addEventListener('hashchange', followDeskLink);
followDeskLink();
