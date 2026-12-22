import assert from 'node:assert/strict';
import { performance } from 'node:perf_hooks';

const alias = 'https://makerandbasket.com';
const primary = 'https://marketsandmakers.com';
const landingPages = ['/', '/shop', '/makers', '/markets', '/stories', '/market-feed', '/watch', '/sell', '/seller-fees'];

async function check(origin, path, expected, options = {}) {
    const started = performance.now();
    const response = await fetch(origin+path, { ...options, redirect: 'manual', signal: AbortSignal.timeout(8000) });
    assert.equal(response.status, expected, [origin, options.method ?? 'GET', path].join(' '));
    console.log(`${options.method ?? 'GET'} ${origin}${path} ${response.status} ${Math.round(performance.now() - started)}ms`);
    return response;
}

const attempts = [
    ...landingPages.flatMap(path => ['GET', 'HEAD'].map(method => async () => {
        const { headers } = await check(alias, path, 302, { method });
        assert.equal(headers.get('location'), primary+path+'#');
        assert.equal(headers.has('set-cookie'), false);
    })),
    ...[
        ['/account', {}],
        ['/account', { method: 'HEAD' }],
        ['/checkout', {}],
        ['/oauth/callback', {}],
        ['/shop?edge-proof=1', {}],
        ['/shop', { method: 'POST', body: 'edge-proof' }],
        ['/shop', { headers: { authorization: 'Bearer edge-proof' } }],
    ].map(([path, options]) => async () => {
        const response = await check(alias, path, 404, options);
        const { headers } = response;
        assert.equal(headers.get('cache-control'), 'no-store');
        assert.equal(headers.get('referrer-policy'), 'no-referrer');
        assert.equal(headers.get('x-robots-tag'), 'noindex, nofollow');
        assert.equal(headers.has('location'), false);
        assert.equal(headers.has('set-cookie'), false);
        assert.equal(await response.text(), options.method === 'HEAD' ? '' : 'Page not found.\n');
    }),
    ...['/', '/shop', '/account'].map(path => async () => {
        const response = await check(primary, path, 200);
        assert.match(await response.text(), /Maker\s*(?:&amp;|&)\s*Basket/i);
    }),
];

const results = await Promise.allSettled(attempts.map(attempt => attempt()));
const failures = results.filter(result => result.status === 'rejected');
for (const { reason } of failures) console.error(reason);
console.log(`${results.length-failures.length}/${results.length} checks passed`);
if (failures.length) process.exitCode = 1;
