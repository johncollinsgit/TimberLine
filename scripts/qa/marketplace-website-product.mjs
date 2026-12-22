// Render BringShopTest with WEBSITE_PICK_FIXTURES=1 and a current asset build.
import {chromium, webkit} from '@playwright/test';
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';

const fixtures = 'storage/framework/testing/marketplace-bring/website-pick-';
const fixture = name => readFileSync(fixtures + name + '.html', 'utf8');
const source = fixture('source');
const bring = new URL(source.match(/action="([^"]+)\/preview"/)[1]);
const output = process.env.WEBSITE_PICK_OUTPUT;
const assets = resolve('public');

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [320, 390, 768, 1440]) {
            const page = await browser.newPage({viewport:{width, height:864}, reducedMotion:'reduce', serviceWorkers:'block'});
            const errors = [];
            const previews = [];
            const saves = [];
            const confirmations = [];
            page.setDefaultTimeout(5500);
            page.on('pageerror', error => errors.push(error.message));
            await page.route('**/*', async route => {
                const request = route.request();
                const url = new URL(request.url());
                if (url.hostname === 'studio.example.test' && ['/mug.jpg', '/forest.jpg'].includes(url.pathname)) {
                    return route.fulfill({path:resolve('public/images/marketplace/categories/ceramics.jpg')});
                }
                if (url.origin !== bring.origin) return route.abort();
                const render = stage => route.fulfill({contentType:'text/html; charset=utf-8', body:fixture(stage)});
                if (request.method() === 'POST') {
                    const fields = await new Response(request.postDataBuffer(), {
                        headers:{'content-type':request.headers()['content-type']},
                    }).formData();
                    if (url.pathname === bring.pathname + '/preview') {
                        previews.push(fields);
                        return render(previews.length === 1 ? 'failed' : 'picker');
                    }
                    if (url.pathname === bring.pathname + '/save') {
                        saves.push(fields);
                        return request.isNavigationRequest() ? render('review') : route.fulfill({json:{revision:'fixture-'+saves.length}});
                    }
                    if (url.pathname === bring.pathname + '/confirm') {
                        confirmations.push(fields);
                        return render('saved');
                    }
                    return route.abort();
                }
                if (request.isNavigationRequest() && url.pathname === '/before-qa') return render('before');
                if (request.isNavigationRequest() && url.pathname === '/collections-qa') {
                    return route.fulfill({contentType:'text/html; charset=utf-8',
                        body:readFileSync('storage/framework/testing/marketplace-bring/picker.html','utf8')});
                }
                if (request.isNavigationRequest() && url.pathname === bring.pathname) return render('source');
                const file = resolve(assets, '.' + decodeURIComponent(url.pathname));
                if (file.startsWith(assets + sep) && statSync(file, {throwIfNoEntry:false})?.isFile()) return route.fulfill({path:file});
                return route.abort();
            });
            const capture = async stage => {
                await page.evaluate(() => document.fonts.ready);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                if (output && engine === chromium) await page.screenshot({path:output+'-'+stage+'-'+width+'.png', animations:'disabled'});
            };
            if (output && statSync(fixtures + 'before.html', {throwIfNoEntry:false})) {
                await page.goto(bring.origin+'/before-qa');
                await page.getByRole('heading', {name:'Collections'}).waitFor();
                await capture('before');
            }
            await page.goto(bring.href);
            const website = page.getByRole('textbox', {name:'Product or collection link'});
            const preview = page.getByRole('button', {name:'Preview this page'});
            await website.fill('studio.example.test/products/mug');
            await page.locator('input[name=permission]:visible').check();
            await preview.click();
            const manual = page.getByRole('link', {name:'Add a product by hand'});
            await manual.waitFor();
            assert.match(await manual.getAttribute('href'), /\?tab=products#new-product$/);
            assert.equal(await website.inputValue(), 'studio.example.test/products/mug');
            assert.equal(await website.getAttribute('aria-invalid'), 'true');
            await capture('failed');
            assert.equal(await page.locator('input[name=permission]:visible').isChecked(), false);
            await page.locator('input[name=permission]:visible').check();
            await preview.click();
            const picker = page.locator('[data-direct-product]');
            await picker.waitFor();
            await picker.getByText('Studio mug', {exact:true}).waitFor();
            const cover = picker.getByRole('img', {name:'Studio mug'});
            await cover.evaluate(element => element.decode());
            const forest = picker.getByRole('checkbox', {name:/Forest.*28\.00/});
            const sand = picker.getByRole('checkbox', {name:/Sand.*24\.00/});
            assert.ok(await forest.isVisible() && await sand.isVisible());
            assert.equal(await picker.locator('[name="selected[]"]:checked').count(), 0);
            assert.ok(await forest.evaluate(input => input.closest('label').offsetHeight >= 44));
            const review = picker.getByRole('button', {name:'Review picks'});
            assert.ok(await review.isDisabled());
            await capture('picker');
            await forest.check();
            const picked = await forest.inputValue();
            await picker.getByText('Saved privately', {exact:true}).waitFor();
            assert.deepEqual(saves[0].getAll('selected[]'), [picked]);
            await review.click();
            await page.getByRole('heading', {name:'Review your picks'}).waitFor();
            assert.deepEqual(saves.at(-1).getAll('selected[]'), [picked]);
            assert.equal(saves.at(-1).get('next'), 'review');
            assert.ok(await page.getByText('Forest', {exact:true}).isVisible());
            assert.equal(await page.getByText('Sand', {exact:true}).count(), 0);
            const create = page.getByRole('button', {name:'Create private drafts'});
            await create.click();
            assert.equal(confirmations.length,0);
            await page.locator('[name=confirm]').check();
            await create.click();
            await page.getByText('Studio mug', {exact:true}).first().waitFor();
            assert.equal(confirmations.length,1);
            assert.equal(confirmations[0].get('confirm'),'1');
            await page.goto(bring.origin+'/collections-qa');
            const collection = page.locator('[data-collection]').first();
            await collection.locator('summary').first().click();
            await collection.locator('[data-collection-check]').check();
            assert.equal(await page.locator('#bring-count').innerText(),'3 chosen');
            await page.getByText('Saved privately', {exact:true}).waitFor();
            assert.deepEqual(errors,[]);
            await page.close();
            console.log(engine.name(), width, 'website retry, direct options and private draft passed');
        }
    } finally {
        await browser.close();
    }
}
