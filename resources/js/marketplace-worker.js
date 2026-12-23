const basket = self.basketBrand === true;
const tent = basket && self.tentBrand === true;
const version = 'mm-public-invite-v9-' + (tent ? 'tent' : basket ? 'basket' : 'market');
const cards = ['/invite', '/invite/market'];
const root = '/images/marketplace/' + (tent ? 'tent/' : basket ? 'basket/' : '');
const offline = root + 'offline.html';
const assets = [offline, root + 'invite.webmanifest', root + 'invite-market.webmanifest',
    root + (basket ? 'ink.svg' : 'markets-makers-wordmark.png'), '/images/marketplace/welcome/blue-ridge.webp',
    root + 'app-192.png', root + 'app-512.png'];
self.addEventListener('install', event => event.waitUntil((async () => {
    const cache = await caches.open(version);
    for (const path of cards) {
        const response = await fetch(path, { credentials:'omit', redirect:'error' });
        if (!response.ok || response.headers.get('X-Marketplace-Card') !== 'public') throw new Error('Invite unavailable');
        await cache.put(path,response);
    }
    await cache.addAll(assets);
    await self.skipWaiting();
})()));
self.addEventListener('activate', event => event.waitUntil((async () => {
    for (const key of await caches.keys()) if (key.startsWith('mm-public-invite-') && key !== version) await caches.delete(key);
    await self.clients.claim();
})()));
self.addEventListener('fetch', event => {
    const req=event.request, url=new URL(req.url);
    if(req.method!=='GET'||url.origin!==location.origin||url.search) return;
    if (assets.includes(url.pathname)) event.respondWith(caches.open(version).then(async c => (await c.match(req)) || fetch(req)));
    if(req.mode==='navigate' && [...cards, '/', '/organizer/app', '/organizer', '/modern-forestry/app'].includes(url.pathname)){
        event.respondWith(fetch(req).catch(async () => (await caches.open(version)).match(cards.includes(url.pathname) ? url.pathname : offline)));
    }
});
