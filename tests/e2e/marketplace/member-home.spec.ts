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
        await expect(page.locator('[data-home-switch], [data-home-dialog]')).toHaveCount(0);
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

test('first Home opens the role picker, and settings can reopen it later', async ({page, baseURL}) => {
    const origin = new URL(baseURL!).origin;
    await page.route('**/*', route => {
        const url = new URL(route.request().url());
        if (url.origin !== origin || route.request().method() !== 'GET') return route.abort();
        const screen = ({
            '/qa/start':'start', '/qa/settings':'setting', '/qa/root':'root',
            '/account/home':url.searchParams.has('first') ? 'first' : 'setting-picker',
        } as Record<string,string>)[url.pathname];
        if (!screen) return route.continue();
        const html = readFileSync('storage/framework/testing/marketplace-console/home-' + screen + '.html', 'utf8')
            .replaceAll('https://marketsandmakers.test',origin).replaceAll('http://localhost',origin);
        return route.fulfill({contentType:'text/html', body:html});
    });
    await page.goto('/qa/start');
    const welcome = page.locator('#day-welcome');
    await expect(welcome).toBeAttached();
    await expect(welcome).toBeHidden();
    const trigger = page.locator('a[data-member-home][href*="first=1"]:visible').first();
    await trigger.click();
    const picker = page.locator('dialog[data-home-dialog]');
    await expect(picker).toBeVisible();
    await expect(picker.locator('[data-home-choice=maker]')).toHaveCount(2);
    await expect(picker.locator('[data-home-choice=market]')).toBeVisible();
    await expect(picker.locator('[data-home-choice=customer]')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(picker).toHaveCount(0);
    await expect(trigger).toBeFocused();
    await page.getByRole('button', { name: 'Replay welcome' }).click();
    await expect(welcome).toBeVisible();
    await welcome.getByRole('button', { name: 'Skip welcome' }).click();
    await expect(welcome).toBeHidden();
    await page.goto('/qa/root');
    await expect(picker).toBeVisible();
    await picker.locator('[data-home-close]').click();
    await expect(page).toHaveURL('/qa/root');
    await page.goto('/qa/settings');
    // Keep WebKit's fragment navigation and a late font swap from moving the tap target.
    await page.evaluate(() => document.fonts.ready);
    await page.getByRole('navigation', {name:'Your account'}).getByRole('link', {name:'Settings', exact:true}).click();
    await expect(page).toHaveURL('/qa/settings#settings');
    const settingsChoice = page.getByRole('link', {name:/Home on this device/});
    await settingsChoice.scrollIntoViewIfNeeded();
    await expect(settingsChoice).toBeInViewport({ratio:0.95});
    const [response] = await Promise.all([
        page.waitForResponse(result => result.url() === origin + '/account/home'),
        settingsChoice.click(),
    ]);
    expect(response.ok()).toBe(true);
    await expect(picker).toBeVisible();
    await expect(picker.locator('form').first()).toHaveAttribute('method',/post/i);
    await picker.getByRole('link', {name:'Close'}).click();
    await expect(picker).toHaveCount(0);
    await expect(settingsChoice).toBeFocused();
    await expect(page).toHaveURL('/qa/settings#settings');
});
