import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { handle } from './src/entry.mjs';

const alias = 'https://makerandbasket.com';
const primary = 'https://marketsandmakers.com';
const mark = readFileSync(new URL('../../public/images/marketplace/tent/mark.svg', import.meta.url), 'utf8');
const render = (path, options) => handle(new Request(alias + path, options), mark);

function check(response, path = null) {
    assert.equal(response.status, path ? 302 : 404);
    assert.equal(response.headers.get('location'), path ? primary + path + '#' : null);
    assert.equal(response.headers.get('set-cookie'), null);
    assert.equal(response.headers.get('referrer-policy'), 'no-referrer');
    assert.equal(response.headers.get('cache-control'), 'no-store, private');
    assert.equal(response.headers.get('x-robots-tag'), 'noindex');
}

test('deployment binds just the additional apex and exposes no preview host', () => {
    const config = JSON.parse(readFileSync(new URL('./wrangler.jsonc', import.meta.url), 'utf8'));
    const live = JSON.parse(readFileSync(new URL('../maker-basket-public-fallback/wrangler.jsonc', import.meta.url), 'utf8'));
    assert.equal(config.name, live.name);
    assert.equal(config.vars.PROFILE, 'markets');
    assert.equal(config.workers_dev, false);
    assert.equal(config.preview_urls, false);
    assert.equal(config.observability.enabled, false);
    assert.deepEqual(config.routes, [{pattern:'makerandbasket.com/*', zone_name:'makerandbasket.com'}]);
});

test('GET and HEAD keep public destinations, without a new session', () => {
    for (const path of ['/', '/shop', '/markets', '/makers', '/stories', '/market-feed', '/watch', '/watch/clips', '/sell', '/seller-fees',
        '/makers/modern-forestry', '/markets/spring-fair', '/products/wick-trimmer', '/shop/category/candles',
        '/shop/goods/modern-forestry-nmeiji/candle-wick-trimmer', '/watch/27']) {
        for (const method of ['GET', 'HEAD']) {
            const response = render(path, {method, headers:{accept:'text/html'}});
            check(response, path);
            assert.equal(response.body, null);
        }
    }
});

test('public recruitment links preserve the chosen role and leave signup submissions at the primary site', () => {
    for (const path of ['/join', '/join/shopper', '/join/maker', '/join/organizer', '/invite', '/invite/market']) {
        for (const method of ['GET', 'HEAD']) {
            const response = render(path, {method});
            check(response, path);
            assert.equal(response.body, null);
        }
        check(render(path, {method: 'POST', body: 'fixture'}));
        check(render(path + '?event=42'));
    }
    for (const path of ['/join/admin', '/join/maker/auth/google', '/invite/market/private', '/join/maker?signature=fixture']) {
        check(render(path));
    }
});

test('wrong hosts, unlisted pages, private links and callback requests stop at the edge', () => {
    for (const host of ['http://makerandbasket.com', 'https://makerandbasket.com:8043', 'https://www.makerandbasket.com', primary]) {
        check(handle(new Request(host + '/shop'), mark));
    }
    for (const path of ['/account', '/checkout', '/cart', '/maker/1', '/organizer/setup', '/up', '/webhooks/stripe',
        '/account/auth/google/callback?code=example', '/shop?test=1', '/?signature=example', '/makers/alex?utm_source=example',
        '/watch/clips?test=1', '/watch/live/abc/player', '/watch/0', '/watch/01', '/products/item%2Fprivate', '/products/' + 'a'.repeat(151)]) {
        check(render(path));
    }
    for (const method of ['POST', 'PUT', 'DELETE', 'PATCH', 'OPTIONS']) {
        check(render('/shop', {method}));
    }
    for (const headers of [{Authorization:'fixture'}, {'content-length':'4'}, {'transfer-encoding':'chunked'}, {host:'www.makerandbasket.com'}]) {
        check(render('/shop', {headers}));
    }
    check(handle({method:'GET',url:alias + '/shop',headers:new Headers(),body:'fixture'}, mark));
});

test('the recovery page offers only fixed public links and never echoes the request', async () => {
    const headers = {accept:'text/html'};
    const response = render('/account?return_to=example', {headers});
    check(response);
    const page = await response.text();
    assert.ok(page.includes(mark));
    assert.doesNotMatch(page, /example|return_to|<script|<form|<iframe/);
    assert.deepEqual([...page.matchAll(/<a href="([^"]+)"/g)].map(m => m[1]), [primary+'/shop', primary+'/markets']);
    for (const request of [render('/checkout'), render('/checkout', {headers,method:'HEAD'}), render('/shop', {headers,method:'POST'})]) {
        check(request);
        assert.equal(request.body, null);
    }
});

test('the plain account address offers a manual link to primary sign-in', async () => {
    const headers = {accept:'text/html'};
    const response = render('/account', {headers});
    check(response);
    const page = await response.text();
    assert.match(page, /Sign in to Markets &amp; Makers/);
    assert.deepEqual([...page.matchAll(/<a href="([^"]+)"/g)].map(m => m[1]), [primary+'/account', primary+'/shop']);
    assert.doesNotMatch(page, /<script|<form|<iframe/);
    const excluded = render('/account?return_to=example', {headers});
    check(excluded);
    assert.doesNotMatch(await excluded.text(), /href="[^"]*\/account|return_to|example/);
});

test('acceptance script checks the public contract without contacting a provider', async t => {
    const primaryPaths = [];
    t.mock.method(globalThis, 'fetch', async (url, options) => {
        assert.equal(options.redirect, 'manual');
        assert.ok(['GET', 'HEAD'].includes(options.method ?? 'GET'));
        if (url.startsWith(primary + '/')) {
            primaryPaths.push(url);
            return new Response('Markets &amp; Makers');
        }
        assert.ok(url.startsWith(alias + '/'));
        return handle(new Request(url, options), mark);
    });
    await import('./verify-live.mjs');
    for (const path of ['/join/maker', '/join/organizer', '/invite/market', '/watch/clips']) {
        assert.ok(primaryPaths.includes(primary + path));
    }
});

test('switching back reverses the public route and restores the basket recovery page', async () => {
    const config = JSON.parse(readFileSync(new URL('./wrangler.basket.jsonc', import.meta.url), 'utf8'));
    assert.deepEqual(config.routes, [{pattern:'marketsandmakers.com/*', zone_name:'marketsandmakers.com'}]);
    assert.equal(config.vars.PROFILE, 'basket');
    const basket = readFileSync(new URL('../../public/images/marketplace/basket/basket.svg', import.meta.url), 'utf8');
    const reverse = url => handle(new Request(url, {headers:{accept:'text/html'}}), basket, config.vars.PROFILE);
    for (const path of ['/shop','/markets/spring-fair','/join/maker','/invite/market']) {
        const response = reverse(primary + path);
        assert.equal(response.status, 302);
        assert.equal(response.headers.get('location'), alias + path + '#');
        check(reverse(alias + path));
    }
    check(reverse(primary + '/account?signature=example'));
    check(reverse(primary + '/checkout'));
    const page = await reverse(primary + '/account').text();
    assert.ok(page.includes(basket));
    assert.match(page, /Sign in to Maker &amp; Basket/);
    assert.ok(page.includes(alias + '/account'));
    assert.throws(() => handle(new Request(primary), basket, 'unknown'));
});
