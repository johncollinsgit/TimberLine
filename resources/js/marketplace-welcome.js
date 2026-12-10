import '../css/marketplace-welcome.css';

const preference = 'mm_welcome_seen';
const template = document.getElementById('market-welcome-template');

function dismissed() {
    if (history.state?.[preference]) return true;
    try {
        if (localStorage.getItem(preference) === '1') return true;
    } catch { /* Private browsing may disable storage. */ }
    try {
        return document.cookie.split(';').some(part => part.trim() === preference + '=1');
    } catch {
        return false;
    }
}

function remember() {
    try {
        history.replaceState({ ...history.state, [preference]: true }, '');
    } catch { /* The history entry can be read-only. */ }
    try {
        localStorage.setItem(preference, '1');
        return;
    } catch { /* Keep the preference in a first-party cookie when available. */ }
    try {
        const secure = location.protocol === 'https:' ? '; Secure' : '';
        document.cookie = preference + '=1; Path=/; Max-Age=31536000; SameSite=Lax' + secure;
    } catch { /* Browsing still works when all persistence is disabled. */ }
}

function welcome() {
    if (!template || typeof HTMLDialogElement === 'undefined' || !HTMLDialogElement.prototype.showModal) return;
    if (location.search || location.hash || /bot\b|crawler|spider|slurp|facebookexternalhit|preview/i.test(navigator.userAgent)) return;
    if (document.referrer && new URL(document.referrer).origin === location.origin) return;
    if (dismissed()) return;

    const dialog = template.content.querySelector('dialog').cloneNode(true);
    dialog.querySelector('[data-community-preview]').addEventListener('click', remember);
    dialog.querySelector('form').addEventListener('submit', remember, { once: true });
    dialog.addEventListener('cancel', remember, { once: true });
    dialog.addEventListener('close', () => {
        dialog.remove();
        const main = document.getElementById('main');
        if (main && document.activeElement === document.body) {
            main.tabIndex = -1;
            main.focus({ preventScroll: true });
        }
    }, { once: true });
    document.body.append(dialog);
    dialog.showModal();
}

welcome();
