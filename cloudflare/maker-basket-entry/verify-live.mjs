// Read-only acceptance after the separately approved edge deployment. No redirects are followed.
import assert from 'node:assert/strict';

const alias = 'https://makerandbasket.com';
const primary = 'https://marketsandmakers.com';
const item = '/shop/goods/modern-forestry-nmeiji/candle-wick-trimmer';
const recruitment = ['/join', '/join/shopper', '/join/maker', '/join/organizer', '/invite', '/invite/market'];
const pages = ['/', '/shop', '/markets', '/makers', '/stories', '/market-feed', '/watch', '/sell', '/seller-fees',
    '/makers/modern-forestry-nmeiji', '/markets/spring-fair', '/products/wick-trimmer', '/shop/category/candle-care', item, '/watch/27'];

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

for (const path of [item, '/account']) {
    await check(path, 'GET', path === item ? 302 : 404, path === item ? primary + path + '#' : null);
}
for (const path of recruitment) {
    for (const method of ['GET', 'HEAD']) await check(path, method, 302, primary + path + '#');
    const response = await fetch(primary + path, {redirect: 'manual', signal: AbortSignal.timeout(10000)});
    assert.equal(response.status, 200, path);
    assert.match(await response.text(), /Maker &(?:amp;)? Basket/);
}
await check('/join/maker?test=1', 'GET', 404);
console.log('Product and recruitment links passed. Account and contextual signup links remain at the primary site.');
if (!process.argv.includes('--detail-only')) {
    for (const path of pages) {
        for (const method of ['GET', 'HEAD']) await check(path, method, 302, primary + path + '#');
    }
    for (const path of ['/account?test=1', '/shop?test=1', '/checkout', '/oauth/callback', '/cart']) {
        for (const method of ['GET', 'HEAD']) await check(path, method, 404);
    }
    for (const path of ['/', '/shop', '/account', item]) {
        const response = await fetch(primary + path, {redirect: 'manual', signal: AbortSignal.timeout(10000)});
        assert.equal(response.status, 200, path);
        assert.match(await response.text(), /Maker &(?:amp;)? Basket/);
    }
    console.log('Public redirects, recovery pages and branded primary pages passed.');
}
