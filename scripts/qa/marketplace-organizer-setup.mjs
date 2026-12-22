// Render the focused OrganizerDashboardTest with BASKET_ORGANIZER_SETUP_FIXTURES=1.
import {chromium, expect, webkit} from '@playwright/test';
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';

const assets = resolve('public');
const fixtures = resolve('storage/framework/testing/basket-review');
const load = name => readFileSync(resolve(fixtures, `organizer-setup-${name}.html`), 'utf8');
const hasBefore = statSync(resolve(fixtures, 'organizer-setup-before.html'), {throwIfNoEntry:false});
const origin = 'https://marketsandmakers.test';
const start = origin + '/organizer/setup';
const event = 'Paper & Print Fair';
const eventLink = new URL(load('matches').match(/href="([^"]+claim_market=[^"]+)"/)[1].replaceAll('&amp;', '&'));
const eventId = eventLink.searchParams.get('claim_market');

for (const [name,engine] of Object.entries({chromium,webkit})) {
    const browser = await engine.launch();
    try {
        for (const width of [320,390,768,1440]) {
            const phone = width <= 390;
            const page = await browser.newPage({viewport:{width,height:900}, hasTouch:phone, isMobile:phone,
                reducedMotion:'reduce', serviceWorkers:'block', javaScriptEnabled:width !== 320});
            const writes = [];
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            await page.route('**/*', route => {
                const request = route.request();
                const url = new URL(request.url());
                if (request.isNavigationRequest() && url.origin === origin && url.pathname === '/organizer/setup') {
                    if (request.method() === 'POST') {
                        writes.push(new URLSearchParams(request.postData()));
                        return route.fulfill({contentType:'text/html', body:load('receipt')});
                    }
                    const query = url.searchParams;
                    const view = query.get('fixture') || (query.has('claim_market') ? 'selected'
                        : query.get('view') === 'unlisted' ? 'unlisted'
                        : query.get('view') === 'requests' ? 'receipt'
                        : query.get('q') ? 'matches' : 'search');
                    return route.fulfill({contentType:'text/html', body:load(view)});
                }
                if (['xhr','fetch'].includes(request.resourceType())) return route.fulfill({json:{}});
                const file = resolve(assets, '.' + decodeURIComponent(url.pathname));
                if (file.startsWith(assets + sep) && statSync(file, {throwIfNoEntry:false})?.isFile()) {
                    return route.fulfill({path:file, headers:{'Access-Control-Allow-Origin':'*'}});
                }
                return route.abort();
            });
            const fit = async () => {
                await page.evaluate(() => document.fonts.ready);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            };
            const capture = async stage => {
                if (process.env.BASKET_ORGANIZER_SETUP_OUTPUT && engine === chromium && [390,1440].includes(width)) {
                    await page.screenshot({path:`${process.env.BASKET_ORGANIZER_SETUP_OUTPUT}-${stage}-${width}.png`});
                }
            };
            const press = locator => phone ? locator.tap() : locator.click();
            if (hasBefore && process.env.BASKET_ORGANIZER_SETUP_OUTPUT && engine === chromium && [390,1440].includes(width)) {
                await page.goto(start+'?fixture=before');
                await fit();
                await capture('before');
                await page.goto(start+'?fixture=before-receipt');
                await capture('before-receipt');
            }

            await page.goto(start);
            await fit();
            const search = page.getByRole('searchbox', {name:'Market name, town or venue'});
            await search.fill('Easley');
            await press(page.getByRole('button', {name:'Search',exact:true}));
            await page.waitForURL(/q=Easley/);
            await expect(page.getByRole('link', {name:/River Art Weekend/})).toHaveCount(0);
            await press(page.getByRole('link', {name:/Paper & Print Fair/}));
            await page.waitForURL(eventLink.href);
            await fit();
            const evidence = page.getByRole('textbox', {name:'How can we verify you organize this market?'});
            const change = page.getByRole('link', {name:'Change market'});
            await expect(evidence).toBeVisible();
            assert.ok((await change.boundingBox()).height >= 44);
            await expect(search).toHaveCount(0);
            await expect(page.locator('input[name=requested_name]')).toHaveCount(0);
            await capture('after');
            await press(change);
            await expect(search).toHaveValue('Easley');
            await expect(evidence).toHaveCount(0);
            await press(page.getByRole('link', {name:'My market isn’t listed'}));
            await expect(page.getByRole('textbox', {name:'Market name',exact:true})).toBeVisible();
            await expect(page.locator('input[name=market_id]')).toHaveCount(0);
            await press(page.getByRole('link', {name:'Back to market search'}));
            await press(page.getByRole('link', {name:/Paper & Print Fair/}));
            await press(page.getByRole('button', {name:'Submit request'}));
            assert.equal(writes.length, 0);
            await evidence.fill('I coordinate this fictional fair.');
            await press(page.getByRole('button', {name:'Submit request'}));
            const pending = page.getByRole('region', {name:'Your requests'});
            await expect(pending.getByText(event, {exact:true})).toBeVisible();
            await expect(pending.getByText('Awaiting review')).toBeVisible();
            await expect(pending.getByRole('link', {name:'Open market dashboard'})).toHaveCount(0);
            await expect(evidence).toHaveCount(0);
            assert.equal(writes.length, 1);
            assert.equal(writes[0].get('market_id'), eventId);
            assert.equal(writes[0].get('requested_name'), null);
            await page.goto(start+'?view=requests#requests');
            await fit();
            await capture('receipt');
            await page.goto(start+'?fixture=approved#requests');
            const dashboard = pending.getByRole('link', {name:'Open market dashboard'});
            await expect(dashboard).toBeVisible();
            assert.equal(new URL(await dashboard.getAttribute('href')).searchParams.get('date'), eventId);
            assert.deepEqual(errors, []);
            await page.close();
            console.log(name, width, 'passed');
        }
    } finally {
        await browser.close();
    }
}
