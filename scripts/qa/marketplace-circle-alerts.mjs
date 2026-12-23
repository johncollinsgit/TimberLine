// Build Vite and export SocialNetworkTest with CIRCLE_ALERT_FIXTURES=1 first.
import { chromium, expect, webkit } from '@playwright/test';
import { createServer } from 'node:http';
import { readFileSync, statSync } from 'node:fs';
import { resolve, sep } from 'node:path';
import assert from 'node:assert/strict';

const root = resolve('public');
const circle = '/community/network/circles/1';
const inbox = '/account/notifications';
const output = process.env.CIRCLE_ALERT_OUTPUT;
const fixture = name => readFileSync('storage/framework/testing/basket-review/circle-alert-' + name + '.html', 'utf8');

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [320, 390, 768, 1440]) {
            const page = await browser.newPage({ viewport: { width, height: width < 600 ? 844 : 950 },
                hasTouch: width < 600, isMobile: width < 600, reducedMotion: 'reduce', serviceWorkers: 'block' });
            const errors = [], writes = [];
            const activate = control => width < 600 ? control.tap() : control.click();
            page.on('pageerror', error => errors.push(error.message));
            let signedIn = false, hasProfile = false, invited = false, accepted = false;
            const server = createServer(async (req, res) => {
                const url = new URL(req.url, origin);
                const path = url.pathname;
                const show = name => res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' })
                    .end(fixture(name).replaceAll('https://circle.test', origin));
                const move = target => res.writeHead(303, { Location: target }).end();
                if (req.method === 'POST') {
                    const chunks = [];
                    for await (const chunk of req) chunks.push(chunk);
                    const body = Buffer.concat(chunks).toString();
                    const fields = new URLSearchParams(body);
                    if (path === '/account/password' && fields.get('return_to') === 'circle-1') {
                        signedIn = true;
                        return move(circle + '#circle-membership');
                    }
                    if (path === '/community/network/preferences' && /name="return_circle"\r\n\r\n1/.test(body)) {
                        hasProfile = true;
                        return move(circle + '#circle-membership');
                    }
                    if (path.startsWith(inbox + '/') && path.endsWith('/circle') && fields.get('page') === '2') {
                        writes.push('open');
                        return move(circle + '?alerts_page=2#' + (accepted ? 'discussion' : 'circle-seat-person-2'));
                    }
                    if (path === circle + '/members' && fields.get('action') === 'accept') {
                        writes.push('accept');
                        accepted = true;
                        return move(circle + '?alerts_page=2');
                    }
                } else {
                    if (path === circle) return show(accepted ? 'accepted' : invited ? 'invitation' : hasProfile ? 'eligible' : signedIn ? 'setup' : 'guest');
                    if (path === '/account') return show('signin');
                    if (path === '/community/network') return show('profile');
                    if (path === inbox) return show(url.searchParams.has('before') ? 'before' : accepted ? 'member-notice' : 'notice');
                }
                res.writeHead(404).end();
            });
            await new Promise(ready => server.listen(0, '127.0.0.1', ready));
            const origin = 'http://127.0.0.1:' + server.address().port;
            server.unref();
            page.on('close', () => { server.closeAllConnections(); server.close(); });
            await page.route('**/*', route => {
                const url = new URL(route.request().url());
                if (url.origin !== origin) return route.abort();
                const path = resolve(root, '.' + url.pathname);
                if (path.startsWith(root + sep) && statSync(path, { throwIfNoEntry: false })?.isFile()) return route.fulfill({ path });
                return route.continue();
            });
            async function capture(name) {
                await page.evaluate(() => document.fonts.ready);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                if (output && engine === chromium && [390, 1440].includes(width)) {
                    await page.screenshot({ path: output + '-' + name + '-' + width + '.png', animations: 'disabled' });
                }
            }
            if (output) {
                await page.goto(origin + inbox + '?before=1');
                await page.getByRole('link', {name: 'Open circle'}).first().waitFor();
                await capture('before');
            }
            await page.goto(origin + circle);
            await activate(page.getByRole('link', { name: 'Sign in to join' }));
            const login = page.locator('form[action$="/account/password"]');
            await login.getByLabel('Email').fill('buyer@social.test');
            await login.getByLabel('Password', { exact: true }).fill('circle-fixture-password');
            await activate(login.getByRole('button', { name: 'Sign in', exact: true }));
            await expect(page).toHaveURL(/\/circles\/1#circle-membership$/);
            await activate(page.getByRole('link', { name: 'Set up your community profile' }));
            await page.getByLabel('Public name', { exact: true }).fill('Clay friend');
            await page.getByLabel('Let people find my profile and send friend requests.').check();
            await activate(page.getByRole('button', { name: 'Save preferences' }));
            await expect(page).toHaveURL(/\/circles\/1#circle-membership$/);
            await expect(page.getByRole('button', { name: /Request (to join|public membership)/ })).toBeVisible();
            assert.deepEqual(writes, []);

            invited = true;
            await page.goto(origin + inbox + '?page=2');
            await capture('notice');
            const alert = page.locator('.market-notices li').filter({ hasText: 'Upstate potters' });
            const open = alert.getByRole('button', { name: 'View invitation' });
            assert.ok((await open.boundingBox()).height >= 44);
            await activate(open);
            await expect(page).toHaveURL(/\?alerts_page=2#circle-seat-person-2$/);
            await expect(page.getByRole('link', { name: 'Back to notifications' })).toHaveAttribute('href', origin + inbox + '?page=2');
            await capture('invitation');
            assert.deepEqual(writes, ['open']);
            await activate(page.getByRole('button', { name: /Accept (invitation|public membership)/ }));
            await expect(page.getByText('Share with the circle')).toBeVisible();
            await activate(page.getByRole('link', { name: 'Back to notifications' }));
            await expect(page).toHaveURL(/\/account\/notifications\?page=2$/);
            await activate(alert.getByRole('button', { name: 'Open discussion' }));
            await expect(page).toHaveURL(/\?alerts_page=2#discussion$/);
            assert.deepEqual(writes, ['open', 'accept', 'open']);
            assert.deepEqual(errors, []);
            console.log(engine.name(), width, 'circle sign-in, profile setup, invitation and discussion return');
            await page.close();
        }
    } finally {
        await browser.close();
    }
}
