// Build Vite and run ShopAgainTest with BASKET_PREVIEW_FIXTURES=1.
import assert from 'node:assert/strict';
import {existsSync, mkdirSync, readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';
import {chromium, webkit} from '@playwright/test';

const origin = 'https://marketsandmakers.test';
const assets = resolve('public');
const fixture = name => 'storage/framework/testing/basket-review/again-delivery-' + name + '.html';
const html = new Map(['smaller', 'shipping'].map(name => [name, readFileSync(fixture(name), 'utf8')]));
if (existsSync(fixture('before'))) html.set('before', readFileSync(fixture('before'), 'utf8'));
const output = process.env.BASKET_PREVIEW_OUTPUT;
if (output) mkdirSync(output, {recursive:true});

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [390, 1440]) {
            const page = await browser.newPage({
                viewport:{width, height:900}, hasTouch:width < 600, reducedMotion:'reduce', serviceWorkers:'block',
            });
            page.setDefaultTimeout(5000);
            const errors = [];
            const submissions = [];
            let state = 'smaller';
            page.on('pageerror', error => errors.push(error.message));
            await page.route('**/*', route => {
                const request = route.request();
                const url = new URL(request.url());
                if (url.origin !== origin) return route.abort();
                const document = name => route.fulfill({contentType:'text/html', body:html.get(name)});
                if (request.method() === 'POST' && url.pathname === '/cart/delivery') {
                    submissions.push(new URLSearchParams(request.postData()));
                    return document('shipping');
                }
                if (request.method() !== 'GET') return route.abort();
                if (url.pathname === '/cart') return document(state);
                if (['xhr', 'fetch'].includes(request.resourceType())) return route.fulfill({json:{}});
                const path = resolve(assets, '.' + decodeURIComponent(url.pathname));
                if (path.startsWith(assets + sep) && statSync(path, {throwIfNoEntry:false})?.isFile()) {
                    return route.fulfill({path});
                }
                return route.abort();
            });
            const capture = async name => {
                await page.evaluate(() => document.fonts.ready);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), name + ' overflows at ' + width);
                if (output && engine === chromium) {
                    await page.screenshot({path:resolve(output, 'again-delivery-' + name + '-' + width + '.png'), fullPage:true, animations:'disabled'});
                }
            };
            const replacement = page.getByRole('button', {name:'Ship 1 instead', exact:true});
            if (html.has('before')) {
                state = 'before';
                await page.goto(origin + '/cart');
                await page.getByText('Qty 2', {exact:false}).first().waitFor();
                assert.equal(await replacement.count(), 0);
                await capture('before');
            }
            state = 'smaller';
            await page.goto(origin + '/cart');
            await replacement.waitFor();
            assert.ok((await replacement.boundingBox()).height >= 44);
            assert.equal(await page.getByRole('button', {name:'Secure checkout', exact:true}).count(), 0);
            await page.getByText('1 of 2 available with this option.').waitFor();
            await capture('smaller');
            await replacement.click();
            await page.getByRole('heading', {name:'Ship to you', exact:true}).waitFor();
            assert.equal(submissions.length, 1);
            assert.match(submissions[0].get('choice'), /^[0-9a-f]{64}$/);
            assert.equal(submissions[0].has('quantity'), false);
            assert.ok(await page.getByRole('button', {name:'Secure checkout', exact:true}).isVisible());
            await capture('shipping');
            assert.deepEqual(errors, []);
            await page.close();
            console.log(engine.name(), width, 'delivery recovery passed');
        }
    } finally {
        await browser.close();
    }
}
