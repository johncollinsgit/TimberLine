// Build Vite and run SocialNetworkTest with BLOCK_FIXTURES=1. All form submissions stay local.
import { chromium, webkit } from '@playwright/test';
import { readFileSync, statSync } from 'node:fs';
import { resolve, sep } from 'node:path';
import assert from 'node:assert/strict';

const origin = 'https://circle.test';
const root = resolve('public');
const hub = '/community/network';
for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [320, 390, 768, 1440]) {
            const page = await browser.newPage({viewport:{width,height:844},serviceWorkers:'block',hasTouch:width<1024});
            const errors = [], actions = [];
            page.setDefaultTimeout(4500);
            page.on('pageerror', error => errors.push(error.message));
            await page.route('**/*', async route => {
                const request = route.request(), url = new URL(request.url());
                if (url.origin !== origin) return route.abort();
                const show = name => route.fulfill({contentType:'text/html',body:readFileSync('storage/framework/testing/basket-review/block-'+name+'.html')});
                if (request.method() === 'POST') {
                    const data = new URLSearchParams(request.postData());
                    actions.push([url.pathname,data.get('actor'),data.get('action')]);
                    return route.fulfill({contentType:'text/html',body:'<p>Local submission received</p>'});
                }
                if (url.pathname === hub) return show('hub');
                if (url.pathname === '/fixture') return show('profile');
                const path = resolve(root, '.'+url.pathname);
                if (!path.startsWith(root+sep) || !statSync(path,{throwIfNoEntry:false})?.isFile()) return route.abort();
                return route.fulfill({path});
            });
            const press = async button => {
                await button.scrollIntoViewIfNeeded();
                const box = await button.boundingBox();
                assert.ok(box && box.x>=0 && box.x+box.width<=width && box.height>=40);
                if (width<1024) await button.tap();
                else await button.click();
            };
            await page.goto(origin+'/fixture');
            await press(page.locator('summary[aria-label="Profile options"]'));
            await press(page.locator('summary').filter({hasText:'Block profile'}));
            const block = page.locator('button[value=block]');
            const endpoint = new URL(await block.evaluate(el=>el.form.getAttribute('action'))).pathname;
            const actor = await block.evaluate(el=>el.form.elements.actor.value);
            assert.match(endpoint,/^\/community\/network\/profiles\/person\/\d+\/friend$/);
            assert.match(actor,/^person:\d+$/);
            assert.equal(await page.locator('button[value=request]').count(),0);
            assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
            await press(block);
            await page.getByText('Local submission received').waitFor();
            await page.goto(origin+hub+'#connections');
            const unblock = page.locator('#connections button[value=unblock]');
            await unblock.waitFor({state:'visible'});
            await page.reload();
            assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
            await press(unblock);
            await page.getByText('Local submission received').waitFor();
            assert.deepEqual(actions,[[endpoint,actor,'block'],[endpoint,actor,'unblock']]);
            assert.deepEqual(errors,[]);
            console.log(engine.name(),width,'private profile block and unblock passed');
            await page.close();
        }
    } finally {
        await browser.close();
    }
}
