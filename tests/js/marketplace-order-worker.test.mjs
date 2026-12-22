import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';

for (const basketBrand of [false, true]) test('public invite offline cache excludes private data, basket=' + basketBrand, async () => {
    const origin = 'https://marketsandmakers.test';
    const listeners = {};
    const cached = [];
    const worker = readFileSync(new URL('../../resources/js/marketplace-worker.js', import.meta.url), 'utf8');
    runInNewContext(worker, {
        URL,
        location: { origin },
        self: {
            basketBrand,
            addEventListener: (key, fn) => { listeners[key] = fn; },
            skipWaiting: async () => {},
        },
        fetch: async (path, options) => {
            assert.equal(options.credentials, 'omit');
            return { ok: true, headers: new Map([['X-Marketplace-Card', 'public']]) };
        },
        caches: {
            open: async () => ({
                put: async path => cached.push(path),
                addAll: async paths => cached.push(...paths),
            }),
        },
    });
    let installation;
    listeners.install({ waitUntil: work => { installation = work; } });
    await installation;
    const root = '/images/marketplace/' + (basketBrand ? 'basket/' : '');
    for (const path of ['/invite', '/invite/market', root + 'invite.webmanifest', root + 'invite-market.webmanifest',
        root + 'offline.html', root + (basketBrand ? 'ink.svg' : 'markets-makers-wordmark.png')]) {
        assert.ok(cached.includes(path));
    }
    for (const path of cached.filter(p => p.startsWith('/images/'))) {
        assert.ok(readFileSync(new URL('../../public' + path, import.meta.url)).length);
    }
    assert.ok(cached.every(path => ['/invite', '/invite/market'].includes(path) || path.startsWith('/images/marketplace/')));
    for (const path of ['/account', '/account/orders', '/account/orders?page=2', '/account/orders/47', '/organizer/app/manifest', '/invite?market=31', '/invite/booth/42']) {
        listeners.fetch({
            request: { url: origin + path, method: 'GET', mode: 'navigate' },
            respondWith: () => assert.fail('Worker intercepted private path ' + path),
        });
    }
});

test('a saved invitation opens the matching public card offline, never the other role', async () => {
    const origin = 'https://marketsandmakers.test';
    const listeners = {};
    const worker = readFileSync(new URL('../../resources/js/marketplace-worker.js', import.meta.url), 'utf8');
    runInNewContext(worker, {
        URL,
        location: { origin },
        self: { addEventListener: (key, fn) => { listeners[key] = fn; } },
        fetch: async () => { throw new Error('offline'); },
        caches: { open: async () => ({ match: async key => typeof key === 'string' ? key : new URL(key.url).pathname }) },
    });
    for (const name of ['invite', 'invite-market']) {
        const manifest = '/images/marketplace/' + name + '.webmanifest';
        const app = JSON.parse(readFileSync(new URL('../../public' + manifest, import.meta.url), 'utf8'));
        const path = name === 'invite' ? '/invite' : '/invite/market';
        assert.equal(app.id, path);
        assert.equal(app.start_url, path);
        for (const url of [app.start_url, manifest]) {
            let response;
            listeners.fetch({
                request: { url: origin + url, method: 'GET', mode: url === manifest ? 'cors' : 'navigate' },
                respondWith: work => { response = work; },
            });
            assert.equal(await response, url);
        }
    }
});
