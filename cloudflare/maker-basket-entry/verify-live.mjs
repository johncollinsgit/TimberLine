// Read-only acceptance after the separately approved edge deployment. No redirects are followed.
import assert from 'node:assert/strict';

import { pair } from './src/entry.mjs';
const {alias, primary, name} = pair(process.env.MARKETPLACE_PROFILE || 'markets');
const details = ['/shop/goods/modern-forestry-nmeiji/candle-wick-trimmer', '/makers/modern-forestry-nmeiji', '/watch/clips'];
const recruitment = ['/join', '/join/shopper', '/join/maker', '/join/organizer', '/invite', '/invite/market'];
const pages = ['/', '/shop', '/markets', '/makers', '/stories', '/market-feed', '/watch', '/sell', '/seller-fees',
    '/markets/spring-fair', '/products/wick-trimmer', '/shop/category/candle-care', '/watch/27'];

async function check(path, method, status, destination = null) {
    const response = await fetch(alias + path, {
        method, redirect: 'manual', headers: {accept: 'text/html'}, signal: AbortSignal.timeout(6000),
    });
    assert.equal(response.status, status, method + ' ' + path);
    assert.equal(response.headers.get('location'), destination);
    assert.equal(response.headers.get('set-cookie'), null);
    assert.equal(response.headers.get('referrer-policy'), 'no-referrer');
    assert.match(response.headers.get('cache-control') ?? '', /no-store/);
    assert.equal(response.headers.get('x-robots-tag'), 'noindex');
    if (method === 'GET' && status === 404) {
        const html = await response.text();
        const expectedLink = path === '/account' ? '/account' : '/markets';
        assert.ok(html.includes(primary+'/shop') && html.includes(primary+expectedLink));
        assert.ok(!html.includes('test=1'));
    } else {
        await response.body?.cancel();
    }
}

await check('/account', 'GET', 404);
for (const path of [...details, ...recruitment]) {
    for (const method of ['GET', 'HEAD']) await check(path, method, 302, primary + path + '#');
    const response = await fetch(primary + path, {redirect: 'manual', signal: AbortSignal.timeout(10000)});
    assert.equal(response.status, 200, path);
    assert.ok((await response.text()).replaceAll(' & ', ' &amp; ').includes(name), path);
}
await check('/join/maker?test=1', 'GET', 404);
console.log('Product, maker, Shorts and recruitment links passed. Account and contextual signup links remain at the primary site.');
if (!process.argv.includes('--detail-only')) {
    for (const path of pages) {
        for (const method of ['GET', 'HEAD']) await check(path, method, 302, primary + path + '#');
    }
    for (const path of ['/account?test=1', '/shop?test=1', '/checkout', '/oauth/callback', '/cart']) {
        for (const method of ['GET', 'HEAD']) await check(path, method, 404);
    }
    for (const path of ['/', '/shop', '/account']) {
        const response = await fetch(primary + path, {redirect: 'manual', signal: AbortSignal.timeout(10000)});
        assert.equal(response.status, 200, path);
        assert.ok((await response.text()).replaceAll(' & ', ' &amp; ').includes(name), path);
    }
    console.log('Public redirects, recovery pages and branded primary pages passed.');
}
