// Generate the HTML with BASKET_PICKUP_FIXTURES=1 and the targeted EventPickupTest.
import {chromium, expect, webkit} from '@playwright/test';
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';

const assets = resolve('public');
const fixtures = resolve('storage/framework/testing/basket-review');
const read = name => readFileSync(resolve(fixtures, `pickup-options-${name}.html`), 'utf8');
const hasBefore = statSync(resolve(fixtures, 'pickup-options-before.html'), {throwIfNoEntry:false});
const origin = 'https://pickup.test';
const product = origin + '/products/print';
const event = read('after').match(/id="(event-pickup-\d+)"/)[1];
const requestLabel = 'Ask to see it at a market';

for (const [name, engine] of Object.entries({chromium, webkit})) {
    const browser = await engine.launch();
    try {
        for (const width of [320,390,768,1440]) {
            const phone = width <= 390;
            const page = await browser.newPage({viewport:{width,height:900}, hasTouch:phone, isMobile:phone,
                reducedMotion:'reduce', serviceWorkers:'block'});
            const errors = [];
            const writes = [];
            page.on('pageerror', error => errors.push(error.message));
            await page.route('**/*', route => {
                const request = route.request();
                const url = new URL(request.url());
                if (request.method() === 'POST') {
                    writes.push({path:url.pathname, form:new URLSearchParams(request.postData())});
                    if (url.pathname === '/cart/add') return route.fulfill({contentType:'text/html', body:read('bag')});
                    if (url.pathname.endsWith('/messages')) return route.fulfill({contentType:'text/html', body:read('review')});
                    return route.abort();
                }
                if (request.isNavigationRequest() && url.origin === origin) {
                    const view = url.pathname === '/products/print' ? (url.searchParams.get('state') || 'after')
                        : url.pathname === '/cart' ? 'bag'
                        : url.pathname.endsWith('/messages') ? 'review' : null;
                    if (view) return route.fulfill({contentType:'text/html', body:read(view)});
                }
                if (['xhr','fetch'].includes(request.resourceType())) return route.fulfill({json:{}});
                const file = resolve(assets, '.' + decodeURIComponent(url.pathname));
                if (file.startsWith(assets + sep) && statSync(file, {throwIfNoEntry:false})?.isFile()) {
                    return route.fulfill({path:file, headers:{'Access-Control-Allow-Origin':'*'}});
                }
                return route.abort();
            });
            const fit = async () => {
                await page.evaluate(() => document.fonts.ready);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            };
            const capture = async (stage, anchor) => {
                if (!process.env.BASKET_PICKUP_OUTPUT || engine !== chromium || ![390,1440].includes(width)) return;
                if (phone) await anchor.evaluate(element => element.scrollIntoView({block:'center'}));
                await page.screenshot({path:`${process.env.BASKET_PICKUP_OUTPUT}-${stage}-${width}.png`});
            };
            const press = locator => phone ? locator.tap() : locator.click();
            const delivery = page.locator('.product-delivery');
            const request = page.locator('#bring-to-market');
            if (hasBefore && process.env.BASKET_PICKUP_OUTPUT && engine === chromium && [390,1440].includes(width)) {
                await page.goto(product+'?state=before');
                await fit();
                await capture('before', delivery.locator('label.delivery-label').last());
            }

            await page.goto(product);
            await fit();
            await expect(delivery.getByRole('heading')).toHaveText('Pickup options');
            await expect(delivery.getByRole('radio', {name:/Pick up at Fern Paper Studio/})).toBeChecked();
            const summary = request.locator('summary');
            await expect(summary).toContainText(requestLabel);
            await expect(summary).toContainText('Request only');
            assert.ok((await summary.boundingBox()).height >= 44);
            await capture('after', delivery.locator('label.delivery-label').last());

            await page.goto(product+'#'+event);
            const choice = delivery.locator('#'+event);
            await expect(choice).toBeChecked();
            await expect(delivery.getByText('Start checkout by', {exact:false})).toBeVisible();
            const purchase = delivery.getByRole('button', {name:'Add to your bag'});
            await press(purchase);
            assert.equal(writes.length, 0);
            await delivery.getByRole('checkbox', {name:'I agree to these pickup terms.'}).check();
            await press(purchase);
            await page.waitForURL(origin+'/cart/add');
            assert.equal(writes[0].path, '/cart/add');
            assert.match(writes[0].form.get('group'), /^pickup:\d+$/);
            assert.equal(writes[0].form.get('quantity'), '1');
            assert.ok(writes[0].form.get('agreement'));
            await expect(page.getByText('Pickup · Winter market', {exact:true}).first()).toBeVisible();

            await page.goto(product);
            await press(summary);
            await expect(request.getByText('No reservation or payment.', {exact:false})).toBeVisible();
            await expect(request.getByRole('radio', {name:/Winter market/})).toBeChecked();
            await capture('request', request);
            await press(request.getByRole('button', {name:'Follow and review request'}));
            await expect(page.getByRole('button', {name:'Send private request'})).toBeVisible();
            assert.equal(writes[1].form.get('action'), 'market_follow');
            assert.equal(writes[1].form.get('quantity'), null);

            await page.goto(product+'?state=request-only#'+event);
            await fit();
            await expect(choice).toBeChecked();
            await expect(delivery.getByText('Ask by', {exact:false})).toBeVisible();
            await expect(delivery.getByText('Request only', {exact:true})).toBeVisible();
            await expect(delivery.getByRole('button', {name:'Ask maker first'})).toBeVisible();
            await expect(purchase).toBeHidden();
            await page.goto(product+'?state=closed#'+event);
            await expect(choice).toHaveCount(0);
            await expect(delivery.getByText('Start checkout by', {exact:false})).toHaveCount(0);
            await expect(summary).toContainText('Request only');
            assert.equal(writes.length, 2);
            assert.deepEqual(errors, []);
            await page.close();
            console.log(name, width, 'passed');
        }
    } finally {
        await browser.close();
    }
}
