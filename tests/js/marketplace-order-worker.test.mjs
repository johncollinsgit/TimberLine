import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';

test('marketplace offline cache leaves buyer orders and receipts entirely to the network', async () => {
    const origin = 'https://marketsandmakers.test';
    const listeners = {};
    const cached = [];
    const worker = readFileSync(new URL('../../resources/js/marketplace-worker.js', import.meta.url), 'utf8');
    runInNewContext(worker, {
        URL,
        location: { origin },
        self: {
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
    assert.ok(cached.includes('/invite/market'));
    assert.ok(cached.every(path => ['/invite', '/invite/market'].includes(path) || path.startsWith('/images/marketplace/')));
    for (const path of ['/account', '/account/orders', '/account/orders?page=2', '/account/orders/47', '/organizer/app/manifest']) {
        listeners.fetch({
            request: { url: origin + path, method: 'GET', mode: 'navigate' },
            respondWith: () => assert.fail('Worker intercepted private path ' + path),
        });
    }
});
