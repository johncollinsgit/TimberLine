// Render synthetic fixtures first with MARKETPLACE_BRING_FIXTURES=1 php vendor/bin/pest tests/Feature/Marketplace/BringShopTest.php
import { chromium, webkit } from 'playwright';
import fs from 'node:fs';
import {resolve, sep} from 'node:path';
import assert from 'node:assert/strict';

const directory = 'storage/framework/testing/marketplace-bring/';
const output = process.env.CONNECTED_PICKER_OUTPUT;
const html = name => fs.readFileSync(directory+name+'.html','utf8');
const assets = resolve('public');
for(const [name, engine] of Object.entries({chromium, webkit})) {
    const browser = await engine.launch();
    try {
        for (const width of [320, 360, 390, 1200, 1440]) {
            const page = await browser.newPage({viewport:{width, height:870},isMobile:width<500,hasTouch:width<500,serviceWorkers:'block'});
            page.setDefaultTimeout(5000);
            const errors = [];
            let saved = 0, finalPicks, connected = false, refresh;
            page.on('pageerror', error => errors.push(error.message));
            await page.route('**/*', route => {
                const url = new URL(route.request().url());
                if (url.pathname.endsWith('/save') && route.request().method() === 'POST') {
                    if (route.request().isNavigationRequest()) {
                        finalPicks = new URLSearchParams(route.request().postData());
                        return route.fulfill({contentType:'text/html',body:html(connected ? 'connected-review' : 'review')});
                    }
                    saved++;
                    return route.fulfill({json:{revision:'fixture-'+saved}});
                }
                if (url.pathname === '/ash.jpg' || url.pathname.endsWith('pottery-workbench.webp')) {
                    return route.fulfill({path:'public/images/marketplace/pottery-workbench.webp'});
                }
                if (url.pathname.endsWith('/preview') && route.request().method() === 'POST') {
                    refresh = route.request().postData();
                    return route.fulfill({contentType:'text/html',body:html('connected-refreshed')});
                }
                if (['/source','/picker','/review','/connected-before','/connected-picker','/connected-stale'].includes(url.pathname)) {
                    return route.fulfill({contentType:'text/html',body:html(url.pathname.slice(1))});
                }
                const file = resolve(assets, '.' + url.pathname);
                if (file.startsWith(assets+sep) && fs.statSync(file,{throwIfNoEntry:false})?.isFile()) return route.fulfill({path:file});
                return route.abort();
            });
            for (const view of ['source','review','picker']) {
                await page.goto('https://marketsandmakers.test/'+view);
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), true, name+' '+view+' overflow at '+width);
                await page.evaluate(() => document.fonts.ready);
                if(width === 390) await page.screenshot({path:directory+name+'-'+view+'.png', fullPage:true});
                if(view === 'source') {
                    const preview = page.getByRole('button', {name:'Preview this page'});
                    assert.ok(await preview.evaluate(el => el.getBoundingClientRect().bottom <= innerHeight));
                    assert.match(await page.getByText('Choose market dates').getAttribute('href'), /\/markets\/plan$/);
                    await page.locator('summary').filter({hasText:'Upload a product CSV'}).click();
                    assert.equal(await page.locator('input[type=file]').isVisible(), true);
                    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), true);
                }
            }
            const count = page.locator('#bring-count');
            const group = page.locator('[data-collection]').first();
            const modal = page.getByRole('dialog');
            const choose = option => modal.getByRole('checkbox',{name:new RegExp(option)});
            const openOptions = async () => {
                const collection = group.locator('summary').first();
                assert.equal(await collection.getAttribute('aria-haspopup'), 'dialog');
                await collection.click();
                await modal.waitFor();
            };
            assert.equal(await count.innerText(), '0 chosen');
            await group.locator('summary').first().click();
            await group.locator('.bring-photo').first().click();
            assert.equal(await count.innerText(), '2 chosen');
            await page.locator('#bring-undo').click();
            assert.equal(await count.innerText(), '0 chosen');
            await page.locator('#bring-show').selectOption('no');
            await page.locator('#bring-all').click();
            assert.equal(await count.innerText(), '3 chosen');
            await page.waitForFunction(() => document.querySelector('#bring-status').textContent === 'Saved privately');
            assert.ok(saved > 0);
            assert.equal(await page.locator('#bring-picker [name=revision]').inputValue(), 'fixture-'+saved);
            await page.locator('#bring-show').selectOption('');
            await group.locator('.bring-photo').last().click();
            await group.locator('.bring-variants summary').first().click();
            await choose('Blue').uncheck();
            const selectedKey = await choose('Green').inputValue();
            await modal.getByRole('button',{name:'Done',exact:true}).click();
            await page.getByRole('button', {name:'Review picks'}).click();
            await page.getByRole('heading', {name:'Review your picks'}).waitFor();
            assert.deepEqual(finalPicks.getAll('selected[]'), [selectedKey]);
            assert.equal(finalPicks.get('next'), 'review');
            assert.equal(finalPicks.get('revision'), 'fixture-'+saved);
            assert.equal(await page.getByText('Green').isVisible(), true);
            assert.equal(await page.getByText('Blue').count(), 0);
            connected = true;
            const capture = async stage => {
                assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth <= innerWidth+1));
                await page.evaluate(()=>document.fonts.ready);
                if (output && name === 'chromium') {
                    await page.screenshot({path:output+'-'+stage+'-'+width+'.png',fullPage:false,animations:'disabled'});
                }
            };
            await page.goto('https://marketsandmakers.test/connected-before');
            await openOptions();
            assert.equal(await choose('Blue').isChecked(),false);
            await capture('before');
            await page.goto('https://marketsandmakers.test/connected-picker');
            await openOptions();
            assert.equal(await choose('Blue').isChecked(),true);
            assert.equal(await choose('Green').isChecked(),false);
            await capture('picker');
            await choose('Green').check();
            await modal.getByRole('button',{name:'Done',exact:true}).click();
            await page.getByRole('button',{name:'Review picks'}).click();
            await page.getByText('1 to add · 0 to hide').waitFor();
            assert.deepEqual(finalPicks.getAll('selected[]'),['12','13']);
            await page.locator('[data-review] .bring-photo img').evaluate(img => img.decode());
            await capture('review');
            await page.goto('https://marketsandmakers.test/connected-stale');
            await page.getByRole('button',{name:'Refresh catalog'}).click();
            await page.getByRole('heading',{name:'Collections',exact:true}).waitFor();
            await openOptions();
            assert.ok(refresh.includes('store='));
            assert.equal(await choose('Blue').isChecked(),true);
            assert.equal(await choose('Green').isChecked(),true);
            await modal.getByText('$15.00',{exact:true}).waitFor();
            await capture('refreshed');
            assert.deepEqual(errors, []);
            await page.close();
            console.log(name, width, 'passed');
        }
    } finally {
        await browser.close();
    }
}
