// Build Vite, then run BringToMarketTest with OPTION_CHAT_FIXTURES=1. Local HTML, no external traffic.
import { chromium, webkit } from '@playwright/test';
import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { readFileSync, statSync } from 'node:fs';
import { resolve, sep } from 'node:path';

const root = resolve('public');
const origin = 'https://marketsandmakers.test';
const output = process.env.OPTION_CHAT_OUTPUT;
const before = process.env.OPTION_CHAT_BEFORE==='1';
const account = '/account/makers/1/messages';
const shop = '/maker/1/messages/1';
const replyAlert = '/account/notifications/'+createHash('sha256').update('shopper_chat:2').digest('hex')+'/message';
const replyTarget = account+'?message=2&alerts=all&alerts_page=1#message-2';
const html = name => readFileSync('storage/framework/testing/basket-review/option-chat-'+name+'.html','utf8');

for (const engine of before ? [chromium] : [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [390, 1440, 320, 768]) {
            const page = await browser.newPage({viewport:{width, height:width>800?900:844}, serviceWorkers:'block',hasTouch:width<=390});
            page.setDefaultTimeout(5500);
            const errors = [], sent = [];
            let following = false, reviewed = false;
            page.on('pageerror',e=>errors.push(e.message));
            await page.route('**/*',route=>{
                const request=route.request(), url=new URL(request.url());
                if (url.origin!==origin) return route.abort();
                const show = name => route.fulfill({contentType:'text/html',body:html(name)});
                if (request.method()==='POST') {
                    if (url.pathname===replyAlert && new URLSearchParams(request.postData()).get('page')==='1') {
                        // Playwright intercepts only the initial request of an HTTP
                        // redirect chain. The server test verifies the 303 itself.
                        return route.fulfill({contentType:'text/html',body:'<script>location.replace('+JSON.stringify(replyTarget)+')</script>'});
                    }
                    if (![account,shop].includes(url.pathname)) return route.abort();
                    const body = new URLSearchParams(request.postData());
                    sent.push(body);
                    if (body.get('action')==='follow_to_chat') {
                        following=true;
                        return show('ask');
                    }
                    if (!reviewed) {
                        reviewed=true;
                        return show('updated');
                    }
                    return route.fulfill({status:204});
                }
                if (url.pathname==='/shop/store/1') return show('oat');
                if (url.pathname==='/shop/store/2') return show(following?'following':'moss');
                if (url.pathname===account) return show(url.searchParams.has('message')?'reply':'ask');
                if (url.pathname===shop) return show('owner');
                if (url.pathname==='/account/notifications') return show('notices');
                const path=resolve(root,'.'+url.pathname);
                if (path.startsWith(root+sep)&&statSync(path,{throwIfNoEntry:false})?.isFile()) return route.fulfill({path});
                return route.abort();
            });
            async function capture(name) {
                await page.evaluate(async()=>{await document.fonts.ready; await Promise.allSettled([...document.images].filter(i=>i.getBoundingClientRect().height).map(i=>i.decode()));});
                const overflow = await page.evaluate(()=>document.documentElement.scrollWidth > innerWidth+1 &&
                    [...document.querySelectorAll('body *')].filter(e => e.getBoundingClientRect().right>innerWidth+1).slice(0,6).map(e=>[e.className,e.clientWidth]));
                assert.equal(overflow,false,name+' '+width+' '+JSON.stringify(overflow));
                if (output && engine===chromium) await page.screenshot({path:output+'-'+name+'-'+width+'.png',animations:'disabled'});
            }
            await page.goto(origin+'/shop/store/1');
            if (!before) {
                const gallery = page.locator('[data-store-gallery]');
                const slides = gallery.locator('[data-store-slides]');
                const image = slides.locator('img').first();
                await image.evaluate(img => img.decode());
                if (width <= 390) {
                    const frame = await image.boundingBox();
                    assert.ok(Math.abs(frame.x) <= 1 && Math.abs(frame.width - width) <= 1, 'Full width product photo');
                    assert.ok(Math.abs(frame.height - width * 2 / 3) <= 1, 'Landscape crop');
                }
                await gallery.getByRole('button', {name:'Next photo'}).click();
                await page.waitForFunction(() => document.querySelector('.store-photo-count')?.textContent.includes('2 / 2'));
                assert.equal(await page.locator('[data-store-options]').inputValue(), '1', 'Photos do not change the chosen variant');
                await slides.locator('a').last().click();
                await page.locator('dialog[open] [data-close]').click();
                await page.locator('dialog[open]').waitFor({state:'hidden'});
            }
            await page.locator('[data-store-options]').selectOption('2');
            await page.waitForURL(origin+'/shop/store/2');
            assert.equal(await page.locator('[data-store-price]').innerText(),'$28.00');
            await capture('product');

            if (!before) {
                const follow = page.getByRole('button',{name:'Follow & ask privately'});
                assert.ok((await follow.boundingBox()).height >= 44);
                await follow.click();
                await page.locator('.mm-ask-item').waitFor();
                assert.equal(sent.length,1);
                assert.equal(sent[0].get('product'),'selection:2');
                assert.equal(sent[0].get('action'),'follow_to_chat');
                assert.ok(!sent[0].has('body'));
                const form = page.locator('.mm-ask-item');
                assert.match(await form.innerText(),/Stoneware cup \(Moss\)[\s\S]*28\.00/);
                await capture('ask');
                const buttons = await form.locator('.mm-ask-actions .button').evaluateAll(nodes=>nodes.map(el=>el.getBoundingClientRect().height));
                assert.ok(buttons.every(h=>h>=44 && h<=50),buttons.join(', '));
                await form.getByRole('link',{name:'Cancel'}).click();
                await page.waitForURL(origin+'/shop/store/2');
                assert.equal(sent.length,1);
                await page.getByRole('button',{name:'Ask privately'}).click();
                await page.waitForURL(url => url.searchParams.get('product')==='selection:2');
                await form.locator('textarea').fill('Is the Moss glaze dishwasher safe?');
                await form.locator('input[name=quantity]').fill('2');
                await form.getByRole('button',{name:'Send question'}).click();
                await page.getByRole('alert').filter({hasText:'The item changed'}).waitFor();
                assert.match(await form.innerText(),/29\.00/);
                assert.equal(await form.locator('textarea').inputValue(),'Is the Moss glaze dishwasher safe?');
                assert.equal(await form.locator('input[name=quantity]').inputValue(),'2');
                await capture('review');
                await Promise.all([page.waitForResponse(r=>r.status()===204),form.getByRole('button',{name:'Send question'}).click()]);
                assert.equal(sent.length,3);
                assert.equal(sent[2].get('product'),'selection:2');
                assert.notEqual(sent[2].get('stamp'),sent[1].get('stamp'));
                await page.goto(origin+shop+'?message=1#message-1');
                await page.locator('#message-1:target').waitFor();
                assert.match(await page.locator('#message-1').innerText(),/Moss[\s\S]*dishwasher safe/);
                await capture('owner');
                await page.locator('#chat-reply').fill('Yes, both cups can go on the top rack.');
                await Promise.all([page.waitForResponse(r=>r.status()===204),page.locator('.chat-send').click()]);
                assert.equal(sent[3].get('body'),'Yes, both cups can go on the top rack.');
                await page.goto(origin+'/account/notifications');
                await page.locator('.chat-notice .notice-chat-row').click();
                await page.waitForURL(origin+replyTarget);
                await page.locator('#message-2:target').waitFor();
                assert.match(await page.locator('#message-2').innerText(),/top rack/);
                await capture('reply');
                const box = await page.locator('#message-2').boundingBox();
                assert.ok(box.y>0 && box.y+box.height <= page.viewportSize().height);
                await page.locator('#message-1 .mm-thread-item').click();
                await page.waitForURL(origin+'/shop/store/2');
                assert.equal(await page.locator('[data-store-options]').inputValue(),'2');
            }
            assert.deepEqual(errors,[]);
            await page.close();
        }
        console.log(engine.name(), 'private option questions at four widths passed');
    } finally { await browser.close(); }
}
