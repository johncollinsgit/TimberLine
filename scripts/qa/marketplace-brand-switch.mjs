// Local fixtures only. See docs/markets-and-makers/brand-switch.md.
import { chromium, webkit } from '@playwright/test';
import { mkdirSync, readFileSync, statSync } from 'node:fs';
import { resolve, sep } from 'node:path';
import assert from 'node:assert/strict';

const base = resolve('public');
const fixtures = resolve('storage/framework/testing/basket-review');
const output = resolve(process.env.BRAND_SCREENSHOTS || 'storage/framework/testing/brand-shots');
mkdirSync(output, {recursive:true});
const url = 'https://marketsandmakers.test';
const fixture = name => readFileSync(resolve(fixtures,name+'.html'),'utf8');
for (const [engine, widths] of [[webkit,[320,390]], [chromium,[768,1440]]]) {
    const browser = await engine.launch();
    try {
        const page = await browser.newPage({serviceWorkers:'block', reducedMotion:'reduce',hasTouch:engine===webkit});
        const errors=[];
        page.on('pageerror',e=>errors.push(e.message));
        page.setDefaultTimeout(5500);
        let html;
        await page.route('**/*', route => {
            const req = route.request();
            if (req.isNavigationRequest() && req.frame()===page.mainFrame()) return route.fulfill({contentType:'text/html',body:html});
            const file=resolve(base,'.'+decodeURIComponent(new URL(req.url()).pathname));
            if (file.startsWith(base+sep) && statSync(file,{throwIfNoEntry:false})?.isFile()) {
                return route.fulfill({path:file,headers:{'Access-Control-Allow-Origin':'*'}});
            }
            return route.abort();
        });
        for (const width of widths) {
            await page.setViewportSize({width,height:width<400?844:width===768?1024:960});
            for (const view of ['home','maker','organizer']) {
                for (const profile of ['basket','tent']) {
                    const tent=profile==='tent';
                    html=fixture((tent?'tent-':'')+view);
                    await page.goto(url+(view==='home'?'/':'/'+view));
                    const label=tent?'Markets & Makers':'Maker & Basket';
                    assert((await page.title()).includes(label),view+' title');
                    const logo=page.locator('picture.basket-lockup:visible img').first();
                    await logo.waitFor();
                    await page.evaluate(()=>document.fonts.ready);
                    await logo.evaluate(img=>img.decode());
                    const src=await logo.evaluate(img=>img.currentSrc);
                    assert(src.includes('/'+profile+'/') && !src.includes('-motion'),src);
                    assert.equal(await logo.getAttribute('alt'),label);
                    assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),view+' overflow '+width);
                    const bounds=await logo.boundingBox();
                    assert(bounds.x>=0 && bounds.x+bounds.width<=width+1 && bounds.height>20,JSON.stringify(bounds));
                    await page.screenshot({path:resolve(output,profile+'-'+view+'-'+width+'.png'),animations:'disabled'});
                }
                console.log(engine.name(),width,view,'both identities');
            }
        }
        html=fixture('tent-home');
        await page.evaluate(()=>sessionStorage.clear());
        await page.emulateMedia({reducedMotion:'no-preference'});
        await page.goto(url+'/shop');
        const img=page.locator('[data-tent-logo] img').first();
        const src=()=>img.evaluate(el=>el.currentSrc);
        assert((await src()).includes('-motion'),await src());
        await page.goto(url+'/markets');
        assert(!(await src()).includes('-motion'),await src());
        const home=page.locator('a.wordmark');
        await home.click();
        await page.waitForURL(url+'/');
        await page.waitForFunction(()=>document.querySelector('[data-tent-logo] img').currentSrc.endsWith('#replay'));
        const first=await src();
        await home.press('Enter');
        await page.waitForFunction(previous => {
            const logo = document.querySelector('[data-tent-logo] img');
            return logo.currentSrc !== previous && logo.currentSrc.endsWith('#replay')
                && logo.complete && logo.naturalWidth > 0;
        }, first);
        const replay = await src();
        assert(replay.endsWith('#replay') && replay !== first, replay);
        // The last bulb fades in at 2.14 seconds. Do not cut off the sequence.
        await page.waitForTimeout(1870);
        assert.equal(await src(), replay, 'lights finished too early');
        await page.waitForFunction(()=>!document.querySelector('[data-tent-logo] img').currentSrc.includes('-motion'));
        await page.emulateMedia({reducedMotion:'reduce'});
        await home.click();
        assert(!(await src()).includes('-motion'));
        assert.deepEqual(errors,[]);
        console.log(engine.name(),'first arrival, quiet navigation, home link, keyboard replay, settled still, reduced motion');
    } finally { await browser.close(); }
}
