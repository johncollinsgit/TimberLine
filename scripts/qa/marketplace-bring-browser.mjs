// Render synthetic fixtures first with MARKETPLACE_BRING_FIXTURES=1 php vendor/bin/pest tests/Feature/Marketplace/BringShopTest.php
import { chromium, webkit } from 'playwright';
import fs from 'node:fs';
import assert from 'node:assert/strict';

const directory = 'storage/framework/testing/marketplace-bring/';
const readCss = name => fs.readFileSync('resources/css/'+name, 'utf8')
    .replace(/@import ['"]\.\/(marketplace-[\w-]+\.css)['"];/g, (_, file) => readCss(file));
const css = ['marketplace.css','marketplace-management.css'].map(readCss).join('\n');
const html = name => fs.readFileSync(directory+name+'.html','utf8')
    .replace('</head>', '<style>'+css+'</style></head>');
for(const [name, engine] of Object.entries({chromium, webkit})) {
    const browser = await engine.launch();
    try {
        for (const width of [320, 360, 390, 1200]) {
            const page = await browser.newPage({viewport:{width, height:870}});
            const errors = [];
            let saved = 0, finalPicks;
            page.on('pageerror', error => errors.push(error.message));
            await page.route('**/*', route => {
                const url = new URL(route.request().url());
                if (url.pathname.endsWith('/save') && route.request().method() === 'POST') {
                    if (route.request().isNavigationRequest()) {
                        finalPicks = new URLSearchParams(route.request().postData());
                        return route.fulfill({contentType:'text/html',body:html('review')});
                    }
                    saved++;
                    return route.fulfill({json:{revision:'fixture-'+saved}});
                }
                if (url.pathname === '/ash.jpg' || url.pathname.endsWith('pottery-workbench.webp')) {
                    return route.fulfill({path:'public/images/marketplace/pottery-workbench.webp'});
                }
                if (/^\/(images|fonts)\/marketplace\/[\w/-]+\.(woff2|png|webp)$/.test(url.pathname)) {
                    return route.fulfill({path:'public'+url.pathname});
                }
                if (['/source','/picker','/review'].includes(url.pathname)) {
                    return route.fulfill({contentType:'text/html',body:html(url.pathname.slice(1))});
                }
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
            assert.equal(await count.innerText(), '0 of 3 chosen');
            await page.locator('.bring-photo').first().click();
            assert.equal(await count.innerText(), '2 of 3 chosen');
            await page.locator('#bring-search').fill('Blue');
            await page.locator('#bring-none').click();
            assert.equal(await count.innerText(), '1 of 3 chosen');
            await page.locator('#bring-undo').click();
            assert.equal(await count.innerText(), '2 of 3 chosen');
            await page.locator('#bring-search').fill('');
            await page.locator('#bring-show').selectOption('no');
            await page.locator('#bring-all').click();
            assert.equal(await count.innerText(), '3 of 3 chosen');
            await page.waitForFunction(() => document.querySelector('#bring-status').textContent === 'Saved privately');
            assert.ok(saved > 0);
            assert.equal(await page.locator('#bring-picker [name=revision]').inputValue(), 'fixture-'+saved);
            const green = page.locator('.bring-option').filter({hasText:'Green'}).locator('input');
            await page.locator('#bring-show').selectOption('');
            await page.locator('#bring-none').click();
            await green.check();
            const selectedKey = await green.inputValue();
            await page.getByRole('button', {name:'Review picks'}).click();
            await page.getByRole('heading', {name:'Review your picks'}).waitFor();
            assert.deepEqual(finalPicks.getAll('selected[]'), [selectedKey]);
            assert.equal(finalPicks.get('next'), 'review');
            assert.equal(finalPicks.get('revision'), 'fixture-'+saved);
            assert.equal(await page.getByText('Green').isVisible(), true);
            assert.equal(await page.getByText('Blue').count(), 0);
            assert.deepEqual(errors, []);
            await page.close();
            console.log(name, width, 'passed');
        }
    } finally {
        await browser.close();
    }
}
