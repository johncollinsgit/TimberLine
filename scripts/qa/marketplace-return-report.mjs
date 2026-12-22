// Build Vite assets, then run ReturnStudyTest with RETURN_REPORT_FIXTURES=1.
import {chromium, webkit} from '@playwright/test';
import {readFileSync} from 'node:fs';
import {resolve,sep} from 'node:path';
import assert from 'node:assert/strict';

const origin = 'https://feedback.market.test';
const staff = 'https://app.reviews.test';
const output = process.env.RETURN_REPORT_OUTPUT;
const root = resolve('public');
const pageBody = name => readFileSync('storage/framework/testing/basket-review/return-'+name+'.html','utf8');
for (const engine of [chromium, webkit]) {
    const browser=await engine.launch();
    try {
        for (const width of [390,1440,320,768]) {
            const page=await browser.newPage({viewport:{width,height:width>800?900:844},serviceWorkers:'block'});
            page.setDefaultTimeout(5000);
            const errors=[], writes=[];
            page.on('pageerror', e=>errors.push(e.message));
            await page.route('**/*',async route=>{
                const req=route.request(),url=new URL(req.url());
                if (![origin,staff].includes(url.origin)) return route.abort();
                const html = name => route.fulfill({contentType:'text/html',body:pageBody(name)});
                if (req.method()==='POST') {
                    if(url.pathname!=='/account/notifications/return-study') return route.abort();
                    const form=new URLSearchParams(req.postData());
                    writes.push([form.get('scope'), form.get('enabled')]);
                    if(form.get('scope')==='private_replies') return html(form.get('enabled')==='1'?'private-joined':'joined');
                    return html(form.get('enabled')==='1'?'joined':'choice');
                }
                if(url.pathname==='/account/notifications') return html('choice');
                if(url.pathname==='/marketplace/operations/hq/return-visits') {
                    return html(url.searchParams.has('missing') ? 'pickup-missing-time' : url.searchParams.has('orders') ? 'report'
                        : url.searchParams.has('shopify') ? 'shopify' : url.searchParams.has('private') ? 'private-report' : 'cohort');
                }
                if(url.pathname==='/marketplace/operations/hq') return html(url.searchParams.has('before')?'before':'hq');
                const path=resolve('public','.'+url.pathname);
                if (!path.startsWith(root+sep)) return route.abort();
                try {return await route.fulfill({path});} catch {return route.abort();}
            });
            const capture=async name=>{
                await page.evaluate(()=>document.fonts.ready);
                await page.waitForTimeout(260);
                assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1), name+' overflow at '+width);
                if(output && engine===chromium) await page.screenshot({path:output+'-'+name+'-'+width+'.png',animations:'disabled'});
            };
            await page.goto(origin+'/account/notifications');
            const study=page.locator('#return-study');
            await study.locator('summary').click();
            await capture('opt-in');
            await study.getByRole('button',{name:'Join the study'}).click();
            await page.getByText('Shopping study · Joined').waitFor();
            await study.locator('summary').click();
            await study.getByRole('button',{name:'Count my private replies'}).click();
            if (await study.getAttribute('open') === null) await study.locator('summary').click();
            await study.getByRole('button',{name:'Stop and erase reply data'}).waitFor();
            await capture('private-choice');
            await study.getByRole('button',{name:'Stop and erase reply data'}).click();
            await study.locator('summary').click();
            await study.getByRole('button',{name:'Leave and erase study data'}).click();
            await page.getByText('Shopping study · Optional').waitFor();
            assert.deepEqual(writes,[[null,'1'],['private_replies','1'],['private_replies','0'],[null,'0']]);
            await page.goto(staff+'/marketplace/operations/hq?before=1');
            await capture('before');
            await page.goto(staff+'/marketplace/operations/hq');
            const results=page.getByRole('link',{name:'Return visits',exact:true});
            await results.scrollIntoViewIfNeeded();
            await capture('hq');
            await results.click();
            await page.locator('.return-report').waitFor();
            await capture('report');
            const rows=page.locator('.return-report details');
            assert.equal(await rows.count(),5);
            for(const detail of await rows.all()){
                await detail.locator('summary').click();
                assert.ok(await detail.locator('p').isVisible());
                assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
                await detail.locator('summary').click();
            }
            await page.goto(staff+'/marketplace/operations/hq/return-visits?orders=1');
            const orders = page.locator('article').filter({has:page.getByRole('heading',{name:'Marketplace orders',exact:true})});
            const collected = orders.getByText('Collected in pickup window',{exact:true});
            await collected.scrollIntoViewIfNeeded();
            const valueFor = label => orders.getByText(label,{exact:true}).locator('xpath=following-sibling::dd').innerText();
            assert.equal((await valueFor('Verified fulfillment')).replace(/\s+/g,' ').trim(),'66.7% 2 of 3');
            assert.equal((await valueFor('Order problems reported')).replace(/\s+/g,' ').trim(),'40% 2 of 5');
            assert.equal((await valueFor('Orders with refunds')).replace(/\s+/g,' ').trim(),'40% 2 of 5');
            assert.equal((await valueFor('Collected in pickup window')).replace(/\s+/g,' ').trim(),'100% 1 of 1');
            assert.equal((await valueFor('Market pickups with handoff evidence')).replace(/\s+/g,' ').trim(),'100% 1 of 1');
            await capture('orders');
            await page.goto(staff+'/marketplace/operations/hq/return-visits');
            const liked = page.getByText('Answered video questions with a like',{exact:true}).locator('..');
            assert.match(await liked.innerText(), /66\.7%\s+4 of 6/);
            await liked.scrollIntoViewIfNeeded();
            await capture('video-answers');
            await page.goto(staff+'/marketplace/operations/hq/return-visits?private=1');
            const privateRows=page.locator('.return-report article').filter({hasText:'Private answer within 48 hours'});
            assert.match(await privateRows.innerText(), /Private answer within 48 hours\s+33.3%\s+1 of 3/);
            assert.match(await privateRows.innerText(), /Private question unanswered after 48 hours\s+66.7%\s+2 of 3/);
            assert.match(await privateRows.innerText(), /Private reply opened\s+100%\s+1 of 1/);
            await privateRows.getByText('Private answer within 48 hours').scrollIntoViewIfNeeded();
            await capture('private-report');
            await page.goto(staff+'/marketplace/operations/hq/return-visits?missing=1');
            assert.equal((await valueFor('Collected in pickup window')).trim(),'Unknown');
            assert.equal((await valueFor('Market pickups with handoff evidence')).replace(/\s+/g,' ').trim(),'0% 0 of 1');
            await orders.getByText('Collected in pickup window',{exact:true}).scrollIntoViewIfNeeded();
            await capture('missing');
            await page.goto(staff+'/marketplace/operations/hq/return-visits?shopify=1');
            const shopify = page.locator('article').filter({has:page.getByRole('heading',{name:'Shopify handoffs',exact:true})});
            await shopify.getByText('Confirmed paid receipts',{exact:true}).waitFor();
            assert.deepEqual(await shopify.locator('dd').allTextContents().then(rows=>rows.map(row=>row.replace(/\s+/g,' ').trim())),
                ['4','50% 2 of 4','66.7% 2 of 3','50% 1 of 2']);
            await shopify.scrollIntoViewIfNeeded();
            await capture('shopify');
            await shopify.locator('summary').click();
            assert.ok(await shopify.getByText(/most recent status Shopify supplied/).isVisible());
            await capture('shopify-details');
            await page.getByRole('link',{name:'Back to HQ'}).click();
            await results.waitFor();
            assert.deepEqual(errors,[]);
            console.log(engine.name(),width,'passed');
            await page.close();
        }
    } finally {await browser.close();}
}
