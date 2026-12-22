// Build Vite and run VideoCommentsTest with BASKET_PREVIEW_FIXTURES=1 first.
// Laravel tests cover writes, authorization and moderation. Only rendered fixtures are used here.
import {chromium, webkit} from '@playwright/test';
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {createServer} from 'node:http';
import {resolve, sep} from 'node:path';

const assets = resolve('public');
const html = file => readFileSync('storage/framework/testing/basket-review/video-alert-'+file+'.html','utf8');
const outputs = process.env.VIDEO_ALERT_OUTPUT;
const roles = [
    {name:'shopper', action:'Read reply', id:2, text:'Carolina red clay.'},
    {name:'maker', action:'Open question', id:1, text:'What clay did you use?'},
];

for (const role of roles) {
    const inbox = '/account/notifications';
    const target = '/watch/1?comments=1&answer='+role.id;
    const writes = [];
    const server = createServer((req, res) => {
        if (req.method === 'POST' && /^\/account\/notifications\/[a-f0-9]{64}\/discussion$/.test(req.url)) {
            req.resume();
            writes.push(req.url);
            return res.writeHead(303,{Location:target+'#answer-'+role.id}).end();
        }
        if (req.method !== 'GET') return res.writeHead(405).end();
        const file = req.url === inbox ? role.name : req.url === target ? 'open-'+role.name : null;
        if (!file) return res.writeHead(404).end();
        res.writeHead(200, {'Content-Type':'text/html; charset=utf-8','Cache-Control':'private, no-store'});
        res.end(html(file).replaceAll('https://community-market.test',origin));
    });
    await new Promise(ready=>server.listen(0,'127.0.0.1',ready));
    const origin = 'http://127.0.0.1:'+server.address().port;
    try {
        for (const engine of [chromium,webkit]) {
            const browser = await engine.launch();
            try {
                for (const [width,height] of [[320,680],[390,844],[768,1024],[1440,900]]) {
                    const mobile = width<=390;
                    const page = await browser.newPage({viewport:{width,height},hasTouch:mobile,isMobile:mobile,
                        serviceWorkers:'block', reducedMotion:'reduce'});
                    const errors = [];
                    page.on('pageerror',e=>errors.push(e.message));
                    page.setDefaultTimeout(7500);
                    await page.route('**/*',route=>{
                        const req = route.request(), url = new URL(req.url());
                        if (url.origin !== origin) return route.abort();
                        const path = url.pathname;
                        if (req.isNavigationRequest()) return route.continue();
                        if (path===inbox+'/counts') return route.fulfill({json:{total:2,chats:0,shop_chats:0}});
                        if (path.endsWith('/poster.jpg')) return route.fulfill({path:resolve(assets,'images/marketplace/categories/ceramics.jpg')});
                        const file = resolve(assets,'.'+path);
                        if (file.startsWith(assets+sep) && statSync(file,{throwIfNoEntry:false})?.isFile()) return route.fulfill({path:file});
                        return route.abort();
                    });
                    writes.length=0;
                    await page.goto(origin+inbox);
                    await page.evaluate(()=>document.fonts.ready);
                    const card = page.locator('#video-notice-'+role.id);
                    const button = card.getByRole('button',{name:role.action,exact:true});
                    assert.ok((await card.innerText()).includes(role.text));
                    assert.ok((await button.boundingBox()).height >= 44);
                    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth <= innerWidth+1));
                    assert.equal(writes.length,0);
                    if (outputs && engine===chromium) {
                        await page.screenshot({path:outputs+role.name+'-'+width+'.png',fullPage:true,animations:'disabled'});
                    }
                    const url = await button.evaluate(b=>new URL(b.form.action).pathname);
                    if (mobile) await button.tap();
                    else await button.click();
                    await page.waitForURL(origin+target+'#answer-'+role.id);
                    assert.deepEqual(writes,[url]);
                    const panel = page.locator('[data-sheet=comment][open]');
                    await panel.locator('[data-focus-answer]#answer-'+role.id).waitFor();
                    await page.waitForFunction(id=>document.activeElement.id==='answer-'+id,role.id);
                    await panel.locator('.clip-close').click();
                    await page.getByRole('link',{name:'Back to notifications'}).click();
                    await page.waitForURL(origin+inbox+'#video-notice-'+role.id);
                    await card.waitFor();
                    assert.deepEqual(writes,[url]);
                    assert.deepEqual(errors,[]);
                    await page.close();
                }
                console.log(engine.name(),role.name,'passed at four widths');
            } finally { await browser.close(); }
        }
    } finally {
        server.closeAllConnections();
        server.close();
    }
}
