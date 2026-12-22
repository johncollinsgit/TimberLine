// Build the assets and run CustomerFavoritesTest with EMPTY_BAG_FIXTURES=1.
import {chromium, webkit} from '@playwright/test';
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';

const origin = 'https://marketsandmakers.test';
const assets = resolve('public');
const fixtures = resolve('storage/framework/testing/basket-review');
const load = name => readFileSync(resolve(fixtures, `empty-bag-${name}.html`), 'utf8');
const baseline = statSync(resolve(fixtures, 'empty-bag-before.html'), {throwIfNoEntry:false});
const pages = {'/cart':'after', '/products/saved-mug':'product', '/makers/studio-71':'maker', '/account/favorites':'saved'};

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [320, 390, 768, 1440]) {
            const phone = width <= 390;
            const page = await browser.newPage({
                viewport:{width, height:850}, hasTouch:phone, isMobile:phone, serviceWorkers:'block', reducedMotion:'reduce',
            });
            const errors = [];
            const writes = [];
            page.on('pageerror', error => errors.push(error.message));
            await page.route('**/*', async route => {
                const request = route.request();
                const url = new URL(request.url());
                if (request.method() !== 'GET') {
                    writes.push(url.pathname);
                    return route.abort();
                }
                if (request.isNavigationRequest() && url.origin === origin && Object.hasOwn(pages, url.pathname)) {
                    const name = url.searchParams.has('guest') ? 'guest' : url.searchParams.has('baseline') ? 'before' : pages[url.pathname];
                    return route.fulfill({contentType:'text/html', body:load(name)});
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
            const capture = async name => {
                if (process.env.EMPTY_BAG_OUTPUT && engine === chromium && [390, 1440].includes(width)) {
                    await page.screenshot({path:`${process.env.EMPTY_BAG_OUTPUT}-${name}-${width}.png`});
                }
            };
            const press = link => phone ? link.tap() : link.click();
            if (baseline && process.env.EMPTY_BAG_OUTPUT && engine === chromium && [390, 1440].includes(width)) {
                await page.goto(origin + '/cart?baseline=1');
                await fit();
                assert.equal(await page.getByText('Saved for later').count(), 0);
                await capture('before');
            }
            await page.goto(origin + '/cart');
            await fit();
            const section = page.getByRole('region', {name:'Saved for later'});
            const product = section.getByRole('link', {name:/Blue stoneware mug/});
            const maker = page.getByRole('link', {name:'Shop Juniper Studio again'});
            const saved = page.getByRole('link', {name:'View all saved'});
            for (const link of [product, maker, saved]) {
                const box = await link.boundingBox();
                assert.ok(box.width >= 44 && box.height >= 44);
            }
            await capture('after');
            await press(product);
            await page.waitForURL(origin + '/products/saved-mug');
            assert.ok(await page.getByRole('heading', {name:'Blue stoneware mug', level:1}).isVisible());
            await page.locator('dialog.mm-gallery').first().waitFor({state:'attached'});
            await page.goBack();
            await press(maker);
            await page.waitForURL(origin + '/makers/studio-71');
            assert.ok(await page.getByRole('heading', {name:'Juniper Studio', level:1}).isVisible());
            await page.goBack();
            await press(saved);
            await page.waitForURL(origin + '/account/favorites?view=saved');
            assert.ok(await page.getByRole('heading', {name:'Saved products'}).isVisible());
            await page.goto(origin + '/cart?guest=1');
            assert.equal(await section.count(), 0);
            assert.equal(await maker.count(), 0);
            assert.ok(await page.getByRole('link', {name:'Explore the goods'}).isVisible());
            assert.deepEqual(writes, []);
            assert.deepEqual(errors, []);
            await page.close();
            console.log(`${engine.name()} ${width}px saved product, maker, saved list and guest bag passed`);
        }
    } finally {
        await browser.close();
    }
}
