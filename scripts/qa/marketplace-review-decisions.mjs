// Export ProductReviewsTest fixtures with REVIEW_DECISION_FIXTURES=1 first.
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {createServer} from 'node:http';
import {resolve, sep} from 'node:path';
import {chromium, expect, webkit} from '@playwright/test';

const assets = resolve('public');
const read = name => readFileSync('storage/framework/testing/basket-review/review-decision-'+name+'.html','utf8');
const before = read('before');
const notices = read('notifications');
const review = read('review');
const original = 'https://feedback.market.test';
const alertsPath = '/account/notifications';
const target = new URL(review.match(/action="([^"]+\/orders\/\d+\/lines\/\d+\/review)"/)[1]).pathname;
let posted = 0;
const server = createServer((req,res) => {
    const path = new URL(req.url,origin).pathname;
    if (req.method === 'POST' && /^\/account\/notifications\/[a-f0-9]{64}\/review$/.test(path)) {
        posted++;
        res.writeHead(303,{Location:target});
        res.end();
        return;
    }
    const body = path === '/before' ? before : path === alertsPath ? notices : path === target ? review : null;
    res.writeHead(body ? 200 : 404,{'Content-Type':'text/html; charset=utf-8'});
    res.end(body?.replaceAll(original,origin));
});
await new Promise(resolve => server.listen(0,'127.0.0.1',resolve));
const origin = 'http://127.0.0.1:'+server.address().port;

try {
    for (const [engine,width] of [[webkit,320],[webkit,390],[chromium,1440]]) {
        const browser = await engine.launch();
        try {
            const page = await browser.newPage({viewport:{width,height:900},hasTouch:width < 500,
                reducedMotion:'reduce',serviceWorkers:'block'});
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            await page.route('**/*', route => {
                const request = route.request();
                const url = new URL(request.url());
                if (url.origin !== origin) return route.abort();
                if (request.isNavigationRequest()) return route.continue();
                const file = resolve(assets,'.'+decodeURIComponent(url.pathname));
                if (file.startsWith(assets+sep) && statSync(file,{throwIfNoEntry:false})?.isFile()) return route.fulfill({path:file});
                return route.abort();
            });
            const shot = async name => {
                await page.evaluate(() => document.fonts.ready);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth+1));
                if (process.env.REVIEW_DECISION_OUTPUT) {
                    await page.screenshot({path:resolve(process.env.REVIEW_DECISION_OUTPUT,name+'-'+width+'.png'),animations:'disabled'});
                }
            };
            await page.goto(origin+'/before');
            await expect(page.getByRole('button',{name:'View my review',exact:true})).toHaveCount(0);
            await shot('before');
            await page.goto(origin+alertsPath);
            await shot('after');
            const notice = page.locator('.market-notices li').filter({hasText:'Your review was approved.'});
            const open = notice.getByRole('button',{name:'View my review',exact:true});
            await expect(open).toBeVisible();
            assert.ok((await open.boundingBox()).height>=44);
            await expect(notice.getByText('The handle was too small for me.')).toHaveCount(0);
            const previous = posted;
            await open.click();
            await page.waitForURL(origin+target);
            assert.equal(posted,previous+1);
            await expect(page.getByText('The handle was too small for me.',{exact:true})).toBeVisible();
            await expect(page.getByText(/Review stamp earned/)).toBeVisible();
            const help = page.locator('[data-private-order-help]');
            await expect(help).toBeHidden();
            await page.getByText('Report a problem privately',{exact:true}).click();
            await expect(help.getByRole('button',{name:'Send to support'})).toBeVisible();
            assert.equal(posted,previous+1);
            await shot('review');
            await page.getByRole('link',{name:'Back to alerts',exact:true}).click();
            await expect(page.locator('li:target')).toContainText('Your review was approved.');
            assert.equal(new URL(page.url()).searchParams.get('page'),'1');
            assert.equal(posted,previous+1);
            assert.deepEqual(errors,[]);
            console.log(engine.name(),width,'private decision to the exact verified review passed');
        } finally {
            await browser.close();
        }
    }
} finally {
    server.close();
}
