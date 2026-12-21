// Run CommunityTest with STORY_REPAIR_FIXTURES=1 after a Vite build. Optionally supply a pre-change repair-before.html.
import {chromium, webkit} from '@playwright/test';
import {readFileSync, existsSync} from 'node:fs';
import {resolve,sep} from 'node:path';
import assert from 'node:assert/strict';

const origin = 'https://community-market.test';
const staff = 'https://app.community.test';
const output = process.env.STORY_REPAIR_OUTPUT;
const root = resolve('public');
const pageBody = name => readFileSync('storage/framework/testing/basket-review/repair-'+name+'.html','utf8');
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
                    assert.match(url.pathname,/^\/organizer\/markets\/\d+\/story$/);
                    writes.push(req.postData());
                    return html('saved');
                }
                if (url.pathname==='/community/mine') return html(url.searchParams.has('before')?'before':'pending');
                if (/^\/organizer\/markets\/\d+\/story$/.test(url.pathname)) return html('form');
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
            if(existsSync('storage/framework/testing/basket-review/repair-before.html')) {
                await page.goto(origin+'/community/mine?before=1');
                await capture('before');
            }
            await page.goto(origin+'/community/mine');
            await capture('pending');
            await page.getByRole('link',{name:'Fix post'}).click();
            const field=page.locator('textarea[name=body]');
            assert.equal(await field.inputValue(),'Meet Clay Studio this Saturday.');
            await field.fill('The market opens at ten.');
            await page.reload();
            assert.equal(await field.inputValue(),'The market opens at ten.');
            await capture('form');
            await page.getByRole('button',{name:'Save for review'}).click();
            await page.getByRole('link',{name:'Edit post'}).waitFor();
            assert.equal(writes.length,1);
            for(const key of ['story_version','edit_entry','The market opens at ten.']) assert.ok(writes[0].includes(key));
            assert.deepEqual(await page.evaluate(()=>Object.keys(sessionStorage).filter(k=>k.startsWith('mm:story:'))),[]);
            await capture('saved');
            assert.deepEqual(errors,[]);
            console.log(engine.name(),width,'pending → revise → resume → resubmit passed');
            await page.close();
        }
    } finally {await browser.close();}
}
