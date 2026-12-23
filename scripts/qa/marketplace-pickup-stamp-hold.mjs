// Export the rendered OrderFeedbackTest fixtures with BASKET_PREVIEW_FIXTURES=1.
import {chromium, webkit} from '@playwright/test';
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';

const origin = 'https://feedback.market.test';
const assets = resolve('public');
const receipts = Object.fromEntries(['verified', 'held'].map(state => [
    state, readFileSync('storage/framework/testing/basket-review/pickup-' + state + '.html', 'utf8'),
]));
const output = process.env.PICKUP_PASSPORT_OUTPUT;

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [320, 390, 768, 1440]) {
            const page = await browser.newPage({viewport: {width, height: 844}, serviceWorkers: 'block'});
            await page.route('**/*', route => {
                const request = route.request();
                const url = new URL(request.url());
                if (url.origin !== origin || request.method() !== 'GET') return route.abort();
                const state = url.searchParams.get('pickup-state');
                if (request.isNavigationRequest() && Object.hasOwn(receipts, state)) {
                    return route.fulfill({contentType: 'text/html', body: receipts[state]});
                }
                const file = resolve(assets, '.' + decodeURIComponent(url.pathname));
                if (file.startsWith(assets + sep) && statSync(file, {throwIfNoEntry: false})?.isFile()) return route.fulfill({path: file});
                return route.abort();
            });
            for (const state of Object.keys(receipts)) {
                await page.goto(origin + '/account/orders/1?pickup-state=' + state);
                assert.equal(await page.getByRole('region', {name: 'Market Passport'}).count(), state === 'held' ? 0 : 1);
                assert.ok(await page.getByRole('region', {name: 'Payment'}).getByText('Total paid').isVisible());
                await page.evaluate(() => document.fonts.ready);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                const problem = page.locator('.order-problem');
                await problem.locator('summary').click();
                assert.ok(await problem.locator('textarea').isVisible());
                assert.ok(await problem.locator('[name=order_id]').inputValue());
                await problem.locator('summary').click();
                if (output && engine === chromium && [390, 1440].includes(width)) {
                    await page.screenshot({path: output + '-' + state + '-' + width + '.png', fullPage: true, animations: 'disabled'});
                }
            }
            await page.close();
        }
        console.log(engine.name(), 'verified the pickup and refund-hold receipt at four widths');
    } finally {
        await browser.close();
    }
}
