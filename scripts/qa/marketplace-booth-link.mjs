// Build Vite and run CommunityTest with BOOTH_LINK_FIXTURES=1 first.
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';
import {chromium, expect, webkit} from '@playwright/test';

const root = resolve('public');
const fixture = 'storage/framework/testing/basket-review/booth-link-';
const pages = Object.fromEntries(['post', 'before', 'after'].map(name =>
    [name, readFileSync(fixture + name + '.html', 'utf8')]));
const booth = new URL(pages.post.match(/href="([^"]+\?maker=cedar#directory)"/)[1]);
const post = new URL(pages.post.match(/href="([^"]+\/community\/posts\/\d+)#comments"/)[1]);
const noFocus = new URL(booth.pathname + '#directory', booth);

for (const [engine, width] of [[webkit, 320], [webkit, 390], [chromium, 1440]]) {
    const browser = await engine.launch();
    try {
        const page = await browser.newPage({viewport:{width,height:width < 600 ? 844 : 960}, hasTouch:width < 600,
            reducedMotion:'reduce', serviceWorkers:'block'});
        page.setDefaultTimeout(6000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.route('**/*', route => {
            const request = route.request();
            const url = new URL(request.url());
            if (url.origin !== booth.origin || request.method() !== 'GET') return route.abort();
            if (url.pathname === booth.pathname || url.pathname === post.pathname) {
                const name = url.pathname === post.pathname ? 'post' : url.search ? 'after' : 'before';
                return route.fulfill({contentType:'text/html',body:pages[name]});
            }
            const file = resolve(root,'.' + decodeURIComponent(url.pathname));
            if (file.startsWith(root + sep) && statSync(file,{throwIfNoEntry:false})?.isFile()) return route.fulfill({path:file});
            if (request.resourceType() === 'fetch') return route.fulfill({json:{}});
            return route.abort();
        });
        const roster = page.locator('#grid .card');
        const photoCard = roster.first();
        const shot = async name => {
            await page.evaluate(() => document.fonts.ready);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            if (process.env.BOOTH_LINK_CAPTURE) {
                await page.screenshot({path:process.env.BOOTH_LINK_CAPTURE + '-' + name + '-' + width + '.png',animations:'disabled'});
            }
        };
        await page.goto(noFocus.href);
        await photoCard.getByRole('heading',{name:'Acorn Paper',exact:true}).waitFor();
        assert.equal(await page.locator('#grid [data-focused-maker]').count(),0);
        await shot('before');
        await page.goto(post.href);
        const link = page.getByRole('link',{name:/Find booth/});
        await link.waitFor();
        assert.equal(await link.getAttribute('href'),booth.href);
        const buttonBox = await link.getByText('Find booth',{exact:true}).boundingBox();
        const rowBox = await link.boundingBox();
        assert.ok(buttonBox && rowBox && buttonBox.height >= 44 && buttonBox.x + buttonBox.width <= rowBox.x + rowBox.width);
        await link.scrollIntoViewIfNeeded();
        await shot('post');
        await link.click();
        await page.waitForURL(booth.href);
        await photoCard.getByRole('heading',{name:'Clay Studio',exact:true}).waitFor();
        assert.ok(await photoCard.getAttribute('data-focused-maker') !== null);
        await photoCard.getByText('Booth C12',{exact:true}).waitFor();
        assert.equal(await page.getByText('Booth B4',{exact:true}).count(),0);
        const heading = page.getByRole('heading',{name:'Meet the makers',exact:true});
        await shot('after');
        await heading.waitFor();
        const box = await heading.boundingBox();
        const cardBox = await photoCard.boundingBox();
        assert.ok(box && box.y >= 0 && cardBox && cardBox.y + cardBox.height <= page.viewportSize().height,
            'The roster heading and focused maker should fit in view after following the booth link.');
        await photoCard.getByRole('link',{name:/Clay Studio/}).click();
        const card = page.locator('#panel');
        await card.getByRole('heading',{name:'Clay Studio',exact:true}).waitFor();
        await card.getByText('Booth C12',{exact:true}).waitFor();
        await shot('maker');
        await card.getByRole('button',{name:'Close',exact:true}).click();
        await card.waitFor({state:'hidden'});
        await page.waitForURL(booth.href);
        await expect(photoCard.getByRole('link',{name:/Clay Studio/})).toBeFocused();
        assert.deepEqual(errors,[]);
        console.log(engine.name(),width,'introduction, current booth, focused roster and maker details passed');
    } finally {
        await browser.close();
    }
}
