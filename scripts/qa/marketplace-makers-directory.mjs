// With a current asset build, run MarketplaceTest with MAKER_DIRECTORY_FIXTURES=1 first.
import {chromium, expect, webkit} from '@playwright/test';
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';

const origin = 'https://marketsandmakers.test';
const assets = resolve('public');
const fixtures = resolve('storage/framework/testing/basket-review');
const load = name => readFileSync(resolve(fixtures, `maker-directory-${name}.html`), 'utf8');
const hasBefore = statSync(resolve(fixtures, 'maker-directory-before.html'), {throwIfNoEntry:false});

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [320, 390, 768, 1440]) {
            const phone = width <= 390;
            const page = await browser.newPage({viewport:{width,height:850}, hasTouch:phone, isMobile:phone,
                reducedMotion:'reduce', serviceWorkers:'block'});
            const errors = [];
            const submissions = [];
            let following = false;
            page.on('pageerror', error => errors.push(error.message));
            await page.route('**/*', async route => {
                const request = route.request();
                const url = new URL(request.url());
                if (request.isNavigationRequest() && url.origin === origin && url.pathname === '/makers/fern-paper-example/follow') {
                    assert.equal(request.method(), 'POST');
                    const form = new URLSearchParams(request.postData());
                    submissions.push(form);
                    following = form.get('following') === '1';
                    const card = load('miss').match(/<article class="directory-card" id="(maker-\d+)"[^>]*>[\s\S]*?Fern Paper Co\./)?.[1];
                    assert.ok(card);
                    // HTTP tests verify the real redirect. Navigate locally to the resulting isolated fixture.
                    const destination = JSON.stringify(`/makers?view=local&q=missing#${card}`);
                    return route.fulfill({contentType:'text/html', body:`<script>location.replace(${destination})</script>`});
                }
                if (request.method() !== 'GET') return route.abort();
                if (request.isNavigationRequest() && url.origin === origin && url.pathname === '/makers') {
                    const stage = url.searchParams.has('baseline') ? 'before' : url.searchParams.get('view') === 'new' ? 'new' :
                        url.searchParams.has('q') ? (following ? 'following' : 'miss') : url.searchParams.get('view') === 'local' ? 'local' : 'all';
                    return route.fulfill({contentType:'text/html', body:load(stage)});
                }
                if (request.isNavigationRequest() && url.href === origin + '/makers/fern-paper-example') {
                    return route.fulfill({contentType:'text/html', body:load('shop')});
                }
                if (['xhr','fetch'].includes(request.resourceType())) return route.fulfill({json:{}});
                const file = resolve(assets, '.' + decodeURIComponent(url.pathname));
                if (file.startsWith(assets + sep) && statSync(file, {throwIfNoEntry:false})?.isFile()) {
                    return route.fulfill({path:file, headers:{'Access-Control-Allow-Origin':'*'}});
                }
                return route.abort();
            });
            const fit = async () => {
                await page.evaluate(() => document.fonts.ready);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            };
            const capture = async name => {
                if (process.env.MAKER_DIRECTORY_OUTPUT && engine === chromium && [390,1440].includes(width)) {
                    await page.screenshot({path:`${process.env.MAKER_DIRECTORY_OUTPUT}-${name}-${width}.png`});
                }
            };
            const press = link => phone ? link.tap() : link.click();
            if (hasBefore && process.env.MAKER_DIRECTORY_OUTPUT && engine === chromium && [390,1440].includes(width)) {
                await page.goto(origin + '/makers?baseline=1');
                assert.ok(await page.getByRole('link', {name:'Open your shop'}).isVisible());
                await fit();
                await capture('before');
            }
            await page.goto(origin + '/makers');
            await fit();
            const results = page.getByRole('region', {name:'Maker results'});
            const visit = results.getByRole('link', {name:'Visit shop for Fern Paper Co.'});
            assert.ok((await visit.boundingBox()).height >= 44);
            if (phone) {
                const [first, second] = await Promise.all([0, 1].map(index => results.getByRole('article').nth(index).boundingBox()));
                assert.ok(Math.abs(first.y - second.y) <= 1 && second.x > first.x);
            }
            await capture('after');
            await press(page.getByRole('link', {name:'New shops'}));
            await page.waitForURL(origin + '/makers?view=new');
            await fit();
            assert.equal(await results.getByRole('heading', {level:3}).first().innerText(), 'Juniper Clay');
            assert.equal(await results.getByText('Old Oak Studio').count(), 0);
            await press(visit);
            await page.waitForURL(origin + '/makers/fern-paper-example');
            assert.ok(await page.getByRole('heading', {name:'Fern Paper Co.', level:1}).isVisible());
            await page.goBack();
            assert.equal(new URL(page.url()).searchParams.get('view'), 'new');
            await page.goto(origin + '/makers?view=local');
            assert.equal(await page.getByRole('link', {name:'My town'}).getAttribute('aria-current'), 'page');
            assert.equal(await results.getByText('Juniper Clay').count(), 0);
            await page.getByRole('searchbox', {name:'Maker or city'}).fill('missing');
            await press(page.getByRole('button', {name:'Search'}));
            await page.waitForURL(origin + '/makers?view=local&q=missing');
            await fit();
            assert.ok(await results.getByText('No makers found.').isVisible());
            const suggestions = page.getByRole('region', {name:'New shops to try'});
            assert.equal(await suggestions.getByRole('heading', {level:3}).first().innerText(), 'Fern Paper Co.');
            assert.equal(await suggestions.getByText('River Loom').count(), 0);
            await capture('search-recovery');
            const follow = suggestions.getByRole('button', {name:'Follow Fern Paper Co.'});
            assert.equal(await follow.getAttribute('aria-pressed'), 'false');
            await press(follow);
            await page.waitForURL(url => url.hash.startsWith('#maker-'));
            await expect(follow).toHaveAttribute('aria-pressed', 'true');
            assert.equal(submissions[0].get('directory[q]'), 'missing');
            assert.equal(submissions[0].get('directory[view]'), 'local');
            await press(follow);
            await expect(follow).toHaveAttribute('aria-pressed', 'false');
            assert.deepEqual(submissions.map(item => item.get('following')), ['1','0']);
            assert.deepEqual(errors, []);
            await page.close();
            console.log(`${engine.name()} ${width}px maker entry, new shops, local search and follow return passed`);
        }
    } finally {
        await browser.close();
    }
}
