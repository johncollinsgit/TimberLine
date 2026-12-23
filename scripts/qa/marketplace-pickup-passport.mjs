// Render the isolated OrderFeedbackTest with BASKET_PREVIEW_FIXTURES=1 before running.
import {chromium, webkit} from '@playwright/test';
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';

const html = readFileSync('storage/framework/testing/basket-review/pickup.html', 'utf8');
const reported = readFileSync('storage/framework/testing/basket-review/pickup-reported.html', 'utf8');
const reference = reported.match(/Private report received<\/span><strong>(MM-\d+)<\/strong>/)[1];
const history = readFileSync('storage/framework/testing/basket-review/history.html', 'utf8');
const shop = readFileSync('storage/framework/testing/basket-review/pickup-shop.html', 'utf8');
const refunded = readFileSync('storage/framework/testing/basket-review/pickup-refunded.html', 'utf8');
const refundedHistory = readFileSync('storage/framework/testing/basket-review/history-refunded.html', 'utf8');
const assets = resolve('public');
const output = process.env.PICKUP_PASSPORT_OUTPUT;
for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        const page = await browser.newPage({hasTouch: true, reducedMotion: 'reduce', serviceWorkers: 'block'});
        const errors = [];
        let showRefund = false;
        const reports = [];
        page.on('pageerror', error => errors.push(error.message));
        page.setDefaultTimeout(5000);
        await page.route('**/*', route => {
            const request = route.request();
            const url = new URL(request.url());
            if (request.method() === 'POST' && url.pathname === '/help') {
                reports.push(request.postData().match(/name="request_id"\r?\n\r?\n([a-f0-9-]+)/i)[1]);
                if (reports.length === 1) return route.abort();
                return route.fulfill({status:200, json:{reference}});
            }
            if (request.method() !== 'GET') return route.abort();
            if (url.pathname === '/makers/sage-studio') return route.fulfill({contentType:'text/html', body:shop});
            if (request.isNavigationRequest()) {
                const body = url.pathname === '/account/orders' ? (showRefund ? refundedHistory : history)
                    : (showRefund ? refunded : reports.length ? reported : html);
                return route.fulfill({contentType:'text/html',body});
            }
            if (['xhr', 'fetch'].includes(request.resourceType())) return route.fulfill({json: {}});
            const file = resolve(assets, '.' + decodeURIComponent(url.pathname));
            if (file.startsWith(assets + sep) && statSync(file, {throwIfNoEntry:false})?.isFile()) {
                return route.fulfill({path:file, headers:{'Access-Control-Allow-Origin':'*'}});
            }
            return route.abort();
        });
        for (const width of [320, 390, 768, 1440]) {
            reports.length = 0;
            await page.setViewportSize({width, height:844});
            showRefund = false;
            await page.goto('https://feedback.market.test/account/orders');
            const record = page.locator('.ms-orders summary').first();
            await record.tap();
            const popup = page.getByRole('dialog', {name:'MB-1042'});
            await popup.waitFor();
            assert.ok(await popup.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
            await popup.getByRole('button', {name:'Close details'}).tap();
            assert.ok(await record.evaluate(el => document.activeElement === el));
            await record.tap();
            const open = popup.getByRole('link', {name:'View full order'});
            await popup.getByText('Oat glaze · 10 oz',{exact:true}).waitFor();
            assert.match(await open.getAttribute('href'), /account[/]orders[/][0-9]+$/);
            await open.tap();
            await page.locator('.pickup-progress').waitFor();
            await page.getByText('Oat glaze · 10 oz',{exact:true}).waitFor();
            await page.evaluate(() => document.fonts.ready);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            const capture = async state => {
                if (process.env.PICKUP_RECEIPT_OUTPUT && engine.name() === (width <= 390 ? 'webkit' : 'chromium')) {
                    await page.screenshot({path:`${process.env.PICKUP_RECEIPT_OUTPUT}-${state}-${width}.png`,animations:'disabled'});
                }
            };
            await capture('collected');
            const returnAction = page.getByText('Request a return',{exact:true});
            assert.ok((await returnAction.boundingBox()).height >= 44);
            await returnAction.tap();
            await page.getByLabel('How many items?').waitFor();
            await returnAction.tap();
            const progress = page.locator('.pickup-progress');
            assert.equal(await progress.locator('progress').getAttribute('value'), '1');
            assert.equal(await progress.locator('progress').getAttribute('max'), '3');
            const question = page.getByRole('heading', {name:'Would you buy again?'});
            assert.ok(await question.evaluate(el => el.offsetHeight <= Math.ceil(parseFloat(getComputedStyle(el).lineHeight))));
            assert.ok(await page.locator('.order-feedback').evaluate(el => el.offsetHeight <= 85));
            const answers = await page.locator('.order-feedback button[name=answer]').evaluateAll(items => items.map(el => el.getBoundingClientRect()));
            assert.equal(answers.length, 2);
            assert.ok(answers[0].height >= 44 && answers[0].top === answers[1].top && Math.abs(answers[0].width - answers[1].width) <= 1);
            const issue = page.locator('.order-problem');
            await issue.locator('summary').tap();
            await issue.locator('textarea').fill('A private question about my purchase');
            assert.ok(await issue.locator('[name=order_id]').inputValue());
            assert.equal(await issue.locator('[name=answer]').count(), 0);
            const captureSupport = async stage => {
                if (output && [390,1440].includes(width) && engine === chromium) {
                    await page.locator('.mb-order-care').scrollIntoViewIfNeeded();
                    await page.screenshot({path:output+'-'+stage+'-'+width+'.png', animations:'disabled'});
                }
            };
            await captureSupport('before');
            await issue.getByRole('button',{name:'Send to support'}).tap();
            await issue.getByText('We couldn’t confirm delivery. Retry with the same message.').waitFor();
            await issue.getByRole('button',{name:'Try again'}).tap();
            await issue.getByText('Sent privately to support. Reference '+reference+'.').waitFor();
            assert.equal(reports.length, 2);
            assert.equal(reports[0], reports[1]);
            await page.reload();
            const receipt = page.getByRole('status').filter({hasText:'Private report received'});
            await receipt.getByText(reference,{exact:true}).waitFor();
            assert.equal(await page.getByText('A private question about my purchase').count(),0);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            await captureSupport('after');
            await progress.locator('a').tap();
            await page.locator('h1').filter({hasText:'Sage Studio'}).first().waitFor();
            assert.equal(page.url(), 'https://feedback.market.test/makers/sage-studio');

            showRefund = true;
            await page.goto('https://feedback.market.test/account/orders');
            await record.getByText('Refunded',{exact:true}).waitFor();
            await record.tap();
            await popup.getByText('Oat glaze · 10 oz',{exact:true}).waitFor();
            await popup.getByRole('link',{name:'View full order'}).tap();
            await page.getByText('Refunded',{exact:true}).waitFor();
            await page.getByText('Original total',{exact:true}).waitFor();
            assert.equal(await page.getByText('Collected',{exact:true}).count(),0);
            assert.equal(await page.getByRole('region',{name:'Market Passport'}).count(),0);
            const refundHelp = page.locator('.order-problem summary');
            await refundHelp.tap();
            await page.getByText('Only Maker & Basket support sees this message.',{exact:true}).waitFor();
            await refundHelp.tap();
            await page.evaluate(() => document.fonts.ready);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            await capture('refunded');
        }
        assert.deepEqual(errors, []);
        console.log(engine.name(), 'passed receipt interactions at four widths');
    } finally {
        await browser.close();
    }
}
