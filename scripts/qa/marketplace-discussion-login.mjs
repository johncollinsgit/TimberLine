// Build Vite and run CommunityTest with DISCUSSION_LOGIN_FIXTURES=1. No external traffic.
import { chromium, webkit } from '@playwright/test';
import { statSync } from 'node:fs';
import { resolve, sep } from 'node:path';
import assert from 'node:assert/strict';

const root = resolve('public');
const site = 'https://community-market.test';
const capture = process.env.DISCUSSION_CAPTURES;
for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [320, 390, 768, 1440]) {
            const page = await browser.newPage({ viewport: { width, height: 844 }, hasTouch: width < 1024, serviceWorkers: 'block' });
            page.setDefaultTimeout(5000);
            const errors = [], posts = [];
            page.on('pageerror', error => errors.push(error.message));
            const show = (route, name) => route.fulfill({ path: resolve('storage/framework/testing/basket-review/discussion-login-' + name + '.html') });
            await page.route('**/*', route => {
                const req = route.request(), url = new URL(req.url());
                if (url.origin !== site) return route.abort();
                if (req.method() === 'POST') {
                    posts.push(url.pathname);
                    if (url.pathname !== '/account/password') return route.abort();
                    const params = new URLSearchParams(req.postData());
                    const intent = /^comment-([1-9]\d*)$/.exec(params.get('return_to'));
                    if (!intent || params.get('role') !== 'customer') return route.abort();
                    // Use a fresh navigation so Playwright intercepts the destination in both engines.
                    return route.fulfill({ contentType: 'text/html', body: '<script>location.replace("/community/posts/' + intent[1] + '#add-comment")</script>' });
                }
                if (url.pathname === '/guest') return show(route, 'guest');
                if (url.pathname === '/account') return show(route, url.search ? 'login' : 'account');
                if (/^\/community\/posts\/\d+$/.test(url.pathname)) return show(route, 'signed');
                const file = resolve(root, '.' + url.pathname);
                if (!file.startsWith(root + sep) || !statSync(file, { throwIfNoEntry: false })?.isFile()) return route.abort();
                return route.fulfill({ path: file });
            });
            const shot = async name => {
                await page.evaluate(() => document.fonts.ready);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                if (capture && engine === chromium) await page.screenshot({ path: resolve(capture, 'discussion-' + name + '-' + width + '.png') });
            };
            const press = async control => {
                await control.scrollIntoViewIfNeeded();
                const box = await control.boundingBox();
                assert.ok(box && box.height >= 40 && box.x >= 0 && box.x + box.width <= width + 1, JSON.stringify(box));
                if (width < 1024) await control.tap();
                else await control.click();
            };
            if (capture) {
                await page.goto(site + '/account');
                await shot('before');
            }
            await page.goto(site + '/guest');
            const login = page.getByRole('link', { name: 'Sign in to comment', exact: true });
            const intent = new URL(await login.getAttribute('href')).searchParams.get('return_to');
            assert.match(intent, /^comment-\d+$/);
            await press(login);
            await page.getByText('You’ll return to the discussion.').waitFor();
            await shot('signin');
            await page.locator('input[name=email]').fill('shopper@example.test');
            await page.locator('input[name=password]').fill('fixture-only');
            await press(page.getByRole('button', { name: 'Sign in', exact: true }));
            await page.waitForURL(site + '/community/posts/' + intent.slice(8) + '#add-comment');
            const input = page.locator('#add-comment textarea');
            await input.waitFor();
            await page.waitForFunction(() => {
                const box = document.querySelector('#add-comment textarea').getBoundingClientRect();
                return box.top >= 54 && box.bottom < innerHeight;
            });
            await input.fill('Will you bring a blue cup?');
            await shot('after');
            assert.ok((await input.boundingBox()).width <= 680);
            const photo = page.locator('#add-comment summary').filter({ hasText: 'Add a photo' });
            await press(photo);
            await page.locator('#add-comment input[type=file]').waitFor();
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            await press(photo);
            assert.equal(await input.inputValue(), 'Will you bring a blue cup?');
            assert.deepEqual(posts, ['/account/password']);
            assert.deepEqual(errors, []);
            console.log(engine.name(), width, 'discussion restored');
            await page.close();
        }
    } finally { await browser.close(); }
}
