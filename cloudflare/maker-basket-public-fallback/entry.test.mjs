import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { test } from 'node:test';

import entry from './src/index.mjs';

test('the fallback has one exact apex route with previews and request logging off', async () => {
    const config = JSON.parse(await readFile(new URL('wrangler.jsonc', import.meta.url), 'utf8'));
    assert.deepEqual(config.routes, [{ pattern: 'makerandbasket.com/*', zone_name: 'makerandbasket.com' }]);
    assert.equal(config.workers_dev, false);
    assert.equal(config.preview_urls, false);
    assert.equal(config.observability.enabled, false);
});

test('unmatched requests have one inert response with no redirect, session or user data', async () => {
    const cases = [
        ['/account', {}],
        ['/shop?selection=private-example', {}],
        ['/checkout', { method: 'HEAD' }],
        ['/shop', { method: 'POST', body: 'private-example' }],
        ['/oauth/callback', { headers: { authorization: 'Bearer private-example' } }],
    ];

    for (const [path, init] of cases) {
        const reply = entry.fetch(new Request('https://makerandbasket.com'+path, init));
        assert.equal(reply.status, 404);
        assert.equal(reply.headers.get('cache-control'), 'no-store');
        assert.equal(reply.headers.get('referrer-policy'), 'no-referrer');
        assert.equal(reply.headers.get('x-robots-tag'), 'noindex, nofollow');
        assert.equal(reply.headers.has('set-cookie'), false);
        assert.equal(reply.headers.has('location'), false);
        assert.equal(await reply.text(), init.method === 'HEAD' ? '' : 'Page not found.\n');
    }
});
