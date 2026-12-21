// Generate the local messages with BasketEmailsTest and MarketplaceOrderEmailRenderingTest.
// No email client, remote asset or provider account is used.
import {chromium, webkit} from '@playwright/test';
import {readFileSync, mkdirSync} from 'node:fs';
import {resolve} from 'node:path';
import assert from 'node:assert/strict';

const examples = ['order', 'signin', 'reset', 'invitation', 'booth', 'date-change', 'marketplace-application-update',
    'marketplace-going-reminder', 'marketplace-event-digest', 'market-mondays'];
const output = process.env.BASKET_PREVIEW_OUTPUT;
if (output) mkdirSync(output, {recursive:true});
for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        const page = await browser.newPage({serviceWorkers:'block'});
        await page.route('**/*', route => {
            const url = new URL(route.request().url());
            if (url.pathname === '/images/marketplace/basket/basket-mail.png') {
                return route.fulfill({path:resolve('public/images/marketplace/basket/basket-mail.png')});
            }
            if (url.pathname.endsWith('/wick-trimmer.jpg')) {
                return route.fulfill({path:resolve('public/images/marketplace/categories/candles.jpg')});
            }
            if (!route.request().isNavigationRequest()) return route.abort();
            const id = url.pathname.slice(1);
            assert(examples.includes(id));
            return route.fulfill({contentType:'text/html', body:readFileSync(
                'storage/framework/testing/basket-review/mail-' + id + '.html', 'utf8')});
        });
        for (const width of [320,390,768,1440]) {
            await page.setViewportSize({width,height:900});
            for (const id of examples) {
                await page.goto('https://marketsandmakers.test/' + id);
                const measurements = await page.evaluate(() => ({
                    overflow:document.documentElement.scrollWidth - innerWidth,
                    actions:[...document.querySelectorAll('.receipt-button')].map(el => el.getBoundingClientRect().height),
                    loaded:[...document.images].every(img => img.complete && img.naturalWidth > 0),
                }));
                assert(measurements.overflow <= 1, id + ' overflow at ' + width);
                assert(measurements.loaded, id + ' missing an image');
                assert(measurements.actions.length && measurements.actions.every(px => px >= 44), id + ' action too small');
                if (output && engine === chromium) {
                    await page.screenshot({path:resolve(output, 'letter-' + id + '-' + width + '.png'), fullPage:true});
                }
            }
            console.log(engine.name(), width, examples.length, 'mail views checked');
        }
    } finally { await browser.close(); }
}
