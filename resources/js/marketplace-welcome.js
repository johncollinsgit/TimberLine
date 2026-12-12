import '../css/marketplace-welcome.css';

const intro = document.querySelector('[data-market-intro]');
if (intro) {
    const preference = 'mm_welcome_seen';
    try { intro.hidden = localStorage.getItem(preference) === '1'; } catch { /* No persistent preference. */ }
    const dismiss = intro.querySelector('button');
    dismiss.hidden = false;
    dismiss.addEventListener('click', () => {
        intro.hidden = true;
        try { localStorage.setItem(preference, '1'); } catch { /* Dismiss for this page only. */ }
        document.querySelector('#feed .feed-tabs a[aria-current]')?.focus({preventScroll:true});
    });
}
