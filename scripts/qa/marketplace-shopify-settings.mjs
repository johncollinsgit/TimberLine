// Build assets, then run EvergroveChannelInstallationTest with MARKETPLACE_CONSOLE_FIXTURES=1 before this check.
import {chromium, webkit} from '@playwright/test';
import {readFileSync} from 'node:fs';
import {resolve,sep} from 'node:path';
import assert from 'node:assert/strict';

const origin = 'https://maker-channel.test';
const output = process.env.SHOP_SETTINGS_OUTPUT;
const root = resolve('public');
const pageBody = name => readFileSync('storage/framework/testing/marketplace-console/'+name+'.html','utf8');
for (const engine of [chromium,webkit]) {
    const browser=await engine.launch();
    try {
        for (const width of [390,1440,320,768]) {
            const page=await browser.newPage({viewport:{width,height:width>800?900:844},serviceWorkers:'block'});
            page.setDefaultTimeout(4800);
            const errors=[];
            const writes=[];
            page.on('pageerror',e=>errors.push(e.message));
            await page.route('**/*',async route=>{
                const req=route.request(),url=new URL(req.url());
                if (url.origin !== origin) return route.abort();
                if (req.method()!=='GET') {
                    writes.push(req);
                    return route.fulfill({contentType:'text/html',body:pageBody('shop-pay-selected')});
                }
                if (url.pathname==='/maker/1/store-catalog') return route.fulfill({contentType:'text/html',body:pageBody('shop-settings')});
                const path=resolve('public','.'+url.pathname);
                if (!path.startsWith(root+sep)) return route.abort();
                try {return await route.fulfill({path});} catch {return route.abort();}
            });
            const capture=async name=>{
                await page.evaluate(()=>document.fonts.ready);
                await page.waitForTimeout(280);
                if(output && engine===chromium) await page.screenshot({path:output+'-'+name+'-'+width+'.png',animations:'disabled'});
            };
            await page.goto(origin+'/maker/1/store-catalog');
            const store=page.locator('.ms-connected');
            await store.waitFor();
            await capture('store');
            await store.locator('summary').click();
            await capture('wallet');
            assert.equal(writes.length,0);
            assert.equal(await store.locator('.ms-checkout-state span').innerText(),'Test only');
            assert.equal(await store.getByRole('link',{name:'Review Shopify billing'}).count(),0);
            assert.equal(await store.getByRole('link',{name:'Check setup'}).getAttribute('href'),origin+'/maker/1/launch');
            assert.match(await store.getByRole('link',{name:'Choose products'}).getAttribute('href'),/\/maker\/1\/bring\?store=\d+$/);
            assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
            const gateway=store.getByRole('link',{name:'Shopify Payments'});
            assert.equal(await gateway.getAttribute('href'),'https://admin.shopify.com/store/channel-fixture/settings/payments');
            const button=store.getByRole('button',{name:'Enable Shop Pay'});
            const [a,b]=await Promise.all([button.boundingBox(),gateway.boundingBox()]);
            assert.ok(a.height>=44 && b.height>=44 && (a.x+a.width<=b.x || a.y+a.height<=b.y));
            await button.click();
            await page.getByRole('button',{name:'Hide Shop Pay'}).waitFor();
            assert.equal(writes.length,1);
            assert.match(writes[0].url(),/\/store-catalog\/shop-pay\/\d+/);
            assert.equal(new URLSearchParams(writes[0].postData()).get('enabled'),'1');
            assert.equal(await store.locator('.ms-checkout-state span').innerText(),'Test only');
            await capture('selected');
            assert.deepEqual(errors,[]);
            await page.close();
            console.log(engine.name(),width,'passed');
        }
    } finally {await browser.close();}
}
