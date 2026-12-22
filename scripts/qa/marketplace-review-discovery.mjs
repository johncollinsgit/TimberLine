// Set REVIEW_DISCOVERY_FIXTURES=1 and run ProductReviewsTest with a current asset build.
import {chromium, webkit} from '@playwright/test';
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {basename, resolve, sep} from 'node:path';

const assets = resolve('public');
const fixture = stage => readFileSync(`storage/framework/testing/basket-review/review-discovery-${stage}.html`, 'utf8');
const product = 'https://feedback.market.test/products/cup';
const beforePath = 'storage/framework/testing/basket-review/review-discovery-before.html';
const baseline = statSync(beforePath, {throwIfNoEntry:false}) && readFileSync(beforePath, 'utf8');

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [320, 390, 768, 1440]) {
            const page = await browser.newPage({
                viewport:{width, height:900}, hasTouch:width < 768, isMobile:width < 768,
                reducedMotion:'reduce', serviceWorkers:'block',
            });
            const errors = [];
            let filteredRequests = 0;
            page.on('pageerror', error => errors.push(error.message));
            await page.route('**/*', async route => {
                const request = route.request();
                const url = new URL(request.url());
                if (request.isNavigationRequest() && url.href.startsWith(product) && request.method() === 'GET') {
                    const filtered = url.searchParams.get('review_rating') === '1';
                    if (filtered) filteredRequests++;
                    const body = url.searchParams.has('baseline') ? baseline : fixture(filtered ? 'filtered' : 'product');
                    return route.fulfill({contentType:'text/html', body});
                }
                if (request.method() !== 'GET') return route.abort();
                if (['xhr','fetch'].includes(request.resourceType())) return route.fulfill({json:{}});
                const file = resolve(assets, '.' + decodeURIComponent(url.pathname));
                if (file.startsWith(assets + sep) && statSync(file, {throwIfNoEntry:false})?.isFile()) {
                    return route.fulfill({path:file, headers:{'Access-Control-Allow-Origin':'*'}});
                }
                if (/^\/build\/assets\/[\w-]+\.css$/.test(url.pathname)) {
                    const oldStyle = resolve('storage/framework/testing/basket-review', basename(url.pathname));
                    if (statSync(oldStyle, {throwIfNoEntry:false})?.isFile()) return route.fulfill({path:oldStyle});
                }
                return route.abort();
            });
            const summary = page.getByRole('link', {name:'3.6 out of 5 from 7 verified buyer reviews'});
            const target = page.locator('.review-list');
            const fit = async () => {
                await page.evaluate(() => document.fonts.ready);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            };
            const capture = async (stage, locator) => {
                if (process.env.REVIEW_DISCOVERY_OUTPUT && engine === chromium && [390,1440].includes(width)) {
                    await locator.screenshot({path:`${process.env.REVIEW_DISCOVERY_OUTPUT}-${stage}-${width}.png`});
                }
            };
            const ready = async () => {
                await fit();
                await page.locator('dialog.mm-gallery').first().waitFor({state:'attached'});
            };
            if (baseline && process.env.REVIEW_DISCOVERY_OUTPUT && engine === chromium && [390,1440].includes(width)) {
                await page.goto(product + '?baseline=1');
                await ready();
                assert.equal(await summary.count(), 0);
                await capture('before', page.locator('.shop-good-intro'));
            }
            await page.goto(product);
            await ready();
            assert.ok((await summary.boundingBox()).height >= 44);
            await capture('after', page.locator('.shop-good-intro'));
            if (width < 768) await summary.tap();
            else {
                await summary.focus();
                await page.keyboard.press('Enter');
            }
            await page.waitForURL(url => url.hash === '#product-reviews');
            assert.equal(new URL(page.url()).hash, '#product-reviews');
            await page.getByRole('combobox', {name:'Review rating'}).selectOption({label:'1 star (1)'});
            await Promise.all([
                page.waitForURL(url => url.searchParams.get('review_rating') === '1'),
                target.getByRole('button', {name:'Show reviews'}).click(),
            ]);
            await ready();
            assert.equal(filteredRequests, 1);
            assert.equal(new URL(page.url()).hash, '#product-reviews');
            assert.equal(await target.getByRole('article').count(), 1);
            assert.ok(await target.getByText('The handle was too small for me.').isVisible());
            assert.equal(await summary.count(), 1);
            await capture('one-star', target);
            assert.deepEqual(errors, [], `${engine.name()} at ${width}px had page errors`);
            await page.close();
            console.log(`${engine.name()} ${width}px verified rating and 1-star filter passed`);
        }
    } finally {
        await browser.close();
    }
}
