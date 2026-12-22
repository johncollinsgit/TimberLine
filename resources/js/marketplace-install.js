import '../css/marketplace-install.css';

const install = document.getElementById('install');
if (install) mountInstall(install);

function mountInstall(install) {
    const action = install.querySelector('summary');
    const status = document.getElementById('install-status');
    const standalone = matchMedia('(display-mode: standalone)');
    const appleMobile = /iPhone|iPad|iPod/.test(navigator.userAgent)
        || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const device = appleMobile ? 'ios' : /Android/.test(navigator.userAgent) ? 'android' : 'desktop';
    for (const hint of install.querySelectorAll('[data-device]')) {
        hint.hidden = hint.dataset.device !== device;
    }
    install.querySelector('.in-app').hidden = !/FBAN|FBAV|Instagram|; wv\)/i.test(navigator.userAgent);

    let pending;
    let installed = false;
    function showState() {
        const inApp = standalone.matches || navigator.standalone === true;
        install.hidden = installed || inApp;
        if (install.hidden) {
            pending = null;
            install.open = false;
            status.textContent = inApp ? '' : (install.dataset.brand || 'The app') + ' is installed.';
        }
    }
    showState();
    standalone.addEventListener('change', showState);
    window.addEventListener('appinstalled', () => {
        installed = true;
        showState();
    });
    window.addEventListener('beforeinstallprompt', event => {
        if (install.hidden) return;
        event.preventDefault();
        pending = event;
        status.textContent = '';
    });
    action.addEventListener('click', async event => {
        // Without a browser prompt, the disclosure works as ordinary HTML, even offline.
        if (!pending) return;
        event.preventDefault();
        const request = pending;
        pending = null;
        install.open = false;
        try {
            await request.prompt();
            const choice = await request.userChoice;
            if (!install.hidden && choice?.outcome === 'dismissed') {
                status.textContent = 'You can keep exploring and install later.';
            }
        } catch {
            if (!install.hidden) install.open = true;
        }
    });
}
