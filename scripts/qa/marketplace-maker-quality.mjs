// Build Vite assets, then run MakerQualityTest with MAKER_QUALITY_FIXTURES=1.
import {chromium, expect, webkit} from '@playwright/test';
import {readFileSync} from 'node:fs';
import {resolve,sep} from 'node:path';
import assert from 'node:assert/strict';

const origin = 'https://feedback.market.test';
const staff = 'https://app.reviews.test';
const output = process.env.MAKER_QUALITY_OUTPUT;
const root = resolve('public');
const pageBody = name => readFileSync('storage/framework/testing/basket-review/quality-'+name+'.html','utf8');
for (const engine of [chromium, webkit]) {
    const browser=await engine.launch();
    try {
        for (const width of [390,1440,320,768]) {
            const page=await browser.newPage({viewport:{width,height:width>800?900:844},serviceWorkers:'block'});
            page.setDefaultTimeout(5000);
            const errors=[], writes=[];
            let shipping = false;
            page.on('pageerror', e=>errors.push(e.message));
            await page.route('**/*',async route=>{
                const req=route.request(),url=new URL(req.url());
                if (![origin,staff].includes(url.origin)) return route.abort();
                const html = name => route.fulfill({contentType:'text/html',body:pageBody(name)});
                if (req.method()==='POST') {
                    writes.push([url.pathname,new URLSearchParams(req.postData())]);
                    if(url.pathname==='/maker/1/quality') return html('pending');
                    if(url.pathname.startsWith('/marketplace/operations/quality/')) return route.fulfill({contentType:'text/plain',body:'OK'});
                    return route.abort();
                }
                if(url.pathname==='/maker/1/quality' && url.searchParams.has('shipping')) {
                    shipping = true;
                    return html(url.searchParams.get('shipping') === 'before' ? 'scan-before' : 'scan-after');
                }
                if(shipping && url.pathname==='/maker/1/quality/timing') return html('scan-orders');
                if(shipping && url.pathname==='/maker/1/quality/timing/1') return html('scan-detail');
                if (url.pathname==='/account/notifications') return html('alerts');
                if (url.pathname==='/maker/1/quality' && url.searchParams.has('review')) return html('older');
                if (url.pathname==='/maker/1/quality' && url.searchParams.has('order')) return html('timing-appeal');
                if(url.pathname==='/maker/1/quality') return html(writes.length===2?'answered':'score');
                if(url.pathname==='/maker/1/quality/timing') return html(url.searchParams.has('number')?'timing-results':'timing-list');
                if(url.pathname==='/maker/1/quality/timing/1') return html('timing-detail');
                if (url.pathname==='/maker/1') return html(url.searchParams.has('before')?'before':'tools');
                if (url.pathname==='/marketplace/operations/quality') return html('queue');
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
            await page.goto(origin+'/maker/1?tab=more&before=1');
            await page.getByText('Maker stats',{exact:true}).scrollIntoViewIfNeeded();
            await capture('before');
            await page.goto(origin+'/maker/1?tab=more');
            const open=page.getByRole('link',{name:'Top Maker',exact:true});
            await open.scrollIntoViewIfNeeded();
            await capture('tools');
            await open.click();
            await page.locator('.maker-quality').waitFor();
            await capture('score');
            const rules=page.getByText('What counts?',{exact:true});
            await rules.click();
            assert.ok(await page.getByText('Reviews and ads',{exact:false}).isVisible());
            await rules.click();
            await page.getByRole('link',{name:'Review order timing'}).click();
            await page.getByRole('heading',{name:'Order timing',exact:true}).waitFor();
            await page.getByRole('textbox',{name:'Order number'}).fill('MM-PRIVATE');
            await page.getByRole('button',{name:'Find order'}).click();
            assert.equal(new URL(page.url()).searchParams.get('number'),'MM-PRIVATE');
            await capture('list');
            await page.getByRole('link',{name:/MM-PRIVATE/}).click();
            await page.getByText('Ready after market opening',{exact:true}).waitFor();
            assert.ok(await page.getByText('First ready time',{exact:true}).isVisible());
            await capture('detail');
            await page.getByRole('link',{name:'Back to results',exact:true}).click();
            await expect(page.getByRole('textbox',{name:'Order number'})).toHaveValue('MM-PRIVATE');
            await page.getByRole('link',{name:/MM-PRIVATE/}).click();
            await page.getByRole('link',{name:'Request a review',exact:true}).click();
            assert.equal(await page.locator('[name=order_id]').inputValue(),'1');
            assert.equal(await page.locator('[name=reason]').inputValue(),'ready');
            await page.locator('[name=note]').fill('Can you check the ready time for MM-PRIVATE?');
            await capture('review');
            await page.getByRole('button',{name:'Send for review'}).click();
            await page.getByText('Review requested',{exact:true}).waitFor();
            assert.equal(writes[0][1].get('reason'),'ready');
            assert.equal(writes[0][1].get('order_id'),'1');
            await page.goto(staff+'/marketplace/operations/quality');
            await page.getByText('Ready after market opening',{exact:true}).waitFor();
            await page.locator('[name=answer]').fill('We confirmed the first ready time was five minutes after opening.');
            await capture('operator');
            await page.getByRole('button',{name:'Reply and close review'}).click();
            await page.getByText('OK',{exact:true}).waitFor();
            assert.equal(writes.length,2);
            assert.match(writes[1][1].get('answer'),/five minutes/);
            await page.goto(origin+'/maker/1/quality');
            await page.getByText('Review complete',{exact:true}).waitFor();
            await page.getByText('Team reply',{exact:true}).evaluate(node => node.scrollIntoView({block:'center'}));
            await capture('answered');
            await page.goto(origin+'/account/notifications');
            const review = page.getByRole('link',{name:'Read reply',exact:true});
            await review.waitFor();
            assert.equal(await page.getByText('The team verified the original pickup time.').count(),0);
            await review.scrollIntoViewIfNeeded();
            await capture('alert');
            await review.click();
            await page.getByText('The team verified the original pickup time.',{exact:true}).waitFor();
            assert.equal(new URL(page.url()).hash,'#quality-review');
            assert.equal(await page.getByText('Check the newest order.').count(),0);
            await capture('exact-reply');
            await page.goto(origin+'/maker/1/quality?shipping=before');
            await page.getByText('Timing unavailable for 1 order.',{exact:false}).waitFor();
            await capture('shipping-before');
            await page.goto(origin+'/maker/1/quality?shipping=after');
            await page.getByText('1 of 1 on time.',{exact:false}).waitFor();
            await capture('shipping-after');
            await page.getByRole('link',{name:'Review order timing'}).click();
            await page.getByRole('link',{name:/MM-PRIVATE/}).click();
            await page.getByText('Carrier scans confirm it shipped on time',{exact:true}).waitFor();
            assert.ok(await page.getByText('Last package scanned',{exact:true}).isVisible());
            assert.ok(await page.getByText('Fri, Dec 18 EST',{exact:true}).isVisible());
            await capture('shipping-detail');
            assert.deepEqual(errors,[]);
            console.log(engine.name(),width,'passed');
            await page.close();
        }
    } finally {await browser.close();}
}
