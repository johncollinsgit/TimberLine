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
const studio = html('studio').match(/id="mm-refresh" action="([^"]+)\/refresh"/)?.[1];
assert.equal(new URL(studio).origin, origin);
assert.equal(new URL(checkout).origin, origin);
assert.match(new URL(checkout).pathname, /^\/checkout\/[\da-f-]{36}$/);
const offlineCard = `
window.Stripe = key => {
    if (!key.startsWith('pk_test_')) throw Error('Expected synthetic test configuration.');
    let ready, loaderror;
    const handlers = {};
    window.walletTest = {handlers, submits: 0, failures: 0, confirmations: 0};
    const state = window.walletTest;
    const express = options => ({
        on(event, callback) { handlers[event] = callback; },
        mount(selector) {
            state.options = options;
            const kind = window.testWallet;
            if (kind === 'unavailable') return handlers.loaderror();
            if (kind) {
                const button = document.createElement('button');
                button.type = 'button';
                button.style.cssText = 'width:100%;height:48px';
                button.textContent = 'Test ' + kind;
                button.onclick = () => handlers.click({
                    resolve() {state.open = true;},
                    reject() {state.rejected = true;}
                });
                document.querySelector(selector).append(button);
            }
            handlers.ready({availablePaymentMethods: kind ? {[kind]: true} : undefined});
        }
    });
    state.confirm = () => handlers.confirm({
        expressPaymentType: window.testWallet,
        billingDetails: {email: 'buyer@example.test'},
        paymentFailed() { state.failures++; }
    });
    const elements = {
        async submit() { state.submits++; return {}; },
        create: (type, options) => type === 'expressCheckout' ? express(options) : ({
            on(event, callback) {
                if (event === 'ready') ready = callback;
                if (event === 'loaderror') loaderror = callback;
            },
            mount(selector) {
                if (type !== 'payment') throw Error('Expected a payment element.');
                if (options.layout?.defaultCollapsed !== false || options.wallets?.link !== 'never') throw Error('Open the card fields without Link.');
                if (state.saved && window.testSavedError) return loaderror();
                // Approximate the space the provider needs without collecting any card data.
                const grid = document.createElement('div');
                grid.style.cssText = 'display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;font-family:system-ui,sans-serif';
                for (const [label, wide] of [['Card number', true], ['Expiration date'], ['Security code'], ['Billing ZIP code', true]]) {
                    const field = document.createElement('input');
                    field.readOnly = true;
                    field.placeholder = label;
                    field.setAttribute('aria-label', label);
                    field.style.cssText = 'min-height:52px;width:100%;box-sizing:border-box;font-size:16px;border:1px solid #b6c5bb;border-radius:8px;background:white';
                    if (wide) field.style.gridColumn = '1/-1';
                    grid.append(field);
                }
                const target = document.querySelector(selector);
                if (state.saved) {
                    const saved = document.createElement('div');
                    saved.dataset.offlineSaved = '';
                    saved.style.cssText = 'display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:12px';
                    saved.innerHTML = '<button type="button">Visa ending in 4242</button><button type="button">Remove</button><button type="button">Use another card</button>';
                    for (const b of saved.children) b.style.cssText = 'border-radius:9px;border:1px solid #ccc;background:#fff;color:#284634;font-size:14px;min-height:44px;padding:8px 12px';
                    const opt = document.createElement('label');
                    opt.style.cssText = 'display:flex;flex-direction:row;justify-content:flex-start;gap:9px;align-items:center;min-height:44px;font-size:14px;grid-column:1/-1';
                    opt.innerHTML = '<input type="checkbox" style="width:20px;height:20px;min-height:0">Save for next time';
                    grid.append(opt);
                    const chooseSaved = active => {
                        grid.style.display = active ? 'none' : 'grid';
                        saved.children[0].setAttribute('aria-pressed', String(active));
                        saved.children[0].style.background = active ? '#ebf1ec' : '#fff';
                        saved.children[2].hidden = !active;
                    };
                    chooseSaved(true);
                    saved.children[0].onclick = () => chooseSaved(true);
                    saved.children[1].onclick = () => { chooseSaved(false); saved.remove(); };
                    saved.children[2].onclick = () => chooseSaved(false);
                    target.append(saved);
                }
                target.append(grid);
                window.showTestCard = ready;
            }
        })
    };
    let declined = false;
    return {
        elements: options => {
            if (!options.clientSecret.startsWith('pi_order_secret_')) throw Error('Expected the checkout fixture.');
            state.saved = options.customerSessionClientSecret?.startsWith('cuss_fixture_secret_');
            state.intent = options.clientSecret.split('_secret_')[0];
            return elements;
        },
        async confirmPayment(options) {
            state.confirmations++;
            const expectedEmail = document.getElementById('mm-email').readOnly ? 'invited@example.test' : 'buyer@example.test';
            if (options.elements !== elements || options.confirmParams.return_url !== location.origin + location.pathname + location.search ||
                options.confirmParams.payment_method_data.billing_details.email !== expectedEmail) {
                window.invalidCardOptions = true;
            }
            if (state.holdConfirmation) {
                return new Promise(resolve => {
                    state.finishConfirmation = (result = {paymentIntent: {status: 'requires_capture'}}) => resolve(result);
                });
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
    let resumeStatus = 200;
    let resumeLogin = false;
    let accountSwitch = null;
    const returnedUrl = html('reauthenticated').match(/id="mm-refresh" action="([^"]+)\/refresh"/)[1];
    const oneTimeUrl = html('one-time-reauthenticated').match(/id="mm-refresh" action="([^"]+)\/refresh\?payment=one-time"/)[1];
    const resumePath = () => screen === 'one-time-return' ? oneTimeUrl : returnedUrl;
    const resumeSuffix = () => screen === 'one-time-return' ? '?payment=one-time' : '';
    const bankReturn = () => resumePath() + resumeSuffix() + (resumeSuffix() ? '&' : '?') + 'returned=1';
    const resumeRequests = [];
    const bagUrl = origin + '/cart';
    const bagLogin = origin + '/account?role=customer&return_to=bag';
    const continuation = html('sign-in').match(/name="return_to" value="(checkout-[a-f0-9]{24})"/)[1];
    const checkoutLogin = origin + '/account?role=customer&return_to=' + continuation;
    let cardUnavailable = false, savedElementUnavailable = false, testWallet, pilotChecks = 0, approvePilot = true;
    await context.route('**/*', async route => {
        const request = route.request();
        const url = new URL(request.url());
        if (url.href === 'https://js.stripe.com/clover/stripe.js') {
            if (cardUnavailable) return route.abort();
            return route.fulfill({contentType:'application/javascript', body:`window.testWallet = ${JSON.stringify(testWallet)}; window.testSavedError = ${savedElementUnavailable};` + offlineCard});
        }
        if (url.origin !== origin) return route.abort();
        // Intercepted POSTs cannot follow normal redirects in these offline browser runs.
        const navigate = destination => route.fulfill({
            contentType:'text/html', body:'<script>location.replace('+JSON.stringify(destination)+')</script>',
        });
        if (accountSwitch && request.isNavigationRequest()) {
            if (url.pathname === '/account/logout' && request.method() === 'POST') {
                assert.equal(new URLSearchParams(request.postData()).get('return_to'),'bag');
                assert.equal(accountSwitch,'wrong');
                accountSwitch = 'signed-out';
                return navigate(bagLogin);
            }
            if (url.href === bagLogin) {
                return route.fulfill({contentType:'text/html',body:html('bag-sign-in')});
            }
            if (url.pathname === '/account/password' && request.method() === 'POST') {
                assert.equal(new URLSearchParams(request.postData()).get('return_to'),'bag');
                assert.equal(accountSwitch,'signed-out');
                accountSwitch = 'original';
                return navigate(bagUrl);
            }
            if (url.href === bagUrl) {
                return route.fulfill({contentType:'text/html',body:html(accountSwitch === 'wrong' ? 'wrong-account-bag' : 'original-account-bag')});
            }
        }
        if (resumeLogin && request.method() === 'POST') {
            if (url.pathname === '/account/password') {
                resumeRequests.push('sign in');
                assert.match(new URLSearchParams(request.postData()).get('return_to'), /^checkout-[a-f0-9]{24}$/);
                return navigate(bankReturn());
            }
            if (url.href === resumePath() + '/refresh' + resumeSuffix()) {
                resumeRequests.push('refresh');
                return navigate(resumePath() + resumeSuffix());
            }
        }
        if (url.pathname.endsWith('/check-access') && request.method() === 'POST') {
            assert(request.headers()['x-csrf-token']);
            pilotChecks++;
            return route.fulfill({json: {approved: approvePilot}});
        }
        if (request.method() === 'POST') {
            const params = new URLSearchParams(request.postData());
            posts.push({ url: url.href, params });
            return route.fulfill({ status: 204 });
        }
        if (request.method() !== 'GET') return route.abort();
        if (screen === 'saved' && resumeLogin && request.isNavigationRequest()) {
            if (url.href === returnedUrl && resumeStatus === 401) return navigate(checkoutLogin);
            if (url.href === checkoutLogin) return route.fulfill({contentType:'text/html',body:html('sign-in')});
        }
        if (screen === 'saved' && url.href === savedUrl && request.headers().accept === 'application/json') {
            return route.fulfill({status:resumeStatus,json:resumeStatus === 200 ? {finished:false,card_state:'card_ready'} : {}});
        }
        if (screen === 'saved' && resumeLogin && url.href === savedUrl && request.isNavigationRequest()) {
            return route.fulfill({contentType:'text/html',body:html('sign-in')});
        }
        if (resumeLogin && url.href === bankReturn()) {
            return route.fulfill({contentType:'text/html',body:html(screen === 'one-time-return' ? 'one-time-reauthenticated' : 'reauthenticated')});
        }
        const returned = screen !== 'one-time-return' || resumeStatus === 200;
        if (resumeLogin && returned && url.href === resumePath() + resumeSuffix()) {
            if (request.headers().accept === 'application/json') {
                return route.fulfill({json:{finished:false,card_state:'card_ready'}});
            }
            return route.fulfill({contentType:'text/html',body:html(screen === 'one-time-return' ? 'one-time-signed-back-in' : 'signed-back-in')});
        }
        if (screen === 'one-time-return' && url.pathname === new URL(oneTimeUrl).pathname) {
            if (request.headers().accept === 'application/json') {
                return route.fulfill({status:resumeStatus,json:resumeStatus === 200 ? {finished:false,card_state:'card_ready'} : {}});
            }
            if (resumeLogin && url.search === '?payment=one-time') {
                return route.fulfill({contentType:'text/html',body:html('one-time-sign-in')});
            }
            return route.fulfill({contentType:'text/html',body:html('one-time-before-sign-in')});
        }
        if (screen === 'saved' && url.pathname === '/cart') {
            return route.fulfill({contentType:'text/html',body:html('signed-out-bag')});
        }
        if (screen === 'saved' && url.href === savedUrl+'?payment=one-time') {
            return route.fulfill({contentType:'text/html',body:html('one-time')});
        }

        if (url.pathname === new URL(checkout).pathname || url.href === studio || (screen === 'saved' && url.href === savedUrl)) {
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
            oversized: (el.querySelector('.card-body') || el).getBoundingClientRect().width > (el.querySelector('#mm-card') ? 1056 : 580),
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
    const toggle = page.locator('#mm-summary');
    const reviewSummary = page.locator('#mm-review');
    if (width >= 820) {
        assert(await toggle.isHidden());
        const payment = await page.locator('#mm-card').boundingBox();
        const summary = await reviewSummary.boundingBox();
        assert(payment.x + payment.width <= summary.x, 'Order summary belongs beside the form');
    } else {
        assert(await reviewSummary.isHidden());
        assert.match(await toggle.innerText(), /\$98\.44/);
        await toggle.click();
        assert.equal(await toggle.getAttribute('aria-expanded'), 'true');
        const payment = await page.locator('#mm-card').boundingBox();
        const summary = await reviewSummary.boundingBox();
        assert(summary.y + summary.height <= payment.y, 'Review total before payment on mobile');
        await capture('expanded');
        await toggle.click();
        assert(await reviewSummary.isHidden());
        assert(await pay.isEnabled());
    }
    assert.equal(await page.locator('.card-qty').count(), 2);
    assert.equal(await page.locator('#mm-card input:not([type="hidden"]):not(#mm-email):not([readonly])').count(), 0);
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
    // Wallet visibility, cancellation, recovery, and the exact same server-side pilot gate.
    assert(await page.locator('#mm-express').isHidden());
    testWallet = 'unavailable';
    await page.goto(checkout);
    await page.evaluate(() => window.showTestCard());
    assert(await pay.isEnabled());
    assert(await page.locator('#mm-express').isHidden());
    for (const method of ['applePay', 'googlePay']) {
        testWallet = method;
        screen = method === 'applePay' ? 'studio' : 'entry';
        const url = screen === 'studio' ? studio : checkout;
        await page.goto(url);
        await page.evaluate(() => window.showTestCard());
        const wallet = page.getByRole('button', { name: 'Test ' + method });
        assert(await wallet.isVisible());
        const walletOptions = await page.evaluate(() => window.walletTest.options);
        assert.equal(walletOptions.emailRequired, screen !== 'studio');
        assert.equal(walletOptions.paymentMethods[method], 'auto');
        assert.equal(walletOptions.paymentMethods.link, 'never');
        assert.deepEqual(walletOptions.layout, {maxColumns:2, maxRows:2, overflow:'auto'});
        assert((await wallet.boundingBox()).height >= 44);
        const before = posts.length;
        await wallet.click();
        assert(await pay.isDisabled());
        await page.evaluate(() => window.walletTest.handlers.cancel());
        assert(await pay.isEnabled());
        assert.equal(posts.length, before);
        await wallet.click();
        await page.evaluate(() => window.walletTest.confirm());
        await page.waitForFunction(() => window.walletTest.failures === 1);
        assert.equal(await page.locator('#mm-card-error').innerText(), 'Offline decline');
        assert(await pay.isEnabled());
        assert.equal(posts.length, before);
        await wallet.click();
        const done = page.waitForResponse(response => response.url() === url + '/refresh');
        await page.evaluate(() => { window.walletTest.confirm(); window.walletTest.confirm(); });
        await done;
        assert.equal(posts.length, before + 1);
        assert.equal(await page.evaluate(() => window.walletTest.confirmations), 2);
        assert.equal(await page.evaluate(() => window.walletTest.submits), 2);
        assert(!await page.evaluate(() => window.invalidCardOptions));
    }
    assert.equal(pilotChecks, 2);
    testWallet = 'applePay';
    screen = 'studio';
    approvePilot = false;
    await page.goto(studio);
    await page.evaluate(() => window.showTestCard());
    await page.getByRole('button', {name: 'Test applePay'}).click();
    await page.evaluate(() => window.walletTest.confirm());
    await page.waitForFunction(() => window.walletTest.failures === 1);
    assert.equal(await page.evaluate(() => window.walletTest.confirmations), 0);
    assert.equal(pilotChecks, 3);
    assert(await pay.isEnabled());
    // Provider controls below are an offline stand-in. The application must never
    // collect card data, remove a method itself or purchase just because it was selected.
    testWallet = null;
    approvePilot = true;
    const savedUrl = html('saved').match(/id="mm-refresh" action="([^"]+)\/refresh"/)[1];
    const savedPosts = posts.length;
    screen = 'studio';
    await page.goto(studio);
    await page.evaluate(() => window.showTestCard());
    assert.equal(await page.locator('[data-offline-saved]').count(), 0);
    await page.screenshot({fullPage:true,path:directory+'card-before-'+width+'-'+engine+'.png'});
    screen = 'saved';
    await page.goto(savedUrl);
    await page.evaluate(() => window.showTestCard());
    const restoreCheckout = () => page.evaluate(() => {
        window.dispatchEvent(new PageTransitionEvent('pagehide',{persisted:true}));
        window.dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true}));
    });
    const resume = page.locator('#mm-resume');
    resumeStatus = 503;
    await restoreCheckout();
    const retry = resume.getByRole('button',{name:'Try again'});
    await retry.waitFor();
    assert.ok(await page.locator('#mm-email').isHidden());
    assert.ok(await page.locator('[data-offline-saved]').isHidden());
    assert.ok(await page.locator('.card-body').evaluate(el=>el.inert));
    assert.ok(await pay.isHidden());
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
    assert.ok((await retry.boundingBox()).height>=44);
    assert.equal(await resume.getByRole('link',{name:'Back to bag'}).getAttribute('href'),origin+'/cart');
    if (engine==='chromium' && process.env.RESUME_OUTPUT) {
        await page.evaluate(async()=>{
            await document.fonts.ready;
            const art = new Image();
            art.src = '/images/marketplace/welcome/blue-ridge.webp';
            await art.decode();
        });
        await page.screenshot({path:process.env.RESUME_OUTPUT+'-'+width+'.png',animations:'disabled'});
    }
    resumeStatus = 200;
    await retry.click();
    await page.locator('[data-offline-saved]').waitFor();
    assert.ok(await resume.isHidden());
    assert.equal(await page.evaluate(()=>window.walletTest.confirmations),0);
    assert.equal(posts.length,savedPosts);
    assert.equal(pilotChecks,3);
    // Simulate switching apps without unloading the page.
    await page.evaluate(() => {
        Object.defineProperty(document, 'hidden', {configurable:true, value:true});
        document.dispatchEvent(new Event('visibilitychange'));
    });
    assert.ok(await page.locator('.card-body').isHidden());
    await page.evaluate(() => {
        delete document.hidden;
        document.dispatchEvent(new Event('visibilitychange'));
    });
    await page.locator('[data-offline-saved]').waitFor();
    assert.equal(await page.evaluate(()=>window.walletTest.confirmations),0);
    assert.equal(pilotChecks,3);
    const save = page.getByLabel('Save for next time');
    const remove = page.getByRole('button', {name:'Remove'});
    const other = page.getByRole('button', {name:'Use another card'});
    assert.equal(await page.locator('[data-offline-saved]').count(), 1);
    assert.equal(await page.locator('#mm-email').inputValue(), 'invited@example.test');
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
    await page.screenshot({fullPage:true,path:directory+'card-returning-'+width+'-'+engine+'.png'});
    assert(await save.isHidden());
    await other.click();
    assert(await save.isVisible());
    assert.equal(await save.isChecked(), false);
    await save.check();
    assert.equal(await save.isChecked(), true);
    await save.uncheck();
    await page.getByRole('button', {name:'Visa ending in 4242'}).click();
    assert(await save.isHidden());
    await remove.click();
    assert.equal(await remove.count(), 0);
    assert.equal(await save.isChecked(), false);
    assert.equal(await page.evaluate(() => window.walletTest.confirmations), 0);
    assert.equal(posts.length, savedPosts);
    assert.equal(pilotChecks, 3);
    await page.screenshot({fullPage:true,path:directory+'card-opt-in-'+width+'-'+engine+'.png'});
    await save.check();
    await pay.click();
    await page.getByText('Offline decline').waitFor();
    assert.equal(await save.isChecked(), true);
    assert.equal(posts.length, savedPosts);
    assert.equal(pilotChecks, 4);
    await Promise.all([page.waitForResponse(response => response.url() === savedUrl + '/refresh'), pay.click()]);
    assert.equal(posts.length, savedPosts+1);
    assert.equal(pilotChecks, 5);
    assert(!await page.evaluate(() => window.invalidCardOptions));
    await page.goto(savedUrl);
    await page.evaluate(() => window.showTestCard());
    resumeStatus = 401;
    await restoreCheckout();
    const signIn = resume.getByRole('link',{name:'Sign in to continue'});
    await signIn.waitFor();
    assert.equal(new URL(await signIn.getAttribute('href'), savedUrl).href, savedUrl);
    assert.ok((await signIn.boundingBox()).height>=44);
    assert.ok(await resume.getByText('You’re signed out').isVisible());
    assert.ok(await page.locator('.card-body').evaluate(el=>el.hidden && el.inert));
    assert.ok(await pay.isHidden());
    assert.equal(await page.evaluate(()=>window.walletTest.confirmations),0);
    if (engine==='chromium' && process.env.CHECKOUT_SIGN_IN_OUTPUT) {
        await page.evaluate(()=>document.fonts.ready);
        await page.screenshot({path:process.env.CHECKOUT_SIGN_IN_OUTPUT+'-prompt-'+width+'.png',animations:'disabled'});
    }
    resumeLogin = true;
    await page.goto(bagUrl);
    const bagContinue = page.getByRole('link',{name:'Sign in to continue',exact:true});
    assert.equal(await bagContinue.getAttribute('href'),returnedUrl);
    assert.ok((await bagContinue.boundingBox()).height>=44);
    assert.equal(await page.getByText('$12.84',{exact:true}).count(),0);
    if (engine==='chromium' && process.env.CHECKOUT_SIGN_IN_OUTPUT) {
        await page.evaluate(()=>document.fonts.ready);
        await page.screenshot({path:process.env.CHECKOUT_SIGN_IN_OUTPUT+'-bag-entry-'+width+'.png',fullPage:true,animations:'disabled'});
    }
    await bagContinue.click();
    await page.waitForURL(checkoutLogin);
    await page.getByText('Sign in to continue your checkout.',{exact:true}).waitFor();
    assert.ok(await page.locator('input[name=return_to]').first().inputValue().then(value=>/^checkout-[a-f0-9]{24}$/.test(value)));
    assert.equal(await page.locator('#mm-email').count(),0);
    if (engine==='chromium' && process.env.CHECKOUT_SIGN_IN_OUTPUT) {
        await page.evaluate(()=>document.fonts.ready);
        await page.screenshot({path:process.env.CHECKOUT_SIGN_IN_OUTPUT+'-form-'+width+'.png',animations:'disabled'});
    }
    const signInForm = page.locator('form[action$="/account/password"]');
    await signInForm.locator('[name=email]').fill('invited@example.test');
    await signInForm.locator('[name=password]').fill('checkout-test-only');
    resumeStatus = 200;
    await signInForm.getByRole('button',{name:'Sign in',exact:true}).click();
    await page.waitForURL(returnedUrl);
    await page.waitForFunction(() => typeof window.showTestCard === 'function');
    await page.evaluate(() => window.showTestCard());
    await page.locator('[data-offline-saved]').waitFor();
    assert.ok(await page.getByRole('button',{name:'Place order · $12.84'}).isEnabled());
    assert.equal(await page.evaluate(()=>window.walletTest.confirmations),0);
    assert.deepEqual(resumeRequests,['sign in','refresh']);
    if (engine==='chromium' && process.env.CHECKOUT_SIGN_IN_OUTPUT) {
        await page.evaluate(()=>document.fonts.ready);
        await page.screenshot({path:process.env.CHECKOUT_SIGN_IN_OUTPUT+'-restored-'+width+'.png',animations:'disabled'});
    }
    resumeLogin = false;
    // An expired or switched member must lose the old order and card controls.
    await page.goto(savedUrl);
    await page.evaluate(() => window.showTestCard());
    resumeStatus = 404;
    await restoreCheckout();
    await page.waitForURL(origin+'/cart');
    assert.equal(await page.locator('[data-offline-saved]').count(),0);
    if (engine==='chromium' && process.env.CHECKOUT_SIGN_IN_OUTPUT) {
        await page.evaluate(()=>document.fonts.ready);
        await page.screenshot({path:process.env.CHECKOUT_SIGN_IN_OUTPUT+'-bag-'+width+'.png',animations:'disabled'});
    }
    assert.equal(posts.length,savedPosts+1);
    assert.equal(pilotChecks,5);

    accountSwitch = 'wrong';
    await page.goto(bagUrl);
    const switchAccount = page.getByRole('button',{name:'Switch account',exact:true});
    await switchAccount.waitFor();
    assert.ok((await switchAccount.boundingBox()).height>=44);
    if (engine==='chromium' && process.env.CHECKOUT_SIGN_IN_OUTPUT) {
        await page.evaluate(()=>document.fonts.ready);
        await page.screenshot({path:process.env.CHECKOUT_SIGN_IN_OUTPUT+'-switch-account-'+width+'.png',fullPage:true,animations:'disabled'});
    }
    await switchAccount.click();
    await page.waitForURL(bagLogin);
    await page.getByText('Sign in to return to your bag.',{exact:true}).waitFor();
    await signInForm.locator('[name=email]').fill('invited@example.test');
    await signInForm.locator('[name=password]').fill('checkout-test-only');
    await signInForm.getByRole('button',{name:'Sign in',exact:true}).click();
    await page.waitForURL(bagUrl);
    const resumedBag = page.getByRole('link',{name:'Resume checkout',exact:true});
    await resumedBag.waitFor();
    assert.equal(await resumedBag.getAttribute('href'),returnedUrl);
    assert.equal(await page.getByText('$12.84',{exact:true}).count(),1);
    assert.equal(posts.length,savedPosts+1);
    accountSwitch = null;

    // The SDK can stay busy through a bank challenge or a dropped connection.
    // Checking the existing attempt must never confirm it again.
    resumeStatus = 200;
    await page.goto(savedUrl);
    await page.evaluate(() => { window.showTestCard(); window.walletTest.holdConfirmation = true; });
    const stalledPosts = posts.length;
    const statusButton = button('Check payment status');
    const stall = async () => {
        const before = await page.evaluate(() => window.walletTest.confirmations);
        await pay.click();
        await page.waitForFunction(count => window.walletTest.confirmations === count + 1, before);
        assert.equal(await receipt.locator('#mm-card-progress').innerText(), 'Confirming payment…');
        assert(await statusButton.isHidden());
        assert(await pay.isDisabled());
        await page.clock.fastForward(12000);
        await statusButton.waitFor();
        assert(await pay.isHidden());
        assert((await statusButton.boundingBox()).height >= 44);
        assert.equal(await receipt.locator('#mm-card-progress').innerText(), 'Still waiting for confirmation');
    };
    await stall();
    await page.evaluate(() => window.walletTest.finishConfirmation({error:{type:'card_error',message:'Late offline decline'}}));
    await page.getByText('Late offline decline').waitFor();
    assert(await pay.isVisible());
    assert(await pay.isEnabled());
    assert(await statusButton.isHidden());
    assert.equal(posts.length, stalledPosts);

    await stall();
    assert.equal(posts.length, stalledPosts);
    if (process.env.PAYMENT_WAIT_OUTPUT && [390,1440].includes(width)) {
        await page.evaluate(() => document.fonts.ready);
        await statusButton.scrollIntoViewIfNeeded();
        await page.screenshot({path:process.env.PAYMENT_WAIT_OUTPUT+'-'+width+'-'+engine+'.png',animations:'disabled'});
    }
    await Promise.all([page.waitForResponse(r => r.url() === savedUrl + '/refresh'), statusButton.click()]);
    assert.equal(posts.length, stalledPosts+1);
    await page.evaluate(async () => { window.walletTest.finishConfirmation(); await Promise.resolve(); });
    assert.equal(await page.evaluate(() => window.walletTest.confirmations), 2);
    assert.equal(posts.length, stalledPosts+1);
    assert(await pay.isHidden());
    assert(await statusButton.isHidden());

    // An open wallet sheet retains the shopper's attention until it closes.
    screen = 'entry';
    testWallet = 'applePay';
    await page.goto(checkout);
    await page.evaluate(() => window.showTestCard());
    const expiredPosts = posts.length;
    await page.getByRole('button', {name:'Test applePay'}).click();
    await page.clock.fastForward(901000);
    assert.equal(await payClock.innerText(), '0:00');
    assert.equal(posts.length, expiredPosts);
    assert(await pay.isDisabled());
    await nextPost(null, () => page.evaluate(() => window.walletTest.handlers.cancel()));
    assert.equal(await page.evaluate(() => window.walletTest.confirmations), 0);

    screen = 'saved';
    savedElementUnavailable = true;
    await page.goto(savedUrl);
    const oneTime = page.getByRole('link',{name:'Pay with a new card',exact:true});
    await oneTime.waitFor();
    const sameIntent = await page.evaluate(()=>window.walletTest.intent);
    assert.ok((await oneTime.boundingBox()).height>=44);
    assert.equal(await page.evaluate(()=>window.walletTest.confirmations),0);
    const priorPosts = posts.length;
    const priorChecks = pilotChecks;
    if (engine==='chromium' && process.env.CARD_RECOVERY_OUTPUT) {
        await page.evaluate(()=>document.fonts.ready);
        await page.screenshot({path:process.env.CARD_RECOVERY_OUTPUT+'-unavailable-'+width+'.png',animations:'disabled'});
    }
    await oneTime.click();
    await page.waitForURL(savedUrl+'?payment=one-time');
    await page.evaluate(()=>window.showTestCard());
    await page.getByRole('textbox',{name:'Card number'}).waitFor();
    assert.equal(await page.locator('[data-offline-saved]').count(),0);
    assert.equal(await page.getByLabel('Save for next time').count(),0);
    const savedAgain = page.getByRole('link',{name:'Try saved cards again'});
    assert.equal(await savedAgain.getAttribute('href'),savedUrl);
    assert.ok((await savedAgain.boundingBox()).height >= 44);
    assert.equal(await page.evaluate(()=>window.walletTest.intent),sameIntent);
    assert.equal(await page.evaluate(()=>window.walletTest.confirmations),0);
    assert.equal(await pay.innerText(),'Place order · $12.84');
    assert.ok(await page.getByRole('button',{name:'Test applePay'}).isVisible());
    assert.equal(posts.length,priorPosts);
    assert.equal(pilotChecks,priorChecks);
    if (engine==='chromium' && process.env.CARD_RECOVERY_OUTPUT) {
        await page.evaluate(()=>document.fonts.ready);
        await page.screenshot({path:process.env.CARD_RECOVERY_OUTPUT+'-one-time-'+width+'.png',animations:'disabled'});
    }

    screen = 'one-time-return';
    savedElementUnavailable = false;
    const requestedOneTime = oneTimeUrl + '?payment=one-time';
    const previousResumeRequests = resumeRequests.length;
    await page.goto(requestedOneTime);
    await page.evaluate(()=>window.showTestCard());
    const beforeIntent = await page.evaluate(()=>window.walletTest.intent);
    resumeStatus = 401;
    await restoreCheckout();
    await signIn.waitFor();
    assert.equal(new URL(await signIn.getAttribute('href'), requestedOneTime).href, requestedOneTime);
    resumeLogin = true;
    await signIn.click();
    await page.getByText('Sign in to continue your checkout.',{exact:true}).waitFor();
    resumeStatus = 200;
    await signInForm.locator('[name=email]').fill('invited@example.test');
    await signInForm.locator('[name=password]').fill('checkout-test-only');
    await signInForm.getByRole('button',{name:'Sign in',exact:true}).click();
    await page.waitForURL(requestedOneTime);
    await page.waitForFunction(() => typeof window.showTestCard === 'function');
    await page.evaluate(()=>window.showTestCard());
    await page.getByRole('textbox',{name:'Card number'}).waitFor();
    assert.equal(await page.locator('[data-offline-saved]').count(),0);
    assert.equal(await page.getByLabel('Save for next time').count(),0);
    assert.equal(await page.evaluate(()=>window.walletTest.intent),beforeIntent);
    assert.equal(await page.evaluate(()=>window.walletTest.confirmations),0);
    assert.deepEqual(resumeRequests.slice(previousResumeRequests), ['sign in','refresh']);
    assert.equal(posts.length,priorPosts);
    assert.equal(pilotChecks,priorChecks);
    assert.equal(await pay.innerText(),'Place order · $12.84');
    assert.ok(await pay.isEnabled());
    assert.ok(await page.getByRole('button',{name:'Test applePay'}).isVisible());
    if (engine==='chromium' && process.env.CARD_RECOVERY_OUTPUT) {
        await page.evaluate(()=>document.fonts.ready);
        await page.screenshot({path:process.env.CARD_RECOVERY_OUTPUT+'-signed-back-in-'+width+'.png',animations:'disabled'});
    }
    await pay.click();
    await page.getByText('Offline decline',{exact:true}).waitFor();
    assert.equal(pilotChecks,priorChecks+1);
    assert.equal(posts.length,priorPosts);
    assert(!await page.evaluate(()=>window.invalidCardOptions));
    assert.deepEqual(errors, []);
    await context.close();
}

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [320, 390, 768, 1280, 1440]) {
            await check(engine.name(), browser, width);
            console.log(engine.name(), width, 'passed offline cards, wallet eligibility, pilot checks, hold and cancellation preview');
        }
    } finally {
        await browser.close();
    }
}
