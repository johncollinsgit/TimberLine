// Build Vite, then run SocialNetworkTest and MarketLifeTest with MM_PREFERENCE_FIXTURES=1.
import { chromium, expect, webkit } from '@playwright/test';
import assert from 'node:assert/strict';
import { statSync } from 'node:fs';
import { resolve, sep } from 'node:path';

const assets = resolve('public');
const fixtures = resolve('storage/framework/testing/mm-preferences');
const host = 'https://circle.test/community/network';
const markets = 'https://marketsandmakers.test/account/my-markets';
for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [320, 390, 768, 1440]) {
            const page = await browser.newPage({
                viewport: { width, height: width < 600 ? 844 : 950 }, isMobile: width < 600,
                hasTouch: width < 600, serviceWorkers: 'block', reducedMotion: 'reduce',
            });
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            await page.route('**/*', route => {
                const url = new URL(route.request().url());
                if (!['circle.test', 'marketsandmakers.test'].includes(url.host)) return route.abort();
                if (url.pathname === '/community/network') return route.fulfill({ path: resolve(fixtures, 'profile.html') });
                if (url.pathname === '/account/my-markets') return route.fulfill({ path: resolve(fixtures, 'markets.html') });
                const path = resolve(assets, '.' + url.pathname);
                return path.startsWith(assets + sep) && statSync(path, { throwIfNoEntry: false })?.isFile()
                    ? route.fulfill({ path }) : route.abort();
            });
            async function check(name, selector) {
                await page.evaluate(() => document.fonts.ready);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), name);
                const target = page.locator(selector);
                await expect(target).toBeVisible();
                if (process.env.MM_PREFERENCE_OUTPUT && engine === chromium) {
                    await target.screenshot({ path: resolve(process.env.MM_PREFERENCE_OUTPUT, name + '-' + width + '.png') });
                }
            }
            const toggle = name => page.getByRole('switch', { name });
            await page.goto(host + '#preferences');
            await check('settings', '#preferences');
            await expect(page.getByLabel('Public name', { exact: true })).toHaveValue('Taylor');
            const discovery = page.getByLabel('Let people find my profile and send friend requests.');
            await expect(discovery).toBeChecked();
            await discovery.uncheck();
            await expect(page.locator('.mm-profile-hidden')).toBeVisible();
            await discovery.check();
            await expect(page.locator('.mm-profile-hidden')).toBeHidden();
            const following = toggle('Show makers I follow');
            await expect(following).toBeChecked();
            await expect(following).toHaveAccessibleDescription(/public profile.*Sharing my name with a shop is a separate choice/);
            await expect(page.locator('#profile-roles')).toContainText('Selected roles appear on your public profile.');
            await expect(page.locator('#preferences [name=share_name]')).toHaveCount(0);
            await following.press('Space');
            await expect(following).not.toBeChecked();
            await expect(following).toBeFocused();
            await expect(following).toHaveCSS('outline-style', 'solid');
            await expect(toggle('Local clay')).toBeChecked();
            await expect(toggle('Show Passport badges')).not.toBeChecked();
            await page.goto(host + '#profile-details');
            await expect(page.locator('[name=public_intro]')).toBeVisible();
            await check('editor', '#profile-details');
            await page.goto(host + '#profile-roles');
            await check('roles', '#profile-roles');
            await page.locator('#profile-roles').getByText('Local clay', { exact: true }).click();
            await expect(toggle('Local clay')).not.toBeChecked();
            await page.goto(markets + '#passport');
            await check('passport', '#passport');
            await expect(toggle('Earn stamps and claim perks')).toBeChecked();
            await page.goto(markets + '#roundup');
            await check('roundup', '#roundup');
            await expect(page.getByText('Delivery is paused.', { exact: false })).toBeVisible();
            await expect(toggle('Weekly market roundup')).toBeChecked();
            await toggle('Include sponsored perks').check();
            await toggle('Weekly market roundup').uncheck();
            await expect(toggle('Include sponsored perks')).toBeChecked();
            await expect(toggle('Earn stamps and claim perks')).toBeChecked();
            assert.deepEqual(errors, []);
            await page.close();
            console.log(engine.name(), width, 'profile, roles, private passport and weekly email');
        }
    } finally {
        await browser.close();
    }
}
