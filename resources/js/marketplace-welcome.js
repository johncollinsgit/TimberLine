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
        const next = intro.parentElement.querySelector('.market-intro ~ article a, .market-intro ~ .craft-empty a, .market-intro ~ nav a');
        (next ?? intro.previousElementSibling?.querySelector('a'))?.focus({ preventScroll: true });
    });
}
