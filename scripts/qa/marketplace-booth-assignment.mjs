// Run the same-application MarketApplicationsTest with REVIEW_CAPTURE=booth-return after building Vite.
// Browser fixtures exercise navigation and form submissions. The HTTP test verifies database writes.
import {chromium, webkit} from '@playwright/test';
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';

const base = 'https://marketsandmakers.test';
const assets = resolve('public') + sep;
const read = name => readFileSync('storage/framework/testing/basket-review/organizer-' + name + '.html', 'utf8');
const stages = ['review','offered','maker','confirmed','assign','saved','conflict','reassigned','updated-review','maker-booth'];
const html = Object.fromEntries(stages.map(stage => [stage, read('booth-return-' + stage)]));
const action = html.assign.match(/action="([^"]+\/applications\/booths)"/)[1];
const manage = action.slice(0, -'/booths'.length);
const makerId = html.assign.match(/id="booth-maker-(\d+)"/)[1];
const booth = manage + '?booth_maker=' + makerId + '#booth-maker-' + makerId;
const application = manage + '?application=' + makerId + '#application-' + makerId;
const makerForm = html.maker.match(/action="([^"]+\/apply\/\d+)"/)[1];
const makerApply = makerForm.slice(0, makerForm.lastIndexOf('/'));

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        const page = await browser.newPage({hasTouch:true, reducedMotion:'reduce', serviceWorkers:'block'});
        page.setDefaultTimeout(6000);
        let stage, writes, errors;
        page.on('pageerror', error => errors.push(error.message));
        await page.route('**/*', async route => {
            const request = route.request();
            const url = new URL(request.url());
            if (request.method() === 'POST' && request.isNavigationRequest()) {
                const fields = new URLSearchParams(request.postData());
                writes.push({url:url.href, fields});
                const navigate = destination => route.fulfill({
                    contentType:'text/html', body:'<script>location.replace(' + JSON.stringify(destination) + ')</script>',
                });
                if (url.href === action && stage === 'confirmed') {
                    stage = 'saved';
                    return navigate(booth);
                }
                if (url.href === action) {
                    stage = stage === 'saved' ? 'conflict' : 'reassigned';
                    return navigate(booth);
                }
                if (url.href === makerForm) {
                    stage = 'confirmed';
                    return navigate(application);
                }
                if (url.pathname.endsWith('/review')) {
                    stage = 'offered';
                    return navigate(application);
                }
            }
            if (url.origin === base && request.isNavigationRequest()) {
                let name = stage;
                if (url.searchParams.has('booth_maker') && stage === 'confirmed') name = 'assign';
                if (url.searchParams.has('application') && stage === 'reassigned') name = 'updated-review';
                if (url.href === makerApply) name = stage === 'reassigned' ? 'maker-booth' : 'maker';
                if (url.pathname === '/before-booth' && process.env.BOOTH_BASELINE) {
                    return route.fulfill({contentType:'text/html', body:read(process.env.BOOTH_BASELINE)});
                }
                if (html[name]) return route.fulfill({contentType:'text/html', body:html[name]});
            }
            if (request.method() !== 'GET') return route.abort();
            if (['fetch','xhr'].includes(request.resourceType())) return route.fulfill({json:{}});
            const file = resolve('public', '.' + decodeURIComponent(url.pathname));
            if (file.startsWith(assets) && statSync(file, {throwIfNoEntry:false})?.isFile()) {
                return route.fulfill({path:file, headers:{'Access-Control-Allow-Origin':'*'}});
            }
            return route.abort();
        });
        for (const width of [320, 390, 768, 1440]) {
            stage = 'review';
            writes = [];
            errors = [];
            await page.setViewportSize({width, height:844});
            const capture = async (name, selector) => {
                const target = page.locator(selector);
                await target.scrollIntoViewIfNeeded();
                await page.evaluate(() => document.fonts.ready);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                if (engine === chromium && process.env.BOOTH_OUTPUT) {
                    await page.screenshot({path:process.env.BOOTH_OUTPUT + '-' + name + '-' + width + '.png', animations:'disabled'});
                }
            };
            if (process.env.BOOTH_BASELINE) {
                await page.goto(base + '/before-booth');
                await capture('before', 'form[id^=booth-maker-]');
            }
            await page.goto(manage);
            await page.locator('.review-entry > summary').tap();
            await page.getByText('Application answers', {exact:true}).tap();
            assert.ok(await page.getByText('Letterpress stationery', {exact:true}).isVisible());
            await page.getByRole('button', {name:'Offer a space'}).tap();
            await page.getByText('Awaiting confirmation', {exact:true}).waitFor();
            assert.equal(writes.at(-1).fields.get('action'), 'offer');
            assert.equal(await page.getByRole('link', {name:'Assign booth'}).count(), 0);

            await page.goto(makerApply);
            await page.getByRole('button', {name:'Confirm my attendance'}).tap();
            await page.getByRole('link', {name:'Assign booth'}).waitFor();
            assert.equal(writes.at(-1).fields.get('action'), 'confirm');
            await page.getByRole('link', {name:'Assign booth'}).tap();
            await page.waitForURL(booth);
            const row = page.locator('#booth-maker-' + makerId);
            const select = row.getByRole('combobox', {name:'Booth for Linwood Studio'});
            const save = row.getByRole('button', {name:'Save booth'});
            assert.ok((await save.boundingBox()).height >= 44);
            await select.selectOption('A4');
            await save.tap();
            await row.getByRole('status').getByText('Booth A4 saved.').waitFor();
            assert.equal(writes.at(-1).fields.get('booth'), 'A4');
            assert.equal(await select.inputValue(), 'A4');
            await capture('saved', '#booth-maker-' + makerId);
            const estimate = page.locator('.booking-estimate');
            assert.equal(await estimate.getByRole('link', {name:'View booth pricing'}).isVisible(), false);
            await estimate.locator('summary').tap();
            assert.ok((await estimate.getByRole('link', {name:'View booth pricing'}).boundingBox()).height >= 44);
            await estimate.locator('summary').tap();

            await select.selectOption('A5');
            await save.tap();
            await row.getByRole('alert').getByText(/roster changed/).waitFor();
            assert.equal(await select.inputValue(), 'A4');
            await capture('conflict', '#booth-maker-' + makerId);
            await select.selectOption('A5');
            await save.tap();
            await row.getByRole('status').getByText('Booth A5 saved.').waitFor();
            assert.equal(writes.at(-1).fields.get('previous'), 'A4');
            await row.getByRole('link', {name:'Back to application'}).tap();
            await page.waitForURL(application);
            await page.getByText('Booth A5', {exact:true}).waitFor();
            await page.goto(makerApply);
            await page.getByText('Booth A5',{exact:true}).waitFor();
            assert.equal(await page.getByText('Internal note', {exact:true}).count(), 0);
            assert.deepEqual(errors, []);
        }
        console.log(engine.name(), 'verified offer, maker confirmation, booth assignment, conflict and reassignment at four widths');
    } finally {
        await browser.close();
    }
}
