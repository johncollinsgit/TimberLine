'use strict';

const communityHome = '/community/home?tenant=wren-family-soccer';
const uuid = /^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/i;

function rosterPath(program, rawUrl) {
    if (typeof rawUrl !== 'string') return null;
    let url;
    try { url = new URL(rawUrl, self.location.origin); } catch { return null; }
    if (url.origin !== self.location.origin || url.username || url.password
        || url.searchParams.get('tenant') !== 'wren-family-soccer') return null;
    if (program === 'watershed' && url.pathname === '/watershed') {
        return '/watershed?tenant=wren-family-soccer#class-rosters';
    }
    if (program === 'soccer' && url.pathname === '/soccer/players') {
        const season = url.searchParams.get('season');
        if (season && !uuid.test(season)) return null;
        return '/soccer/players?tenant=wren-family-soccer' + (season ? '&season=' + season : '');
    }
    return null;
}

self.addEventListener('install', event => event.waitUntil(self.skipWaiting()));
self.addEventListener('activate', event => event.waitUntil(self.clients.claim()));
self.addEventListener('fetch', event => {
    const url = new URL(event.request.url);
    if (event.request.mode !== 'navigate' || url.origin !== self.location.origin || url.pathname !== '/community/home') return;
    event.respondWith(fetch(event.request, { cache: 'no-store' }).catch(() => new Response(
        '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Everbranch Community</title><style>body{max-width:30rem;margin:12vh auto;padding:1.5rem;font:1rem/1.6 system-ui;color:#192e28;background:#f4f7f3}a{color:#194937}</style><h1>You’re offline</h1><p>Reconnect to open Everbranch Community and view your rosters.</p><a href="' + communityHome + '">Try again</a></html>',
        { headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' } }
    )));
});
self.addEventListener('push', event => {
    let data;
    try { data = event.data?.json(); } catch { return; }
    if (!data || !/^community-[a-f0-9]{32}$/i.test(data.tag)) return;
    const path = rosterPath(data.program, data.url);
    if (!path) return;
    event.waitUntil(self.registration.showNotification('Everbranch Community', {
        body: data.program === 'soccer' ? 'New Wren Family Soccer signup.' : 'New Watershed Fellowship signup.',
        icon: '/community-assets/icon-192.png',
        tag: data.tag, data: { program: data.program, url: path },
    }));
});
self.addEventListener('notificationclick', event => {
    event.notification.close();
    const { program, url } = event.notification.data || {};
    const path = rosterPath(program, url);
    if (!path) return;
    const href = new URL(path, self.location.origin).href;
    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        const roster = windows.find(win => rosterPath(program, win.url) === path);
        if (roster) {
            // A navigation to the same #class-rosters fragment can stay in the old document.
            const fresh = new URL(href);
            fresh.searchParams.set('community_refresh', String(Date.now()));
            try {
                const reopened = await roster.navigate(fresh.href);
                if (reopened) return reopened.focus();
            } catch {
                // A closed or discarded window can no longer navigate.
            }
        }
        return self.clients.openWindow(href);
    })());
});
