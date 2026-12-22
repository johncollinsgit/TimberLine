// Build Vite and run CommunityTest with STUDIO_RECOVERY_FIXTURES=1.
// Browser submissions use isolated Laravel renders. The HTTP tests exercise persistence and moderation.
import {chromium,webkit} from '@playwright/test';
import {createServer} from 'node:http';
import assert from 'node:assert/strict';
import {readFileSync,statSync} from 'node:fs';
import {resolve,sep} from 'node:path';

const assets = resolve('public');
const outputs = process.env.STUDIO_OUTPUT;
const before = process.env.STUDIO_BASELINE === '1';
for (const engine of before ? [chromium] : [chromium,webkit]) {
    const browser = await engine.launch();
    try {
        for (const role of ['maker','organizer']) {
            for (const width of before ? [390,1440] : [320,390,768,1440]) {
                const mobile = width < 500;
                const page = await browser.newPage({viewport:{width,height:mobile ? 844 : 950},hasTouch:mobile,
                    isMobile:mobile,serviceWorkers:'block',reducedMotion:'reduce'});
                const server = createServer(async (req,res)=>{
                    if (req.method !== 'POST' || req.url !== new URL(url).pathname) return res.writeHead(404).end();
                    const parts = [];
                    for await (const part of req) parts.push(part);
                    sent.push(await new Response(Buffer.concat(parts),{headers:{'content-type':req.headers['content-type']}}).formData());
                    res.writeHead(200,{'Content-Type':'text/html; charset=utf-8'}).end(render('receipt'));
                });
                await new Promise(ready=>server.listen(0,'127.0.0.1',ready));
                server.unref();
                const origin = 'http://127.0.0.1:'+server.address().port;
                const render = state => readFileSync('storage/framework/testing/basket-review/studio-'+role+'-'+state+'.html','utf8').replaceAll('https://community-market.test',origin);
                page.on('close',()=>{ server.closeAllConnections(); server.close(); });
                const start = render('start');
                const url = start.match(/action="([^"]+)" enctype="multipart\/form-data" data-studio-post/)[1];
                const errors = [], sent = [];
                page.on('pageerror',e=>errors.push(e.message));
                page.setDefaultTimeout(4500);
                await page.route('**/*',async route=>{
                    const req = route.request(), path = new URL(req.url());
                    if (path.origin !== origin) return route.abort();
                    if (req.url()===url && req.method()==='GET') {
                        return route.fulfill({contentType:'text/html; charset=utf-8',body:start});
                    }
                    if (req.url()===url && req.method()==='POST') {
                        return route.continue();
                    }
                    const file = resolve(assets,'.'+path.pathname);
                    if (file.startsWith(assets+sep) && statSync(file,{throwIfNoEntry:false})?.isFile()) return route.fulfill({path:file});
                    return route.abort();
                });
                await page.goto(url);
                const form = page.locator('[data-studio-post]');
                const field = name => form.locator('[name='+name+']');
                const upload = () => field('photo').setInputFiles(resolve(assets,'images/marketplace/categories/ceramics.jpg'));
                if (role==='maker') {
                    await form.locator('[data-pick-product]').click();
                    await page.locator('[data-product-picker] [data-results] button').first().click();
                    await field('market').selectOption({index:1});
                } else await field('vendor').selectOption({index:1});
                const key = await field('request_key').inputValue();
                await field('body').fill('Our new breakfast bowls.');
                await upload();
                await field('alt').fill('Blue bowls');
                const draft = () => page.evaluate(()=>Object.entries(sessionStorage).find(([key])=>key.startsWith('mm:story:'))?.[1]);
                const raw = await draft();
                assert.doesNotMatch(raw,/ceramics\.jpg|data:image|blob:|_token/);
                await page.reload();
                assert.equal(await field('request_key').inputValue(),key);
                assert.equal(await field('body').inputValue(),'Our new breakfast bowls.');
                if (role==='maker') {
                    assert.match(await field('product').inputValue(),/^marketplace:/);
                    assert.match(await form.locator('[data-market-label]').innerText(),/B4/);
                } else assert.ok(await field('vendor').inputValue());
                await page.evaluate(()=>document.fonts.ready);
                assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
                if (engine===chromium && outputs) await page.screenshot({path:outputs+'-'+role+'-'+width+'.png',fullPage:true,animations:'disabled'});
                const valid = () => form.evaluate(node=>node.checkValidity());
                if (before) {
                    assert.equal(await valid(),true);
                    await page.close();
                    continue;
                }
                assert.equal(await valid(),false);
                const skip = form.locator('[data-skip-photo]');
                assert.ok((await skip.boundingBox()).height>=44);
                if (role==='maker') {
                    await page.getByText('Studio journal',{exact:true}).click();
                    await field('heading').fill('Inside the kiln');
                }
                await field('body').fill('Friday morning at the studio.');
                await page.reload();
                assert.equal(await valid(),false);
                await form.locator('[type=submit]').click();
                assert.equal(sent.length,0);
                if (role==='maker') {
                    assert.equal(await field('heading').inputValue(),'Inside the kiln');
                    await page.getByText('Quick post',{exact:true}).click();
                }
                await skip.click();
                assert.equal(await valid(),true);
                await page.reload();
                assert.ok(await skip.isHidden());
                await upload();
                await field('alt').fill('Blue bowls');
                await page.reload();
                await upload();
                assert.equal(await valid(),false);
                await field('alt').fill('Blue bowls');
                await field('body').fill('Our new breakfast bowls.');
                const receiptKey = render('receipt').match(/const key = "([a-f0-9-]+)"/)[1];
                assert.equal(key,receiptKey);
                await form.locator('[type=submit]').click();
                await page.locator('.studio-mine').waitFor();
                assert.equal(sent.length,1);
                assert.equal(sent[0].get('request_key'),receiptKey);
                assert.equal(sent[0].get('photo_expected'),'1');
                assert.equal(sent[0].get('story_format'),role==='maker'?'update':'introduction');
                assert.ok(sent[0].get(role==='maker'?'product':'vendor'));
                assert.equal(sent[0].has('heading'),false);
                assert.equal(sent[0].get('alt'),'Blue bowls');
                assert.ok(sent[0].get('photo').size>0);
                assert.equal(await draft(),undefined);
                assert.deepEqual(errors,[]);
                console.log(engine.name(),role,width,'recovery, skip, reattach and receipt passed');
                await page.close();
            }
        }
    } finally { await browser.close(); }
}
