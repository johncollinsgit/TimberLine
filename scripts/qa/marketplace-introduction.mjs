// Build Vite, then run CommunityTest with INTRO_FIXTURES=1. Optionally supply an earlier intro-old.html.
import { chromium, webkit } from '@playwright/test';
import { existsSync, readFileSync } from 'node:fs';
import { resolve, sep } from 'node:path';
import assert from 'node:assert/strict';

const origin = 'https://community-market.test';
const root = resolve('public');
const fixture = name => 'storage/framework/testing/basket-review/intro-' + name + '.html';
const output = process.env.INTRO_OUTPUT;
for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [390, 1440, 320, 768]) {
            const page = await browser.newPage({ viewport: { width, height: width > 800 ? 900 : 844 }, serviceWorkers: 'block' });
            page.setDefaultTimeout(5000);
            let removed = false;
            const errors = [], submissions = [];
            page.on('pageerror', e => errors.push(e.message));
            await page.route('**/*', async route => {
                const request = route.request(), url = new URL(request.url());
                if (url.origin !== origin) return route.abort();
                const show = name => route.fulfill({contentType: 'text/html', body: readFileSync(fixture(name))});
                if (request.method() === 'POST') {
                    assert.match(url.pathname, /^\/organizer\/markets\/\d+\/story$/);
                    submissions.push(request.postData());
                    return show('roster');
                }
                if (url.pathname === '/organizer') return show('roster');
                if (/^\/organizer\/markets\/\d+\/story$/.test(url.pathname)) return show(removed ? 'unavailable' : 'form');
                if (['/old','/post','/changed'].includes(url.pathname)) return show(url.pathname.slice(1));
                const path = resolve('public', '.' + url.pathname);
                if (!path.startsWith(root + sep) || !existsSync(path)) return route.abort();
                return route.fulfill({ path });
            });
            const capture = async name => {
                await page.evaluate(() => document.fonts.ready);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), name+' overflow '+width);
                if (output && engine === chromium) await page.screenshot({ path: output+'-'+name+'-'+width+'.png', animations: 'disabled' });
            };
            if (existsSync(fixture('old'))) {
                await page.goto(origin+'/old');
                await capture('old');
            }
            await page.goto(origin+'/organizer');
            await page.locator('[popovertarget="mb-date-tools"]').first().click();
            for (const label of ['Details','Invite','Pickups','Roster']) {
                await page.getByRole('button',{name:label,exact:true}).and(page.locator('.event-tabs button')).click();
                assert.equal(await page.locator('.event-work > details:visible').count(),1);
            }
            const start = page.getByRole('link', {name: 'Introduce Clay Studio'});
            await start.scrollIntoViewIfNeeded();
            await capture('roster');
            const removal = page.locator('.roster-actions summary');
            assert.ok(!(await page.getByRole('button',{name:'Confirm removal'}).isVisible()));
            await removal.click();
            await page.getByRole('button',{name:'Confirm removal'}).waitFor();
            await removal.click();
            await start.click();
            const vendor = new URL(page.url()).searchParams.get('introduce');
            assert.ok(vendor);
            const body = page.locator('textarea[name=body]');
            assert.equal(await page.locator('[name=vendor]').inputValue(), vendor);
            assert.ok(await page.locator('.studio-feature img').evaluate(i => i.naturalWidth > 0));
            await capture('new');
            await body.fill('Clay Studio is bringing a new series of breakfast bowls.');
            await page.reload();
            assert.match(await body.inputValue(), /breakfast bowls/);
            removed = true;
            await page.reload();
            assert.equal(await page.getByRole('button', {name: 'Submit for review'}).count(), 0);
            assert.ok(await body.isVisible() && !(await body.isEditable()));
            assert.match(await body.inputValue(), /breakfast bowls/);
            await capture('unavailable');
            removed = false;
            await page.reload();
            await page.getByRole('button', {name: 'Submit for review'}).click();
            await page.locator('#mb-date-tools').waitFor({state: 'attached'});
            assert.equal(submissions.length, 1);
            for (const part of ['name="vendor"\r\n\r\n'+vendor, 'introduction', 'breakfast bowls']) assert.ok(submissions[0].includes(part));
            await page.goto(origin+'/post');
            await page.getByRole('link', {name:/Visit maker/}).waitFor();
            await capture('post');
            await page.goto(origin+'/changed');
            assert.equal(await page.getByRole('link', {name:/Visit maker/}).count(), 0);
            await page.getByRole('link', {name:/Market details/}).waitFor();
            assert.ok(!(await page.locator('.studio-original p').isVisible()));
            await capture('changed');
            const composer = page.locator('#comments .community-form');
            await composer.scrollIntoViewIfNeeded();
            await capture('reply');
            const field = composer.locator('textarea');
            assert.ok((await field.boundingBox()).width >= (await composer.boundingBox()).width - 30);
            await field.fill('Are the bowls dishwasher safe?');
            await composer.locator('summary').filter({hasText:'Add a photo'}).click();
            await composer.locator('input[type=file]').setInputFiles('public/images/marketplace/categories/ceramics.jpg');
            await composer.locator('input[name=alt]').fill('Speckled bowl');
            assert.equal(await composer.locator('input[name=feature_consent]').isChecked(), false);
            assert.ok(await composer.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
            await composer.locator('summary').filter({hasText:'Public name'}).click();
            await composer.locator('input[name=public_name]').fill('Neighbor');
            assert.match(await field.inputValue(), /dishwasher/);
            await page.locator('.studio-original summary').click();
            assert.ok(await page.locator('.studio-original p').isVisible());
            assert.deepEqual(errors, []);
            await page.close();
            console.log(engine.name(), width, 'passed');
        }
    } finally { await browser.close(); }
}
