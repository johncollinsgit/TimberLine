// Isolated, synthetic FieldHqTest export. No production visits or external network.
import { chromium, webkit } from '@playwright/test';
import { readFileSync } from 'node:fs';
import assert from 'node:assert/strict';
import { resolve, extname } from 'node:path';

const dir = 'storage/framework/testing/marketplace-console/';
for (const browser of [chromium, webkit]) {
    const run = await browser.launch();
    try {
        for (const width of [360, 1280]) {
            const page=await run.newPage({viewport: {width, height:width===360?780:900}});
            const errors=[];
            page.on('pageerror', e=>errors.push(e.message));
            await page.route('**/*', async route => {
                const {pathname} = new URL(route.request().url());
                if (pathname === '/invite/markets') return route.fulfill({json:[]});
                const fixture={'/invite':'invite-maker', '/invite/market':'invite-market', '/join':'organizer-invite', '/hq':'operations-hq'}[pathname];
                if (fixture) return route.fulfill({contentType:'text/html',body:readFileSync(dir+fixture+'.html')});
                if (pathname.startsWith('/build/')||pathname.startsWith('/images/')) {
                    const path=resolve('public','.'+pathname);
                    if (path.startsWith(resolve('public')) && ['.js','.css','.webp','.jpg','.png','.woff2','.webmanifest'].includes(extname(path)))
                        return route.fulfill({path});
                }
                return route.abort();
            });
            for (const name of ['invite','invite-market','organizer-invite','hq']) {
                const path = {'organizer-invite':'join?role=market&via=invite','invite-market':'invite/market'}[name] ?? name;
                await page.goto('https://marketsandmakers.test/'+path);
                if (name === 'invite' || name === 'invite-market') {
                    await page.locator('#code').evaluate(img=>img.decode());
                    const target = page.locator('#target');
                    const role = name === 'invite' ? 'maker' : 'organizer';
                    const destination = await target.getAttribute('href');
                    assert.ok(destination.endsWith('/join/'+role+'?via=invite'));
                    assert.equal(await page.locator('#code').getAttribute('alt'), 'QR code for '+destination);
                    const bounds = await target.boundingBox();
                    assert.ok(bounds.height >= 44 && bounds.y + bounds.height <= page.viewportSize().height);
                    assert.equal(await page.locator('.actions button').count(), 3);
                    const other = name === 'invite' ? '/invite/market' : '/invite';
                    assert.equal(await page.locator('.switch').getAttribute('href'), other);
                    await page.locator('summary').click();
                    assert.ok(await page.locator('.helper[open]').isVisible());
                    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false);
                    await page.locator('summary').click();
                    await page.locator('#big').click();
                    assert.equal(await page.locator('#big').getAttribute('aria-pressed'),'true');
                    await page.locator('#big').click();
                    assert.equal(await page.locator('#big').getAttribute('aria-pressed'),'false');
                    const [download] = await Promise.all([
                        page.waitForEvent('download'),
                        page.getByRole('button', {name:'Save QR'}).click(),
                    ]);
                    assert.equal(download.suggestedFilename(), role === 'maker' ? 'maker-and-basket.png' : 'invite-a-market.png');
                    await download.saveAs(dir+name+'-'+browser.name()+'-'+width+'-code.png');
                } else if (name === 'organizer-invite') {
                    assert.equal(await page.locator('#install, link[rel="manifest"]').count(), 0);
                    assert.match(await page.locator('.explore').getAttribute('href'), /\/demo\/market$/);
                    assert.match(await page.locator('.join').getAttribute('href'), /\/join\/organizer$/);
                    const claim = await page.getByRole('link', {name:'Claim or create a market'}).boundingBox();
                    const demo = await page.locator('.explore').boundingBox();
                    assert.ok(claim.height >= 44 && claim.y + claim.height < demo.y);
                    assert.ok(demo.y + demo.height <= page.viewportSize().height);
                } else {
                    assert.match(await page.locator('.hq .total').innerText(),/\$2.25/);
                    const performance = page.getByRole('region', {name:'Business performance'});
                    assert.match(await performance.innerText(), /Gross merchandise sales\s*\$60\.00/);
                    await performance.getByText('How to read these numbers').click();
                    assert.match(await performance.innerText(), /excluding financial holds/);
                }
                await page.screenshot({path:dir+name+'-'+browser.name()+'-'+width+'.png',fullPage:true});
                assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1),false, name+' overflow on '+width);
            }
            assert.deepEqual(errors,[]);
            await page.close();
            console.log(browser.name(),width,'passed');
        }
    } finally {await run.close();}
}
