// Run ShopAgainTest with BASKET_PREVIEW_FIXTURES=1 after building Vite.
// Set BASKET_PREVIEW_OUTPUT to save screenshots. Only local fixtures and assets are served.
import {chromium, webkit} from '@playwright/test';
import assert from 'node:assert/strict';
import {mkdirSync, readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';

const assets = resolve('public');
const output = process.env.BASKET_PREVIEW_OUTPUT;
const sessionOnly = process.env.REPEAT_SESSION_ONLY === '1';
const refillOnly = process.env.REPEAT_REFILL_ONLY === '1';
if (output) mkdirSync(output, {recursive:true});
const fixtures = ['before','receipt','form','bag','event','multi','stale-before','stale','revised','closed','only','partial','shop','companion','companion-bag','gift','gift-item','gift-bag','first-refill','fallback-refill','soap'];
if (sessionOnly) fixtures.push('session-original','session-before','session-login','session-fresh');
if (refillOnly) fixtures.push('refill','refill-bag');
if (refillOnly && output && statSync('storage/framework/testing/basket-review/again-refill-before.html', {throwIfNoEntry:false})) fixtures.push('refill-before');
const html = Object.fromEntries(fixtures.map(name =>
    [name, readFileSync('storage/framework/testing/basket-review/again-' + name + '.html', 'utf8')]));
if (process.env.BASKET_GIFT_BEFORE) html['gift-before'] = readFileSync(process.env.BASKET_GIFT_BEFORE, 'utf8');
const again = new URL(html.receipt.match(/href="([^"]+\/orders\/\d+\/shop-again)"/)[1]);
const reviewUrls = Object.fromEntries(['stale','revised','closed'].map(name =>
    [name, html[name].match(/<form action="([^"]+\/shop-again\?review=[^"]+)" method="post"/)[1]]));
const sessionOriginal = html['session-original']?.match(/<form action="([^"]+\/shop-again\?review=[^"]+)" method="post"/)[1];
const sessionRecovery = new URL('?session_expired=1', again).href;
const order = again.href.slice(0, -'/shop-again'.length);
const cart = new URL('/cart', again).href;

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        const cases = [320, 390, 768, 1440].flatMap(width =>
            (refillOnly ? ['refill'] : sessionOnly ? ['session'] : ['regular','only','partial']).map(scenario => ({width,scenario})));
        for (const {width,scenario} of cases) {
            // Each width advances past the pickup deadline. Isolate its clock in a fresh context.
            const page = await browser.newPage({viewport:{width, height:844}, hasTouch:true, reducedMotion:'reduce', serviceWorkers:'block'});
            await page.clock.install();
            const errors = [];
            let state = 'before';
            let companionBag = false;
            const submissions = [];
            const signIn = new URL('/account', again);
            signIn.search = 'role=customer&return_to=again-session-'+again.pathname.split('/').at(-2);
            const moveTo = (route, url) => route.fulfill({contentType:'text/html',body:`<script>location.replace(${JSON.stringify(url)})</script>`});
            const giftAdditions = [];
            page.setDefaultTimeout(5000);
            page.on('pageerror', error => errors.push(error.message));
            await page.route('**/*', route => {
                const request = route.request();
                const url = new URL(request.url());
                if (request.isNavigationRequest()) {
                    if (request.method() === 'POST' && (url.href === again.href || url.href === sessionOriginal || Object.values(reviewUrls).includes(url.href))) {
                        submissions.push(new URLSearchParams(request.postData()));
                        if (scenario === 'session' && submissions.length === 1) return moveTo(route, signIn.href);
                        const bag = refillOnly ? html['refill-bag'] : html.bag;
                        return route.fulfill({contentType:'text/html', body:bag.replace('</body>','<p>Selection captured</p></body>')});
                    }
                    if (request.method() === 'POST' && url.href === cart + '/add' && state === 'gift') {
                        giftAdditions.push(new URLSearchParams(request.postData()));
                        return route.fulfill({contentType:'text/html', body:'<p>Gift selection captured</p>'});
                    }
                    if (scenario === 'session' && url.href === signIn.href) {
                        return route.fulfill({contentType:'text/html',body:html['session-login']});
                    }
                    if (scenario === 'session' && request.method() === 'POST' && url.pathname === '/account/password') {
                        const fields = new URLSearchParams(request.postData());
                        assert.equal(fields.get('return_to'),signIn.searchParams.get('return_to'));
                        assert.ok([...fields.keys()].every(key => !key.startsWith('items[') && key !== 'attempt'));
                        return moveTo(route, sessionRecovery);
                    }
                    if (scenario === 'session' && url.href === sessionOriginal) {
                        return route.fulfill({contentType:'text/html',body:html['session-original']});
                    }
                    if (scenario === 'session' && url.href === sessionRecovery) {
                        return route.fulfill({contentType:'text/html',body:html['session-fresh']});
                    }
                    const review = Object.keys(reviewUrls).find(name => reviewUrls[name] === url.href);
                    const name = review || (url.href === again.origin+'/makers/cedar-grove-studio?section=products' ? 'shop'
                        : url.pathname === '/products/cedar-pine-soy-candle' ? 'companion'
                        : url.pathname === '/products/apple-cider-bar-soap' ? 'soap'
                        : url.pathname === '/products/woven-coaster-set' ? 'gift-item'
                        : url.href === order ? (state === 'before' ? 'before' : 'receipt')
                        : url.href === cart ? (state === 'gift' ? 'gift-bag' : companionBag ? 'companion-bag' : 'bag') : url.href === again.href ? state : null);
                    if (!name) return route.abort();
                    return route.fulfill({contentType:'text/html', body:html[name]});
                }
                if (request.method() !== 'GET') return route.abort();
                if (['xhr','fetch'].includes(request.resourceType())) return route.fulfill({json:{}});
                const file = resolve(assets, '.' + decodeURIComponent(url.pathname));
                if (file.startsWith(assets + sep) && statSync(file, {throwIfNoEntry:false})?.isFile()) {
                    return route.fulfill({path:file, headers:{'Access-Control-Allow-Origin':'*'}});
                }
                return route.abort();
            });
            const submit = page.locator('[data-add-again]');
            const purchased = page.locator('[data-repeat-item]:not([data-repeat-companion])');
            const quantity = purchased.locator('[data-quantity]');
            const summary = async (units, dollars, disabled = units === 0) => {
                assert.equal(await page.locator('[data-units]').textContent(), units + (units === 1 ? ' item' : ' items'));
                assert.equal(await page.locator('[data-subtotal]').textContent(), dollars);
                assert.equal(await submit.isDisabled(), disabled);
            };
            const incomplete = async message => {
                assert.equal(await page.locator('[data-units]').textContent(),message);
                assert.equal(await page.locator('[data-subtotal]').textContent(),'');
                assert.ok(await submit.isDisabled());
            };
            const label = engine.name() + ' ' + width;
            const check = async name => {
                await page.evaluate(async () => {
                    await document.fonts.ready;
                    await Promise.all([...document.querySelectorAll('.repeat-product img')].map(img => img.decode()));
                });
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), label + ' ' + name + ' overflow');
                const small = await page.locator('.shop-again label:visible,.shop-again summary:visible,.shop-again .button:visible,.shop-again input[type=number]:visible,a[href$="/shop-again"]:visible')
                    .evaluateAll(els => els.filter(e => e.offsetHeight < 44 || e.offsetWidth < 44).map(e => e.textContent.trim().slice(0,55) + ' ' + e.offsetWidth + 'x' + e.offsetHeight));
                assert.deepEqual(small, [], label + ' ' + name + ' small touch targets ' + small);
                if (output && (scenario === 'session' ? engine.name() === (width < 600 ? 'webkit' : 'chromium') : engine === chromium)
                    && name !== 'multi') {
                    await page.evaluate(() => window.scrollTo({top:0, behavior:'instant'}));
                    await page.screenshot({path:resolve(output, 'again-' + name + '-' + width + '.png'), fullPage:true, animations:'disabled'});
                }
            };
            const send = async () => {
                const count = submissions.length;
                const action = await page.locator('[data-shop-again]').getAttribute('action');
                await Promise.all([page.waitForResponse(r => r.request().method() === 'POST' && r.url() === action), submit.tap()]);
                await page.getByText('Selection captured').waitFor();
                await page.waitForFunction(()=>Object.keys(sessionStorage).every(key=>!key.startsWith('marketplace:repeat-review:')));
                assert.equal(submissions.length, count + 1);
                return submissions.at(-1);
            };

            if (scenario === 'refill') {
                if (html['refill-before']) {
                    state = 'refill-before';
                    await page.goto(again.href);
                    await page.getByRole('link', {name:'View candle', exact:true}).waitFor();
                    await check('refill-before');
                }
                state = 'refill';
                await page.goto(again.href);
                const item = page.locator('[data-repeat-companion]');
                const include = item.getByRole('checkbox', {name:/Include refill/});
                assert.ok(!await include.isChecked());
                await summary(0, '$0.00');
                await check('refill');
                await include.tap();
                assert.ok(await submit.isDisabled());
                await item.getByText('Ship to me', {exact:true}).tap();
                await summary(1, '$21.60');
                assert.equal(submissions.length, 0);
                await check('refill-selected');
                const key = (await include.getAttribute('name')).replace('[include]', '');
                const selected = await send();
                assert.equal(selected.get(key+'[include]'), '1');
                assert.equal(selected.get(key+'[group]'), 'shipping');
                assert.ok([...selected.keys()].filter(k => k.startsWith('items[')).every(k => k.startsWith(key+'[')));
                assert.match(await page.locator('.cart-line').innerText(), /Cedar & pine soy candle/);
                await check('refill-bag');
                assert.deepEqual(errors, []);
                await page.close();
                console.log(label, 'explicit refill without the unavailable original passed');
                continue;
            }

            if (scenario === 'session') {
                state = 'session-before';
                await page.goto(again.href);
                await page.getByText('Page Expired',{exact:true}).waitFor();
                await check('before-session');
                await page.goto(sessionOriginal);
                const terms = page.locator('[data-agree]');
                await quantity.fill('2');
                await terms.check();
                await submit.tap();
                await page.waitForURL(signIn.href);
                await page.getByLabel('Email address').fill('shopper@example.test');
                await page.getByLabel('Password',{exact:true}).fill('repeat-fixture-password');
                await page.getByRole('button',{name:'Sign in',exact:true}).click();
                await page.waitForURL(sessionRecovery);
                await page.getByText('Choices restored. Review today’s prices and delivery.',{exact:true}).waitFor();
                await page.getByText('300 Market Street, Easley, SC',{exact:true}).waitFor();
                await summary(2, '$32.40');
                assert.equal(await terms.isChecked(),false);
                await check('after-session');
                await submit.tap();
                assert.equal(submissions.length,1);
                const acceptance = await terms.getAttribute('name');
                await terms.check();
                const sent = await send();
                assert.notEqual(sent.get('attempt'),submissions[0].get('attempt'));
                assert.equal(sent.get(acceptance),'1');
                assert.equal(submissions.length,2);
                assert.deepEqual(errors,[]);
                await page.close();
                console.log(label, 'expired review and new pickup agreement passed');
                continue;
            }

            if (scenario !== 'regular') {
                state = scenario;
                await page.goto(again.href);
                const cards = purchased;
                const first = cards.first();
                const checkbox = first.locator('[data-agree]');
                await checkbox.tap();
                if (scenario==='partial') {
                    await cards.last().getByText('Ship to me',{exact:true}).tap();
                    await quantity.last().fill('2');
                }
                const delta = await first.locator('[data-pickup-clock]').evaluate(el =>
                    Date.parse(el.querySelector('time').dateTime) - Number(el.dataset.now));
                await page.clock.fastForward(delta+1000);
                await first.locator('[data-pickup-clock][data-closed]').waitFor({state:'attached'});
                await page.waitForFunction(()=>!!document.querySelector('[data-agree]:disabled'));
                const visit = first.locator('.repeat-expired a');
                await visit.waitFor();
                assert.match(await visit.getAttribute('href'),/\/makers\/[^?]+\?section=products$/);
                assert.ok(await first.locator('[data-quantity]').isHidden());
                assert.equal(await first.locator('input:enabled').count(),0);
                assert.equal(submissions.length,0);
                const omitted = await first.locator('[data-quantity]').getAttribute('name');
                const prefix = omitted.slice(0,omitted.indexOf(']')+1);
                assert.equal(await page.locator('form[data-shop-again]').evaluate((form,prefix) =>
                    [...new FormData(form).keys()].some(key => key.startsWith(prefix)),prefix),false);
                await check('expired-after-'+scenario);
                if (scenario==='only') {
                    assert.ok(await submit.isHidden() && await submit.isDisabled());
                    assert.ok(await page.locator('[data-subtotal]').isHidden());
                    await visit.tap();
                    await page.waitForURL(again.origin+'/makers/cedar-grove-studio?section=products');
                    await page.locator('#maker-goods').getByText('Cedar & pine soy candle',{exact:true}).first().waitFor();
                    assert.equal(submissions.length,0);
                } else {
                    await summary(2,'$21.60');
                    assert.equal(await submit.innerText(),'Add remaining items');
                    const next = await quantity.last().getAttribute('name');
                    const result = await send();
                    assert.equal(result.get(next),'2');
                    assert.equal(result.get(next.replace('[quantity]','[group]')),'shipping');
                    assert.ok(![...result.keys()].some(name => name.startsWith(prefix)));
                }
                assert.deepEqual(errors,[]);
                await page.close();
                console.log(label,scenario,'expired pickup recovery passed');
                continue;
            }

            await page.goto(order);
            const link = page.getByRole('link', {name:'Shop again', exact:true});
            assert.equal(await link.count(), 0);
            await check('before');
            state = 'form';
            await page.goto(order);
            await check('receipt');
            await link.tap();
            await page.waitForURL(again.href);
            await page.locator('[data-subtotal]').getByText('$13.50').waitFor();
            await summary(1, '$13.50');
            await check('form');
            assert.equal(await quantity.getAttribute('max'), '5');
            const key = (await quantity.getAttribute('name')).replace('[quantity]', '');
            await quantity.fill('3');
            await summary(3, '$40.50');
            await quantity.fill('6');
            assert.equal(await purchased.locator('[data-available]').innerText(), 'Only 5 available here.');
            await incomplete('Check quantity');
            assert.equal(submissions.length, 0);
            await quantity.fill('');
            await incomplete('Check quantity');
            await quantity.fill('1');
            await summary(1, '$13.50');
            const shipping = await send();
            await page.goto(cart);
            assert.equal(shipping.get(key+'[quantity]'), '1');
            assert.equal(shipping.get(key+'[group]'), 'shipping');
            assert.equal(shipping.get(key+'[include]'), '1');
            assert.equal(shipping.get(key+'[offers][shipping]').length, 64);
            assert.ok(shipping.get('attempt'));
            assert.match(await page.locator('.bag .summary .total').innerText(), /\$19\.50/);
            assert.equal(await page.locator('.bag').getByText('Cedar & pine soy candle').count(), 0);
            await check('bag');

            state = 'event';
            await page.goto(again.href);
            const pickup = purchased.locator('input[type=radio][value^="pickup:"]');
            const group = await pickup.inputValue();
            const agree = purchased.locator('[data-agree]');
            assert.equal(await agree.isDisabled(), true);
            await quantity.fill('3');
            await pickup.tap();
            assert.equal(await quantity.getAttribute('max'), '2');
            assert.equal(await purchased.locator('[data-available]').innerText(), 'Only 2 available here.');
            await incomplete('Check quantity');
            await quantity.fill('2');
            await summary(2, '$27.00');
            assert.ok(await agree.isVisible() && !await agree.isChecked());
            assert.ok(await agree.evaluate(el => el.required));
            assert.match(await page.locator('[data-remaining]').innerText(), /left/);
            await check('event');
            await page.locator('.repeat-terms summary').tap();
            assert.ok(await page.locator('.repeat-terms details p').isVisible());
            if (await submit.isEnabled()) await submit.tap();
            assert.equal(submissions.length, 1);
            await agree.tap();
            await purchased.locator('input[type=radio][value=shipping]').tap();
            assert.equal(await quantity.getAttribute('max'), '5');
            assert.ok(await agree.isDisabled() && !await agree.isVisible());
            await pickup.tap();
            if (!await agree.isChecked()) await agree.tap();
            await page.getByRole('link',{name:'View candle',exact:true}).tap();
            const back = page.getByRole('link',{name:'Back to Shop again',exact:true});
            await back.waitFor();
            assert.equal(await back.getAttribute('href'),again.pathname);
            if (width === 390 || width === 1440) {
                const companionUrl = page.url();
                companionBag = true;
                await page.goto(cart, {referer:companionUrl});
                const resume = page.getByRole('link',{name:'Resume Shop again',exact:true});
                await resume.waitFor();
                await page.locator('.cart-line').getByText('Cedar & pine soy candle',{exact:true}).waitFor();
                assert.ok(await page.getByRole('link',{name:'Keep shopping',exact:true}).isHidden());
                assert.equal(await resume.getAttribute('href'),again.pathname);
                await resume.tap();
                companionBag = false;
            } else {
                await back.tap();
            }
            await page.waitForURL(again.href);
            await page.getByText('Choices restored.',{exact:false}).waitFor();
            assert.equal(await quantity.inputValue(),'2');
            assert.ok(await pickup.isChecked() && !await agree.isChecked());
            assert.equal(submissions.length,1);
            await page.reload();
            assert.equal(await quantity.inputValue(),'2');
            assert.ok(await pickup.isChecked() && !await agree.isChecked());
            await agree.tap();
            const reservation = await send();
            assert.equal(reservation.get(key+'[quantity]'), '2');
            assert.equal(reservation.get(key+'[group]'), group);
            assert.equal(reservation.get(key+'[accepted]['+group+']'), '1');
            assert.equal(reservation.get(key+'[offers]['+group+']').length, 64);

            await page.goto(reviewUrls.revised);
            await page.reload();
            await summary(2, '$27.00');
            assert.ok(await pickup.isChecked());
            assert.ok(await agree.isEnabled() && !await agree.isChecked());
            assert.match(await purchased.locator('fieldset').innerText(), /300 Market Street/);
            assert.equal(await page.locator('[data-shop-again]').evaluate(form=>form.checkValidity()),false);
            await agree.tap();
            assert.equal(await page.locator('[data-shop-again]').evaluate(form=>form.checkValidity()),true);
            await quantity.fill('1');
            await page.getByRole('link',{name:'View candle',exact:true}).tap();
            await back.waitFor();
            assert.equal(new URL(await back.getAttribute('href'),again).href,reviewUrls.revised);
            if (width === 390 || width === 1440) {
                companionBag = true;
                await page.goto(cart, {referer:page.url()});
                const resume = page.getByRole('link',{name:'Resume Shop again',exact:true});
                await resume.waitFor();
                assert.equal(new URL(await resume.getAttribute('href'),again).href,reviewUrls.revised);
                await resume.tap();
                companionBag = false;
            } else {
                await back.tap();
            }
            await page.waitForURL(reviewUrls.revised);
            await page.reload();
            await summary(1, '$13.50');
            assert.ok(await pickup.isChecked() && !await agree.isChecked());
            await check('revised-detour');

            state = 'event';
            await page.goto(again.href);
            await pickup.tap();
            await agree.tap();
            await summary(1, '$13.50');
            const untilDeadline = await page.locator('[data-pickup-clock]').evaluate(el =>
                Date.parse(el.querySelector('time').dateTime) - Number(el.dataset.now));
            await page.clock.fastForward(untilDeadline + 1000);
            await page.getByText('Pickup orders closed').waitFor();
            assert.ok(await pickup.isDisabled() && !await pickup.isChecked());
            assert.ok(await agree.isDisabled() && !await agree.isChecked());
            assert.match(await purchased.locator('[data-available]').innerText(), /Choose another delivery option/);
            await summary(1, '$13.50', true);
            await purchased.locator('input[type=radio][value=shipping]').tap();
            await summary(1, '$13.50');
            const replacement = await send();
            assert.equal(replacement.get(key+'[group]'), 'shipping');
            assert.ok(![...replacement.keys()].some(field => field.includes(group)));

            state = 'multi';
            await page.goto(again.href);
            await check('multi');
            const include = purchased.locator('[data-include]');
            assert.equal(await include.count(), 2);
            await summary(2, '$24.30');
            await quantity.first().fill('6');
            await incomplete('Check quantity');
            await include.first().tap();
            assert.ok(await quantity.first().isDisabled());
            await summary(1, '$10.80');
            await include.last().tap();
            await summary(0, '$0.00');
            await include.last().tap();
            await quantity.last().fill('2');
            await summary(2, '$21.60');
            const second = await quantity.last().getAttribute('name');
            const selected = await send();
            assert.equal(selected.get(second), '2');
            assert.equal([...selected.keys()].some(field => field.startsWith(key+'[')), false);
            state = 'stale-before';
            await page.goto(again.href);
            await summary(2, '$29.70');
            assert.equal(await include.first().isChecked(),true);
            await check('stale-before');
            await page.goto(reviewUrls.stale);
            await page.reload();
            await summary(3, '$48.60');
            assert.equal(await include.first().isChecked(),false);
            assert.equal(await quantity.last().inputValue(),'3');
            await check('stale');
            const retry=await send();
            assert.equal(retry.get(second),'3');
            assert.ok(![...retry.keys()].some(field=>field.startsWith(key+'[')));

            await page.goto(reviewUrls.closed);
            await summary(2, '$27.00', true);
            assert.equal(await page.locator('input[type=radio]:checked').count(),0);
            await check('closed');
            await purchased.getByText('Ship to me',{exact:true}).tap();
            await summary(2,'$27.00');
            const changed=await send();
            assert.equal(changed.get(key+'[group]'),'shipping');
            assert.ok(![...changed.keys()].some(field=>field.includes(group)));

            if (html['gift-before'] && output && engine === chromium) {
                state = 'gift-before';
                await page.goto(again.href);
                await check('gift-before');
                assert.equal(await page.getByRole('link', {name:'View coasters'}).count(), 0);
            }
            state = 'gift';
            await page.goto(again.href);
            assert.equal(await page.getByRole('checkbox',{name:/Include gift/}).isChecked(),false);
            await summary(2, '$24.30');
            await check('gift');
            await quantity.last().fill('2');
            await summary(3, '$35.10');
            await page.getByRole('link', {name:'View coasters', exact:true}).tap();
            await page.getByRole('link', {name:'Back to Shop again', exact:true}).waitFor();
            assert.equal(giftAdditions.length, 0);
            const giftForm = page.locator('form[data-add-to-bag]');
            const giftId = await giftForm.locator('[name=listing_id]').inputValue();
            const giftUrl = page.url();
            await giftForm.getByRole('button', {name:'Add to your bag', exact:true}).tap();
            await page.getByText('Gift selection captured').waitFor();
            assert.equal(giftAdditions.length, 1);
            assert.equal(giftAdditions[0].get('listing_id'), giftId);
            assert.equal(giftAdditions[0].get('quantity'), '1');
            await page.goto(cart, {referer:giftUrl});
            assert.equal(await page.locator('.cart-line').count(), 1);
            await page.locator('.cart-line').getByText('Woven coaster set', {exact:true}).waitFor();
            await page.getByRole('link', {name:'Resume Shop again', exact:true}).tap();
            await page.waitForURL(again.href);
            await page.getByText('Choices restored.', {exact:false}).waitFor();
            await summary(3, '$35.10');

            // This fixture shares the order key with the gift review above.
            await quantity.last().fill('1');
            await summary(2, '$24.30');
            state = 'first-refill';
            await page.goto(again.href);
            assert.equal(await page.getByRole('link',{name:'View candle',exact:true}).count(),1);
            state = 'fallback-refill';
            await page.reload();
            await summary(2, '$24.30');
            assert.equal(await page.getByRole('link',{name:'View candle',exact:true}).count(),0);
            await check('fallback-refill');
            const beforeRefill = submissions.length;
            await page.getByRole('link',{name:'View soap',exact:true}).tap();
            await page.waitForURL(again.origin+'/products/apple-cider-bar-soap');
            const backToReview = page.locator('[data-repeat-return]');
            await backToReview.waitFor();
            await backToReview.tap();
            await page.waitForURL(again.href);
            await summary(2, '$24.30');
            assert.equal(submissions.length, beforeRefill);

            assert.deepEqual(errors, []);
            await page.close();
            console.log(label + ' verified Shop again, updated bag, pickup terms and multi-item selection');
        }
    } finally {
        await browser.close();
    }
}
