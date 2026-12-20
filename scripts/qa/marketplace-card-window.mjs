// Build assets, then run NativeMarketplaceTest with MARKETPLACE_CONSOLE_FIXTURES=1.
// Browser-only checks. All requests are intercepted, including the offline card form below.
import { chromium, webkit } from '@playwright/test';
import assert from 'node:assert/strict';
import { readFileSync, statSync } from 'node:fs';
import { resolve, sep } from 'node:path';

const origin = 'https://marketsandmakers.test';
const directory = 'storage/framework/testing/marketplace-console/';
const html = name => readFileSync(directory + 'card-' + name + '.html', 'utf8');
const entry = html('entry');
const checkout = entry.match(/id="mm-refresh" action="([^"]+)\/refresh"/)?.[1];
assert.equal(new URL(checkout).origin, origin);
assert.match(new URL(checkout).pathname, /^\/checkout\/[\da-f-]{36}$/);
const offlineCard = `
window.Stripe = key => {
    if (!key.startsWith('pk_test_')) throw Error('Expected synthetic test configuration.');
    let ready;
    const elements = {
        create: type => ({
            on(event, callback) { if (event === 'ready') ready = callback; },
            mount(selector) {
                if (type !== 'payment') throw Error('Expected a payment element.');
                const field = document.createElement('input');
                field.readOnly = true;
                field.value = 'Offline test card';
                field.style.cssText = 'min-height:46px;width:100%;box-sizing:border-box';
                document.querySelector(selector).append(field);
                window.showTestCard = ready;
            }
        })
    };
    let declined = false;
    return {
        elements: options => {
            if (!options.clientSecret.startsWith('pi_order_secret_')) throw Error('Expected the checkout fixture.');
            return elements;
        },
        async confirmPayment(options) {
            if (options.elements !== elements || options.confirmParams.return_url !== location.href ||
                options.confirmParams.payment_method_data.billing_details.email !== 'buyer@example.test') {
                window.invalidCardOptions = true;
            }
            if (!declined) {
                declined = true;
                return { error: { type: 'card_error', message: 'Offline decline' } };
            }
            return { paymentIntent: { status: 'requires_capture' } };
        }
    };
};`;

