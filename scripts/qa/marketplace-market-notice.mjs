// Export with INTRO_FIXTURES=1 and CommunityTest after building the marketplace.
import { chromium, webkit } from '@playwright/test';
import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { resolve, sep } from 'node:path';

const origin = 'https://community-market.test';
const root = resolve('public');
const market = '/markets/spring-market';
const editor = '/organizer/markets/1/story';
const output = process.env.MARKET_NOTICE_OUTPUT;
const pages = new Map([
    ['/community/posts/1','post'], [market,'event'], [editor+'?introduce=1','editor'],
    [editor,'update'], ['/organizer?date=1','desk'],
]);

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [390,1440,320,768]) {
            const page = await browser.newPage({viewport:{width,height:width>800?900:844},serviceWorkers:'block'});
            page.setDefaultTimeout(5000);
            const errors = [], writes = [];
            page.on('pageerror',e=>errors.push(e.message));
            await page.route('**/*',route=>{
                const req = route.request(), url = new URL(req.url());
                if (url.origin!==origin) return route.abort();
                if (req.method()!=='GET') {
                    writes.push(url.pathname);
                    return route.abort();
                }
                const file = pages.get(url.pathname+url.search);
                if (file) return route.fulfill({contentType:'text/html',body:readFileSync('storage/framework/testing/basket-review/intro-closed-'+file+'.html')});
                const path = resolve(root,'.'+url.pathname);
                if (path.startsWith(root+sep) && existsSync(path)) return route.fulfill({path});
                return route.abort();
            });
            async function capture(name) {
                await page.evaluate(()=>document.fonts.ready);
                assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
                if (output && engine===chromium) await page.screenshot({path:output+'-'+name+'-'+width+'.png',animations:'disabled'});
            }
            await page.goto(origin+'/community/posts/1');
            await capture('post');
            assert.ok((await page.locator('.story-thread').boundingBox()).width<=820);
            await page.getByText('Market canceled',{exact:true}).waitFor();
            assert.equal(await page.getByText('Meet Clay Studio this Saturday.').isVisible(),false);
            assert.equal(await page.getByText('Booth B4',{exact:false}).count(),0);
            const notice = page.locator('.lineup-date');
            assert.ok((await notice.boundingBox()).height>=44);
            await notice.click();
            await page.waitForURL(origin+market);
            await page.getByText('Rain has closed the field.',{exact:false}).first().waitFor();
            await page.goBack();
            await page.getByText('Original post',{exact:true}).click();
            await page.getByText('Meet Clay Studio this Saturday.').waitFor();

            await page.goto(origin+'/organizer?date=1');
            await capture('desk');
            await page.getByRole('link',{name:'Post update',exact:true}).click();
            await page.waitForURL(origin+editor);
            await page.goto(origin+editor+'?introduce=1');
            await capture('editor');
            assert.equal(await page.getByText('Booth B4',{exact:false}).count(),0);
            assert.equal(await page.locator('[data-studio-post] [type=submit]').count(),0);
            await page.getByRole('link',{name:'Write a market update'}).click();
            await page.waitForURL(origin+editor);
            assert.equal(await page.locator('[name=vendor]').count(),0);
            assert.equal(await page.locator('[name=story_format]').inputValue(),'update');
            await page.locator('textarea[name=body]').fill('We will announce a new date soon.');
            await capture('update');
            assert.deepEqual(errors,[]);
            assert.deepEqual(writes,[]);
            await page.close();
        }
        console.log(engine.name(),'cancelled market passed at four widths');
    } finally { await browser.close(); }
}
