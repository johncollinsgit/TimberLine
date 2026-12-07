import { expect, test, type Page } from '@playwright/test';
import { readFileSync } from 'node:fs';

const destinations = [
    { label: 'Market Feed', path: '/market-feed' },
    { label: 'Maker Feed', path: '/' },
    { label: 'Markets', path: '/markets' },
    { label: 'Makers', path: '/makers' },
    { label: 'Watch', path: '/watch' },
    { label: 'Watch Live', path: '/watch/live' },
    { label: 'Sell', path: '/sell' },
];

async function loadPublicPages(page: Page) {
    const paths = new Set([...destinations.map(({ path }) => path), '/shop']);
    await page.route('**/*', async route => {
        const request = route.request();
        const url = new URL(request.url());
        if (url.hostname !== '127.0.0.1') return route.abort();
        if (!request.isNavigationRequest() || !paths.has(url.pathname)) return route.continue();

        const name = url.pathname === '/' ? 'shopper' : 'public-' + url.pathname.slice(1).replaceAll('/', '-');
        const html = readFileSync('storage/framework/testing/marketplace-console/' + name + '.html', 'utf8')
            .replaceAll('https://marketsandmakers.test', url.origin)
            .replaceAll('http://localhost', url.origin);
        return route.fulfill({ contentType: 'text/html', body: html });
    });
    await page.goto('/');
}

test('visitors can navigate between every public destination and return to their previous page', async ({ page }) => {
    await loadPublicPages(page);
    const header = page.getByRole('banner');
    const mobile = await page.getByRole('navigation', { name: 'Mobile navigation' }).isVisible();
    const navigation = page.getByRole('navigation', { name: mobile ? 'Mobile navigation' : 'Main navigation' });
    const current = navigation.locator('a[aria-current="page"]');
    const menu = navigation.locator('summary');
    if (mobile) {
        await expect(navigation.getByRole('link')).toHaveText(['Feed', 'Shop', 'Markets']);
        await menu.click();
        await page.keyboard.press('Escape');
        await expect(menu).toBeFocused();
    } else {
        await expect(navigation.getByRole('link')).toHaveText(destinations.map(({ label }) => label));
    }

    const headings = new Set<string>();
    for (const { label, path } of destinations) {
        const inMenu = mobile && !['Market Feed', 'Markets'].includes(label);
        const text = mobile && label === 'Market Feed' ? 'Feed' : label;
        if (inMenu) await menu.click();
        await navigation.getByRole('link', { name: text, exact: true }).click();
        await expect(page).toHaveURL(path);
        await expect(current).toHaveText(text);
        const heading = page.getByRole('main').getByRole('heading', { level: 1 });
        await expect(heading).toBeVisible();
        headings.add(await heading.innerText());
    }

    const shop = (mobile ? navigation : header.locator('.header-actions')).getByRole('link', { name: 'Shop', exact: true });
    await shop.click();
    await expect(page).toHaveURL('/shop');
    await expect(shop).toHaveAttribute('aria-current', 'page');
    await expect(navigation.locator('[aria-current]')).toHaveCount(mobile ? 1 : 0);
    const shopTitle = page.getByRole('main').getByRole('heading', { level: 1 });
    await expect(shopTitle).toBeVisible();
    headings.add(await shopTitle.innerText());
    expect(headings.size).toBe(destinations.length + 1);

    await page.goBack();
    await expect(page).toHaveURL('/sell');
    await expect(current).toHaveText('Sell');
});

test('header navigation fits narrow phones, tablets and desktop windows', async ({ page }) => {
    await loadPublicPages(page);
    const header = page.getByRole('banner');
    for (const width of [320, 390, 768, 901, 1024, 1440]) {
        await page.setViewportSize({ width, height: 900 });
        const mobile = width <= 700;
        const nav = page.getByRole('navigation', { name: mobile ? 'Mobile navigation' : 'Main navigation' });
        await expect(nav).toBeInViewport();
        await expect((mobile ? nav : header).getByRole('link', { name: 'Shop', exact: true })).toBeInViewport({ ratio: 1 });
        expect(await page.evaluate(() => document.documentElement.scrollWidth), 'page width at ' + width).toBeLessThanOrEqual(width + 1);
    }
});

test('market list and map select the same dates at a shared location', async ({ page, isMobile }) => {
    await loadPublicPages(page);
    const phoneNav = page.getByRole('navigation', { name: 'Mobile navigation' });
    const nav = await phoneNav.isVisible() ? phoneNav : page.getByRole('navigation', { name: 'Main navigation' });
    await nav.getByRole('link', { name: 'Markets', exact: true }).click();
    await page.getByRole('button', { name: 'Show on map' }).first().click();
    const popup = page.locator('.leaflet-popup-content');
    await expect(popup.getByRole('link')).toHaveCount(2);
    await expect(popup.getByRole('link').first()).toHaveAttribute('href', /\/markets\/fixture-market-1$/);
    await popup.getByRole('button', { name: /Show Fixture market 2/ }).click();
    await expect(page.locator('.market-result.is-selected')).toContainText('Fixture market 2');
    if (isMobile) {
        await expect(page.getByRole('button', { name: 'List', exact: true })).toHaveAttribute('aria-pressed', 'true');
        await page.getByRole('button', { name: 'Map', exact: true }).click();
    }
    await page.getByRole('button', { name: 'Search this map area' }).click();
    await expect(page).toHaveURL(/\/markets\?south=/);
});