async function check(engine, browser, width) {
    const context = await browser.newContext({
        // WebKit drops even intercepted documents when its offline flag is set.
        viewport: { width, height: width === 320 ? 568 : 844 }, serviceWorkers: 'block', offline: engine === 'chromium',
        isMobile: width < 600, hasTouch: width < 600,
    });
    await context.routeWebSocket('**/*', socket => socket.close());
    const page = await context.newPage();
    page.setDefaultTimeout(5000);
    await page.clock.install();
    const errors = [], posts = [];
    page.on('pageerror', error => errors.push(error.message));
    let screen = 'entry';
    let cardUnavailable = false;
    await context.route('**/*', async route => {
        const request = route.request();
        const url = new URL(request.url());
        if (url.href === 'https://js.stripe.com/clover/stripe.js') {
            if (cardUnavailable) return route.abort();
            return route.fulfill({ contentType: 'application/javascript', body: offlineCard });
        }
        if (url.origin !== origin) return route.abort();
        if (request.method() === 'POST') {
            const params = new URLSearchParams(request.postData());
            posts.push({ url: url.href, params });
            return route.fulfill({ status: 204 });
        }
        if (request.method() !== 'GET') return route.abort();

        if (url.pathname === new URL(checkout).pathname) {
            return route.fulfill({ contentType: 'text/html; charset=utf-8', body: html(screen) });
        }
        const path = resolve('public/.' + url.pathname);
        if (!path.startsWith(resolve('public') + sep) || !statSync(path, { throwIfNoEntry: false })?.isFile()) {
            if (url.pathname.startsWith('/build/')) errors.push(url.pathname);
            return route.abort();
        }
        return route.fulfill({ path });
    });

    const receipt = page.locator('.mm-receipt');
    const button = name => receipt.getByRole('button', { name });
    const nextPost = async (action, click) => {
        const before = posts.length;
        const sent = page.waitForResponse(response => response.request().method() === 'POST');
        await click();
        await sent;
        assert.equal(posts.length, before + 1);
        const { url, params } = posts.at(-1);
        assert.equal(url, checkout + (action ? '/cancel' : '/refresh'));
        assert(params.has('_token'));
        assert.equal(params.get('action'), action);
        if (action) assert.equal(params.get('revision'), '0');
        return params;
    };
    const capture = async name => {
        await page.evaluate(() => document.fonts.ready);
        const layout = await receipt.evaluate(el => ({
            overflow: document.documentElement.scrollWidth > window.innerWidth,
            oversized: el.getBoundingClientRect().width > 580,
            small: Array.from(el.querySelectorAll('button,.button,select,input:not([type="hidden"])'))
                .filter(control => control.offsetHeight > 0 && control.offsetHeight < 44).map(control => control.outerHTML.slice(0, 42)),
            totals: Array.from(el.querySelectorAll('.charge span:last-child'), span => span.textContent.trim()),
        }));
        assert.deepEqual(layout, {
            overflow: false, oversized: false, small: [],
            totals: name === 'preview' ? ['$6.00', '$3.92', '$59.92'] : ['$12.00', '$6.44', '$98.44'],
        }, name + ' ' + engine + ' ' + width + ' ' + JSON.stringify(layout));
        await page.screenshot({ fullPage: true, path: directory + 'card-' + name + '-' + width + '-' + engine + '.png' });
    };

    await page.goto(checkout);
    const pay = button(/Place order/);
    assert(await pay.isDisabled());
    await page.evaluate(() => window.showTestCard());
    assert(await pay.isEnabled());
    const payClock = page.locator('#mm-pay-clock');
    const limit = await payClock.innerText();
    assert.match(limit, /^(15:00|14:59)$/);
    await page.clock.fastForward(2000);
    assert.notEqual(await payClock.innerText(), limit);
    await capture('entry');
    await page.getByLabel('Receipt email').fill('buyer@example.test');
    await pay.click();
    assert.equal(await page.locator('#mm-card-error').innerText(), 'Offline decline');
    assert(await pay.isEnabled());
    assert.equal(posts.length, 0);
    await nextPost(null, () => pay.click());
    assert(!await page.evaluate(() => window.invalidCardOptions));

    screen = 'hold';
    await page.goto(checkout);
    const timer = page.locator('#card-countdown');
    const initial = await timer.innerText();
    await page.clock.fastForward(2000);
    assert.notEqual(await timer.innerText(), initial);
    await capture('hold');
    const review = async () => {
        const vase = page.getByLabel(/Cancel quantity for Juniper vase/);
        const mug = page.getByLabel(/Cancel quantity for Native ceramic mug/);
        assert.equal(await mug.inputValue(), '0');
        await vase.selectOption('1');
        const params = await nextPost('preview', () => button('Review changes').click());
        assert.equal(params.get(await mug.getAttribute('name')), '0');
        assert.equal(params.get(await vase.getAttribute('name')), '1');
        screen = 'preview';
        await page.goto(checkout);
        await button('Confirm cancellation').waitFor();
        assert.equal(await receipt.locator('.card-line').count(), 1);
        assert.match(await receipt.locator('.card-line').innerText(), /Native ceramic mug/);
        assert.match(await receipt.innerText(), /Canceling\s+1 × Juniper vase/);
    };
    await review();
    await capture('preview');
    await nextPost('discard', () => button('Keep current order').click());
    screen = 'hold';
    await page.goto(checkout);
    await button('Review changes').waitFor();
    assert.equal(posts.length, 3);
    await review();
    const change = await receipt.locator('[name="change"]').inputValue();
    assert.match(change, /^[\da-f-]{36}$/);
    const confirmed = await nextPost('confirm', () => button('Confirm cancellation').click());
    assert.equal(confirmed.get('change'), change);
    assert(![...confirmed.keys()].some(key => key.startsWith('remove[')));

    screen = 'hold';
    await page.goto(checkout);
    page.once('dialog', dialog => dialog.dismiss());
    await button('Cancel entire order').click();
    assert.equal(posts.length, 5);
    page.once('dialog', dialog => dialog.accept());
    await nextPost('all', () => button('Cancel entire order').click());
    await page.goto(checkout);
    await nextPost(null, () => page.clock.fastForward(1801_000));

    screen = 'entry';
    await page.goto(checkout);
    await page.evaluate(() => window.showTestCard());
    await nextPost(null, () => page.clock.fastForward(901_000));
    assert(await pay.isDisabled());
    assert.equal(await payClock.innerText(), '0:00');
    await page.evaluate(() => window.showTestCard());
    assert(await pay.isDisabled());

    cardUnavailable = true;
    await page.goto(checkout);
    assert(await pay.isHidden());
    assert.match(await page.locator('#mm-card-error').innerText(), /Card form unavailable/);
    cardUnavailable = false;
    await page.getByRole('link', { name: 'Reload card form' }).click();
    await page.waitForFunction(() => typeof window.showTestCard === 'function');
    await page.evaluate(() => window.showTestCard());
    assert(await pay.isEnabled());
    await nextPost(null, () => page.goto(checkout + '?returned=1', { waitUntil: 'commit' }));
    assert.equal(page.url(), checkout);
    assert.deepEqual(errors, []);
    await context.close();
}

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [320, 390, 1280]) {
            await check(engine.name(), browser, width);
            console.log(engine.name(), width, 'passed offline checkout, hold and cancellation preview');
        }
    } finally {
        await browser.close();
    }
}
