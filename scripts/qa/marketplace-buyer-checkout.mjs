// Build the frontend, then run NativeMarketplaceTest with MARKETPLACE_CONSOLE_FIXTURES=1.
// Every request is intercepted. No card, carrier, seller or analytics service is contacted.
import { chromium, webkit } from '@playwright/test';
import assert from 'node:assert/strict';
import { existsSync } from 'node:fs';
import { resolve, sep } from 'node:path';

const origin = 'https://marketsandmakers.test';
const directory = 'storage/framework/testing/marketplace-console/';
const fixtures = ['buyer-bag', 'buyer-address', 'delivery-quote', 'buyer-hold', 'buyer-mixed', 'buyer-pending', 'buyer-paid'];

async function check(browser, width) {
    const page = await browser.newPage({ viewport: { width, height: 844 }, serviceWorkers: 'block' });
    page.setDefaultTimeout(5000);
    const errors = [];
    let fixture;
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/*', route => {
        const request = route.request();
        const url = new URL(request.url());
        if (url.href === 'https://example.test/mug.jpg') {
            return route.fulfill({ path: 'public/images/marketplace/categories/ceramics.jpg' });
        }
        if (url.origin !== origin) return route.abort();
        if (url.pathname === '/cart/quantity' && request.method() === 'POST') return route.fulfill({ status: 204 });
        if (request.method() !== 'GET') return route.abort();
        if (url.pathname === '/cart') {
            if (request.headers().accept === 'application/json') return route.fulfill({ json: { finished: false } });
            return route.fulfill({ path: directory + fixture + '.html' });
        }
        const path = resolve('public/.' + url.pathname);
        if (!path.startsWith(resolve('public') + sep) || !existsSync(path)) {
            if (url.pathname.startsWith('/build/')) errors.push(url.pathname);
            return route.abort();
        }
        return route.fulfill({ path });
    });
    for (fixture of fixtures) {
        await page.goto(origin + '/cart');
        await page.evaluate(() => document.fonts.ready);
        const layout = await page.evaluate(() => {
            const page = document.querySelector('.page-shell.bag,.page-shell.mm-receipt');
            return {
                overflow: document.documentElement.scrollWidth > window.innerWidth,
                small: Array.from(page.querySelectorAll('button,.button,.link,summary'))
                    .filter(el => el.offsetHeight > 0 && el.offsetHeight < 44).map(el => el.innerText),
            };
        });
        assert.deepEqual(layout, { overflow: false, small: [] }, fixture + ' at ' + width);
        await page.screenshot({ path: directory + fixture + '-' + width + '.png', fullPage: true });
        if (fixture === 'buyer-bag') {
            assert(await page.getByRole('button', { name: /Decrease quantity/ }).isDisabled());
            const post = page.waitForRequest(r => r.method() === 'POST' && r.url() === origin + '/cart/quantity');
            await page.getByRole('button', { name: /Increase quantity/ }).click();
            const params = new URLSearchParams((await post).postData());
            assert.equal(params.get('quantity'), '2');
            assert.equal(params.get('previous'), '1');
        } else if (fixture === 'delivery-quote') {
            const total = page.locator('.total:visible');
            assert.match(await total.innerText(), /303\.40/);
            await page.getByRole('radio', { name: /Faster delivery/ }).check();
            assert.match(await total.innerText(), /319\.40/);
            await page.locator('#shipping>details>summary').click();
            assert.equal(await total.count(), 0);
            assert.equal(await page.locator('#shipping input[name=street1]').inputValue(), '200 Example St');
        } else if (fixture === 'buyer-hold') {
            assert.equal(await page.locator('.quantity').count(), 0);
            assert(await page.getByRole('link', { name: 'Resume secure checkout' }).isVisible());
        } else if (fixture === 'buyer-pending' && width === 390) {
            await page.waitForRequest(r => r.url() === origin + '/cart' && r.headers().accept === 'application/json');
        } else if (fixture === 'buyer-paid') {
            assert.equal(await page.getByRole('link', { name: /Continue with/ }).getAttribute('href'), '/cart');
        }
    }
    assert.deepEqual(errors, []);
    await page.close();
}

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of engine === chromium ? [320, 390, 1280] : [390]) {
            await check(browser, width);
            console.log(engine.name(), width, 'passed', fixtures.length, 'buyer screens');
        }
    } finally {
        await browser.close();
    }
}
