// Build with Vite, then run OrderInboxTest with MARKETPLACE_INBOX_RETURN_FIXTURES=1.
import assert from 'node:assert/strict';
import { readFileSync, statSync } from 'node:fs';
import { resolve, sep } from 'node:path';
import { chromium, webkit } from '@playwright/test';

const base = 'https://marketsandmakers.test';
const assets = resolve('public');
const fixtureDir = 'storage/framework/testing/marketplace-messages';
for (const [engine, width] of [[webkit,320],[webkit,390],[chromium,768],[chromium,1440]]) {
    const mobile = width < 700;
    const browser = await engine.launch();
    try {
        const page = await browser.newPage({
            viewport: { width, height:width === 320 ? 690 : mobile ? 844 : 900 },
            isMobile:mobile, hasTouch:mobile, serviceWorkers:'block'
        });
        const issues = [];
        let screen;
        page.on('pageerror', e => issues.push(e.message));
        page.setDefaultTimeout(5000);
        await page.route('**/*', route => {
            const request = route.request();
            const url = new URL(request.url());
            if (request.method() !== 'GET') {
                issues.push(request.method()+' '+url.pathname);
                return route.abort();
            }
            if (request.isNavigationRequest() && url.origin === base) {
                const html = readFileSync(fixtureDir+'/desk-'+screen+'.html','utf8');
                return route.fulfill({ contentType:'text/html', body:html });
            }
            if (![base,'http://localhost','https://app.theeverbranch.test'].includes(url.origin)) return route.abort();
            const file = resolve(assets,'.'+decodeURIComponent(url.pathname));
            if (file.startsWith(assets+sep) && statSync(file,{throwIfNoEntry:false})?.isFile()) return route.fulfill({path:file});
            if (request.resourceType()==='fetch') return route.fulfill({json:{}});
            return route.abort();
        });
        const open = async name => {
            screen = name;
            await page.goto(base+'/fixture/'+name);
            await page.evaluate(() => document.fonts.ready);
            assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), name+' overflows at '+width);
        };
        const press = async locator => mobile ? locator.tap() : locator.click();
        await open('maker');
        const rows = page.locator('[data-inbox-row]:visible');
        const search = page.getByRole('searchbox', { name:'Search conversations' });
        assert.equal(await rows.count(), 2);
        await search.fill('1042');
        assert.equal(await rows.count(), 1);
        assert.match(await rows.innerText(),/Shipping/);
        await search.fill('no match');
        await press(page.locator('[data-inbox-clear]'));
        assert.equal(await rows.count(), 2);
        await press(page.locator('[data-inbox-filter=Unread]'));
        assert(await rows.count() > 0);
        await press(page.locator('[data-inbox-filter=All]'));
        screen = 'room';
        await press(page.locator('[data-inbox-row=Direct]'));
        const field = page.locator('#chat-reply');
        await field.waitFor();
        assert.match(page.url(),/\/maker\/\d+\/messages\/\d+/);
        const box = await field.boundingBox();
        assert(box && box.y >= 0 && box.y+box.height <= page.viewportSize().height+1);
        assert(await field.evaluate(el => {
            const r=el.getBoundingClientRect();
            return document.elementFromPoint(r.left+r.width/2, r.top+r.height/2) === el;
        }), 'Composer covered at '+width);
        const bodies = await page.locator('.chat-body').allTextContents();
        assert.match(bodies.at(0), /blue glaze/);
        assert.match(bodies.at(-1), /matching pitcher/);
        await press(page.locator('button.inbox-emoji'));
        await press(page.locator('#inbox-reactions button[aria-label=Smile]'));
        assert.equal(await field.inputValue(),'😊');
        for (const name of ['order','personal','buyer','organizer','event']) await open(name);
        assert.match(await page.locator('.chat-room').innerText(),/Travelers Rest/);
        assert.deepEqual(issues, []);
        console.log(width+'px inbox passed');
    } finally {
        await browser.close();
    }
}
