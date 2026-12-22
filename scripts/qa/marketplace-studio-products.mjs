// Build the app and export CommunityTest with STORY_PRODUCT_FIXTURES=1. Writes stay on this page.
import { chromium, webkit } from '@playwright/test';
import assert from 'node:assert/strict';
import { readFileSync, statSync } from 'node:fs';
import { resolve, sep } from 'node:path';

const root = resolve('public');
const origin = 'https://community-market.test';
const output = process.env.STORY_PRODUCT_OUTPUT;
const editor = '/maker/1/update';
const post = '/community/posts/2';
const message = 'Oat glaze is back from the kiln.';
const html = name => readFileSync('storage/framework/testing/basket-review/story-product-'+name+'.html','utf8');

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [390, 1440, 320, 768]) {
            const page = await browser.newPage({viewport:{width, height:width>800?900:844}, serviceWorkers:'block',hasTouch:width<=390});
            page.setDefaultTimeout(5500);
            const errors = [], sent = [];
            let unavailable = false, withdrawn = false;
            page.on('pageerror',e=>errors.push(e.message));
            await page.route('**/*',route=>{
                const request=route.request(), url=new URL(request.url());
                if (url.origin!==origin) return route.abort();
                const show = name => route.fulfill({contentType:'text/html',body:html(name)});
                if (request.method()!=='GET') {
                    if (url.pathname!==editor) return route.abort();
                    sent.push(request.postData());
                    return route.fulfill({status:204});
                }
                if (url.pathname===editor && withdrawn) {
                    return route.fulfill({contentType:'text/html',body:html('editor').replace(/<option value="selection:1"[\s\S]*?<\/option>/,'')});
                }
                if (url.pathname===editor) return show('editor');
                if (url.pathname===post) return show(unavailable?'unavailable':'post');
                if (url.pathname==='/shop/store/1') return show('item');
                const path=resolve(root,'.'+url.pathname);
                if (path.startsWith(root+sep)&&statSync(path,{throwIfNoEntry:false})?.isFile()) return route.fulfill({path});
                return route.abort();
            });
            async function capture(name) {
                await page.evaluate(async()=>{await document.fonts.ready; await Promise.allSettled([...document.images].filter(i=>i.getBoundingClientRect().height).map(i=>i.decode()));});
                assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
                if (output && engine===chromium) await page.screenshot({path:output+'-'+name+'-'+width+'.png',animations:'disabled'});
            }
            await page.goto(origin+editor);
            const form = page.locator('[data-studio-post]');
            await form.locator('textarea[name=body]').fill(message);
            const pick = form.locator('[data-pick-product]');
            const dialog = page.getByRole('dialog',{name:'Link a product'});
            const query = dialog.getByRole('searchbox');
            await pick.click();
            await dialog.locator('[data-results] button').first().waitFor();
            await query.fill('sold finish');
            await dialog.getByText('No matches.',{exact:false}).waitFor();
            await query.fill('cup');
            assert.equal(await dialog.locator('[data-results] button:visible').count(),2);
            await capture('options');
            await query.fill('oat stoneware');
            const oat = dialog.getByRole('button',{name:/Stoneware cup · Oat/});
            assert.ok((await oat.boundingBox()).height>=44);
            await oat.click();
            assert.match(await pick.innerText(),/Oat[\s\S]*\$24.00/);
            await page.reload();
            assert.equal(await form.locator('textarea[name=body]').inputValue(),message);
            await pick.click();
            assert.equal(await oat.getAttribute('aria-pressed'),'true');
            await dialog.getByRole('button',{name:'Remove product link'}).click();
            assert.equal(await form.locator('[name=product]').inputValue(),'');
            await pick.click();
            await dialog.getByRole('button',{name:/Stoneware cup · Moss/}).click();
            assert.match(await pick.innerText(),/Moss[\s\S]*\$28.00/);
            await pick.click();
            await oat.click();
            await pick.click();
            await page.keyboard.press('Escape');
            assert.equal(await form.locator('[name=product]').inputValue(),'selection:1');
            withdrawn = true;
            await page.reload();
            assert.match(await form.locator('[data-resume]').innerText(),/Product unavailable/);
            assert.equal(await form.locator('textarea[name=body]').inputValue(),message);
            assert.equal(await form.locator('[name=product]').inputValue(),'');
            await pick.click();
            await dialog.getByRole('button',{name:/Stoneware cup · Moss/}).click();
            assert.equal(await form.locator('[data-resume]').isVisible(),false);
            withdrawn = false;
            await page.reload();
            await pick.click();
            await oat.click();
            const productBox = await pick.boundingBox();
            const marketBox = await form.locator('select[name=market]').boundingBox();
            assert.ok(Math.abs(productBox.x+productBox.width-marketBox.x-marketBox.width)<2);
            await capture('editor');
            await Promise.all([
                page.waitForResponse(r=>r.request().method()==='POST'&&r.url()===origin+editor),
                form.locator('[type=submit]').click(),
            ]);
            assert.equal(sent.length,1);
            assert.ok(sent[0].includes('name="product"\r\n\r\nselection:1\r\n'));
            assert.ok(sent[0].includes(message));
            assert.ok(!sent[0].includes('myshopify.com'));

            await page.goto(origin+post);
            const link = page.locator('.studio-product');
            assert.match(await link.innerText(),/Oat[\s\S]*\$26.00/);
            assert.equal(await link.locator('img').evaluate(img=>img.complete && img.naturalWidth>0),true);
            await capture('post');
            await link.click();
            await page.waitForURL(origin+'/shop/store/1?story=2');
            assert.equal(await page.locator('[data-store-options]').inputValue(),'1');
            assert.equal(await page.locator('[data-store-price]').innerText(),'$26.00');
            await page.goBack();
            await link.waitFor();
            unavailable=true;
            await page.reload();
            await page.getByText('Option unavailable',{exact:true}).waitFor();
            assert.equal(await page.locator('a[href*="/shop/store/"]').count(),0);
            assert.equal(await page.getByRole('link',{name:/Shop Clay Studio/}).getAttribute('href'),origin+'/makers/cedar?section=products#maker-goods');
            await capture('unavailable');
            assert.deepEqual(errors,[]);
            await page.close();
        }
        console.log(engine.name(),'studio products passed at four widths');
    } finally { await browser.close(); }
}
