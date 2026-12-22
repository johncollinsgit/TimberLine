// Build Vite and run HostedShopifyCheckoutTest with SHOP_RECEIPT_FIXTURES=1 first.
// The HTTP suite exercises persistence. The browsers submit only to intercepted fixture routes.
import { chromium, webkit } from '@playwright/test';
import { readFileSync, statSync } from 'node:fs';
import { resolve, sep } from 'node:path';
import assert from 'node:assert/strict';

const origin = 'https://marketsandmakers.test';
const home = '/account/shop-orders';
const root = resolve('public');
const snapshots = resolve('storage/framework/testing/basket-review');

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [320, 390, 768, 1440]) {
            const touch = width < 1024;
            const page = await browser.newPage({ viewport: { width, height: 844 }, hasTouch: touch, serviceWorkers: 'block' });
            const errors = [], forms = [];
            page.setDefaultTimeout(5000);
            page.on('pageerror', error => errors.push(error.message));
            let receiptPath, state = 'refund';
            await page.route('**/*', route => {
                const request = route.request(), url = new URL(request.url());
                if (url.origin !== origin) return route.abort();
                const show = name => route.fulfill({ contentType: 'text/html', body: readFileSync(resolve(snapshots, 'shop-receipt-' + name + '.html')) });
                if (request.method() === 'POST' && request.isNavigationRequest()) {
                    forms.push(url.pathname);
                    return show('expired');
                }
                if (url.pathname === home) return show('index');
                if (url.pathname === receiptPath) return show(state);
                if (url.pathname === '/makers/channel-maker' && url.search === '?section=products') return show('shop');
                if (/^\/shop\/store\/\d+$/.test(url.pathname)) return show('product');
                const file = resolve(root, '.' + url.pathname);
                if (file.startsWith(root + sep) && statSync(file, { throwIfNoEntry: false })?.isFile()) return route.fulfill({ path: file });
                return route.abort();
            });
            const press = locator => touch ? locator.tap() : locator.click();
            const fit = async () => {
                await page.evaluate(() => document.fonts.ready);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), page.url() + ' overflow at ' + width);
                assert.deepEqual(await page.locator('.store-proof .button').evaluateAll(nodes =>
                    nodes.filter(node => node.getBoundingClientRect().height < 44).map(node => node.innerText)), []);
            };
            await page.goto(origin + home);
            await fit();
            const entry = page.locator('.sr-link');
            receiptPath = new URL(await entry.getAttribute('href')).pathname;
            assert.ok(receiptPath.startsWith(home + '/'));
            await press(entry.getByText('View receipt'));
            await page.locator('.sr-total').waitFor();
            await fit();
            const order = await page.locator('.store-proof').innerText();
            for (const text of ['#100', 'Partially refunded', 'Blue cup', 'Sea glass', 'Qty 2', '$44.50', '$20.00', '$24.50']) {
                assert.ok(order.includes(text), text);
            }
            assert.equal(await page.locator('.store-proof form').count(), 0);
            await press(page.getByRole('link', { name: 'All receipts' }));
            await page.waitForURL(origin + home);
            state = 'pending';
            await page.goto(origin + receiptPath);
            await fit();
            await press(page.getByRole('button', { name: 'Return to Shopify checkout' }));
            await page.getByText('Link expired').waitFor();
            await fit();
            assert.equal(await page.locator('.store-proof form').count(), 0);
            assert.equal(new URL(await page.getByRole('link', { name: 'Back to bag' }).getAttribute('href')).pathname, '/cart');
            // Simulate the shop confirming the original checkout after the handoff expired.
            state = 'refund';
            await press(page.getByRole('link', { name: 'Check status' }));
            await page.locator('.sr-total').waitFor();
            assert.equal(page.url(), origin + receiptPath);
            await press(page.getByRole('link', { name: 'Shop again at Ash Studio' }));
            const product = page.locator('#maker-goods a.shop-product-link').filter({ hasText: 'Blue cup' });
            await product.waitFor();
            assert.match(await product.getAttribute('href'), /\/shop\/store\/\d+$/);
            assert.equal(page.url(), origin + '/makers/channel-maker?section=products#maker-goods');
            await press(product);
            await page.getByRole('heading', { name: 'Blue cup', exact: true }).waitFor();
            assert.equal((await page.locator('[data-store-price]').innerText()).trim(), '$22.50');
            assert.equal((await page.locator('.store-current-option').innerText()).trim(), 'Sea glass');
            await fit();
            assert.deepEqual(forms, [receiptPath + '/resume']);
            assert.deepEqual(errors, []);
            await page.close();
            console.log(engine.name(), width, 'Shopify receipt passed');
        }
    } finally {
        await browser.close();
    }
}
