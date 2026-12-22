// Render MarketApplicationsTest and OrganizerBasketDashboardTest with QUEUE_CAPTURE=1 and a current asset build.
import {chromium, webkit} from '@playwright/test';
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';

const output = process.env.QUEUE_OUTPUT;
const panels = 'storage/framework/testing/basket-review/organizer-queue-';
const fixture = name => readFileSync(panels + name + '.html', 'utf8');
const root = resolve('public') + sep;
const dashboard = fixture('dashboard');
const review = new URL(dashboard.match(/href="([^"]+\/applications\?queue=review)#review"/)[1]);
const setupDashboard = fixture('setup-dashboard');
const setupUrl = new URL(setupDashboard.match(/href="([^"]+\/applications\?settings=1)#settings"/)[1]);
const available = fixture('review');
const offer = fixture('maker-offer');
const formAction = offer.match(/action="([^"]+\/markets\/\d+\/apply)\/(\d+)"/);
const apply = new URL(formAction[1]);
const assign = fixture('assign');
const makerId = formAction[2];

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [320, 390, 768, 1440]) {
            const page = await browser.newPage({viewport:{width, height:844}, reducedMotion:'reduce', serviceWorkers:'block'});
            const actions = [];
            const errors = [];
            let assigned = false;
            page.on('pageerror', error => errors.push(error.message));
            page.setDefaultTimeout(5500);
            await page.route('**/*', async route => {
                const request = route.request();
                const url = new URL(request.url());
                if (url.origin !== review.origin && url.origin !== setupUrl.origin) return route.abort();
                if (request.isNavigationRequest()) {
                    let body;
                    if (request.method() === 'POST') {
                        actions.push([url.pathname, new URLSearchParams(request.postData())]);
                        if (url.pathname.endsWith('/review')) body = fixture('after-offer');
                        if (url.pathname.startsWith(apply.pathname + '/')) body = fixture('maker-unassigned');
                        if (url.pathname.endsWith('/booths')) {
                            assigned = true;
                            body = fixture('assigned');
                        }
                    } else if (url.pathname === '/dashboard-qa') body = dashboard;
                    else if (url.pathname === '/setup-qa') body = setupDashboard;
                    else if (url.href === setupUrl.href) body = fixture('setup-settings');
                    else if (url.pathname === '/before-qa') body = fixture('before');
                    else if (url.pathname === apply.pathname) body = assigned ? fixture('maker-confirmed') : offer;
                    else if (url.pathname === review.pathname) {
                        if (url.searchParams.has('booth_maker')) body = fixture('assign');
                        else if (url.searchParams.get('queue') === 'follow-up') body = fixture('follow-up');
                        else if (url.searchParams.get('queue') === 'review') body = url.searchParams.has('application') ? fixture('next') : available;
                        else body = url.searchParams.has('application') ? fixture('confirmed-review') : fixture('all');
                    }
                    if (body) return route.fulfill({contentType:'text/html; charset=utf-8', body});
                }
                const file = resolve(root, '.' + decodeURIComponent(url.pathname));
                if (request.method() === 'GET' && file.startsWith(root) && statSync(file, {throwIfNoEntry:false})?.isFile()) {
                    return route.fulfill({path:file});
                }
                return route.abort();
            });
            const capture = async (name, selector) => {
                await page.evaluate(() => document.fonts.ready);
                if (selector) await page.locator(selector).evaluate(element => element.scrollIntoView({block:'start'}));
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                if (engine === chromium && output) await page.screenshot({path:output + '-' + name + '-' + width + '.png', animations:'disabled'});
            };
            if (output && statSync(panels + 'before.html', {throwIfNoEntry:false})) {
                await page.goto(review.origin + '/before-qa');
                await capture('before', '#review');
            }
            await page.goto(setupUrl.origin + '/setup-qa');
            const setup = page.getByRole('link', {name: 'Set up applications Listing only'});
            await setup.waitFor();
            await capture('setup-dashboard', '.mb-date-actions');
            await setup.click();
            await page.waitForURL(url => url.searchParams.get('settings') === '1' && url.hash === '#settings');
            assert.equal(await page.locator('#settings').evaluate(details => details.open), true);
            await page.locator('#call-settings input[value=hosted]').check();
            assert.ok(await page.locator('input[name=closes_at]').isVisible());
            await capture('setup-form', '#settings');
            await page.goto(review.origin + '/dashboard-qa');
            await page.locator('.mb-date-actions').getByRole('link', {name:/Applications/}).click();
            const list = page.locator('#review');
            assert.equal(await list.locator('.review-entry').count(), 2);
            assert.equal(await list.getByRole('link', {name:/To review/}).getAttribute('aria-current'), 'page');
            const tabSizes = await list.locator('.review-queues a').evaluateAll(links => links.map(link => link.getBoundingClientRect()));
            assert.ok(tabSizes.every(tab => tab.height >= 44 && Math.abs(tab.width - tabSizes[0].width) <= 1));
            if (width <= 390) {
                const field = await list.getByRole('searchbox').boundingBox();
                const tabs = await list.locator('.review-queues').boundingBox();
                assert.ok(field.height >= 44 && field.width >= tabs.width - 1);
            }
            await list.getByRole('searchbox').fill('pine');
            assert.equal(await list.locator('.review-entry:visible').count(), 1);
            await list.getByRole('searchbox').clear();
            const first = list.locator('#application-' + makerId);
            await first.locator('summary').first().click();
            await first.getByText('Application answers', {exact:true}).click();
            assert.ok(await first.getByText('Letterpress stationery', {exact:true}).isVisible());
            await capture('review', '#review');
            await first.getByRole('button', {name:'Offer a space'}).click();
            const next = first.getByRole('link', {name:'Next application'});
            await next.waitFor();
            assert.equal(actions[0][1].get('queue'), 'review');
            assert.equal(actions[0][1].get('action'), 'offer');
            await capture('after-offer', '#review');
            await next.click();
            assert.equal(await list.locator('.review-entry[open] strong').first().innerText(), 'Pine & Ink');
            await list.getByRole('link', {name:/Follow-up/}).click();
            assert.match(await list.locator('.review-entry:visible').allTextContents().then(rows => rows.join(' ')), /Linwood Studio/);
            await list.getByRole('link', {name:/All applications/}).click();
            await list.getByLabel('Status').selectOption('confirmed');
            assert.equal(await list.locator('.review-entry:visible').count(), 1);
            await page.goto(apply.href);
            await page.getByRole('button', {name:'Confirm my attendance'}).click();
            await page.getByText('Booth pending',{exact:true}).waitFor();
            assert.equal(actions[1][1].get('action'), 'confirm');
            await page.goto(review.origin + review.pathname + '?application=' + makerId + '#application-' + makerId);
            await first.getByRole('link', {name:'Assign booth'}).click();
            const booth = page.locator('#booth-maker-' + makerId);
            await booth.locator('select[name=booth]').selectOption('A4');
            await booth.getByRole('button', {name:'Save booth'}).click();
            await page.getByText('A4 · current', {exact:true}).waitFor({state:'attached'});
            assert.equal(actions[2][1].get('maker_id'), makerId);
            assert.equal(actions[2][1].get('booth'), 'A4');
            await page.goto(apply.href);
            await page.getByText('Booth A4',{exact:true}).waitFor();
            await capture('maker-booth');
            assert.deepEqual(errors, []);
            await page.close();
            console.log(engine.name(), width, 'review, follow-up, next application and maker booth passed');
        }
    } finally {
        await browser.close();
    }
}
