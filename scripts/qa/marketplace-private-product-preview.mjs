// Render the owner preview with PRIVATE_PRODUCT_CAPTURE=owner in BringShopTest.
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';
import {chromium, expect, webkit} from '@playwright/test';

const assets = resolve('public');
const fixtures = 'storage/framework/testing/marketplace-bring/preview-owner-';
const editor = readFileSync(fixtures+'record.html','utf8');
const preview = readFileSync(fixtures+'preview.html','utf8');
const target = new URL(editor.match(/href="([^"]+\/listings\/\d+\/preview)"/)[1]);
const record = target.origin+target.pathname.replace(/\/listings\/(\d+)\/preview$/, '?tab=products&detail=product-$1');

for (const [engine,width] of [[webkit,320],[webkit,390],[chromium,1440]]) {
    const browser = await engine.launch();
    try {
        const page = await browser.newPage({viewport:{width,height:900},hasTouch:width < 500,serviceWorkers:'block',reducedMotion:'reduce'});
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.route('**/*', route => {
            const request = route.request();
            const url = new URL(request.url());
            if (url.origin !== target.origin || request.method() !== 'GET') return route.abort();
            if (request.isNavigationRequest()) {
                const body = url.href === record ? editor : url.href === target.href ? preview : null;
                return body ? route.fulfill({contentType:'text/html',body}) : route.abort();
            }
            const file = resolve(assets,'.'+decodeURIComponent(url.pathname));
            if (file.startsWith(assets+sep) && statSync(file,{throwIfNoEntry:false})?.isFile()) return route.fulfill({path:file});
            return route.abort();
        });
        const shot = async name => {
            await page.evaluate(() => document.fonts.ready);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth+1));
            if (process.env.PRIVATE_PRODUCT_OUTPUT) {
                await page.screenshot({path:resolve(process.env.PRIVATE_PRODUCT_OUTPUT,name+'-'+width+'.png'),animations:'disabled'});
            }
        };
        await page.goto(record);
        const link = page.getByRole('link',{name:'Preview product',exact:true});
        await link.scrollIntoViewIfNeeded();
        await shot('record');
        await link.click();
        await page.waitForURL(target.href);
        await expect(page.getByText('Private preview',{exact:true})).toBeVisible();
        await expect(page.getByRole('heading',{name:'Speckled mug'})).toBeVisible();
        await expect(page.getByRole('button',{name:/Add to bag|Like item/})).toHaveCount(0);
        await expect(page.getByRole('heading',{name:'Verified buyer reviews'})).toHaveCount(0);
        await shot('preview');
        const galleryButton = page.getByRole('button',{name:'2 photos'});
        await galleryButton.click();
        const gallery = page.getByRole('dialog');
        await expect(gallery.getByRole('button',{name:'Share photo'})).toHaveCount(0);
        await gallery.getByRole('button',{name:'Photo 2',exact:true}).click();
        await expect(gallery.getByRole('button',{name:'Photo 2',exact:true})).toHaveAttribute('aria-current','true');
        await gallery.getByRole('button',{name:'Close photos'}).click();
        await expect(galleryButton).toBeFocused();
        await page.getByRole('link',{name:'Back to product'}).click();
        await page.waitForURL(record);
        await expect(link).toBeVisible();
        assert.deepEqual(errors,[]);
        console.log(engine.name(),width,'private preview, gallery and Products return passed');
    } finally {
        await browser.close();
    }
}
