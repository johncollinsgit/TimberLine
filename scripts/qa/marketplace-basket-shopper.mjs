// Build Vite and run SocialNetworkTest with BASKET_PREVIEW_FIXTURES=1 first.
// Use only local rendered fixtures. The feature tests cover the server-side writes.
import {chromium, webkit} from '@playwright/test';
import assert from 'node:assert/strict';
import {mkdirSync, readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';

const html = readFileSync('storage/framework/testing/basket-review/shopper-profile-review.html', 'utf8');
const guest = readFileSync('storage/framework/testing/basket-review/shopper-profile-guest.html', 'utf8');
const owner = readFileSync('storage/framework/testing/basket-review/shopper-profile-owner-market.html', 'utf8');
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
    await tap('.sp-badge[href="#shop"]');
    await page.locator('#shop').waitFor({state:'visible'});
    assert.equal(await page.locator('#shop .sp-shop-name strong').textContent(), 'Foothill Candle Co.');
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
    await tap('.sp-tabs a[href="#shop"]');
    assert.equal(new URL(await page.locator('[data-profile-login]').getAttribute('href')).searchParams.get('return_to'), 'profile-2-shop');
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

// A layout can pass a horizontal overflow check while squeezing the whole feed into a sliver.
async function ownerPage(browser, options = {}, markup = owner) {
    const page = await browser.newPage({ viewport: { width: 390, height: 844 }, serviceWorkers: 'block', ...options });
    await page.route('**/*', route => {
        const url = new URL(route.request().url());
        if (route.request().isNavigationRequest()) return route.fulfill({contentType: 'text/html; charset=UTF-8', body: markup});
        const file = resolve(assets, '.' + url.pathname);
        if (url.origin === 'https://circle.test' && file.startsWith(assets + sep) && statSync(file, {throwIfNoEntry:false})?.isFile()) {
            return route.fulfill({path:file});
        }
        return route.abort();
    });
    return page;
}

async function ownerLayout(browser) {
    const page = await ownerPage(browser);
    await page.goto(profile);
    await page.evaluate(() => document.fonts.ready);
    for (const width of [320,360,375,390,393,412,430,540,640,768,820,821,912,1000,1001,1280,1440,390]) {
        await page.setViewportSize({width, height:844});
        const result = await page.evaluate(() => {
            const rect = selector => document.querySelector(selector).getBoundingClientRect();
            const composer = rect('#posts .sp-write');
            const prompt = rect('#posts .sp-prompt');
            const article = rect('#posts article');
            const market = rect('.sp-explore .sp-market');
            return { composer:composer.width, prompt:prompt.width, height:prompt.height, post:article.width,
                stacked:market.top >= article.bottom && market.width >= article.width - 2,
                overflow:document.documentElement.scrollWidth > innerWidth };
        });
        const min = width <= 820 ? Math.min(width,640) - 22 : 380;
        assert.ok(!result.overflow && result.composer >= min && result.post >= min &&
            result.prompt >= min - 153 && result.height <= 62 && (width > 820 || result.stacked),
            browser.browserType().name() + ' owner profile at ' + width + 'px ' + JSON.stringify(result));
    }
    await page.close();
    console.log(browser.browserType().name(), 'owner feed, composer and market card passed 18 layouts');
}

// Starting a post on touch should leave text entry unfocused until a deliberate tap.
async function composer(browser, touch) {
    const page = await ownerPage(browser, { hasTouch: touch, isMobile: touch });
    await page.goto(profile);
    const prompt = page.locator('.sp-prompt');
    if (touch) await prompt.tap();
    else await prompt.press('Enter');
    const dialog = page.locator('.sp-write dialog[open]');
    await dialog.waitFor();
    const field = dialog.getByRole('textbox', { name: 'Your post', exact: true });
    assert.equal(await field.evaluate(element => element === document.activeElement), !touch);
    if (touch) {
        assert.equal(await page.evaluate(() => document.activeElement.id), 'write-heading');
        await field.tap();
        assert.ok(await field.evaluate(element => element === document.activeElement));
    }
    await field.fill('Draft text');
    await dialog.getByRole('button', { name: 'Close and keep draft' }).click();
    await page.locator('.sp-write dialog').waitFor({ state: 'hidden' });
    assert.equal((await prompt.textContent()).trim(), 'Continue your draft');
    const picker = page.waitForEvent('filechooser');
    await page.locator('.sp-add').click();
    await picker;
    await dialog.waitFor();
    assert.ok(!(await field.evaluate(element => element === document.activeElement)));
    assert.equal(await field.inputValue(), 'Draft text');
    await page.close();
}

// Exercise the actual redirect from New post on Home. A fragment can move
// focus back to the page after the modal has already opened.
async function fromHome(browser, touch) {
    const { url, html } = JSON.parse(readFileSync('storage/framework/testing/basket-review/shopper-compose.json', 'utf8'));
    const page = await ownerPage(browser, {
        viewport: touch ? { width: 390, height: 844 } : { width: 1440, height: 900 },
        isMobile: touch, hasTouch: touch,
    }, html);
    await page.goto(url);
    await page.evaluate(() => document.fonts.ready);
    const field = page.locator('dialog[open] textarea[name=body]');
    await field.waitFor();
    if (touch) {
        assert.equal(await field.evaluate(el => document.activeElement === el), false);
        await field.tap();
    }
    await page.keyboard.type('Saturday market');
    assert.equal(await field.inputValue(), 'Saturday market');
    await page.close();
}

async function interruptedPost(browser) {
    const page = await ownerPage(browser);
    page.setDefaultTimeout(5000);
    const requests = [];
    await page.route('**/community/posts', route => {
        requests.push(route.request().postDataBuffer().toString());
        if (requests.length === 1) return route.fulfill({status:419, json:{message:'Expired'}});
        if (requests.length === 2) return route.abort();
        return route.fulfill({status:200, json:{status:'Posted', profile:profile+'#posts'}});
    });
    await page.goto(profile);
    const form = page.locator('#write-post');
    const prompt = page.locator('.sp-prompt');
    const field = form.locator('[name=body]');
    const photo = form.locator('[name=photo]');
    const button = form.locator('[type=submit]');
    const ownerId = await form.locator('[name=profile_owner]').inputValue();
    const key = await form.locator('[name=request_key]').inputValue();
    await prompt.click();
    await field.fill('An unfinished bowl');
    await photo.setInputFiles('public/images/marketplace/categories/ceramics.jpg');
    await form.locator('[name=alt]').fill('Bowl on a wheel');
    await button.click();
    await form.getByText(/same account/).waitFor();
    await page.route('**/profiles/person/999', route => route.fulfill({contentType:'text/html; charset=UTF-8',
        body: owner.replace('name="profile_owner" value="'+ownerId+'"', 'name="profile_owner" value="999"')}));
    await page.goto('https://circle.test/community/network/profiles/person/999');
    assert.equal(await field.inputValue(), '');
    await page.goto(profile);
    await prompt.click();
    await form.getByText(/Reattach your photo/).waitFor();
    assert.equal(await field.inputValue(), 'An unfinished bowl');
    assert.ok(await button.isDisabled());
    await photo.setInputFiles('public/images/marketplace/categories/ceramics.jpg');
    assert.equal(await form.locator('[name=alt]').inputValue(), 'Bowl on a wheel');
    await button.click();
    await form.getByText(/same draft/).waitFor();
    assert.equal(await photo.evaluate(el => el.files.length), 1);
    await Promise.all([page.waitForEvent('load'), button.click()]);
    assert.equal(requests.length, 3);
    assert.ok(requests.every(body => body.includes(key) && body.includes('An unfinished bowl') && body.includes('ceramics.jpg')));
    assert.equal(await field.inputValue(), '');
    await page.close();
}

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        await ownerLayout(browser);
        await composer(browser, true);
        await composer(browser, false);
        await fromHome(browser, true);
        await fromHome(browser, false);
        await interruptedPost(browser);
        console.log(engine.name(), 'composer focus and draft passed on touch and keyboard');
        for (const width of [320,390,768,1440]) {
            await check(browser, width);
            console.log(engine.name(), width, 'passed');
        }
    } finally {
        await browser.close();
    }
}
