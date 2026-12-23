// Build assets and export ShopAgainTest fixtures with BASKET_PREVIEW_FIXTURES=1.
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';
import {chromium, expect, webkit} from '@playwright/test';

const assets = resolve('public');
const read = name => readFileSync('storage/framework/testing/basket-review/again-'+name+'.html','utf8');
const held = read('held');
const status = read('held-status');
const reopened = read('held-reopened');
const changed = read('held-different');
const changedStatus = read('held-different-status');
const review = new URL(held.match(/action="([^"]+\/shop-again)"/)[1]);

for (const [engine,width] of [[webkit,320],[webkit,390],[chromium,1440]]) {
    const browser = await engine.launch();
    try {
        const page = await browser.newPage({viewport:{width,height:900},hasTouch:width < 500,
            reducedMotion:'reduce',serviceWorkers:'block'});
        const errors = [];
        let paymentPath;
        let closed = false;
        let changedDelivery = false;
        page.on('pageerror', error => errors.push(error.message));
        await page.route('**/*', route => {
            const request = route.request();
            const url = new URL(request.url());
            if (url.origin !== review.origin || request.method() !== 'GET') return route.abort();
            if (url.pathname === review.pathname) return route.fulfill({contentType:'text/html',body:changedDelivery ? changed : closed ? reopened : held});
            if (url.pathname === paymentPath) {
                return request.isNavigationRequest() ? route.fulfill({contentType:'text/html',body:changedDelivery ? changedStatus : status})
                    : route.fulfill({json:{finished:false}});
            }
            const file = resolve(assets,'.'+decodeURIComponent(url.pathname));
            if (file.startsWith(assets+sep) && statSync(file,{throwIfNoEntry:false})?.isFile()) return route.fulfill({path:file});
            return route.abort();
        });
        await page.goto(review.href);
        await page.evaluate(() => document.fonts.ready);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth+1));
        if (process.env.REPEAT_RECOVERY_OUTPUT) {
            await page.screenshot({path:process.env.REPEAT_RECOVERY_OUTPUT+'-'+width+'.png',animations:'disabled'});
        }
        const open = page.getByRole('link',{name:'Open checkout',exact:true});
        await expect(open).toBeVisible();
        assert.ok((await open.boundingBox()).height >= 44);
        await expect(page.getByRole('button',{name:'Add to bag',exact:true})).toHaveCount(0);
        paymentPath = new URL(await open.getAttribute('href')).pathname;
        await open.click();
        await page.waitForURL(url => url.pathname === paymentPath);
        const back = page.getByRole('link',{name:'Back to Shop again',exact:true});
        await expect(back).toBeVisible();
        await expect(back).toHaveAttribute('href',review.pathname);
        closed = true;
        await back.click();
        await page.waitForURL(review.href);
        await expect(page.getByText('$18.00 each',{exact:true})).toBeVisible();
        await expect(page.getByRole('button',{name:'Add to bag',exact:true})).toBeEnabled();
        await expect(open).toHaveCount(0);
        changedDelivery = true;
        await page.reload();
        await expect(page.getByText('Already in your bag.',{exact:true})).toBeVisible();
        const changedPaymentPath = new URL(await open.getAttribute('href')).pathname;
        assert.notEqual(changedPaymentPath, paymentPath);
        paymentPath = changedPaymentPath;
        if (process.env.REPEAT_RECOVERY_OUTPUT) {
            await page.screenshot({path:process.env.REPEAT_RECOVERY_OUTPUT+'-changed-'+width+'.png',animations:'disabled'});
        }
        await open.click();
        await page.waitForURL(url => url.pathname === paymentPath);
        await expect(page.getByText('Checking your order.',{exact:true})).toBeVisible();
        assert.deepEqual(errors,[]);
        console.log(engine.name(),width,'existing checkout, fresh repeat review and changed delivery passed');
    } finally {
        await browser.close();
    }
}
