import { expect, test, type Page } from '@playwright/test';
import { readFileSync } from 'node:fs';

const destinations = [
    { label: 'Market Feed', path: '/market-feed', more: true },
    { label: 'Home', path: '/' },
    { label: 'Markets', path: '/markets' },
    { label: 'Makers', path: '/makers', more: true },
    { label: 'Community', path: '/community/network', more: true },
    { label: 'Watch', path: '/watch' },
    { label: 'Watch Live', path: '/watch/live', more: true },
    { label: 'Sell', path: '/sell', more: true },
];

async function loadPublicPages(page: Page, seenWelcome = true, landing = '/') {
    if (seenWelcome) await page.addInitScript(() => localStorage.setItem('mm_home_welcome_v2', '1'));
    const paths = new Set([...destinations.map(({ path }) => path), '/shop', '/join', '/account', '/cart', '/markets/fixture-market-3', '/demo/market', '/demo/soap', '/makers/modern-forestry-nmeiji']);
    await page.route('**/*', async route => {
        const request = route.request();
        const url = new URL(request.url());
        if (url.hostname !== '127.0.0.1') return route.abort();
        if (!request.isNavigationRequest() || !paths.has(url.pathname)) return route.continue();

        const name = url.pathname === '/makers/modern-forestry-nmeiji' ? 'member-products' : url.pathname === '/' ? (url.searchParams.has('preview') ? 'community-preview' : (seenWelcome ? 'member-feed' : 'shopper')) : 'public-' + url.pathname.slice(1).replaceAll('/', '-');
        const html = readFileSync('storage/framework/testing/marketplace-console/' + name + '.html', 'utf8')
            .replaceAll('https://marketsandmakers.test', url.origin)
            .replaceAll('http://localhost', url.origin);
        return route.fulfill({ contentType: 'text/html', body: html });
    });
    await page.goto(landing);
}

async function openMainNavigation(page: Page) {
    const phone = page.getByRole('navigation', { name: 'Mobile navigation' });
    if (!await phone.isVisible()) return page.getByRole('navigation', { name: 'Main navigation' });
    await phone.locator('[data-market-menu] > summary').click();
    return phone;
}

for (const demo of ['market', 'soap']) {
    test(demo + ' demo keeps its title, logo and actions readable at phone and desktop widths', async ({ page }) => {
        await loadPublicPages(page, true, '/demo/' + demo);
        const header = page.locator('[data-panel="visitor"] header');
        await expect(header.getByRole('heading', { level: 1 })).toBeVisible();
        await page.evaluate(() => document.fonts.ready);
        for (const width of [320, 390, 473, 768, 1024, 1360]) {
            await page.setViewportSize({ width, height: 900 });
            // A zero-width grid track can stack one letter per line without overflowing the page.
            const layout = await header.evaluate(el => {
                const title = el.querySelector('h1')!;
                const box = title.getBoundingClientRect();
                const logo = el.querySelector('.mm-profile-avatar')!.getBoundingClientRect();
                const buttons = Array.from(el.querySelectorAll('button'), b => b.getBoundingClientRect());
                return {
                    lines: Math.round(box.height / parseFloat(getComputedStyle(title).lineHeight)),
                    titleWidth: box.width,
                    logoWidth: logo.width,
                    actionsFit: buttons.length === 2 && buttons.every(b =>
                        b.height >= 44 && b.top >= box.bottom && b.left >= 0 && b.right <= innerWidth),
                    overflow: document.documentElement.scrollWidth - innerWidth,
                };
            });
            expect(layout.lines, 'header lines at ' + width).toBeLessThanOrEqual(2);
            expect(layout.titleWidth).toBeGreaterThan(150);
            expect(layout.logoWidth).toBeGreaterThanOrEqual(48);
            expect(layout.actionsFit).toBe(true);
            expect(layout.overflow).toBeLessThanOrEqual(1);
        }
        await page.setViewportSize({ width: 390, height: 844 });
        const toggle = header.locator(demo === 'market' ? '[data-save-event]' : '[data-follow]');
        await toggle.click();
        await expect(toggle).toHaveAttribute('aria-pressed', 'true');
        await header.locator(demo === 'market' ? '[data-apply]' : '[data-bag]').click();
        await expect(page.getByRole('dialog')).toBeVisible();
        await page.keyboard.press('Escape');
        await expect(page.getByRole('dialog')).toHaveCount(0);
        await page.locator('[data-view="workspace"]').click();
        await expect(page.locator('[data-panel="workspace"]')).toBeVisible();
        await page.locator('[data-view="visitor"]').click();
        await expect(toggle).toHaveAttribute('aria-pressed', 'true');
        await page.locator('[data-reset]').click();
        await expect(toggle).toHaveAttribute('aria-pressed', 'false');
    });
}

