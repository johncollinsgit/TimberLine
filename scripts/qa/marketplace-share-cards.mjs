// Run BasketIdentityTest with MARKETPLACE_SHARE_FIXTURES=1 after building Vite.
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';
import {chromium, webkit} from '@playwright/test';

const origin = 'https://marketsandmakers.test';
const root = resolve('public');
const fixtures = ['product', 'maker', 'event', 'short'];
const html = fixtures.map(name => readFileSync(`storage/framework/testing/basket-review/share-${name}.html`, 'utf8'));
const expected = ['River bowl','River Studio','Saturday Market','Glazing a river bowl'];
const demo = `<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Marketplace share cards</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#faf7ef;color:#293629;font:16px/1.4 system-ui,sans-serif}main{max-width:1050px;margin:0 auto;padding:18px}
h1{font:400 clamp(27px,4vw,39px)/1.1 Georgia,serif;margin:0 0 16px}section{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
a{display:grid;grid-template-columns:minmax(130px,40%) minmax(0,1fr);align-items:center;min-height:104px;border-radius:14px;overflow:hidden;border:1px solid #d9ddd0;background:#fffdf7;text-decoration:none;color:inherit}
a:focus-visible{outline:2px solid #344c3b;outline-offset:2px}a:not(:has(img)){grid-template-columns:1fr}img{width:100%;height:150px;object-fit:cover;background:#dde5d7}
div{padding:12px}strong,small{display:block}strong{font-size:17px}small{margin-bottom:3px;color:#425c45;font-size:13px}p{margin:5px 0 0;font-size:14px}
@media(max-width:700px){section{grid-template-columns:1fr}a{grid-template-columns:minmax(96px,35%) minmax(0,1fr)}img{height:128px}}
</style><main><h1>Shared links</h1><section aria-label="Marketplace links"></section></main></html>`;

for (const [engine,width] of [[webkit,390],[chromium,1440]]) {
    const browser=await engine.launch();
    try {
        const page=await browser.newPage({viewport:{width,height:width<600?844:920},reducedMotion:'reduce',serviceWorkers:'block'});
        page.setDefaultTimeout(5000);
        const cards=await page.evaluate(markup => markup.map(source => {
            const doc=new DOMParser().parseFromString(source,'text/html');
            const meta=name=>doc.querySelector(`meta[property="og:${name}"]`)?.content;
            return {url:meta('url'), title:meta('title'), description:meta('description'), image:meta('image'), alt:meta('image:alt')};
        }),html);
        assert.equal(new Set(cards.map(card=>card.url)).size,fixtures.length);
        const destinations=new Map(cards.map((card,index)=>[new URL(card.url).pathname,html[index]]));
        await page.route('**/*',route=>{
            const request=route.request();
            const url=new URL(request.url());
            if(url.origin!==origin || request.method()!=='GET') return route.abort();
            if(url.pathname==='/share-review') return route.fulfill({contentType:'text/html',body:demo});
            if(destinations.has(url.pathname)) return route.fulfill({contentType:'text/html',body:destinations.get(url.pathname)});
            if(/^\/watch\/\d+\/poster\.jpg$/.test(url.pathname)) return route.fulfill({path:resolve(root,'images/marketplace/studio.jpg')});
            const file=resolve(root,'.'+decodeURIComponent(url.pathname));
            if(file.startsWith(root+sep) && statSync(file,{throwIfNoEntry:false})?.isFile()) return route.fulfill({path:file});
            if(request.resourceType()==='fetch') return route.fulfill({json:{}});
            return route.abort();
        });
        const preview=async enhanced=>{
            await page.goto(origin+'/share-review');
            await page.evaluate(({cards, enhanced})=>{
                const region=document.querySelector('section');
                for(const card of cards){
                    const link=document.createElement('a');
                    link.href=card.url;
                    const body=document.createElement('div');
                    const site=document.createElement('small');
                    site.textContent=new URL(card.url).hostname.replace(/\.test$/,'.com');
                    const title=document.createElement('strong');
                    title.textContent=enhanced?card.title:new URL(card.url).pathname;
                    body.append(site,title);
                    if(enhanced){
                        const img=document.createElement('img');
                        img.src=card.image;
                        img.alt=card.alt;
                        const description=document.createElement('p');
                        description.textContent=card.description;
                        body.append(description);
                        link.append(img);
                    }
                    link.append(body);
                    region.append(link);
                }
            },{cards,enhanced});
        };
        const capture=async name=>{
            assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
            if(process.env.MARKETPLACE_SHARE_OUTPUT) await page.screenshot({path:process.env.MARKETPLACE_SHARE_OUTPUT+'-'+name+'-'+width+'.png',fullPage:true});
        };
        await preview(false);
        await capture('before');
        await preview(true);
        await page.locator('img').evaluateAll(images=>Promise.all(images.map(image=>image.decode())));
        await capture('after');
        for (let i=0;i<cards.length;i++) {
            const card=page.locator('section a').nth(i);
            assert.match(await card.locator('strong').innerText(),new RegExp(expected[i]));
            await card.click();
            await page.waitForURL(cards[i].url);
            await page.locator(i===3?'[data-clip]':'h1').first().waitFor({state:'attached'});
            assert.equal(await page.locator('head meta[property="og:url"]').getAttribute('content'),cards[i].url);
            await preview(true);
        }
        console.log(engine.name(),width,'product, maker, market and Short share cards and destinations passed');
    } finally {
        await browser.close();
    }
}
