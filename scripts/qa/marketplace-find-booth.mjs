// With current assets, run EventBoothsTest with FIND_BOOTH_FIXTURES=1 first.
import {chromium, expect, webkit} from '@playwright/test';
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';

const origin = 'https://market.test';
const guide = origin + '/markets/winter';
const assets = resolve('public');
const fixtures = resolve('storage/framework/testing/basket-review');
const load = name => readFileSync(resolve(fixtures, `find-booth-${name}.html`), 'utf8');
const hasBefore = statSync(resolve(fixtures, 'find-booth-before.html'), {throwIfNoEntry:false});

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [320, 390, 768, 1440]) {
            const phone = width <= 390;
            const page = await browser.newPage({viewport:{width,height:850}, hasTouch:phone, isMobile:phone,
                reducedMotion:'reduce', serviceWorkers:'block'});
            const errors = [];
            const writes = [];
            page.on('pageerror', error => errors.push(error.message));
            await page.route('**/*', route => {
                const request = route.request();
                const url = new URL(request.url());
                if (request.method() !== 'GET') {
                    writes.push(url.pathname);
                    return route.abort();
                }
                if (request.isNavigationRequest() && url.origin === origin) {
                    if (url.pathname === '/markets/winter') {
                        return route.fulfill({contentType:'text/html', body:load(url.searchParams.get('stage') || 'guide')});
                    }
                    if (url.pathname === '/markets/neighborhood-fair') {
                        return route.fulfill({contentType:'text/html', body:load('plain')});
                    }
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
            const capture = async name => {
                if (process.env.FIND_BOOTH_OUTPUT && engine === chromium && [390,1440].includes(width)) {
                    await page.screenshot({path:`${process.env.FIND_BOOTH_OUTPUT}-${name}-${width}.png`});
                }
            };
            const press = link => phone ? link.tap() : link.click();
            const directory = page.getByRole('region', {name:'Maker directory'});
            const topCard = directory.locator('#grid .card').first();
            const jump = page.getByRole('link', {name:'Find a booth', exact:true});
            const search = page.getByRole('searchbox', {name:'Search maker or booth'});
            if (hasBefore && process.env.FIND_BOOTH_OUTPUT && engine === chromium && [390,1440].includes(width)) {
                await page.goto(guide + '?stage=before');
                await fit();
                assert.equal(await jump.count(), 0);
                await capture('before');
            }
            await page.goto(guide);
            await fit();
            await expect(topCard.getByRole('heading')).toHaveText('Acorn Ceramics');
            assert.ok((await jump.boundingBox()).height >= 44);
            await capture('after');
            if (phone) await jump.tap();
            else {
                await jump.focus();
                await page.keyboard.press('Enter');
            }
            await page.waitForURL(guide + '#directory');
            assert.ok((await search.locator('xpath=..').boundingBox()).height >= 44);
            await search.fill('B2');
            await expect(topCard.getByRole('heading')).toHaveText('Pine Studio');
            await expect(topCard.getByText('Booth B2', {exact:true})).toBeVisible();
            await capture('match');
            await press(topCard.getByRole('link'));
            const profile = page.locator('#panel');
            await expect(profile.getByRole('heading', {name:'Pine Studio'})).toBeVisible();
            await expect(profile.getByText('Booth B2', {exact:true})).toBeVisible();
            await press(profile.getByRole('button', {name:'Close'}));
            await page.waitForURL(guide + '#directory');
            await search.clear();
            await press(directory.locator('.card').filter({hasText:'Pine Studio'}).getByRole('button', {name:'Save Pine Studio'}));
            await expect(topCard.getByRole('heading')).toHaveText('Pine Studio');
            await page.reload();
            await expect(topCard.getByRole('heading')).toHaveText('Pine Studio');
            await search.fill('no matching booth');
            await press(jump);
            await expect(search).toHaveValue('');
            await expect(topCard.getByRole('heading')).toHaveText('Pine Studio');

            const info = page.getByRole('button', {name:'Market info', exact:true});
            if (await info.isVisible()) {
                await press(info);
                await press(profile.getByRole('link', {name:'Find a booth'}));
                await page.waitForURL(guide + '#directory');
                await expect(profile).toBeHidden();
            }
            await page.goto(guide + '?stage=moved#directory');
            await expect(topCard.getByText('Booth C7', {exact:true})).toBeVisible();
            await search.fill('Booth B2');
            await expect(topCard.getByRole('heading')).toHaveText('Acorn Ceramics');
            assert.equal(await directory.getByText('Booth B2', {exact:true}).count(), 0);
            await page.goto(guide + '?stage=cancelled');
            assert.equal(await jump.count(), 0);
            assert.equal(await directory.getByText('Booth C7', {exact:true}).count(), 0);
            await page.goto(origin + '/markets/neighborhood-fair');
            await fit();
            await press(jump);
            await expect(search).toBeVisible();
            assert.ok((await search.boundingBox()).height >= 44);
            await search.fill('A4');
            const plain = page.locator('[data-booth-results] a').first();
            await expect(plain).toContainText('Pine Studio');
            await expect(plain.getByText('Booth A4', {exact:true})).toBeVisible();
            await search.fill('no matching booth');
            await expect(page.getByRole('status').getByText('No makers match that search.')).toBeVisible();
            assert.deepEqual(writes, []);
            assert.deepEqual(errors, []);
            await page.close();
            console.log(`${engine.name()} ${width}px directions, exact booth, saved maker, reassignment and cancellation passed`);
        }
    } finally {
        await browser.close();
    }
}