test('first-time visitors can browse and join without a gate', async ({ page }) => {
    await loadPublicPages(page, false);
    const intro = page.locator('[data-market-intro]');
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect(intro).toHaveCount(1);
    await expect(intro.getByRole('heading', {name: /Your local market,\s*all week long\./})).toBeVisible();
    const tagline = intro.getByRole('img', {name: 'Find us between Saturdays'});
    await expect(tagline).toBeVisible();
    await expect.poll(() => tagline.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBeGreaterThan(0);
    await expect(intro).toContainText('small businesses');
    await expect(page.getByText('Around you', {exact:true})).toBeVisible();
    await expect(page.getByRole('link', {name: 'Upstate SC'})).toHaveAttribute('href', /\/markets#map$/);
    await expect(page.getByRole('navigation', {name:'Posts', exact:true})).toBeHidden();
    const shop = intro.getByRole('link', {name: 'Shop local', exact:true});
    const markets = intro.getByRole('link', {name: 'Find a market', exact:true});
    await expect(shop).toHaveAttribute('href', /\/shop$/);
    await expect(markets).toHaveAttribute('href', /\/markets$/);
    await page.evaluate(() => document.fonts.ready);
    for (const width of [1440, 768, 390, 320]) {
        await page.setViewportSize({width, height: 800});
        expect(await intro.evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width + 1);
        await expect(shop).toBeInViewport({ratio: 1});
        await expect(markets).toBeInViewport({ratio: 1});
        const first = page.locator('#feed article').first();
        await expect(first).toBeInViewport();
        expect((await first.boundingBox())!.y).toBeGreaterThanOrEqual(await intro.evaluate(el => el.getBoundingClientRect().bottom - 1));
    }
    await shop.click();
    await expect(page).toHaveURL('/shop');
    await page.goBack();
    const nav = await openMainNavigation(page);
    await nav.getByRole('link', {name:'Join', exact:true}).click();
    await expect(page).toHaveURL('/join');
    await page.getByRole('link', {name: 'Browse as a guest'}).click();
    await expect(page).toHaveURL('/');
    await markets.click();
    await expect(page).toHaveURL('/markets');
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

test('ordinary browsing works without cookies or local storage, including old preview links', async ({page}) => {
    await page.addInitScript(() => {
        Object.defineProperty(window, 'localStorage', { get() { throw new DOMException('Disabled', 'SecurityError'); } });
        Object.defineProperty(document, 'cookie', { get() { return ''; }, set() { throw new DOMException('Disabled', 'SecurityError'); } });
    });
    await loadPublicPages(page, false, '/?preview=community');
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect(page.locator('[data-market-intro]')).toHaveCount(0);
    await page.goto('/');
    await page.locator('.market-intro-dismiss').click();
    await expect(page.locator('[data-market-intro]')).toBeHidden();
    const navigation = await openMainNavigation(page);
    await navigation.getByRole('link', { name: 'Markets', exact: true }).click();
    await expect(page).toHaveURL('/markets');
    await expect(page.getByRole('dialog')).toHaveCount(0);
});

test('the old feed dismissal cannot hide Home and an explicit welcome link restores it', async ({ page }) => {
    await page.addInitScript(() => localStorage.setItem('mm_welcome_seen', '1'));
    await loadPublicPages(page, false);
    const intro = page.locator('[data-market-intro]');
    await expect(intro).toBeVisible();
    await intro.getByRole('button', {name: 'Hide introduction'}).click();
    await page.reload();
    await expect(intro).toBeHidden();
    await page.goto('/?welcome=1&utm_source=market');
    await expect(intro).toBeVisible();
    await expect(page).toHaveURL('/?utm_source=market');
    await page.goto('/');
    await expect(intro).toBeVisible();
    await page.goto('/#feed');
    await page.reload();
    await expect(intro).toBeHidden();
});

test('the welcome stays dismissed and can be restored once from Help on phones and desktop', async ({ page }) => {
    await loadPublicPages(page, false);
    const intro = page.locator('[data-market-intro]');
    for (const width of [390, 1360]) {
        await page.setViewportSize({width, height:844});
        await intro.locator('.market-intro-dismiss').click();
        await expect(intro).toBeHidden();
        await expect(page.getByRole('navigation', {name:'Posts', exact:true})).toBeVisible();
        await page.reload();
        await expect(intro).toBeHidden();
        await expect(page.getByRole('dialog')).toHaveCount(0);
        const menu = page.getByRole('navigation', {name:width < 701 ? 'Mobile navigation' : 'More pages'});
        await menu.locator('[data-market-menu] > summary').click();
        await menu.getByText('Help & more', {exact:true}).click();
        await menu.locator('[data-show-welcome]').click();
        await expect(intro).toHaveCount(1);
        await expect(intro).toBeVisible();
        await expect(page.locator('#feed [data-market-intro]')).toHaveCount(0);
        await page.reload();
        await expect(intro).toBeVisible();
    }
});

test('anchored visits and crawlers can read the site directly', async ({ page }) => {
    await loadPublicPages(page, false, '/#feed');
    await expect(page.locator('[data-market-intro]')).toBeHidden();
    await expect(page.getByRole('link', {name:'Market updates', exact:true})).toBeVisible();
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
            .replaceAll('https://marketsandmakers.test', new URL(route.request().url()).origin)
            .replaceAll('http://localhost', new URL(route.request().url()).origin),
    }));
    await page.goto(receipt);
    await expect(page.getByRole('heading', { name: /confirmed/i })).toBeVisible();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect(page.getByRole('link', { name: /Your orders/ }).first()).toBeVisible();
});

test('visitors can navigate between every public destination and return to their previous page', async ({ page }) => {
    await loadPublicPages(page);
    const mobile = await page.getByRole('navigation', { name: 'Mobile navigation' }).isVisible();
    const navigation = page.getByRole('navigation', { name: mobile ? 'Mobile navigation' : 'Main navigation' });
    const additional = mobile ? navigation : page.getByRole('navigation', { name: 'More pages' });
    const menu = additional.locator('[data-market-menu] > summary');
    if (mobile) {
        await expect(navigation.getByRole('link')).toHaveCount(0);
    } else {
        await expect(navigation.getByRole('link')).toHaveText(['Home', 'Markets', 'Shop', 'Watch', 'Shorts']);
        await expect(navigation.locator('a > svg[aria-hidden="true"]')).toHaveCount(5);
    }
    await menu.press('Enter');
    await expect(navigation.getByRole('link', { name: 'Shorts' })).toHaveAttribute('href', /\/watch\/clips$/);
    if (mobile) await expect(navigation.getByRole('link')).toHaveCount(8);
    await additional.getByText('Explore', {exact:true}).click();
    await expect(additional.getByRole('link', { name: 'Watch Live' })).toHaveAttribute('href', /\/watch\/live$/);
    await expect(additional.getByRole('link', { name: 'Favorites & Top 8' })).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(menu).toBeFocused();
    await expect(additional.getByRole('link')).toHaveCount(0);

    const headings = new Set<string>();
    for (const { label, path, more } of destinations) {
        const text = mobile && label === 'Sell' ? 'Start your maker page' : label;
        const section = more ? additional : navigation;
        const library = page.getByRole('navigation', { name: 'Browse videos' });
        if (!mobile && label === 'Watch Live') {
            await library.getByRole('link', { name: 'Watch live', exact: true }).click();
        } else {
            if (mobile || more) await menu.click();
            if (more) await section.getByText(label === 'Sell' ? 'Sell & organize' : 'Explore', {exact:true}).click();
            await section.getByRole('link', { name: text, exact: true }).click();
        }
        await expect(page).toHaveURL(path);
        if (path === '/watch') {
            await expect(page.getByRole('link', { name: 'Markets and Makers home' }).first()).toHaveJSProperty('href', new URL('/', page.url()).href);
            await page.locator('.cinema-library > summary').click();
            await expect(library.locator('a[aria-current="page"]')).toHaveText(text);
            if (mobile) await page.keyboard.press('Escape');
        } else {
            await expect(section.locator('a[aria-current="page"]')).toHaveText(text);
            if (!mobile && path === '/market-feed') await expect(navigation.locator('[aria-current="location"]')).toHaveText('Home');
        }
        const heading = page.getByRole('heading', { level: 1 });
        await expect(heading).toBeVisible();
        headings.add(await heading.innerText());
    }

    const shop = navigation.getByRole('link', { name: 'Shop', exact: true });
    if (mobile) await menu.click();
    await shop.click();
    await expect(page).toHaveURL('/shop');
    if (mobile) await menu.click();
    await expect(shop).toHaveAttribute('aria-current', 'page');
    if (mobile) await page.keyboard.press('Escape');
    await expect(navigation.locator('[aria-current]')).toHaveCount(1);
    const shopTitle = page.getByRole('main').getByRole('heading', { level: 1 });
    await expect(shopTitle).toBeVisible();
    headings.add(await shopTitle.innerText());
    expect(headings.size).toBe(destinations.length + 1);

    await page.goBack();
    await expect(page).toHaveURL('/sell');
    await expect(additional.locator('a[aria-current="page"]')).toHaveText(mobile ? 'Start your maker page' : 'Sell');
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
    await expect(page.locator('footer .footer-home img')).toHaveAttribute('src', /markets-makers-mark\.png$/);
});

test('header navigation fits narrow phones, tablets and desktop windows', async ({ page }) => {
    await loadPublicPages(page);
    const header = page.getByRole('banner');
    for (const width of [320, 390, 700, 701, 768, 901, 1024, 1440]) {
        await page.setViewportSize({ width, height: 900 });
        const mobile = width <= 700;
        const nav = page.getByRole('navigation', { name: mobile ? 'Mobile navigation' : 'Main navigation' });
        await expect(nav).toBeInViewport();
        if (mobile) await openMainNavigation(page);
        else {
            await expect(header.locator('.market-phone-nav')).toBeHidden();
            await expect(header.locator('.market-more-nav summary').first()).toBeInViewport({ ratio: 1 });
            await expect(header.getByRole('link', { name: 'Your account' })).toBeInViewport({ ratio: 1 });
            const tabs = await nav.getByRole('link').evaluateAll(links => links.map(link => link.getBoundingClientRect().top));
            expect(new Set(tabs).size, 'Single row at ' + width).toBe(1);
        }
        await expect(header.getByRole('link', { name: 'Shopping bag' })).toBeInViewport({ ratio: 1 });
        await expect((mobile ? nav : header).getByRole('link', { name: 'Shop', exact: true })).toBeInViewport({ ratio: 1 });
        if (mobile) await page.keyboard.press('Escape');
        expect(await page.evaluate(() => document.documentElement.scrollWidth), 'page width at ' + width).toBeLessThanOrEqual(width + 1);
    }
});

test('phone navigation sits left of the centered logo and leaves the foot of the screen free', async ({page}) => {
    await page.setViewportSize({width: 320, height: 568});
    await loadPublicPages(page, false);
    const nav = page.getByRole('navigation', {name: 'Mobile navigation'});
    const toggle = nav.locator('[data-market-menu] > summary');
    const logo = page.locator('header a[aria-label="Markets and Makers home"] img');
    for (const path of ['/', '/join', '/account', '/sell', '/watch', '/makers/modern-forestry-nmeiji?section=products']) {
        if (path !== '/') await page.goto(path);
        await page.evaluate(() => document.fonts.ready);
        await expect(page.locator('.market-footer')).toBeHidden();
        await expect(toggle).toHaveAccessibleName('Menu');
        await expect(toggle).toBeInViewport({ratio: 1});
        await expect(logo).toBeInViewport();
        const button = (await toggle.boundingBox())!;
        const mark = (await logo.boundingBox())!;
        expect(button.x + button.width, path).toBeLessThanOrEqual(mark.x + 1);
        expect(button.y, path).toBeLessThan(24);
        expect(button.height, path).toBeGreaterThanOrEqual(44);
        expect(button.width, path).toBeGreaterThanOrEqual(44);
        expect(Math.abs(mark.x + mark.width / 2 - 160), path).toBeLessThanOrEqual(1);
        await expect(nav.getByRole('link')).toHaveCount(0);
        const reserved = await page.evaluate(() => Math.max(
            parseFloat(getComputedStyle(document.body).paddingBottom) || 0,
            parseFloat(getComputedStyle(document.documentElement).scrollPaddingBottom) || 0,
        ));
        expect(reserved, 'Obsolete space below ' + path).toBeLessThan(44);
        await toggle.click();
        for (const [name, href] of [
            [path === '/watch' ? 'Feed' : 'Home', '/'], ['Shop', '/shop'], ['Markets', '/markets'], ['Shorts', '/watch/clips'],
            ['Start your maker page', '/sell'], ['Your account', '/account'], ['Your orders', '/account/orders'],
        ]) {
            if (href === '/sell') await nav.getByText('Sell & organize',{exact:true}).click();
            const link = nav.getByRole('link', {name, exact: true});
            await expect(link).toHaveJSProperty('href', new URL(href, page.url()).href);
        }
        const last = nav.getByRole('link').last();
        await last.scrollIntoViewIfNeeded();
        await expect(last).toBeInViewport({ratio: 1});
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(321);
        await page.mouse.click(318, 1);
        await expect(nav.getByRole('link')).toHaveCount(0);
    }
});

test('the private passport fits narrow screens and keeps the collection links in reach', async ({ page }) => {
    await page.route('**/account', route => route.fulfill({
        contentType: 'text/html',
        body: readFileSync('storage/framework/testing/marketplace-console/member-passport.html', 'utf8')
            .replaceAll('https://marketsandmakers.test', new URL(route.request().url()).origin)
            .replaceAll('http://localhost', new URL(route.request().url()).origin),
    }));
    await page.goto('/account');
    const passport = page.getByRole('region', {name: 'Market Passport'});
    await expect(passport.locator('.passport-stamp')).toHaveCount(3);
    await expect(passport.getByText('Only you can see this')).toBeVisible();
    await expect(passport.getByRole('link', {name:'Choose what to share'})).toHaveAttribute('href', /community\/network#preferences$/);
    for (const width of [320, 390, 768, 1440]) {
        await page.setViewportSize({width, height: 960});
        expect(await passport.evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width + 1);
    }
});

test('the market feed links organizer credits without loading Instagram frames', async ({ page }) => {
    await loadPublicPages(page, true, '/market-feed');
    const card = page.locator('[data-organizer-account="fixturemarket"]');
    await card.scrollIntoViewIfNeeded();
    await expect(card.locator('iframe')).toHaveCount(0);
    await expect(card.getByRole('heading', { name: 'Organizer gallery' })).toBeVisible();
    await expect(card.getByRole('link', { name: 'Original post from @fixturemarket' }))
        .toHaveAttribute('href', 'https://www.instagram.com/p/fixtureMedia/');
    await card.locator('.organizer-event').click();
    await expect(page.getByRole('heading', { name: 'Plan your visit' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Original post from @fixturemarket' }))
        .toHaveAttribute('href', 'https://www.instagram.com/p/fixtureMedia/');
    await expect(page.locator('iframe[src*="instagram.com"]')).toHaveCount(0);
});

test('nearby locations cluster and visitors can see organizer credits without embeds', async ({ page }) => {
    await loadPublicPages(page, true, '/markets');
    await page.getByLabel('Options for Fixture market 3').click();
    const post = page.getByRole('link', { name: 'View @fixturemarket on Instagram' });
    await expect(post).toHaveAttribute('href', 'https://www.instagram.com/p/fixtureMedia/');
    await expect(page.locator('iframe[src*="instagram.com"]')).toHaveCount(0);
    await page.getByRole('button', { name: 'Map', exact: true }).click();
    const cluster = page.locator('.market-cluster').filter({ hasText: '2 locations' });
    await expect(cluster).toBeVisible();
    await cluster.click();
    await expect(page.locator('.market-pin:not(.market-cluster)')).toHaveCount(2);
});

test('market list and map select the same dates at a shared location', async ({ page }) => {
    await loadPublicPages(page);
    const nav = await openMainNavigation(page);
    await nav.getByRole('link', { name: 'Markets', exact: true }).click();
    await page.locator('.market-options summary').first().click();
    await page.getByRole('button', { name: 'Show on map' }).first().click();
    const popup = page.locator('.leaflet-popup-content');
    await expect(popup.getByRole('link')).toHaveCount(2);
    await expect(popup.getByRole('link').first()).toHaveAttribute('href', /\/markets\/fixture-market-1$/);
    await popup.getByRole('button', { name: /Show Fixture market 2/ }).click();
    await expect(page.locator('.market-result.is-selected')).toContainText('Fixture market 2');
    await expect(page.getByRole('button', { name: 'List', exact: true })).toHaveAttribute('aria-pressed', 'true');
    await page.getByRole('button', { name: 'Map', exact: true }).click();
    await page.getByRole('button', { name: 'Search this map area' }).click();
    await expect(page).toHaveURL(/\/markets\?south=/);
});

test('Home mixes playable posters, profiles and products without stretching media controls', async ({page}) => {
    await page.route('**/*', route => {
        const url = new URL(route.request().url());
        if (url.hostname !== '127.0.0.1') return route.abort();
        if (url.pathname.endsWith('/poster.jpg')) return route.fulfill({path:'public/images/marketplace/studio.jpg'});
        if (url.pathname !== '/') return route.continue();
        const body = readFileSync('storage/framework/testing/marketplace-console/media-grid.html', 'utf8')
            .replaceAll('https://marketsandmakers.test', url.origin).replaceAll('http://localhost', url.origin);
        return route.fulfill({contentType:'text/html', body});
    });
    await page.goto('/');
    const clips = page.locator('.post-clip');
    await expect(clips).toHaveCount(2);
    for (const [width, columns] of [[320, 2], [390, 2], [700, 3], [1000, 4], [1440, 5]]) {
        await page.setViewportSize({width, height: 844});
        const grid = page.locator('#feed');
        expect(await grid.evaluate(el => getComputedStyle(el).gridTemplateColumns.split(' ').length)).toBe(columns);
        expect(await grid.evaluate(el => el.scrollWidth - el.clientWidth)).toBeLessThanOrEqual(1);
        await expect(grid.locator('[data-video-like]').first()).toBeVisible();
        await expect(grid.locator('.post-share').first()).toBeVisible();
    }
    await expect(clips.first()).toHaveAttribute('href', /\/watch\/\d+$/);
    await expect(page.locator('#feed video')).toHaveCount(0);
});

test('market photos share a row and map switching retains the search and visit date', async ({page}) => {
    await loadPublicPages(page, true, '/markets#map');
    const map = page.locator('[data-market-map]');
    await expect(map).toBeVisible();
    await page.locator('[data-list-view]').click();
    await expect(map).toBeHidden();
    await expect(page.getByRole('link', {name:'Add your own Market'})).toHaveAttribute('href', /organizer\/setup$/);
    await expect(page.locator('.market-square').first()).not.toContainText('View plan', {useInnerText:true});
    await expect(page.locator('.market-caption time').first()).toBeVisible();
    const day = page.locator('#market-day');
    const date = await day.getAttribute('min');
    await day.fill(date!);
    await page.locator('#market-search').fill('Fixture market');
    for (const width of [320, 390, 768, 1280, 1440]) {
        await page.setViewportSize({width, height: 844});
        const boxes = await page.locator('[data-market-card]').evaluateAll(items => items.map(el => el.getBoundingClientRect().toJSON()));
        expect(boxes[0].y).toBe(boxes[1].y);
        expect(boxes[0].width).toBeGreaterThanOrEqual(Math.min(200, width * .44));
        expect(boxes[0].right).toBeLessThan(boxes[1].left);
        expect(boxes[0].y).toBeLessThan(315);
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width + 1);
    }
    await page.locator('[data-map-view]').click();
    await expect(map).toBeVisible();
    await expect(page).toHaveURL(/#map$/);
    await expect(day).toHaveValue(date!);
    await expect(page.locator('#market-search')).toHaveValue('Fixture market');
    await page.getByRole('button', {name:'Search markets'}).click();
    await expect(page).toHaveURL(new RegExp('q=Fixture\\+market&day=' + date + '#map$'));
    await expect(map).toBeVisible();
});

test('returning visitors see a post immediately and find Following in the phone menu', async ({ page }) => {
    for (const signedIn of [false, true]) {
        await loadPublicPages(page, signedIn);
        if (!signedIn) await page.locator('.market-intro-dismiss').click();
        await expect(page.locator('[data-market-intro]')).toBeHidden();
        const feed = page.locator('#feed');
        await expect(page.locator('.feed-tabs, .mobile-shortcuts, .painted-feed')).toHaveCount(0);
        for (const width of [278, 320, 390, 430]) {
            await page.setViewportSize({ width, height: 844 });
            await page.evaluate(() => document.fonts.ready);
            await expect(page.locator('.community-rail')).toBeHidden();
            const first = await feed.locator('article').first().boundingBox();
            expect(first!.y, 'First post at ' + width).toBeLessThanOrEqual(118);
            expect(first!.width).toBeGreaterThanOrEqual(width / 2 - 17);
            expect(first!.width).toBeLessThan(width / 2);
            await expect(feed).toHaveCSS('display', 'grid');
            await expect(page.getByRole('link', {name: 'Market updates', exact: true})).toBeVisible();
            expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width + 1);
        }
        const nav = page.getByRole('navigation', {name: 'Mobile navigation'});
        await nav.locator('[data-market-menu] > summary').click();
        await nav.getByText('Explore',{exact:true}).click();
        await expect(nav.getByRole('link', {name: 'Following'})).toHaveAttribute('href', /\/\?feed=following#feed$/);
        await expect(nav.getByRole('link', {name: 'Watch', exact: true})).toBeVisible();
        await expect(nav.getByRole('link', {name: 'Community', exact: true})).toBeVisible();
        await page.keyboard.press('Escape');
    }
});

test('product grids align prices and preserve three independent tap targets', async ({ page }) => {
    for (const name of ['guest-catalog', 'member-products']) {
        await page.route('**/' + name, route => route.fulfill({
            contentType: 'text/html',
            body: readFileSync('storage/framework/testing/marketplace-console/' + name + '.html', 'utf8')
                .replaceAll('https://marketsandmakers.test', new URL(route.request().url()).origin)
                .replaceAll('http://localhost', new URL(route.request().url()).origin),
        }));
    }
    await page.route('https://theforestrystudio.com/**', route => route.abort());
    for (const name of ['guest-catalog', 'member-products']) {
        await page.setViewportSize({width: 320, height: 900});
        await page.goto('/' + name);
        const grid = page.locator('.market-product-grid').first();
        const card = grid.locator('.shop-maker-card:has(.shop-save-action)').first();
        await expect(card.locator('.shop-maker-icon')).toHaveAttribute('href', /\/makers\/modern-forestry-nmeiji$/);
        await expect(card.locator('.shop-product-link')).toHaveAttribute('href', /\/shop\/goods\/modern-forestry-nmeiji\//);
        await expect(card.locator('.shop-save-action')).toHaveAccessibleName(/save /i);
        await expect(grid).not.toContainText('Preview and save');
        await expect(grid).not.toContainText('16oz Cotton Wick');
        for (const width of [320, 390, 430, 768, 1360]) {
            await page.setViewportSize({width, height: 900});
            await page.evaluate(async () => {
                window.scrollTo({top: 0, behavior: 'instant'});
                await document.fonts.ready;
            });
            if (width <= 430 && name === 'guest-catalog') expect((await grid.boundingBox())!.y).toBeLessThan(300);
            const positions = await grid.locator('.shop-maker-card').evaluateAll(items => items.map(el =>
                ['.shop-maker-photo', 'h3', '.shop-price'].map(selector => el.querySelector(selector)!.getBoundingClientRect().top)));
            expect(positions.length).toBeGreaterThan(2);
            for (const row of positions) {
                const peers = positions.filter(p => Math.abs(p[0] - row[0]) <= 1);
                for (const other of peers) {
                    expect(Math.abs(row[1] - other[1])).toBeLessThanOrEqual(1);
                    expect(Math.abs(row[2] - other[2])).toBeLessThanOrEqual(1);
                }
            }
            expect(Math.abs(positions[0][0] - positions[1][0])).toBeLessThanOrEqual(1);
            await card.evaluate(el => el.scrollIntoView({block: 'center', behavior: 'instant'}));
            await expect(card).toBeInViewport({ ratio: 1 });
            const hits = await card.evaluate(el => {
                const hit = (selector: string, target: string) => {
                    const b = el.querySelector(selector)!.getBoundingClientRect();
                    return !!document.elementFromPoint(b.left + b.width / 2, b.top + b.height / 2)?.closest(target);
                };
                const save = el.querySelector('.shop-save-action')!;
                return [
                    hit('.shop-maker-photo', '.shop-product-link'), hit('.shop-price', '.shop-product-link'),
                    hit('.shop-maker-icon', '.shop-maker-icon'), hit('.shop-save-action', '.shop-save-action'),
                    save.clientWidth >= 44 && save.clientHeight >= 44,
                    parseFloat(getComputedStyle(save, '::before').width) <= 26,
                    document.documentElement.scrollWidth <= innerWidth + 1,
                ];
            });
            expect(hits, name + ' at ' + width).not.toContain(false);
        }
    }
});

async function openPhotos(page: Page, withDiscussion = false) {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.route('**/portfolio', route => {
        const body = readFileSync('storage/framework/testing/marketplace-console/member-portfolio.html', 'utf8')
            .replaceAll('https://marketsandmakers.test', new URL(route.request().url()).origin)
            .replaceAll('http://localhost', new URL(route.request().url()).origin);
        let n = 0;
        return route.fulfill({ contentType: 'text/html', body: withDiscussion
            ? body.replaceAll('data-photo-group="portfolio"', source => source + ' data-photo-entry="/gallery/' + ++n + '"')
            : body });
    });
    await page.goto('/portfolio');
    const first = page.locator('[data-photo-group="portfolio"]').first();
    await expect(first).toHaveAttribute('aria-haspopup', 'dialog');
    await first.click();
    const dialog = page.getByRole('dialog', { name: 'Photo viewer' });
    await expect(dialog).toBeVisible();
    await expect(dialog.locator('.mg-count')).toHaveText('1 / 2');
    return dialog;
}

test('photo viewer supports swipe, zoom without paging, long press and keyboard navigation', async ({ page, browserName }) => {
    const dialog = await openPhotos(page);
    const image = dialog.locator('.mg-track img:not([aria-hidden])');
    await expect.poll(() => image.evaluate((el: HTMLImageElement) => el.naturalWidth)).toBeGreaterThan(0);
    await expect(dialog.locator('[data-like]')).toBeHidden();
    const swipe = async () => {
        await page.mouse.move(300, 415);
        await page.mouse.down();
        await page.mouse.move(75, 420, {steps: 6});
        await page.mouse.up();
    };
    if (browserName === 'chromium') {
        const cdp = await page.context().newCDPSession(page);
        const touch = (x: number) => [{x, y:410, id:1}, {x:390-x, y:410, id:2}];
        await cdp.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: touch(140) });
        await cdp.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: touch(70) });
        await cdp.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
    } else {
        await page.mouse.dblclick(190, 415);
    }
    await expect(dialog.getByLabel('Reset zoom')).toBeVisible();
    await swipe();
    await expect(dialog.locator('.mg-count')).toHaveText('1 / 2');
    await dialog.getByLabel('Reset zoom').click();
    await swipe();
    await expect(dialog.locator('.mg-count')).toHaveText('2 / 2');
    await page.mouse.move(195, 415);
    await page.mouse.down();
    await expect(dialog.getByRole('heading', {name: 'Photo details'})).toBeVisible();
    await page.mouse.up();
    await expect(dialog.locator('.mg-metadata')).toContainText('John and Sarah');
    await page.keyboard.press('Escape');
    await expect(dialog.locator('.mg-drawer')).toBeHidden();
    await page.keyboard.press('ArrowLeft');
    await expect(dialog.locator('.mg-count')).toHaveText('1 / 2');
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(page.locator('[data-photo-group="portfolio"]').first()).toBeFocused();
});

test('photo viewer scopes likes, comments and pending replies to the right photo', async ({ page }) => {
    let release!: () => void;
    const pending = new Promise<void>(resolve => { release = resolve; });
    await page.route('**/gallery/*', async route => {
        const n = new URL(route.request().url()).pathname.split('/').pop();
        if (n === '1') await pending;
        if (n === 'like') return route.fulfill({ json: {liked: route.request().postDataJSON().liked, likes: 8} });
        if (n === 'reply') return route.fulfill({ status: 202, json: {status: 'Sent for review.'} });
        await route.fulfill({ json: {likes: 7, liked: false, total: 1, like: '/gallery/like', reply: '/gallery/reply',
            comments: [{name: 'Customer', text: 'Photo number ' + n, url: '/thread'}]} });
    });
    const dialog = await openPhotos(page, true);
    await dialog.getByRole('button', { name:'Photo 2' }).click();
    await dialog.getByLabel('Like photo').click();
    await expect(dialog.getByLabel('Unlike photo')).toHaveText('8');
    await dialog.getByLabel('Comments', { exact:true }).click();
    release();
    await expect(dialog.locator('.mg-comments')).toContainText('Photo number 2');
    await dialog.getByRole('textbox').fill('Beautiful work.');
    await dialog.getByRole('button', {name:'Send'}).click();
    await expect(dialog.getByRole('status')).toHaveText('Sent for review.');
    await expect(dialog.getByRole('textbox')).toHaveValue('');
    await expect(dialog.locator('.mg-comments')).toContainText('Photo number 2');
});

async function loadScrollingFeed(page: Page, failFirst = false) {
    const batches: number[] = [];
    await page.setViewportSize({width: 390, height: 844});
    await page.route('**/*', async route => {
        const request = route.request();
        const url = new URL(request.url());
        if (url.hostname !== '127.0.0.1') return route.abort();
        if (url.pathname.startsWith('/products/')) return route.fulfill({contentType:'text/html', body:'Product'});
        if (url.pathname !== '/') return route.continue();
        const number = Number(url.searchParams.get('posts') || 1);
        const file = request.isNavigationRequest() ? 'feed-page-' + number + '.html' : 'feed-batch-' + number + '.json';
        const content = readFileSync('storage/framework/testing/marketplace-console/' + file, 'utf8')
            .replaceAll('\\/', '/')
            .replaceAll('https://marketsandmakers.test', url.origin)
            .replaceAll('http://localhost', url.origin);
        if (request.isNavigationRequest()) return route.fulfill({contentType:'text/html', body:content});
        batches.push(number);
        if (failFirst && batches.length === 1) return route.fulfill({status:503});
        const data = JSON.parse(content);
        // New activity can put the same card at the boundary of two pages.
        if (number === 2) {
            const id = await page.locator('#feed > article').last().getAttribute('id');
            data.html += '<article class="craft-post" id="' + id + '">duplicate</article>';
        }
        return route.fulfill({json:data});
    });
    await page.goto('/');
    return batches;
}

test('continuous feed appends unique posts with working photos, shares and a single invitation', async ({page}) => {
    const batches = await loadScrollingFeed(page);
    const cards = page.locator('#feed > article:not([data-maker-invitation])');
    const next = page.locator('[data-feed-next]');
    await expect(cards).toHaveCount(8);
    await expect(page.locator('#feed .market-pagination')).toHaveCount(0);
    await next.scrollIntoViewIfNeeded();
    await expect(cards).toHaveCount(16);
    await expect(page.locator('#feed > article').nth(12)).toHaveAttribute('data-maker-invitation', '');
    const post = page.locator('article[data-feed-page="2"]').first();
    await post.locator('.post-media').click();
    await expect(page.locator('.mm-gallery')).toBeVisible();
    await page.keyboard.press('Escape');
    await post.locator('[data-share-post] summary').click();
    await expect(post.locator('[data-share-post] button')).toBeVisible();
    await next.scrollIntoViewIfNeeded();
    await expect(next).toHaveCount(0);
    await expect(cards).toHaveCount(19);
    await expect(page.locator('[data-maker-invitation]')).toHaveCount(1);
    await expect(page.locator('[data-feed-status]')).toHaveText('End of feed.');
    expect(batches).toEqual([2, 3]);
});

test('continuous feed remembers the opened post when navigating back', async ({page}) => {
    await loadScrollingFeed(page);
    await page.locator('[data-feed-next]').scrollIntoViewIfNeeded();
    const post = page.locator('article[data-feed-page="2"]').nth(2);
    const id = await post.getAttribute('id');
    await post.evaluate(element => element.scrollIntoView({block: 'center', behavior: 'instant'}));
    await post.locator('.post-title a').click();
    await expect(page).toHaveURL(/\/products\//);
    await page.goBack();
    await expect(page).toHaveURL('/?posts=2#' + id);
    await expect(page.locator('#' + id)).toBeInViewport();
});

test('continuous feed retries on demand and hides dismissed invitations on return', async ({page}) => {
    const batches = await loadScrollingFeed(page, true);
    const next = page.locator('[data-feed-next]');
    await next.scrollIntoViewIfNeeded();
    await expect(next).toHaveText('Try again');
    await next.click();
    await page.locator('[data-hide-invitation]').click();
    await expect(page.locator('[data-maker-invitation]')).toHaveCount(0);
    expect(batches).toEqual([2,2]);
    await page.goto('/?posts=2');
    await expect(page.locator('#feed > article')).toHaveCount(8);
    await expect(page.locator('[data-maker-invitation]')).toHaveCount(0);
});

test('phones keep help in Menu and desktop keeps the small footer', async ({page}) => {
    await loadPublicPages(page, false);
    const footer = page.locator('footer.market-footer');
    const toggle = footer.locator('summary');
    for (const width of [320, 390, 1360]) {
        await page.setViewportSize({width, height:780});
        if (width < 701) {
            await expect(footer).toBeHidden();
            const nav = await openMainNavigation(page);
            await expect(nav.getByRole('link', {name: 'Organizer app'})).toHaveCount(0);
            await nav.getByText('Sell & organize',{exact:true}).click();
            for (const name of ['Selling fees','Invite an organizer','Advertise']) {
                await expect(nav.getByRole('link',{name,exact:true})).toBeVisible();
            }
            const support = nav.locator('.menu-help');
            if (!(await support.evaluate((d: HTMLDetailsElement) => d.open))) await support.locator('summary').click();
            for (const name of ['Help & support', 'Your orders', 'Shipping & pickup', 'Returns', 'Privacy', 'Get the app']) {
                await expect(nav.getByRole('link', {name, exact:true})).toBeVisible();
            }
            await page.keyboard.press('Escape');
            await expect(nav.locator('.market-phone-menu-links')).toBeHidden();
            continue;
        }
        await expect(footer.locator('.footer-help')).toBeVisible();
        expect((await footer.boundingBox())!.height).toBeLessThan(62);
        await toggle.click();
        await expect(footer.getByRole('link', {name:'Privacy'})).toBeInViewport();
        await expect(footer.locator('nav a')).toHaveCount(12);
        expect(await footer.locator('nav').evaluate(el => el.getBoundingClientRect().left)).toBeGreaterThanOrEqual(0);
        await page.keyboard.press('Escape');
        await expect(footer.locator('nav')).toBeHidden();
    }
});

test('Become a Maker opens a focused signup and fees in place without scrolling', async ({page}) => {
    await page.setViewportSize({width: 375, height: 667});
    await loadPublicPages(page, false, '/sell');
    const guide = page.locator('[data-maker-guide]');
    await expect(guide.getByRole('link', {name:'Watch the makers'})).toHaveJSProperty('href',new URL('/watch',page.url()).href);
    await guide.getByText('See selling fees').click();
    await expect(guide.locator('.selling-rates')).toBeVisible();
    await expect(guide.locator('.selling-rates')).toContainText('10%');
    await page.keyboard.press('Escape');
    await guide.getByRole('link', {name:'Become a Maker'}).click();
    await expect(guide.getByLabel('Email address')).toBeVisible();
    await expect(guide.locator('[name=role]')).toHaveValue('maker');
    await expect(page).toHaveURL('/sell');
    expect(await page.evaluate(() => window.scrollY)).toBe(0);
    await guide.getByLabel('Email address').fill('applicant@example.test');
    await guide.getByRole('button', {name:/Back/}).click();
    await guide.getByRole('link', {name:'Become a Maker'}).click();
    await expect(guide.getByLabel('Email address')).toHaveValue('applicant@example.test');
    await guide.getByRole('button', {name:/Back/}).click();
    await guide.getByRole('link', {name:'Watch the makers'}).click();
    await expect(page).toHaveURL('/watch');
});

test('signed-in makers can skip import, edit their work and review the promise without losing details', async ({page}) => {
    await page.emulateMedia({reducedMotion:'reduce'});
    await page.setViewportSize({width: 320, height: 568});
    await page.route('**/sell', route => route.fulfill({contentType:'text/html', body:readFileSync('storage/framework/testing/marketplace-console/applicant.html','utf8')
        .replaceAll('https://marketsandmakers.test', new URL(route.request().url()).origin).replaceAll('http://localhost', new URL(route.request().url()).origin)}));
    await page.goto('/sell');
    const guide = page.locator('[data-maker-guide]');
    await guide.getByText('Enter details by hand').click();
    await guide.getByText('Review my page').click();
    await expect(guide.getByLabel('Business or maker name')).toBeFocused();
    await guide.getByLabel('Business or maker name').fill('Blue Ridge');
    await guide.getByLabel('Town or city').fill('Easley');
    await guide.getByLabel('What do you make?').fill('Turned bowls');
    await guide.getByText('Review my page').click();
    await expect(guide.locator('.guide-review')).toContainText('Turned bowls');
    const submit = guide.getByText('Submit application');
    await expect(submit).toBeInViewport({ratio:1});
    expect(await submit.evaluate(button => {
        const box = button.getBoundingClientRect();
        return document.elementFromPoint(box.x + box.width / 2, box.bottom - 2) === button;
    })).toBe(true);
    await submit.click();
    await expect(guide.getByRole('checkbox')).toBeFocused();
    await guide.getByRole('checkbox').check();
    await guide.getByText('See selling fees').click();
    await guide.getByRole('button', {name:/Back/}).click();
    await expect(guide.getByRole('checkbox')).toBeChecked();
    await guide.getByRole('button', {name:/Back/}).click();
    await expect(guide.getByLabel('What do you make?')).toHaveValue('Turned bowls');
    expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(1);

    await guide.getByLabel('Town or city').press('Enter');
    await expect(guide.getByRole('checkbox')).toBeChecked();
    const submission = page.waitForRequest(req => req.method() === 'POST');
    await guide.getByText('Submit application').click();
    const request = await submission;
    expect(new URL(request.url()).pathname).toBe('/sell');
    expect(request.postDataJSON()).toMatchObject({name:'Blue Ridge', city:'Easley', maker_promise:'1', website:''});
    expect(request.postDataJSON()).not.toHaveProperty('permission');
});

test('feed permits manual loading when saving data and never stacks pages on a different account', async ({page}) => {
    await page.addInitScript(() => Object.defineProperty(navigator, 'connection', {value:{saveData:true}}));
    const batches = await loadScrollingFeed(page);
    const next = page.locator('[data-feed-next]');
    await next.scrollIntoViewIfNeeded();
    await expect(next).toHaveText('Load more');
    expect(batches).toEqual([]);
    await page.locator('#feed').evaluate(el => el.dataset.feedScope = 'old-session');
    await next.click();
    await expect(next).toHaveText('Try again');
    await next.click();
    await expect(next).toHaveText('Open next page');
    await expect(page.locator('#feed > article')).toHaveCount(8);
    await next.click();
    await expect(page).toHaveURL('/?posts=2#feed');
    await expect(page.locator('[rel=prev]')).toHaveText('Newer posts');
});
