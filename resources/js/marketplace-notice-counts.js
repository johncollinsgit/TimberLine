// Keep visible inboxes current without fetching conversations or interrupting a reply.
const bell = document.querySelector('[data-badge-source]');
const marketMail = document.querySelector('[data-market-mail]');
if (marketMail) {
    document.addEventListener('click', event => {
        if (!marketMail.contains(event.target)) marketMail.open = false;
    });
    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || !marketMail.open) return;
        marketMail.open = false;
        marketMail.querySelector('summary').focus();
    });
}
if (bell && (marketMail || document.querySelector('.mm-chat, .market-notices'))) {
    const shop = document.querySelector('[data-shop-inbox]');
    const latest = document.querySelector('[data-new-replies]');
    const countAtLoad = Number(bell.dataset.initialChats);
    let busy = false;
    let stopped = false;

    function badge(parent, count) {
        const previous = parent.querySelector('span');
        if (!count) return previous?.remove();
        const label = previous || document.createElement('span');
        if (parent === bell || marketMail?.contains(parent)) label.setAttribute('aria-hidden', 'true');
        else label.setAttribute('aria-label', count + (count === 1 ? ' unread message' : ' unread messages'));
        label.textContent = count > 99 ? '99+' : count;
        if (!previous) parent.append(label);
    }

    async function refresh() {
        if (document.hidden || busy || stopped) return;
        busy = true;
        try {
            const response = await fetch(bell.dataset.badgeSource, {
                cache:'no-store', mode:'same-origin', redirect:'error',
                headers:{Accept:'application/json'}, signal:AbortSignal.timeout(10000)
            });
            if ([401, 403].includes(response.status)) stopped = true;
            if (!response.ok) return;
            const {total, chats, shop_chats} = await response.json();
            if (![total, chats, shop_chats].every(n => Number.isSafeInteger(n) && n >= 0)) return;
            bell.setAttribute('aria-label', total ? 'Notifications, ' + total + ' unread' : 'Notifications');
            badge(bell, total);
            if (shop) badge(shop, shop_chats);
            if (marketMail) {
                const toggle = marketMail.querySelector('summary');
                const inbox = marketMail.querySelector('.market-inbox');
                toggle.setAttribute('aria-label', 'Inbox and notifications' + (total ? ', ' + total + ' unread' : ''));
                inbox.setAttribute('aria-label', chats ? 'Inbox, ' + chats + ' unread' : 'Inbox');
                badge(toggle, total);
                badge(inbox, chats);
            }
            for (const link of document.querySelectorAll('.menu-personal[href$="/account/messages"]')) {
                link.textContent = chats ? 'Inbox · ' + chats + ' unread' : 'Inbox';
            }
            if (latest) latest.hidden = (shop ? shop_chats : chats) <= countAtLoad;
        } catch {
            // Keep the last confirmed counts while offline.
        } finally {
            busy = false;
        }
    }
    window.setInterval(refresh, 20000);
    document.addEventListener('visibilitychange', refresh);
    window.addEventListener('pageshow', event => { if (event.persisted) refresh(); });
}
