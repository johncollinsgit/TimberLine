// Build assets and run MakerTourTest with MAKER_APPEARANCE_FIXTURES=1 first.
import {chromium, expect, webkit} from '@playwright/test';
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {basename, resolve, sep} from 'node:path';

const assets = resolve('public');
const fixtures = resolve('storage/framework/testing/basket-review');
const load = name => readFileSync(resolve(fixtures, `maker-appearance-${name}.html`), 'utf8');
const hasBefore = statSync(resolve(fixtures, 'maker-appearance-before.html'), {throwIfNoEntry:false});
const guide = new URL(load('after').match(/href="([^"]+\?maker=fern-paper-booth#directory)"/)[1]);
const home = guide.origin + '/makers/fern-paper-booth';
const tour = home + '?section=markets';

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [320,390,768,1440]) {
            const phone = width <= 390;
            const page = await browser.newPage({viewport:{width,height:900}, hasTouch:phone, isMobile:phone,
                reducedMotion:'reduce', serviceWorkers:'block'});
            const errors = [];
            const writes = [];
            let guideState = 'guide';
            page.on('pageerror', error => errors.push(error.message));
            await page.route('**/*', route => {
                const request = route.request();
                const url = new URL(request.url());
                if (request.method() !== 'GET') {
                    writes.push(url.pathname);
                    return route.abort();
                }
                if (request.isNavigationRequest() && url.origin === guide.origin) {
                    if (url.pathname === guide.pathname) {
                        return route.fulfill({contentType:'text/html', body:load(guideState)});
                    }
                    if (url.pathname === '/makers/fern-paper-booth') {
                        const name = url.searchParams.get('stage') || (url.searchParams.has('section') ? 'tour' : 'after');
                        return route.fulfill({contentType:'text/html', body:load(name)});
                    }
                }
                if (['xhr','fetch'].includes(request.resourceType())) return route.fulfill({json:{}});
                const file = resolve(assets, '.' + decodeURIComponent(url.pathname));
                if (file.startsWith(assets + sep) && statSync(file, {throwIfNoEntry:false})?.isFile()) {
                    return route.fulfill({path:file, headers:{'Access-Control-Allow-Origin':'*'}});
                }
                if (/^\/build\/assets\/[\w-]+\.(css|js)$/.test(url.pathname)) {
                    const old = resolve(fixtures, basename(url.pathname));
                    if (statSync(old, {throwIfNoEntry:false})?.isFile()) return route.fulfill({path:old});
                }
                return route.abort();
            });
            const fit = async () => {
                await page.evaluate(() => document.fonts.ready);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            };
            const capture = async name => {
                if (process.env.MAKER_APPEARANCE_OUTPUT && engine === chromium && [390,1440].includes(width)) {
                    await page.screenshot({path:`${process.env.MAKER_APPEARANCE_OUTPUT}-${name}-${width}.png`});
                }
            };
            const press = link => phone ? link.tap() : link.click();
            const next = page.getByRole('complementary', {name:'Next market'});
            const find = next.getByRole('link', {name:'Find Booth A4', exact:true});
            const roster = page.locator('#directory');
            if (hasBefore && process.env.MAKER_APPEARANCE_OUTPUT && engine === chromium && [390,1440].includes(width)) {
                await page.goto(home + '?stage=before');
                await fit();
                assert.equal(await next.count(), 0);
                await capture('before');
            }
            await page.goto(home);
            await fit();
            await expect(next.getByRole('heading')).toHaveText('Swamp Rabbit Holiday Flea');
            assert.ok((await find.boundingBox()).height >= 44);
            await capture('after');
            await press(find);
            await page.waitForURL(guide.href);
            await expect(roster.locator('[data-focused-maker]')).toContainText('Fern Paper Co.');
            await expect(roster.locator('[data-focused-maker]').getByText('Booth A4', {exact:true})).toBeVisible();
            await capture('roster');
            await page.goBack();
            await page.waitForURL(home);
            await press(page.getByRole('navigation', {name:'Profile sections'}).getByRole('link', {name:'Markets'}));
            await page.waitForURL(tour);
            await fit();
            const tourLink = page.getByRole('link', {name:'Find Booth A4', exact:true});
            assert.ok((await tourLink.boundingBox()).height >= 44);
            await expect(tourLink).toHaveAttribute('href', guide.href);
            await capture('tour');

            guideState = 'guide-moved';
            await page.goto(home + '?stage=moved');
            const moved = next.getByRole('link', {name:'Find Booth C7', exact:true});
            await expect(moved).toHaveAttribute('href', guide.href);
            await press(moved);
            await page.waitForURL(guide.href);
            await expect(roster.locator('[data-focused-maker]').getByText('Booth C7', {exact:true})).toBeVisible();
            assert.equal(await roster.getByText('Booth A4', {exact:true}).count(), 0);
            guideState = 'guide-cancelled';
            await page.reload();
            assert.equal(await roster.locator('[data-focused-maker]').count(), 0);
            assert.equal(await roster.getByText('Booth C7', {exact:true}).count(), 0);
            await page.goto(tour + '&stage=cancelled');
            await expect(page.getByRole('heading', {name:'Cancelled dates'})).toBeVisible();
            const cancelled = page.locator('.mm-stop').filter({has:page.getByRole('heading', {name:'Swamp Rabbit Holiday Flea'})});
            await expect(cancelled.getByText('Cancelled', {exact:true})).toBeVisible();
            assert.equal(await cancelled.getByRole('link', {name:/Find Booth|Directions|Add to calendar/}).count(), 0);
            await page.goto(home + '?stage=next');
            await expect(next.getByRole('link', {name:'Find Booth D11', exact:true})).toBeVisible();
            assert.deepEqual(errors, []);
            assert.deepEqual(writes, []);
            await page.close();
            console.log(`${engine.name()} ${width}px profile, tour, current booth and cancelled appearance passed`);
        }
    } finally {
        await browser.close();
    }
}
