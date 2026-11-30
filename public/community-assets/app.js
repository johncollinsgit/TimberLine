(() => {
    'use strict';

    const config = JSON.parse(document.getElementById('community-push-config').textContent);
    const installButton = document.getElementById('install-button');
    const installHelp = document.getElementById('install-help');
    const pushButton = document.getElementById('push-action');
    const pushStatus = document.getElementById('push-status');
    const offlineNotice = document.getElementById('offline');
    const ios = /iPhone|iPad|iPod/.test(navigator.userAgent)
        || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const standalone = window.matchMedia('(display-mode: standalone)');
    const installed = () => standalone.matches || navigator.standalone === true;
    let installPrompt;
    let registrationPromise;
    let action;
    let version = 0;
    let changing = false;

    function showInstallHelp() {
        const help = ios
            ? 'In Safari, open Share, choose Add to Home Screen, then tap Add. Open Everbranch Community from your Home Screen.'
            : 'Open the browser menu and choose Install app or Add to Home Screen. If your browser has no install option, you can still open your rosters here.';
        document.getElementById('install-instructions').textContent = help;
        installHelp.hidden = false;
        installButton.setAttribute('aria-expanded', 'true');
        installHelp.focus();
    }

    function refreshInstall() {
        installButton.hidden = installed();
        if (installed()) {
            installHelp.hidden = true;
            installButton.setAttribute('aria-expanded', 'false');
        }
    }

    installButton.addEventListener('click', async () => {
        if (!installHelp.hidden) {
            installHelp.hidden = true;
            installButton.setAttribute('aria-expanded', 'false');
            return;
        }
        if (!installPrompt) return showInstallHelp();
        const prompt = installPrompt;
        installPrompt = null;
        try {
            await prompt.prompt();
            await prompt.userChoice;
        } catch {
            showInstallHelp();
        }
    });
    window.addEventListener('beforeinstallprompt', event => {
        event.preventDefault();
        installPrompt = event;
        refreshInstall();
    });
    window.addEventListener('appinstalled', () => {
        installPrompt = null;
        installHelp.hidden = true;
        installButton.hidden = true;
    });

    function status(message, label = '', next = null) {
        pushStatus.textContent = message;
        action = next;
        pushButton.textContent = label;
        pushButton.hidden = !next;
        pushButton.disabled = !next;
        pushButton.classList.toggle('secondary', next === 'disable' || next === 'retry');
    }

    function worker() {
        if (!registrationPromise) {
            registrationPromise = navigator.serviceWorker.register('/community/sw.js', { scope: '/community/' })
                .then(() => navigator.serviceWorker.ready)
                .catch(error => {
                    registrationPromise = null;
                    throw error;
                });
        }
        return registrationPromise;
    }

    async function request(url, method, data) {
        const destination = new URL(url, location.origin);
        if (destination.origin !== location.origin) throw new Error('This notification address is unavailable.');
        const response = await fetch(destination, {
            method, credentials: 'same-origin', cache: 'no-store',
            headers: {
                'Content-Type': 'application/json', Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: JSON.stringify(data),
        });
        if ([401, 403, 419].includes(response.status) || response.redirected) {
            throw new Error('Reload the app and sign in again to manage alerts.');
        }
        if (response.status === 409) throw new Error('This device is registered to a different account. Turn off its alerts in that account, or use a separate browser profile.');
        if (!response.ok) throw new Error('The notification service could not confirm this change. Try again.');
        const result = await response.json();
        if (typeof result.subscribed !== 'boolean') throw new Error('Could not confirm alerts on this device.');
        return result.subscribed;
    }

    function keyBytes(key) {
        return Uint8Array.from(atob(key.replaceAll('-', '+').replaceAll('_', '/')), c => c.charCodeAt(0));
    }

    function showState(enabled) {
        if (enabled) status('Alerts are on for this device.', 'Turn off alerts', 'disable');
        else if (!config.publicKey) status('Notifications are currently unavailable for this workspace.');
        else status('Alerts are off for this device.', 'Enable alerts', 'enable');
    }

    async function checkState() {
        offlineNotice.hidden = navigator.onLine;
        if (changing) return;
        const current = ++version;
        if (!navigator.onLine) return status('Reconnect to check alerts on this device.');
        if ('serviceWorker' in navigator) worker().catch(() => {});
        if (ios && !installed()) return status('Install and open the app from your Home Screen to enable alerts.', 'Installation steps', 'install');
        if (!('serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window)) {
            return status('This browser does not support push notifications.');
        }
        if (Notification.permission === 'denied') return status('Notifications are blocked. Allow them in your device or browser settings, then reopen the app.');
        status('Checking this device…');
        try {
            const reg = await worker();
            const sub = await reg.pushManager.getSubscription();
            const enabled = sub && await request(config.statusUrl, 'POST', { endpoint: sub.endpoint });
            if (current === version) showState(Boolean(enabled));
        } catch (error) {
            if (current === version) status(error.message.startsWith('Reload') ? error.message : 'Could not check alerts on this device.', 'Check again', 'retry');
        }
    }

    pushButton.addEventListener('click', async () => {
        if (action === 'install') return showInstallHelp();
        if (action === 'retry') return checkState();
        if (changing || !action) return;
        const enable = action === 'enable';
        changing = true;
        ++version;
        status(enable ? 'Turning on alerts…' : 'Turning off alerts…');
        try {
            if (enable && Notification.permission !== 'granted') {
                // WebKit requires this request in the original user gesture.
                const permission = await Notification.requestPermission();
                if (permission !== 'granted') {
                    if (permission === 'denied') status('Notifications are blocked. Allow them in your device or browser settings, then reopen the app.');
                    else status('Permission was not granted. Alerts are off.', 'Enable alerts', 'enable');
                    return;
                }
            }
            const reg = await worker();
            let sub = await reg.pushManager.getSubscription();
            if (enable) {
                const key = keyBytes(config.publicKey);
                const previous = sub?.options?.applicationServerKey;
                const previousBytes = previous ? new Uint8Array(previous) : null;
                if (previousBytes && (key.length !== previousBytes.length || !key.every((value, index) => value === previousBytes[index]))) {
                    await sub.unsubscribe();
                    sub = null;
                }
                sub ||= await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key });
                const saved = await request(config.subscribeUrl, 'POST', sub.toJSON());
                if (!saved) throw new Error('Alerts could not be enabled. Check this device and try again.');
            } else if (sub) {
                const stillEnabled = await request(config.unsubscribeUrl, 'DELETE', { endpoint: sub.endpoint });
                if (stillEnabled) throw new Error('Alerts could not be turned off. Check this device and try again.');
                await sub.unsubscribe();
            }
            showState(enable);
        } catch (error) {
            const message = error instanceof TypeError || error instanceof DOMException
                ? 'Could not change alerts on this device. Check your connection and notification settings.'
                : error.message;
            status(message, 'Check again', 'retry');
        } finally {
            changing = false;
            if (!navigator.onLine) checkState();
        }
    });

    window.addEventListener('online', checkState);
    window.addEventListener('offline', checkState);
    window.addEventListener('pageshow', checkState);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) checkState();
    });
    standalone.addEventListener?.('change', () => { refreshInstall(); checkState(); });
    refreshInstall();
    checkState();
})();
