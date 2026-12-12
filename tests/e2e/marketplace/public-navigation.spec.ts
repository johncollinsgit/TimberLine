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

async function loadPublicPages(page: Page, seenWelcome = true, landing = '/') {
    if (seenWelcome) await page.addInitScript(() => localStorage.setItem('mm_welcome_seen', '1'));
    const paths = new Set([...destinations.map(({ path }) => path), '/shop', '/join', '/account', '/cart']);
    await page.route('**/*', async route => {
        const request = route.request();
        const url = new URL(request.url());
        if (url.hostname !== '127.0.0.1') return route.abort();
        if (!request.isNavigationRequest() || !paths.has(url.pathname)) return route.continue();

        const name = url.pathname === '/' ? (url.searchParams.has('preview') ? 'community-preview' : (seenWelcome ? 'member-feed' : 'shopper')) : 'public-' + url.pathname.slice(1).replaceAll('/', '-');
        const html = readFileSync('storage/framework/testing/marketplace-console/' + name + '.html', 'utf8')
            .replaceAll('https://marketsandmakers.test', url.origin)
            .replaceAll('http://localhost', url.origin);
        return route.fulfill({ contentType: 'text/html', body: html });
    });
    await page.goto(landing);
}

test('first-time visitors can enter the illustrated preview and join from a feed interaction', async ({ page }) => {
    await loadPublicPages(page, false);
    const dialog = page.getByRole('dialog', { name: 'Welcome to Markets & Makers' });
    await expect(dialog).toBeVisible();
    await expect(dialog.getByRole('heading')).toBeFocused();
    await expect(dialog.getByText('The social network for makers.')).toBeVisible();
    await expect.poll(() => dialog.getByRole('img', { name: 'Markets & Makers' }).evaluate((image: HTMLImageElement) => image.complete && image.naturalWidth === 800)).toBe(true);
    for (const width of [1440, 390, 320]) {
        await page.setViewportSize({ width, height: width === 320 ? 568 : 850 });
        await expect(dialog.getByRole('link', { name: 'Join the community' })).toBeInViewport({ ratio: 1 });
        expect(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
    }
    await dialog.getByRole('link', { name: 'Join the community' }).click();
    await expect(page).toHaveURL('/?preview=community');
    await page.locator('.craft-post img').first().click();
    const prompt = page.getByRole('dialog', { name: 'Join the community' });
    await expect(prompt).toBeVisible();
    for (const provider of ['Google', 'Facebook']) {
        await expect(prompt.getByRole('link', { name: 'Sign up with ' + provider })).toHaveAttribute('href', new RegExp('/account/auth/' + provider.toLowerCase() + '$'));
    }
    await page.setViewportSize({ width: 1920, height: 1080 });
    const bounds = await prompt.boundingBox();
    expect(bounds?.width).toBeGreaterThan(1200);
    await prompt.getByRole('button', { name: 'Back to preview' }).click();
    await page.getByRole('navigation', { name: 'Maker feed', exact: true }).getByRole('link', { name: 'Following' }).focus();
    await page.keyboard.press('Enter');
    await expect(prompt).toBeVisible();
    await prompt.getByRole('link', { name: 'Sign up with email' }).click();
    await expect(page).toHaveURL('/join');
    await expect(page.getByRole('button', { name: 'Email me a link to join' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Browse as a guest' })).toHaveAttribute('href', /preview=community/);
    await expect(page.getByRole('contentinfo')).toHaveCount(0);
    await page.goto('/shop');
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await page.reload();
    await expect(page.getByRole('dialog')).toHaveCount(0);
});

test('signup explicitly collects a workspace before starting a social account', async ({ page }) => {
    await loadPublicPages(page, false, '/join');
    const choice = page.getByRole('group', { name: 'How will you use the market?' });
    await expect(choice.locator('input:checked')).toHaveCount(0);
    const google = page.getByRole('button', { name: 'Sign up with Google' });
    await google.click();
    await expect(page).toHaveURL('/join');
    await expect(choice.getByRole('radio', { name: 'Customer', exact: true })).toBeFocused();
    await choice.getByRole('radio', { name: 'Maker', exact: true }).check();
    await page.route('**/account/auth/google', route => route.fulfill({ body: 'Provider handoff' }));
    const request = page.waitForRequest(req => req.method() === 'POST' && new URL(req.url()).pathname === '/account/auth/google');
    await google.click();
    expect(new URLSearchParams((await request).postData() ?? '').get('role')).toBe('maker');
});

test('Escape and ordinary browsing work when cookies and local storage are disabled', async ({ page }) => {
    await page.addInitScript(() => {
        Object.defineProperty(window, 'localStorage', { get() { throw new DOMException('Disabled', 'SecurityError'); } });
        Object.defineProperty(document, 'cookie', { get() { return ''; }, set() { throw new DOMException('Disabled', 'SecurityError'); } });
    });
    await loadPublicPages(page, false);
    const dialog = page.getByRole('dialog');
    await expect(dialog).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(dialog).toHaveCount(0);
    await page.reload();
    await expect(dialog).toHaveCount(0);
    const phoneNavigation = page.getByRole('navigation', { name: 'Mobile navigation' });
    const navigation = await phoneNavigation.isVisible() ? phoneNavigation : page.getByRole('navigation', { name: 'Main navigation' });
    await navigation.getByRole('link', { name: 'Markets', exact: true }).click();
    await expect(page.getByRole('dialog', { name: 'Join the community' })).toBeVisible();
});

test('the close control remembers the preference with first-party cookies when local storage is unavailable', async ({ page }) => {
    await page.addInitScript(() => Object.defineProperty(window, 'localStorage', { get() { throw new DOMException('Disabled', 'SecurityError'); } }));
    await loadPublicPages(page, false, '/markets');
    await page.getByRole('button', { name: 'Close welcome' }).click();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    expect((await page.context().cookies()).some(cookie => cookie.name === 'mm_welcome_seen' && cookie.value === '1')).toBe(true);
    await page.goto('/');
    await expect(page.getByRole('dialog')).toHaveCount(0);
});

test('anchored visits and crawlers can read the site directly', async ({ page }) => {
    await loadPublicPages(page, false, '/#feed');
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await page.addInitScript(() => Object.defineProperty(navigator, 'userAgent', { value: 'Googlebot' }));
    await page.goto('/');
    await expect(page.getByRole('heading', { level: 1 }).first()).toBeVisible();
    await expect(page.getByRole('dialog')).toHaveCount(0);
});

test('an existing checkout opens directly to its order confirmation', async ({ page }) => {
    const receipt = '/checkout/a70279dd-c905-4495-aee8-513e2efb9e45';
    await page.route('**' + receipt, route => route.fulfill({
        contentType: 'text/html',
        body: readFileSync('storage/framework/testing/marketplace-console/checkout-confirmed.html', 'utf8')
            .replaceAll('https://marketsandmakers.test', 'http://127.0.0.1:4178')
            .replaceAll('http://localhost', 'http://127.0.0.1:4178'),
    }));
    await page.goto(receipt);
    await expect(page.getByRole('heading', { name: /confirmed/i })).toBeVisible();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect(page.getByRole('link', { name: /Your orders/ }).first()).toBeVisible();
});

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
        const heading = page.getByRole('heading', { level: 1 });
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

test('the tent is lit immediately with reduced motion and opens once otherwise', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await loadPublicPages(page);
    const mark = page.locator('header .market-wordmark');
    const src = () => mark.evaluate((image: HTMLImageElement) => image.complete && image.naturalWidth ? image.currentSrc : '');
    await expect.poll(src).toContain('/markets-makers-wordmark.png');
    const bounds = await mark.boundingBox();
    await page.emulateMedia({ reducedMotion: 'no-preference' });
    await expect.poll(src).toContain('/tent-opening.webp');
    expect(await mark.boundingBox()).toEqual(bounds);
    await expect(page.locator('footer .market-wordmark')).toHaveCSS('filter', 'none');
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

test('the market feed shows inline organizer media by default and remembers when a visitor hides it', async ({ page }) => {
    await loadPublicPages(page, true, '/market-feed');
    const card = page.locator('[data-organizer-account="fixturemarket"]');
    await card.scrollIntoViewIfNeeded();
    const photoSwitch = page.getByRole('switch', { name: 'Show Instagram photos' });
    await expect(photoSwitch).toBeChecked();
    await expect(card.locator('iframe')).toHaveAttribute('src', 'https://www.instagram.com/p/fixtureMedia/embed/');
    await photoSwitch.uncheck();
    await expect(card.locator('iframe')).toHaveCount(0);
    await page.reload();
    await expect(photoSwitch).not.toBeChecked();
    await expect(card.locator('iframe')).toHaveCount(0);
    await expect(card.getByRole('link', { name: 'Original post from @fixturemarket' }))
        .toHaveAttribute('href', 'https://www.instagram.com/p/fixtureMedia/');
    await photoSwitch.check();
    await card.scrollIntoViewIfNeeded();
    await expect(card.locator('iframe')).toHaveCount(1);
});

test('nearby locations cluster and organizer media loads only after a visitor opens it', async ({ page, isMobile }) => {
    await loadPublicPages(page, true, '/markets');
    const post = page.getByRole('link', { name: 'View @fixturemarket on Instagram' });
    await expect(post).toHaveAttribute('href', 'https://www.instagram.com/p/fixtureMedia/');
    await expect(page.locator('iframe[src*="instagram.com"]')).toHaveCount(0);
    await post.click();
    const dialog = page.getByRole('dialog', { name: 'Organizer gallery' });
    await expect(dialog).toBeVisible();
    await expect(dialog.locator('iframe')).toHaveAttribute('src', 'https://www.instagram.com/p/fixtureMedia/embed/');
    await expect(dialog.getByRole('link', { name: 'Open on Instagram' })).toHaveAttribute('href', await post.getAttribute('href') as string);
    await dialog.getByRole('button', { name: 'Close' }).click();
    await expect(dialog).toHaveCount(0);
    await expect(post).toBeFocused();
    if (isMobile) await page.getByRole('button', { name: 'Map', exact: true }).click();
    const cluster = page.locator('.market-cluster').filter({ hasText: '2 locations' });
    await expect(cluster).toBeVisible();
    await cluster.click();
    await expect(page.locator('.market-pin:not(.market-cluster)')).toHaveCount(2);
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
