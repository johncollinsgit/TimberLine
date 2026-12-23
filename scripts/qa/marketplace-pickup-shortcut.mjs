// Build assets and run ShopAgainTest with PICKUP_SHORTCUT_FIXTURES=1 before running this check.
import {chromium, expect, webkit} from '@playwright/test';
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {basename, resolve, sep} from 'node:path';

const origin = 'https://marketsandmakers.test';
const orders = origin + '/account/orders';
const assets = resolve('public');
const fixtures = resolve('storage/framework/testing/basket-review');
const load = name => readFileSync(resolve(fixtures, `pickup-shortcut-${name}.html`), 'utf8');
const hasBefore = statSync(resolve(fixtures, 'pickup-shortcut-before.html'), {throwIfNoEntry:false});
const shortcut = new URL(load('orders').match(/href="([^"]+\?pickup=\d+#pickup-item-\d+)"/)[1]);
const login = new URL('/account', origin);
login.searchParams.set('role', 'customer');
login.searchParams.set('return_to', `pickup-${shortcut.pathname.split('/').at(-1)}-${shortcut.searchParams.get('pickup')}`);

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [320, 390, 768, 1440]) {
            const phone = width <= 390;
            const page = await browser.newPage({viewport:{width,height:850}, hasTouch:phone, isMobile:phone,
                reducedMotion:'reduce', serviceWorkers:'block'});
            const errors = [];
            const writes = [];
            let state = 'ready';
            page.on('pageerror', error => errors.push(error.message));
            const localRedirect = (route, target) => route.fulfill({
                contentType:'text/html', body:`<script>location.replace(${JSON.stringify(target)})</script>`,
            });
            await page.route('**/*', async route => {
                const request = route.request();
                const url = new URL(request.url());
                if (request.method() !== 'GET') {
                    writes.push(url.pathname);
                    if (state === 'signed-out' && url.href === origin + '/account/password') {
                        const form = await new Response(request.postDataBuffer(), {
                            headers:{'content-type':request.headers()['content-type']},
                        }).text();
                        assert.equal(new URLSearchParams(form).get('return_to'), login.searchParams.get('return_to'));
                        state = 'ready';
                        return localRedirect(route, shortcut.href);
                    }
                    return route.abort();
                }
                if (request.isNavigationRequest() && url.origin === origin) {
                    if (url.pathname === shortcut.pathname) {
                        if (state === 'signed-out') return localRedirect(route, login.href);
                        return route.fulfill({contentType:'text/html', body:load(state === 'collected' ? 'stale' : 'code')});
                    }
                    if (url.pathname === '/account/orders') {
                        const name = url.searchParams.has('baseline') ? 'before' : state === 'collected' ? 'collected' : 'orders';
                        return route.fulfill({contentType:'text/html', body:load(name)});
                    }
                    if (url.pathname === '/account' && url.searchParams.has('return_to')) {
                        return route.fulfill({contentType:'text/html', body:load('login')});
                    }
                }
                if (['xhr','fetch'].includes(request.resourceType())) return route.fulfill({json:{}});
                const asset = resolve(assets, '.' + decodeURIComponent(url.pathname));
                if (asset.startsWith(assets + sep) && statSync(asset, {throwIfNoEntry:false})?.isFile()) {
                    return route.fulfill({path:asset, headers:{'Access-Control-Allow-Origin':'*'}});
                }
                if (/^\/build\/assets\/[\w-]+\.(css|js)$/.test(url.pathname)) {
                    const old = resolve(fixtures, basename(url.pathname));
                    if (statSync(old, {throwIfNoEntry:false})?.isFile()) return route.fulfill({path:old});
                }
                return route.abort();
            });
            const fit = async () => {
                await page.evaluate(() => document.fonts.ready);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            };
            const capture = async name => {
                if (process.env.PICKUP_SHORTCUT_OUTPUT && engine === chromium && [390,1440].includes(width)) {
                    await page.screenshot({path:`${process.env.PICKUP_SHORTCUT_OUTPUT}-${name}-${width}.png`});
                }
            };
            const press = locator => phone ? locator.tap() : locator.click();
            if (hasBefore && process.env.PICKUP_SHORTCUT_OUTPUT && engine === chromium && [390,1440].includes(width)) {
                await page.goto(orders + '?baseline=1');
                await fit();
                assert.equal(await page.locator('.buyer-quick-pickup').count(), 0);
                await capture('before');
            }
            await page.goto(orders);
            await fit();
            const quick = page.locator('.buyer-quick-pickup').getByRole('link', {name:/Show pickup code/});
            const dialog = page.getByRole('dialog', {name:'MB-1042'});
            const tokens = page.locator('.buyer-token');
            assert.ok((await quick.boundingBox()).height >= 44);
            assert.equal(await tokens.count(), 0);
            await capture('after');
            await press(page.locator('.mm-record > summary').first());
            await expect(dialog).toBeVisible();
            await press(dialog.getByRole('button', {name:'Close details'}));
            await expect(dialog).toBeHidden();
            await press(quick);
            await page.waitForURL(shortcut.href);
            const item = page.locator(shortcut.hash);
            await expect(item.locator('.buyer-token')).toBeVisible();
            await expect(item.getByRole('link', {name:'Directions'})).toBeVisible();
            await capture('code');
            await page.goBack();
            state = 'signed-out';
            await press(quick);
            await page.waitForURL(login.href);
            assert.equal(await tokens.count(), 0);
            const password = page.locator('form[action$="/account/password"]');
            await password.getByRole('textbox', {name:/email/i}).fill('shopper@example.test');
            await password.locator('input[type=password]').fill('local-only-example');
            await press(password.getByRole('button', {name:/sign in/i}));
            await page.waitForURL(shortcut.href);
            await expect(item.locator('.buyer-token')).toBeVisible();
            state = 'collected';
            await page.reload();
            await expect(item.getByText('Pickup code no longer available.')).toBeVisible();
            assert.equal(await tokens.count(), 0);
            await capture('collected');
            await page.goto(orders);
            assert.equal(await quick.count(), 0);
            assert.deepEqual(writes, ['/account/password']);
            assert.deepEqual(errors, []);
            await page.close();
            console.log(`${engine.name()} ${width}px pickup shortcut, protected sign-in and collected state passed`);
        }
    } finally {
        await browser.close();
    }
}
