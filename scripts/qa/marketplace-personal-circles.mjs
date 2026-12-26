// Build Vite, then run PersonalCirclesTest with PERSONAL_CIRCLE_FIXTURES=1.
import { chromium, expect, webkit } from '@playwright/test';
import assert from 'node:assert/strict';
import { readFileSync, statSync } from 'node:fs';
import { resolve, sep } from 'node:path';

const assets = resolve('public');
const fixtures = resolve('storage/framework/testing/circle-build-1226');
const origin = 'https://potters.test';

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [320, 390, 768, 1440]) {
            const mobile = width < 600;
            const page = await browser.newPage({ viewport: { width, height: mobile ? 844 : 960 },
                hasTouch: mobile, isMobile: mobile, serviceWorkers: 'block', reducedMotion: 'reduce' });
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            const activate = control => mobile ? control.tap() : control.click();
            let html;
            await page.route('**/*', route => {
                const request = route.request();
                const url = new URL(request.url());
                if (url.origin !== origin) return route.abort();
                if (request.method() === 'POST' && url.pathname.endsWith('/vote')) {
                    return route.fulfill({ json: { counts: { 1: 1 }, total: 1, choice: 1 } });
                }
                if (request.method() !== 'GET') return route.abort();
                if (request.resourceType() === 'document') return route.fulfill({ contentType: 'text/html; charset=utf-8', body: html });
                const path = resolve(assets, '.' + url.pathname);
                if (path.startsWith(assets + sep) && statSync(path, { throwIfNoEntry: false })?.isFile()) return route.fulfill({ path });
                return route.abort();
            });
            const checkLayout = async name => {
                await page.evaluate(() => document.fonts.ready);
                const overflow = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
                assert.ok(overflow <= 1, name + ' overflows by ' + overflow + 'px at ' + width);
                if (process.env.CIRCLE_SCREENSHOTS && engine === chromium && [390, 1440].includes(width)) {
                    await page.screenshot({ path: resolve(fixtures, name + '-' + width + '.png'), animations: 'disabled' });
                }
            };
            const show = async name => {
                html = readFileSync(resolve(fixtures, name + '.html'), 'utf8');
                await page.goto(origin + '/' + name);
                await checkLayout(name);
            };
            await show('public-hub');
            await expect(page.getByRole('button', { name: 'Join Kiln journal' })).toBeVisible();
            await page.locator('[name="visibility"][value="private"]').check();
            await expect(page.locator('.circle-create select')).toHaveCount(0);
            await show('private-visitor');
            await expect(page.getByRole('button', { name: 'Request to join' })).toBeVisible();
            await expect(page.locator('[data-circle-poll], .network-members, #discussion')).toHaveCount(0);
            await show('public-visitor');
            await expect(page.locator('.circle-membership [value="join"]')).toBeVisible();
            const menu = page.locator('.story-report > summary').first();
            await expect(menu).toBeVisible();
            const dots = await menu.evaluate(el => ({
                after: getComputedStyle(el, '::after').content,
                lines: el.querySelector('[aria-hidden]').getBoundingClientRect().height,
                hit: Math.min(el.offsetWidth, el.offsetHeight),
            }));
            assert.ok(['none', 'normal'].includes(dots.after) && dots.lines < 28 && dots.hit >= 44,
                'The post menu needs a single row of dots and a full tap target at ' + width);
            await activate(menu);
            await expect(page.locator('.story-report[open] select').first()).toBeVisible();
            await activate(menu);
            await activate(page.locator('[data-option="1"]'));
            await expect(page.locator('[data-poll-note]')).toHaveText('Vote saved');
            await show('private-member');
            await activate(page.getByText('Share with the circle', { exact: true }));
            await activate(page.locator('.mm-poll-add summary'));
            const choices = page.locator('[name="poll_options[]"]');
            await choices.first().fill('Morning');
            await choices.nth(1).fill('Afternoon');
            await checkLayout('private-compose');
            await activate(page.locator('[data-remove-poll]'));
            await expect(choices.first()).toHaveValue('');
            await show('private-thread');
            await expect(page.locator('[data-circle-poll]')).toBeVisible();
            await expect(page.locator('[data-share-post]')).toHaveCount(0);
            assert.deepEqual(errors, []);
            await page.close();
            console.log(engine.name(), width, 'circle directory, join and request controls, poll composer, vote and private thread');
        }
    } finally {
        await browser.close();
    }
}
