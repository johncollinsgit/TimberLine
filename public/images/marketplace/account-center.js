(() => {
    const openSection = () => {
        const target = document.getElementById(location.hash.slice(1));
        const section = target?.closest('.mm-account .ac-more details');
        if (!section || section.open) return;
        section.open = true;
        target.scrollIntoView({block: 'start'});
    };
    window.addEventListener('hashchange', openSection);
    openSection();
    document.querySelectorAll('.mm-account .ac-group a[href^="#"]').forEach(link => {
        link.addEventListener('click', () => { if (location.hash === link.hash) openSection(); });
    });

    const bell = document.querySelector('.notice-bell[data-notice-settings]');
    if (!bell || !window.HTMLDialogElement?.prototype.showModal || bell.origin !== location.origin) return;
    const popup = document.createElement('dialog');
    popup.className = 'mm-alerts';
    popup.setAttribute('aria-labelledby','mm-alerts-title');
    popup.innerHTML = `
        <div class="ma-notice-head"><h2 id="mm-alerts-title">Notifications</h2>
            <button type="button" aria-label="Close notifications" autofocus>
                <svg aria-hidden="true" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24"><path d="m6 6 12 12M6 18 18 6"/></svg>
            </button>
        </div>
        <div class="ma-notice-content" aria-busy="false"></div>
        <p role="status"></p>
        <div class="ma-notice-links"><a>All notifications</a><a>Inbox</a><a>Alert settings</a></div>`;
    const links = popup.querySelectorAll('.ma-notice-links a');
    links[0].href = bell.href;
    links[1].href = bell.dataset.noticeInbox;
    links[2].href = bell.dataset.noticeSettings;
    const content = popup.querySelector('.ma-notice-content');
    const status = popup.querySelector('[role="status"]');
    bell.setAttribute('aria-haspopup','dialog');
    document.body.append(popup);
    let pending;
    function close() {
        pending?.abort();
        pending = null;
        status.textContent = '';
        content.replaceChildren();
        if (popup.open) {
            popup.close();
            bell.focus({preventScroll:true});
        }
    }
    popup.querySelector('button').addEventListener('click', close);
    popup.addEventListener('cancel', close);
    popup.addEventListener('click', event => {
        const rect = popup.getBoundingClientRect();
        if (event.target === popup && (event.clientX < rect.left || event.clientX > rect.right ||
            event.clientY < rect.top || event.clientY > rect.bottom)) close();
    });
    window.addEventListener('pagehide', close);

    // Use the same permission-filtered rows, signed forms and conversation links as the full inbox.
    async function load(read = null) {
        pending?.abort();
        const request = pending = new AbortController();
        const timeout = setTimeout(() => request.abort(), 12000);
        content.setAttribute('aria-busy', 'true');
        status.textContent = read ? 'Updating…' : 'Checking for updates…';
        try {
            const response = await fetch(read ? read.action : bell.href, {
                method: read ? 'POST' : 'GET', body: read ? new FormData(read) : null,
                mode:'same-origin', cache:'no-store', signal:request.signal,
            });
            if (!response.ok || new URL(response.url).pathname !== bell.pathname) throw Error();
            const html = new DOMParser().parseFromString(await response.text(),'text/html');
            const list = html.querySelector('.mm-notifications .market-notices');
            if (!list) throw Error();
            if (pending !== request || !popup.open) return;
            const total = html.querySelector('.notice-bell');
            if (total) {
                bell.setAttribute('aria-label', total.getAttribute('aria-label'));
                bell.querySelector('span')?.remove();
                if (total.querySelector('span')) bell.append(total.querySelector('span'));
            }
            Array.from(list.children).slice(5).forEach(item => item.remove());
            list.querySelectorAll('[id]').forEach(item => item.removeAttribute('id'));
            const empty = list.querySelector('.mm-notices-empty');
            if (empty) {
                empty.textContent = 'You’re all caught up.';
                empty.prepend(bell.querySelector('svg').cloneNode(true));
            }
            content.replaceChildren(list);
            status.textContent = read ? 'Marked as read' : '';
            if (read) popup.querySelector('button').focus({preventScroll:true});
        } catch {
            if (pending === request && popup.open) status.textContent = 'Couldn’t refresh. Open all notifications to try again.';
        } finally {
            clearTimeout(timeout);
            if (pending === request) {
                pending = null;
                content.setAttribute('aria-busy','false');
            }
        }
    }
    popup.addEventListener('submit', event => {
        if (!event.target.matches('[data-read-notice]')) return;
        event.preventDefault();
        if (!pending) load(event.target);
    });
    bell.addEventListener('click', event => {
        if (event.button || event.metaKey || event.ctrlKey || event.altKey || event.shiftKey) return;
        event.preventDefault();
        const rect = bell.getBoundingClientRect();
        popup.style.setProperty('--anchor-right', Math.max(12, innerWidth-rect.right - 38)+'px');
        popup.style.setProperty('--anchor-top', Math.max(8, Math.min(innerHeight/4, rect.bottom+10))+'px');
        popup.showModal();
        load();
    });
})();

(() => {
    const link = document.querySelector('[data-open-create]');
    const chooser = document.getElementById('mm-maker-create');
    if (!link || !chooser?.showModal) return;
    link.setAttribute('aria-haspopup', 'dialog');
    link.setAttribute('aria-controls', chooser.id);
    link.addEventListener('click', event => {
        if (event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        chooser.showModal();
    });
    chooser.addEventListener('click', event => {
        if (event.target !== chooser) return;
        const rect = chooser.getBoundingClientRect();
        if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) chooser.close();
    });
    window.addEventListener('pagehide', () => { if (chooser.open) chooser.close(); });
})();