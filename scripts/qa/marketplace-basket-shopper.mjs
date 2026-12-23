// Build Vite and run SocialNetworkTest with BASKET_PREVIEW_FIXTURES=1 first.
// Use only local rendered fixtures. The feature tests cover the server-side writes.
import {chromium, webkit} from '@playwright/test';
import assert from 'node:assert/strict';
import {mkdirSync, readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';

const html = readFileSync('storage/framework/testing/basket-review/shopper-profile-review.html', 'utf8');
const guest = readFileSync('storage/framework/testing/basket-review/shopper-profile-guest.html', 'utf8');
const login = readFileSync('storage/framework/testing/basket-review/shopper-profile-sign-in.html', 'utf8');
const profile = 'https://circle.test/community/network/profiles/person/2';
const assets = resolve('public');
const out = process.env.SHOPPER_PROFILE_CAPTURES;
if (out) mkdirSync(out, {recursive:true});

async function check(browser, width) {
    const mobile = width <= 768;
    const page = await browser.newPage({
        viewport:{width, height:mobile ? 844 : 940}, isMobile:mobile, hasTouch:mobile, serviceWorkers:'block',
    });
    const errors = [];
    let guestMode = false;
    page.setDefaultTimeout(5000);
    page.on('pageerror', e => errors.push(e.message));
    await page.route('**/*', route => {
        const req = route.request();
        const url = new URL(req.url());
        if (url.origin === 'https://circle.test' && url.pathname === '/account/password' && req.method() === 'POST') {
            assert.equal(new URLSearchParams(req.postData()).get('return_to'), 'profile-2-photos');
            guestMode = false;
            return route.fulfill({contentType:'text/html',body:'<script>location.replace("/community/network/profiles/person/2#photos")</script>'});
        }
        if (req.method() !== 'GET') return route.fulfill({status:204});
        if (req.isNavigationRequest()) {
            const body = url.pathname === '/account' ? login : (guestMode ? guest : html);
            return route.fulfill({contentType:'text/html; charset=UTF-8', body});
        }
        if (/^\/community\/entries\/\d+\/photo$/.test(url.pathname)) {
            const category = url.pathname.includes('/1/') ? 'ceramics' : 'flowers';
            return route.fulfill({path:resolve(assets,'images/marketplace/categories/'+category+'.jpg')});
        }
        const file = resolve(assets, '.' + url.pathname);
        if (file.startsWith(assets+sep) && statSync(file, {throwIfNoEntry:false})?.isFile()) return route.fulfill({path:file});
        errors.push(url.pathname);
        return route.abort();
    });
    await page.goto(profile);
    await page.evaluate(async () => {
        await document.fonts.ready;
        for (const img of document.images) img.loading = 'eager';
        await Promise.all(Array.from(document.images, img => img.decode()));
    });
    if (out && browser.browserType() === chromium) {
        const name = resolve(out,'shopper-review-'+width);
        await page.screenshot({path:name+'.png', animations:'disabled', fullPage:true});
        await page.screenshot({path:name+'-screen.png', animations:'disabled'});
    }
    const fits = async () => assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'overflow at '+width);
    const tap = selector => mobile ? page.locator(selector).first().tap() : page.locator(selector).first().click();
    assert.equal(await page.locator('.sp-photo').count(), 3);
    assert.ok(await page.locator('.sp-pin').evaluate(pin => {
        const menu = pin.closest('article').querySelector('.story-report summary');
        return pin.getBoundingClientRect().right <= menu.getBoundingClientRect().left && pin.clientHeight < 32;
    }));
    assert.equal(await page.locator('.sp-product a').getAttribute('href'), 'https://circle.test/products/cup');
    await fits();
    await tap('.sp-share summary');
    assert.ok(await page.locator('.sp-share input').isVisible());
    assert.equal(await page.locator('.sp-share input').inputValue(), page.url());
    await fits();
    await tap('.sp-share summary');
    await tap('.sp-options>summary');
    await tap('.sp-safety summary');
    assert.ok(await page.locator('[value="block"]').isVisible());
    await tap('.sp-options .report-concern summary');
    assert.ok(await page.locator('.sp-options textarea').isVisible());
    await fits();
    await tap('.sp-options>summary');
    for (const key of ['photos','makers','about','posts']) {
        await tap('.sp-tabs a[href="#'+key+'"]');
        await page.locator('#'+key).waitFor({state:'visible'});
        assert.equal(await page.locator('.sp-content>section:visible').count(), 1);
        await fits();
    }
    await page.goBack();
    await page.locator('#about').waitFor({state:'visible'});
    await page.goForward();
    await page.locator('#posts').waitFor({state:'visible'});
    await tap('.story-report summary');
    await fits();
    await tap('.story-report summary');
    const request = page.waitForRequest(req => req.method() === 'POST' && req.url().endsWith('/friend'));
    await tap('[value="request"]');
    assert.equal(new URLSearchParams((await request).postData()).get('action'), 'request');
    guestMode = true;
    await page.goto(profile);
    await tap('.sp-tabs a[href="#photos"]');
    assert.equal(new URL(await page.locator('[data-profile-login]').getAttribute('href')).searchParams.get('return_to'), 'profile-2-photos');
    if (out && browser.browserType() === chromium) {
        await page.screenshot({path:resolve(out,'shopper-profile-sign-in-before-'+width+'.png'), animations:'disabled'});
    }
    await tap('[data-profile-login]');
    await page.getByText('You’ll return to this profile.', {exact:true}).waitFor();
    await page.locator('input[type=email]').fill('visitor@social.test');
    await page.locator('input[type=password]').fill('local-fixture-only');
    await page.getByRole('button', {name:'Sign in', exact:true}).click();
    await page.waitForURL(profile + '#photos');
    await page.locator('#photos').waitFor({state:'visible'});
    assert.ok(await page.locator('#posts').isHidden());
    await fits();
    if (out && browser.browserType() === chromium) {
        await page.screenshot({path:resolve(out,'shopper-profile-sign-in-return-'+width+'.png'), animations:'disabled'});
    }
    assert.deepEqual(errors, []);
    await page.close();
}

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [320,390,768,1440]) {
            await check(browser, width);
            console.log(engine.name(), width, 'passed');
        }
    } finally {
        await browser.close();
    }
}
