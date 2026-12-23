// Export the isolated account with FAVORITES_FIXTURES=1 on CustomerFavoritesTest.
import {chromium, webkit} from '@playwright/test';
import {readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';
import assert from 'node:assert/strict';

const origin = 'https://marketsandmakers.test';
const assets = resolve('public');
const fixture = name => readFileSync('storage/framework/testing/basket-review/favorites-' + name + '.html','utf8');
const pickerOutput = process.env.TOP_EIGHT_OUTPUT;

async function recoverSavedFinds(page, engine, width) {
    const favorites = origin + '/account/favorites?view=saved';
    const login = origin + '/account?role=customer&return_to=favorites-saved';
    const navigate = (route, url) => route.fulfill({contentType:'text/html',body:`<script>location.replace(${JSON.stringify(url)})</script>`});
    let signedIn = false, removed = false;
    await page.route('**/*', route => {
        const req = route.request();
        const url = new URL(req.url());
        if (url.origin !== origin) return route.abort();
        if (req.method() === 'POST') {
            const data = new URLSearchParams(req.postData());
            if (url.pathname === '/account/password') {
                assert.equal(data.get('return_to'),'favorites-saved');
                assert.equal(data.has('selected'),false);
                signedIn = true;
                return navigate(route, favorites);
            }
            assert.match(url.pathname,/^\/account\/favorites\/saved\/\d+$/);
            assert.equal(data.get('_method'),'DELETE');
            assert.ok(data.get('_token'));
            removed = true;
            return navigate(route, favorites+'#saved-products');
        }
        if (url.pathname === '/account') return route.fulfill({contentType:'text/html',body:fixture('return')});
        if (url.pathname === '/account/favorites') {
            if (!signedIn) return navigate(route, login);
            return route.fulfill({contentType:'text/html',body:fixture(removed ? 'removed' : 'unavailable')});
        }
        const file = resolve(assets, '.' + url.pathname);
        if (file.startsWith(assets + sep) && statSync(file, {throwIfNoEntry:false})?.isFile()) return route.fulfill({path:file});
        return route.abort();
    });
    await page.goto(favorites);
    await page.getByText('Sign in to see your favorites.',{exact:true}).waitFor();
    const entry = page.locator('form[action$="/account/password"]');
    await entry.getByLabel('Email address').fill('private@example.test');
    await entry.getByLabel('Password',{exact:true}).fill('local-favorites-test');
    await entry.getByRole('button',{name:'Sign in',exact:true}).tap();
    await page.waitForURL(favorites);
    assert.equal(removed,false);
    const unavailable = page.getByRole('region',{name:'Unavailable saves'});
    const remove = unavailable.getByRole('button',{name:'Unsave',exact:true});
    await remove.waitFor();
    await page.getByText('$24.00',{exact:true}).waitFor();
    const bounds = await remove.boundingBox();
    assert.ok(bounds.height >= 44 && bounds.x + bounds.width <= width + 1);
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth+1));
    const capture = async state => {
        if (process.env.SAVED_RECOVERY_CAPTURE && engine.name() === (width < 600 ? 'webkit' : 'chromium')) {
            await page.evaluate(() => document.fonts.ready);
            await page.screenshot({path:`${process.env.SAVED_RECOVERY_CAPTURE}-${state}-${width}.png`,animations:'disabled',fullPage:true});
        }
    };
    await capture('unavailable');
    await remove.tap();
    await page.waitForURL(favorites+'#saved-products');
    await page.getByRole('heading',{name:'Woven basket',exact:true}).waitFor();
    assert.equal(await unavailable.count(),0);
    assert.equal(removed,true);
    await capture('removed');
}

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [320, 390, 768, 1440]) {
            const page = await browser.newPage({viewport: {width, height: width < 600 ? 844 : 930}, hasTouch:true, serviceWorkers:'block'});
            page.setDefaultTimeout(5000);
            const errors = [], writes = [];
            page.on('pageerror', e => errors.push(e.message));
            if (process.env.SAVED_RECOVERY_ONLY) {
                await recoverSavedFinds(page, engine, width);
                assert.deepEqual(errors, []);
                console.log(engine.name(), width, 'saved tab, current price and removal passed');
                await page.close();
                continue;
            }
            await page.addInitScript(() => {
                Object.defineProperty(navigator, 'share', {configurable:true, value:async ({url}) => { window.sent = url; }});
            });
            let shared = false, pickerJourney = false, added = false;
            await page.route('**/*', async route => {
                const req = route.request();
                const url = new URL(req.url());
                if (url.origin !== origin) return route.abort();
                const show = name => route.fulfill({contentType:'text/html', body:fixture(name)});
                if (req.method() === 'POST') {
                    const data = new URLSearchParams(req.postData());
                    if (pickerJourney && url.pathname === '/makers/studio-2/top-eight') {
                        writes.push([url.pathname, data.get('from'), data.get('shared'), data.get('maker_q')]);
                        added = true;
                        return show('picker-added');
                    }
                    writes.push([url.pathname, data.get('view'), data.get('enabled')]);
                    if (url.pathname !== '/account/top-eight/sharing' || !data.has('_token')) return route.abort();
                    shared = data.get('enabled') === '1';
                    return show(shared ? 'share' : 'makers');
                }
                if (url.pathname === '/account/favorites') {
                    const view = url.searchParams.get('view') || 'saved';
                    if (pickerJourney && view === 'makers') {
                        if (url.searchParams.has('before')) return show('picker-before');
                        if (!url.searchParams.has('add')) return show(added ? 'picker-ranked' : 'picker-list');
                        if (url.searchParams.has('maker_q')) return show(added ? 'picker-added' : 'picker-search');
                        return show(shared ? 'picker-shared' : 'picker');
                    }
                    return show(shared && view === 'makers' ? 'share' : view);
                }
                if (url.pathname === '/community/network' && pickerJourney) return show('picker-network');
                if (url.pathname.startsWith('/top-eight/') && shared) return show('public');
                const file = resolve(assets, '.' + url.pathname);
                if (file.startsWith(assets + sep) && statSync(file, {throwIfNoEntry:false})?.isFile()) return route.fulfill({path:file});
                return route.abort();
            });
            const root = page.locator('.saved-finds');
            const tab = key => root.locator('.finds-tabs a[href$="view=' + key + '"]');
            async function check(name) {
                await root.locator('.finds-tabs a[aria-current="page"][href$="view=' + name + '"]').waitFor();
                await page.waitForLoadState('load');
                await page.evaluate(() => document.fonts.ready);
                assert.equal(await tab(name).getAttribute('aria-current'), 'page');
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                const sizes = await root.locator('button:visible, a:visible, select').evaluateAll(links => links.map(link => {
                    const b = link.getBoundingClientRect();
                    return [link.textContent.trim(), b.x, b.right, b.height];
                }));
                for (const [label,left,right,height] of sizes) {
                    assert(left >= 0 && right <= width + 1 && height >= 44, JSON.stringify({width,label,left,right,height}));
                }
            }
            await page.goto(origin + '/account/favorites');
            await check('saved');
            assert((await root.locator('.shop-product-link').first().boundingBox()).y < 320);
            assert.equal(await root.locator('.shop-product-link').count(), 2);
            for (const card of await root.locator('.shop-maker-card').all()) {
                const product = await card.locator('.shop-product-link').boundingBox();
                const maker = await card.locator('.shop-maker-icon').boundingBox();
                assert(maker.y >= product.y + product.height - 1, 'Maker link overlaps product');
            }
            assert.equal(await root.locator('#share-url').count(), 0);
            await tab('liked').tap();
            await check('liked');
            assert.equal(await root.locator('.shop-product-link').count(), 1);
            await page.goBack();
            await check('saved');
            await tab('makers').tap();
            await check('makers');
            await root.getByLabel('Position for Willow Lane').selectOption('1');
            assert.deepEqual(writes, []);
            await root.getByRole('button', {name:'Create share link'}).tap();
            await root.locator('#share-url').waitFor();
            await check('makers');
            const link = await root.locator('#share-url').inputValue();
            assert(link.startsWith(origin + '/top-eight/'));
            const send = root.getByRole('button', {name:'Share link', exact:true});
            await send.tap();
            assert.equal(await page.evaluate(() => window.sent), link);
            await page.evaluate(() => {
                Object.defineProperty(navigator, 'share', {value:undefined});
                Object.defineProperty(navigator, 'clipboard', {value:{writeText:async () => { throw new Error('Denied'); }}});
            });
            await send.tap();
            await root.getByText('Select and copy this link').waitFor();
            assert(await root.locator('#share-url').evaluate(input => input.selectionStart === 0 && input.selectionEnd === input.value.length));
            await root.getByRole('link', {name:'View shared list'}).tap();
            await page.waitForURL(link);
            await page.locator('.top-eight-list').waitFor();
            assert.equal(page.url(), link);
            assert.equal(await page.locator('.top-eight-controls,.favorite-products,#share-url').count(), 0);
            await page.goto(origin + '/account/favorites?view=makers');
            await root.getByRole('button', {name:'Turn off sharing'}).tap();
            await root.getByText('Private list').waitFor();
            assert.equal(await root.locator('#share-url').count(), 0);
            assert.deepEqual(writes, ['1','0'].map(v => ['/account/top-eight/sharing','makers',v]));

            pickerJourney = true;
            writes.length = 0;
            async function capture(name) {
                await page.evaluate(() => document.fonts.ready);
                if (pickerOutput && engine === chromium && [390,1440].includes(width)) {
                    await page.screenshot({path:pickerOutput+'-'+name+'-'+width+'.png', animations:'disabled'});
                }
            }
            if (pickerOutput) {
                await page.goto(origin + '/account/favorites?view=makers&before=1');
                await root.getByRole('link', {name:'Find makers'}).waitFor();
                await capture('before');
            }
            await page.goto(origin + '/account/favorites#favorite-makers');
            await page.waitForURL(/\/account\/favorites\?view=makers$/);
            await check('makers');
            await page.goto(origin + '/community/network');
            await page.getByRole('navigation', {name:'Community pages'}).getByRole('link', {name:'Top 8'}).tap();
            await check('makers');
            await root.getByRole('link', {name:'Add makers'}).tap();
            await check('makers');
            await root.getByRole('button', {name:'Add Willow Lane'}).waitFor();
            await capture('picker');
            const search = root.getByRole('searchbox', {name:'Maker name or city'});
            assert((await search.boundingBox()).height >= 44);
            await search.fill('Greenville');
            await root.getByRole('button', {name:'Search',exact:true}).tap();
            await page.waitForURL(/maker_q=Greenville$/);
            assert.equal(await root.locator('.top-eight-choices li').count(), 1);
            assert.deepEqual(writes, []);
            await root.getByRole('button', {name:'Add Willow Lane'}).tap();
            await page.getByRole('status').filter({hasText:'Added Willow Lane to your Top 8.'}).waitFor();
            assert.deepEqual(writes, [['/makers/studio-2/top-eight','picker','0','Greenville']]);
            await root.getByRole('link', {name:'Your Top 8',exact:true}).tap();
            await check('makers');
            assert.match(await root.locator('.top-eight-list').innerText(), /Sage Studio[\s\S]*Willow Lane/);
            await capture('ranked');
            shared = true;
            await root.getByRole('link', {name:'Add makers'}).tap();
            await check('makers');
            const sharedAdd = root.getByRole('button', {name:'Add to shared list Petal Row'});
            assert.equal(await sharedAdd.locator('..').locator('[name=shared]').inputValue(), '1');
            await capture('shared');
            assert.deepEqual(errors, []);
            console.log(engine.name(), width, 'passed');
            await page.close();
        }
    } finally { await browser.close(); }
}
