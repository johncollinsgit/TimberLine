import { expect, test } from '@playwright/test';
import { readFileSync } from 'node:fs';

// MarketManagementTest renders these pages after posting three different Home
// choices for one real fixture account. Only GETs are replayed in the browser.
for (const role of ['maker', 'market', 'customer'] as const) {
    test(`Watch returns directly to ${role} Home and its first action fits`, async ({ page }) => {
        const home = { maker: /^\/maker\/\d+$/, market: /^\/organizer$/, customer: /^\/stories$/ }[role];
        await page.route('**/*', async route => {
            const request = route.request();
            const url = new URL(request.url());
            if (url.hostname !== '127.0.0.1') return route.abort();
            if (!request.isNavigationRequest()) return route.continue();
            if (request.method() !== 'GET') return route.abort();
            const suffix = url.pathname === '/watch' ? '-watch' :
                home.test(url.pathname) && !url.search ? '' : '-task';
            const html = readFileSync(`storage/framework/testing/marketplace-console/home-${role}${suffix}.html`, 'utf8')
                .replaceAll('https://marketsandmakers.test', url.origin)
                .replaceAll('http://localhost', url.origin);
            return route.fulfill({contentType: 'text/html', body: html});
        });
        await page.goto('/watch');
        await page.locator('.cinema-brand [data-member-home]').click();
        await expect(page).toHaveURL(url => home.test(url.pathname) && !url.search);
        await page.evaluate(() => document.fonts.ready);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
        await expect(page.locator('[data-home-switch]:visible').first()).toBeVisible();
        if (role === 'customer') {
            await expect(page.locator('[data-maker-next], [data-organizer-home]')).toHaveCount(0);
            return;
        }
        const action = page.locator(role === 'market' ? '[data-organizer-action]' : '[data-maker-next] a');
        await expect(action).toBeInViewport({ ratio: 1 });
        for (let i = 0; i < 35 && !await action.evaluate(link => link.matches(':focus')); i++) {
            await page.keyboard.press('Tab');
        }
        await expect(action).toBeFocused();
        const target = role === 'market'
            ? '/organizer/markets/' + await page.locator('[data-organizer-lead]').getAttribute('data-market-id') + '/vendors?filter=unpaid#records'
            : new URL(page.url()).pathname + '?tab=orders&open=1';
        await action.click();
        await expect(page).toHaveURL(target);
        await expect(page.locator('main').first()).toContainText(role === 'market' ? 'Willow Studio' : 'MM-REPORT');
    });
}
