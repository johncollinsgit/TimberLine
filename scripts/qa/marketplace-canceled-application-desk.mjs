// Build Vite and run MarketApplicationsTest with CANCELED_DESK_FIXTURES=1.
import assert from 'node:assert/strict';
import {existsSync, mkdirSync, readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';
import {chromium, webkit} from '@playwright/test';

const origin = 'https://marketsandmakers.test';
const assets = resolve('public');
const fixture = name => 'storage/framework/testing/basket-review/canceled-desk-' + name + '.html';
const pages = new Map(['open', 'closed', 'maker', 'shopper'].map(name => [name, readFileSync(fixture(name), 'utf8')]));
if (existsSync(fixture('before'))) pages.set('before', readFileSync(fixture('before'), 'utf8'));
const output = process.env.BASKET_PREVIEW_OUTPUT;
if (output) mkdirSync(output, {recursive:true});
const action = new URL(pages.get('open').match(/action="([^"]+\/review)"/)[1]);
const desk = new URL(action.href.replace(/\/\d+\/review$/, ''));

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [390, 1440]) {
            const page = await browser.newPage({viewport:{width,height:900}, reducedMotion:'reduce', serviceWorkers:'block'});
            page.setDefaultTimeout(5000);
            const errors = [];
            const submissions = [];
            let state = 'open';
            page.on('pageerror', error => errors.push(error.message));
            await page.route('**/*', route => {
                const request = route.request();
                const url = new URL(request.url());
                if (url.origin !== origin) return route.abort();
                const document = name => route.fulfill({contentType:'text/html', body:pages.get(name)});
                if (request.method() === 'POST' && url.href === action.href) {
                    submissions.push(new URLSearchParams(request.postData()));
                    return document('closed');
                }
                if (request.method() !== 'GET') return route.abort();
                if (url.pathname === desk.pathname) return document(state);
                if (url.pathname === '/markets/1/apply') return document('maker');
                if (url.pathname === '/markets/paper-fair') return document('shopper');
                if (['xhr', 'fetch'].includes(request.resourceType())) return route.fulfill({json:{}});
                const path = resolve(assets, '.' + decodeURIComponent(url.pathname));
                if (path.startsWith(assets + sep) && statSync(path, {throwIfNoEntry:false})?.isFile()) return route.fulfill({path});
                return route.abort();
            });
            const capture = async name => {
                await page.evaluate(() => document.fonts.ready);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), name + ' overflows at ' + width);
                if (output && engine === chromium) {
                    await page.screenshot({path:resolve(output, 'canceled-desk-' + name + '-' + width + '.png'), fullPage:true, animations:'disabled'});
                }
            };
            const offer = page.getByRole('button', {name:'Offer a space',exact:true});
            if (pages.has('before')) {
                state = 'before';
                await page.goto(desk.href);
                await offer.waitFor();
                await capture('before');
            }
            state = 'open';
            await page.goto(desk.href);
            await offer.click();
            await page.getByText('Date canceled.', {exact:true}).waitFor();
            assert.equal(submissions[0].get('action'), 'offer');
            assert.equal(await offer.count(), 0);
            assert.equal(await page.getByRole('button',{name:'Save booth',exact:true}).count(),0);
            await page.getByText('Application answers',{exact:true}).click();
            await page.getByText('Letterpress stationery',{exact:true}).waitFor();
            await capture('organizer');
            await page.locator('nav a[href="#booths"]').click();
            await page.getByRole('heading',{name:'Booth history'}).waitFor();
            await page.getByText('Fern Studio · A2',{exact:true}).waitFor();

            await page.goto(origin + '/markets/1/apply');
            await page.getByText('The organizer cancelled this date.',{exact:true}).waitFor();
            assert.equal(await page.getByRole('button',{name:'Confirm my attendance',exact:true}).count(),0);
            await capture('maker');
            await page.goto(origin + '/markets/paper-fair');
            await page.getByRole('heading',{name:'Canceled date',exact:true}).waitFor();
            assert.equal(await page.getByRole('link',{name:'Add to Google Calendar',exact:true}).count(),0);
            assert.equal(await page.getByRole('link',{name:'Get directions',exact:true}).count(),0);
            await capture('shopper');
            assert.deepEqual(errors, []);
            await page.close();
            console.log(engine.name(), width, 'organizer, maker and shopper cancellation views passed');
        }
    } finally {
        await browser.close();
    }
}
