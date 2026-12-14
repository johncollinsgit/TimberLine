import '../css/marketplace-welcome.css';

const intro = document.querySelector('[data-market-intro]');
if (intro) {
    const dismiss = intro.querySelector('.market-intro-dismiss');
    const preference = 'mm_home_welcome_v2';
    function showWelcome(show) {
        document.documentElement.classList.toggle('skip-market-welcome', !show);
        try {
            if (show) localStorage.removeItem(preference);
            else localStorage.setItem(preference, '1');
        } catch { /* Dismiss for this page when storage is blocked. */ }
    }
    dismiss.hidden = false;
    dismiss.addEventListener('click', () => {
        showWelcome(false);
        document.querySelector('.discovery-switch a')?.focus({preventScroll:true});
    });
    for (const button of document.querySelectorAll('[data-show-welcome]')) {
        button.hidden = false;
        button.addEventListener('click', () => {
            button.closest('[data-market-menu]').open = false;
            if (location.hash) history.replaceState(history.state, '', location.pathname + location.search);
            showWelcome(true);
            window.scrollTo(0, 0);
            dismiss.focus({preventScroll:true});
        });
    }
    window.addEventListener('storage', event => {
        if (event.key === preference && !location.hash) {
            document.documentElement.classList.toggle('skip-market-welcome', event.newValue === '1');
        }
    });
}
