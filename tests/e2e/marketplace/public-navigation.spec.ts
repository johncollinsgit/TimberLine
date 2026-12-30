import { expect, test, type Page } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { expectPlayback } from './watch-media';

const destinations = [
    { label: 'Market Feed', path: '/market-feed', more: true },
    { label: 'Home', path: '/' },
    { label: 'Markets', mobileLabel: 'Shop Local', path: '/markets' },
    { label: 'Makers', path: '/makers', more: true },
    { label: 'Community', path: '/community/network', more: true },
    { label: 'Watch', mobileLabel: 'Watch Videos', path: '/watch' },
    { label: 'Stories', mobileLabel: 'Real Local Stories', path: '/stories' },
    { label: 'Watch Live', path: '/watch/live', more: true },
    { label: 'Become a Maker', path: '/sell', more: true },
];

async function loadPublicPages(page: Page, seenWelcome = true, landing = '/') {
    if (seenWelcome) await page.addInitScript(() => localStorage.setItem('mm_home_welcome_v2', '1'));
    const paths = new Set([...destinations.map(({ path }) => path), '/shop', '/organizer/setup', '/join', '/join/maker', '/join/shopper', '/join/organizer', '/account', '/cart', '/markets/fixture-market-3', '/demo/market', '/demo/soap', '/makers/modern-forestry-nmeiji']);
    await page.route('**/*', async route => {
        const request = route.request();
        const url = new URL(request.url());
        if (url.hostname !== '127.0.0.1') return route.abort();
        if (!request.isNavigationRequest() || !paths.has(url.pathname)) return route.continue();

        // The PHP test verifies the 302. Start a document navigation here so the
        // redirected page is also intercepted by this fixture-only browser.
        if (url.pathname === '/organizer/setup') return route.fulfill({contentType:'text/html',body:'<script>location.replace("/join?role=market")</script>'});
        const name = url.pathname === '/join' && url.searchParams.get('role') === 'market' ? 'organizer-signup' : url.pathname === '/makers/modern-forestry-nmeiji' ? 'member-products' : url.pathname === '/' ? (url.searchParams.has('preview') ? 'community-preview' : 'shopper') : 'public-' + url.pathname.slice(1).replaceAll('/', '-');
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

test('first-time visitors choose a clear destination without a welcome gate', async ({ page }) => {
    await loadPublicPages(page, false);
    const home = page.locator('[data-home-choices]');
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect(home.getByRole('heading', {name: /Your local market,\s*all week long\./})).toBeVisible();
    const tagline = home.getByRole('img', {name: 'Find us between Saturdays'});
    await expect(tagline).toBeVisible();
    await expect.poll(() => tagline.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBeGreaterThan(0);
    const choices = home.getByRole('navigation', {name: 'Explore Markets and Makers'});
    await expect(choices.getByRole('link')).toHaveCount(6);
    await expect(choices).toContainText('Only good news');
    await expect(page.locator('#feed')).toHaveCount(0);
    for (const width of [1440, 768, 390, 320]) {
        await page.setViewportSize({width, height: 844});
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width + 1);
        await expect(choices.locator('[data-home-path=shop]')).toBeInViewport({ratio: 1});
        await expect(choices.locator('[data-home-path=markets]')).toBeInViewport({ratio: 1});
        const tiles = await choices.locator('a').evaluateAll(links => links.map(link => link.getBoundingClientRect().toJSON()));
        expect(tiles[0].y).toBe(tiles[1].y);
        expect(tiles[0].width).toBeGreaterThan(140);
        await expect(page.getByRole('searchbox')).toBeInViewport({ ratio: 1 });
        expect(tiles[5].bottom).toBeLessThanOrEqual(844);
        expect(tiles[4].y).toBe(width >= 1001 ? tiles[0].y : tiles[5].y);
        expect(tiles[4].height).toBeGreaterThanOrEqual(72);
        if (width >= 1001) expect(tiles[5].bottom).toBeCloseTo(tiles[0].bottom, 0);
        if (width <= 700) {
            await expect(home.getByRole('heading', {name:'What brings you by?'})).toBeHidden();
            await expect(page.locator('.home-products .shop-maker-photo').first()).toBeInViewport();
        }
    }
    await choices.locator('[data-home-path=shop]').click();
    await expect(page).toHaveURL('/shop');
    await page.goBack();
    const nav = await openMainNavigation(page);
    await nav.getByRole('link', {name:'Join', exact:true}).click();
    await expect(page).toHaveURL('/join');
    await page.getByRole('link', {name: 'Browse first'}).click();
    await expect(page).toHaveURL('/');
    await choices.locator('[data-home-path=markets]').click();
    await expect(page).toHaveURL('/markets');
});

async function loadFilmHome(page: Page, baseURL: string) {
    const origin = new URL(baseURL).origin;
    const webm = process.platform === 'linux' && page.context().browser()?.browserType().name() === 'webkit';
    const media = webm ? '/qa/motion.webm' : '/qa/motion.mp4';
    const html = readFileSync('storage/framework/testing/marketplace-console/film-home.html', 'utf8')
        .replaceAll('data-film="/images/marketplace/films/', 'data-film="' + media + '?scene=')
        .replaceAll('https://marketsandmakers.test', origin).replaceAll('http://localhost', origin);
    await page.route('**/*', route => {
        const url = new URL(route.request().url());
        if (url.origin !== origin || route.request().method() !== 'GET') return route.abort();
        if (url.pathname === '/') return route.fulfill({contentType: 'text/html', body: html});
        return route.continue();
    });
    await page.goto('/');
}

test('homepage films autoplay inline and retain one player after Safari requires a tap', async ({page, baseURL}) => {
    await page.emulateMedia({reducedMotion: 'no-preference'});
    await page.setViewportSize({width: 390, height: 844});
    await loadFilmHome(page, baseURL!);
    const video = page.locator('video.mb-film');
    await expectPlayback(video);
    await expect(video).toHaveJSProperty('muted', true);
    await expect(video).toHaveJSProperty('playsInline', true);
    await expect(video).toHaveJSProperty('autoplay', true);
    await expect(video).toHaveAttribute('src', /travelers-rest-portrait\.mp4$/);

    // Model per-element media permission. Use native playback once the user taps.
    await page.addInitScript(() => {
        const play = HTMLMediaElement.prototype.play;
        let allowed: HTMLMediaElement | undefined;
        let tapping = false;
        document.addEventListener('click', event => {
            if (event.isTrusted) tapping = true;
        }, true);
        document.addEventListener('click', () => { tapping = false; });
        HTMLMediaElement.prototype.play = function () {
            if (this.matches('.mb-film') && this !== allowed) {
                if (!tapping) return Promise.reject(new DOMException('Tap to play', 'NotAllowedError'));
                allowed = this;
            }
            return play.call(this);
        };
    });
    await page.reload();
    const action = page.locator('.mb-film-play');
    await expect(page.locator('.mb-feature')).toHaveClass(/uses-photos/);
    await expect(page.locator('.mb-film-controls')).not.toContainText('Play video');
    await expect(video).toBeHidden();
    await expect(video).toHaveJSProperty('paused', true);
    await expect(page.locator('[data-slide="greenville"]')).toBeVisible({timeout: 11000});
    await expect(page.locator('.mb-film-still.is-current')).toHaveAttribute('src', /greenville\.webp$/);
    await page.getByRole('searchbox').click();
    await expect(video).toBeHidden();
    const title = page.locator('.mb-feature h1');
    await title.click();
    await expectPlayback(video);
    await expect(action).toHaveAccessibleName('Pause slideshow');
    await expect(video).toHaveAttribute('src', /greenville-portrait\.mp4$/);
    await expect(page.locator('[data-slide="anderson"]')).toBeVisible({timeout: 12000});
    await expect(video).toHaveAttribute('src', /anderson-portrait\.mp4$/);
    await expectPlayback(video);
    await action.click();
    await title.click();
    await expect(video).toHaveJSProperty('paused', true);
    await expect(action).toHaveAccessibleName('Resume slideshow');
});

test('early access returns focus without interrupting a new homepage search', async ({page, baseURL}) => {
    await page.emulateMedia({reducedMotion: 'reduce'});
    await loadFilmHome(page, baseURL!);
    const video = page.locator('video.mb-film');
    await expect(page.locator('.mb-film-play')).toBeHidden();
    await expect(video).not.toHaveAttribute('src');
    await page.locator('.mb-feature h1').click();
    await expect(video).not.toHaveAttribute('src');
    const trigger = page.locator('[data-opening-trigger]');
    const search = page.getByRole('searchbox');
    await trigger.focus();
    await trigger.click();
    await expect(page.locator('#mm-opening')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(trigger).toBeFocused();
    await trigger.click();
    // A visitor can move to search before the browser delivers the queued close event.
    await page.locator('#mm-opening').evaluate(dialog => new Promise<void>(resolve => {
        dialog.addEventListener('close', () => resolve(), {once: true});
        dialog.querySelector<HTMLButtonElement>('[data-opening-dismiss]')!.click();
        document.querySelector<HTMLInputElement>('.mb-search-row input[name=find]')!.focus();
    }));
    await expect(search).toBeFocused();
    await page.keyboard.type('local');
    await page.keyboard.press('ArrowLeft');
    await expect.poll(() => search.evaluate((el: HTMLInputElement) => el.selectionStart)).toBe(4);
    await expect(page.locator('.mb-film-dot[aria-current="true"]')).toHaveCount(1);
    await expect(page.locator('.mb-film-dot').first()).toHaveAttribute('aria-current', 'true');
});

test('home product rows scroll by a page and the search keeps the requested phrase', async ({ page }) => {
    await page.setViewportSize({width: 1366, height: 768});
    await loadPublicPages(page);
    const track = page.locator('.home-products');
    await page.evaluate(() => {
        const row = document.querySelector('.home-products')!;
        const item = row.firstElementChild!;
        while (row.children.length < 12) row.appendChild(item.cloneNode(true));
    });
    await page.setViewportSize({width: 1280, height: 720});
    await expect(page.locator('[data-home-path="organizer.setup"]')).toBeInViewport({ ratio: 1 });
    await page.getByRole('button', {name: 'Next products'}).click();
    await expect.poll(() => track.evaluate(el => el.scrollLeft >= el.clientWidth)).toBe(true);
    await page.getByRole('button', {name: 'Previous products'}).click();
    await expect.poll(() => track.evaluate(el => el.scrollLeft)).toBe(0);
    await page.getByRole('searchbox').fill('Clay cup');
    await page.getByRole('searchbox').press('Enter');
    await expect(page).toHaveURL(/find=Clay(\+|%20)cup/);
});

test('signup explicitly collects a workspace before starting a social account', async ({ page }) => {
    await loadPublicPages(page, false, '/join');
    const choice = page.getByRole('navigation', { name: 'Choose how to join' });
    await expect(choice.getByRole('link')).toHaveCount(3);
    await expect(page.getByRole('radio')).toHaveCount(0);
    await choice.getByRole('link', { name: /^Shopper/ }).click();
    await expect(page).toHaveURL('/join/shopper');
    await expect(page.getByRole('button', { name: 'Sign up with Facebook' })).toBeVisible();
    await expect(page.locator('.social-login-google')).toBeHidden();
    await page.getByRole('link', { name: 'Change role' }).click();
    await choice.getByRole('link', { name: /^Maker / }).click();
    await expect(page).toHaveURL('/join/maker');
    const google = page.getByRole('button', { name: 'Sign up with Google' });
    await expect(page.getByText('More ways to sign in')).toHaveCount(0);
    await expect(page.getByRole('button', {name: 'Sign up with Facebook'})).toBeVisible();
    await expect(google).toBeVisible();
    await page.route('**/join/maker/auth/google', route => route.fulfill({ body: 'Provider handoff' }));
    const request = page.waitForRequest(req => req.method() === 'POST' && new URL(req.url()).pathname === '/join/maker/auth/google');
    await google.click();
    expect(new URLSearchParams((await request).postData() ?? '').get('role')).toBe('maker');
});

test('Add Your Market keeps organizer intent and offers the market demo before signup', async ({page}) => {
    await loadPublicPages(page);
    await page.locator('[data-home-path="organizer.setup"]').click();
    await expect(page).toHaveURL('/join?role=market');
    await expect(page.getByRole('heading', {name:'Organize a market'})).toBeVisible();
    await expect(page.locator('form#community-access')).toHaveAttribute('action', /\/join\/organizer$/);
    await page.getByRole('link', {name:'Preview a market workspace'}).click();
    await expect(page).toHaveURL('/demo/market');
    await page.locator('[data-view="workspace"]').click();
    await expect(page.locator('[data-panel="workspace"]')).toBeVisible();
});

test('story reactions stay compact and use confirmed counts with retry after a failure', async ({page}) => {
    let fail = false;
    await page.route('**/*', async route => {
        const request = route.request(), url = new URL(request.url());
        if (url.hostname !== '127.0.0.1') return route.abort();
        if (request.method() === 'POST' && url.pathname.endsWith('/like')) {
            return fail ? route.fulfill({status:503}) : route.fulfill({json:{liked:true,likes:3}});
        }
        if (request.isNavigationRequest()) return route.fulfill({contentType:'text/html',body:readFileSync('storage/framework/testing/marketplace-console/member-stories-reactions.html','utf8')
            .replaceAll('https://marketsandmakers.test',url.origin).replaceAll('http://localhost',url.origin)});
        return route.continue();
    });
    await page.goto('/stories');
    const post = page.locator('.stories-stream > .community-entry').first();
    const action = post.locator('[data-community-like] button');
    await expect(post.locator('[data-like-count]')).toBeHidden();
    for (const width of [320,390,1360]) {
        await page.setViewportSize({width,height:844});
        expect((await post.locator('.community-actions').boundingBox())!.height).toBeLessThanOrEqual(46);
        expect(await post.evaluate(el=>el.scrollWidth-el.clientWidth)).toBeLessThanOrEqual(1);
        const gap = await post.evaluate(el=>parseFloat(getComputedStyle(el).marginBottom));
        expect(gap).toBeLessThanOrEqual(12);
        if (width <= 700) await expect(post.locator('.story-like [data-like-label]')).toBeHidden();
        else await expect(post.locator('.story-like [data-like-label]')).toBeVisible();
    }
    await action.click();
    await expect(action).toHaveAttribute('aria-pressed','true');
    await expect(post.locator('[data-like-count]')).toHaveText('3');
    await expect(post.locator('[data-like-count]')).toBeVisible();
    await expect(action).toHaveAttribute('aria-description','3 likes');
    fail = true;
    await action.click();
    await expect(post.locator('[data-community-status]')).toContainText('Please try again');
    await expect(action).toBeEnabled();
    await expect(post.locator('[data-like-count]')).toHaveText('3');
    await post.locator('.story-share > summary').click();
    await expect(post.getByRole('button',{name:'Share link'})).toBeVisible();
    await post.locator('.story-share > summary').click();
    await expect(post.locator('.story-report > summary')).toHaveAccessibleName('Report this post');
    await post.locator('.story-report > summary').click();
    await expect(post.getByRole('button',{name:'Send report'})).toBeVisible();
});

test('ordinary browsing works without cookies or local storage, including old preview links', async ({page}) => {
    await page.addInitScript(() => {
        Object.defineProperty(window, 'localStorage', { get() { throw new DOMException('Disabled', 'SecurityError'); } });
        Object.defineProperty(document, 'cookie', { get() { return ''; }, set() { throw new DOMException('Disabled', 'SecurityError'); } });
    });
    await loadPublicPages(page, false, '/?preview=community');
    await expect(page.locator('#feed')).toBeVisible();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await page.goto('/');
    await expect(page.locator('[data-home-choices]')).toBeVisible();
    await page.locator('[data-home-path=markets]').click();
    await expect(page).toHaveURL('/markets');
});

test('legacy welcome preferences cannot hide the new homepage', async ({ page }) => {
    await page.addInitScript(() => { localStorage.setItem('mm_welcome_seen', '1'); localStorage.setItem('mm_home_welcome_v2', '1'); });
    await loadPublicPages(page);
    for (const path of ['/', '/?welcome=1&utm_source=market', '/']) {
        await page.goto(path);
        await expect(page.locator('[data-home-choices]')).toBeVisible();
        await expect(page.locator('[data-home-path]')).toHaveCount(6);
    }
});

test('business choices stay reachable without crowding the four customer choices', async ({ page }) => {
    await loadPublicPages(page);
    for (const width of [390, 1360]) {
        await page.setViewportSize({width, height:900});
        const business = page.locator('.home-choice-business');
        await expect(business).toHaveCount(2);
        await expect(business.first()).toHaveAttribute('href', /\/sell$/);
        await expect(business.last()).toHaveAttribute('href', /\/organizer\/setup$/);
        const box = (await business.first().boundingBox())!;
        expect(box.height).toBeGreaterThanOrEqual(72);
        await expect(business.last()).toBeInViewport({ratio: 1});
        expect(box.height).toBeLessThan(200);
        await expect(page.locator('[data-show-welcome]')).toHaveCount(0);
    }
});

test('bookmarked feed anchors reach Stories and crawlers can read Home directly', async ({ page }) => {
    await loadPublicPages(page, false, '/#feed');
    await expect(page).toHaveURL('/stories#feed');
    await expect(page.locator('#feed')).toBeVisible();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await page.addInitScript(() => Object.defineProperty(navigator, 'userAgent', { value: 'Googlebot' }));
    await page.goto('/');
    await expect(page.locator('[data-home-choices]')).toBeVisible();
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
    const orders = page.getByRole('link', { name: 'Sign in for orders', exact: true });
    await expect(orders).toBeVisible();
    await expect(orders).toHaveAttribute('href', /\/account\/orders$/);
    await expect(page.getByRole('link', { name: 'View order details', exact: true })).toHaveCount(0);
});

test('visitors can navigate every public destination and return to Home', async ({ page, isMobile }) => {
    await loadPublicPages(page);
    const mobile = await page.getByRole('navigation', { name: 'Mobile navigation' }).isVisible();
    await expect(page.getByRole('searchbox')).toBeVisible();
    for (const { label, mobileLabel, path, more } of destinations) {
        await page.goto('/');
        const navigation = page.getByRole('navigation', {name: mobile ? 'Mobile navigation' : 'More pages'});
        const toggle = navigation.locator('[data-market-menu] > summary');
        if (isMobile) await toggle.tap();
        else await toggle.click();
        if (more) {
            const disclosure = navigation.getByText(path === '/sell' ? 'Sell & organize' : 'Explore', {exact:true});
            await disclosure.scrollIntoViewIfNeeded();
            if (isMobile) await disclosure.tap();
            else await disclosure.click();
        }
        const link = navigation.getByRole('link', {name: mobileLabel ?? label, exact:true});
        await link.scrollIntoViewIfNeeded();
        await expect(link).toBeInViewport({ratio:1});
        if (isMobile) await link.tap();
        else await link.click();
        await expect(page).toHaveURL(path);
        await expect(page.getByRole('heading', {level:1}).first()).toBeVisible();
        if (path !== '/') {
            await page.goBack();
            await expect(page).toHaveURL('/');
            await expect(page.locator('[data-home-choices]')).toBeVisible();
        }
    }
    const menu = page.getByRole('navigation', {name: mobile ? 'Mobile navigation' : 'More pages'});
    await menu.locator('[data-market-menu] > summary').click();
    await page.keyboard.press('Escape');
    await expect(menu.locator('[data-market-menu] > summary')).toBeFocused();
    await expect(menu.getByRole('link')).toHaveCount(0);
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
    await page.goto('/shop');
    await expect(page.locator('footer .footer-home img')).toHaveAttribute('src', /markets-makers-mark\.png$/);
});

test('header navigation fits narrow phones, tablets and desktop windows', async ({ page }) => {
    await loadPublicPages(page, false, '/shop');
    await expect(page.getByRole('navigation', {name: 'Main navigation', includeHidden: true}).locator('a'))
        .toHaveText(['Home', 'Markets', 'Shop', 'Watch', 'Stories']);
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

            const tabs = await nav.getByRole('link').evaluateAll(links => links.map(link => link.getBoundingClientRect().top));
            expect(new Set(tabs).size, 'Single row at ' + width).toBe(1);
        }
        await expect(header.locator('a.guest-person')).toHaveAccessibleName('Sign in');
        await expect(header.locator('a.guest-person')).toBeInViewport({ratio:1});
        await expect(header.getByRole('link', { name: 'Shopping bag' })).toBeInViewport({ ratio: 1 });
        await expect((mobile ? nav : header).getByRole('link', { name: mobile ? 'Shop Online' : 'Shop', exact: true })).toBeInViewport({ ratio: 1 });
        if (mobile) await page.keyboard.press('Escape');
        expect(await page.evaluate(() => document.documentElement.scrollWidth), 'page width at ' + width).toBeLessThanOrEqual(width + 1);
    }
});

test('phone navigation sits left of the centered logo and leaves the foot of the screen free', async ({page, isMobile}) => {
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
        const owner = path.startsWith('/makers/');
        const menu = nav.locator('[data-market-menu]');
        await expect(menu.getByRole('link')).toHaveCount(0);
        await expect(nav.getByRole('link')).toHaveCount(owner ? 1 : 0);
        const shortcut = nav.locator('.mm-phone-workspace');
        if (owner) {
            await expect(shortcut).toHaveAccessibleName('Maker workspace');
            await expect(shortcut).toHaveAttribute('href', /\/maker\/\d+$/);
            const workspace = (await shortcut.boundingBox())!;
            expect(workspace.x + workspace.width).toBeLessThanOrEqual(mark.x + 1);
        }
        const reserved = await page.evaluate(() => Math.max(
            parseFloat(getComputedStyle(document.body).paddingBottom) || 0,
            parseFloat(getComputedStyle(document.documentElement).scrollPaddingBottom) || 0,
        ));
        expect(reserved, 'Obsolete space below ' + path).toBeLessThan(44);
        await toggle.click();
        // The owner has not yet chosen a Home on this device. Guests go to the public site.
        const home = owner ? '/account/home?first=1' : '/';
        for (const [name, href] of [
            ['Home', home], ['Shop Online', '/shop'], ['Shop Local', '/markets'], ['Clips', '/watch/clips'],
            ['Become a Maker', '/sell'], ['Your account', '/account'], ['My Orders', '/account/orders'],
        ]) {
            if (href === '/sell') {
                const group = nav.locator('.menu-group').filter({has:page.getByText('Sell & organize', {exact:true})});
                const disclosure = group.locator(':scope > summary');
                await disclosure.scrollIntoViewIfNeeded();
                await expect(disclosure).toBeInViewport({ratio:1});
                if (isMobile) await disclosure.tap();
                else await disclosure.click();
                await expect(group).toHaveAttribute('open', '');
            }
            if (owner && href === '/sell') {
                await expect(menu.getByRole('link', {name, exact:true})).toHaveCount(0);
                await expect(menu.getByRole('link', {name:'Maker workspace'})).toHaveAttribute('href', (await shortcut.getAttribute('href'))!);
                continue;
            }
            const link = menu.getByRole('link', {name, exact: true});
            await expect(link).toHaveJSProperty('href', new URL(href, page.url()).href);
        }
        const last = menu.getByRole('link').last();
        await last.scrollIntoViewIfNeeded();
        await expect(last).toBeInViewport({ratio: 1});
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(321);
        // The rightmost pixels can be the native scrollbar on Windows.
        await page.mouse.click(2, 1);
        await expect(menu.getByRole('link')).toHaveCount(0);
        await expect(nav.getByRole('link')).toHaveCount(owner ? 1 : 0);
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
    await expect(passport).toBeHidden();
    await page.getByRole('link', {name: 'Market Passport', exact: true}).click();
    await expect(page.locator('#ac-passport')).toHaveAttribute('open', '');
    await expect(passport).toBeInViewport();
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
    await page.locator('[data-home-path=markets]').click();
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

test('Stories presents playable posters, profiles and products in a readable stream', async ({page}) => {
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
    const short = page.locator('.story-short .post-clip');
    await expect(short).toHaveAccessibleName(/in Clips$/);
    await expect(short).toHaveAttribute('href', /\/watch\/\d+$/);
    await expect(page.locator('.story-short h2 a')).toHaveAttribute('href', (await short.getAttribute('href'))!);
    // A maker can use a portrait cover with proportions other than 9:16.
    await short.locator('img:not(.post-clip-backdrop)').evaluate(async (img: HTMLImageElement) => {
        img.loading = 'eager';
        img.src = '/images/marketplace/events/asheville-pack-square.jpg';
        await img.decode();
    });
    for (const width of [320, 390, 700, 701, 1000, 1001, 1440]) {
        await page.setViewportSize({width, height: 844});
        const grid = page.locator('#feed');
        await expect(grid).toHaveCSS('display', 'block');
        const find = page.locator('a[href$="/community/people"]:visible');
        await expect(find).toHaveCount(1);
        await expect(find).toHaveAccessibleName('Find people');
        if (width > 1000) await expect(page.locator('.stories-shortcuts a.stories-find-people')).toBeVisible();
        if (width > 700) await expect(page.locator('.stories-neighbors')).toHaveCSS('position', 'sticky');
        expect(await grid.evaluate(el => el.scrollWidth - el.clientWidth)).toBeLessThanOrEqual(1);
        const edges = await page.locator('.stories-filter, #feed > article').evaluateAll(items => items.map(item => {
            const {left, right} = item.getBoundingClientRect();
            return [left, right];
        }));
        expect(edges.length).toBeGreaterThan(2);
        for (const card of edges.slice(1)) expect(card).toEqual(edges[0]);
        await expect(grid.locator('[data-video-like]').first()).toBeVisible();
        await expect(grid.locator('.post-share').first()).toBeVisible();
        await expect(grid.locator('.story-video').first()).toHaveCSS('color-scheme', 'dark');
        for (const clip of await clips.all()) {
            const frame = await clip.boundingBox();
            const ratio = await clip.locator('img:not(.post-clip-backdrop)').evaluate((img: HTMLImageElement) => img.naturalHeight / img.naturalWidth);
            expect(Math.abs(frame!.height - frame!.width * ratio)).toBeLessThan(1);
            if (width <= 700) expect(frame!.width).toBeGreaterThanOrEqual(width - 1);
        }
    }
    await expect(clips.first()).toHaveAttribute('href', /\/watch\/\d+$/);
    await expect(page.locator('#feed video')).toHaveCount(0);
    await page.evaluate(() => window.scrollTo({top: 440, behavior: 'instant'}));
    for (const side of ['.stories-shortcuts', '.stories-neighbors']) {
        await expect.poll(() => page.locator(side).evaluate(el => Math.round(el.getBoundingClientRect().top))).toBe(16);
    }
});

test('long event titles stay clear of attendance controls on small screens', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 844 });
    await loadPublicPages(page, true, '/markets');
    const card = page.locator('[data-market-card]').first();
    await expect(card.locator('.market-going')).toBeVisible();
    await card.locator('[data-event-link]').evaluate(link => {
        link.textContent = 'Annual Holiday Makers and Growers Festival at the Community Pavilion in Travelers Rest';
    });
    await page.evaluate(() => document.fonts.ready);
    const fit = await card.evaluate(el => {
        const box = (selector: string) => el.querySelector(selector)!.getBoundingClientRect();
        const controls = Math.min(box('.market-going').left, box('.market-options summary').left);
        return {
            dateClear: box('time').right <= controls && box('[data-event-link]').right <= controls,
            titleFits: box('[data-event-link]').bottom <= box('.market-photo-link').bottom + 1,
            noPageOverflow: document.documentElement.scrollWidth <= innerWidth + 1,
        };
    });
    expect(fit).toEqual({ dateClear: true, titleFits: true, noPageOverflow: true });
});

test('compact market rows keep square photos and map switching retains the search and visit date', async ({page}) => {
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
        expect(boxes[0].bottom).toBeLessThanOrEqual(boxes[1].top + 1);
        expect(boxes[0].height).toBeLessThanOrEqual(72);
        expect(boxes[0].width).toBeGreaterThanOrEqual(Math.min(700, width * .8));
        const image = await page.locator('.market-result .market-cover').first().boundingBox();
        expect(image?.width).toBe(image?.height);
        expect(image!.width).toBeGreaterThanOrEqual(32);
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

test('Stories starts with readable posts and Following is reachable on phones', async ({ page }) => {
    await loadPublicPages(page, true, '/stories');
    const feed = page.locator('#feed');
    for (const width of [320, 390, 430]) {
        await page.setViewportSize({ width, height: 844 });
        await page.evaluate(() => document.fonts.ready);
        const first = (await feed.locator('article').first().boundingBox())!;
        expect(first.y).toBeLessThan(280);
        expect(first.width).toBeGreaterThanOrEqual(width - 2);
        await expect(feed).toHaveCSS('display', 'block');
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width + 1);
    }
    const nav = page.getByRole('navigation', {name: 'Mobile navigation'});
    await nav.locator('[data-market-menu] > summary').click();
    await nav.getByText('Explore',{exact:true}).click();
    await expect(nav.getByRole('link', {name: 'Following'})).toHaveAttribute('href', /\/stories\?feed=following#feed$/);
    await expect(nav.getByRole('link', {name: 'Watch Videos', exact: true})).toBeVisible();
    await expect(nav.getByRole('link', {name: 'Community', exact: true})).toBeVisible();
    await page.keyboard.press('Escape');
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
    // Retry scrolls to the first new post. Move to the later invitation before tapping.
    const dismiss = page.getByRole('button', {name: 'Hide maker invitations for a week'});
    await dismiss.evaluate(button => button.scrollIntoView({block: 'center', behavior: 'instant'}));
    await expect(dismiss).toBeInViewport({ratio: 1});
    await dismiss.click();
    await expect(page.locator('[data-maker-invitation]')).toHaveCount(0);
    expect(batches).toEqual([2,2]);
    await page.goto('/?posts=2');
    await expect(page.locator('#feed > article')).toHaveCount(8);
    await expect(page.locator('[data-maker-invitation]')).toHaveCount(0);
});

test('phones keep help in Menu and desktop keeps the small footer', async ({page}) => {
    await loadPublicPages(page, false, '/shop');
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
            for (const name of ['Help & support', 'My Orders', 'Shipping & pickup', 'Returns', 'Privacy', 'Get the app']) {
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
        await expect(footer.getByRole('link', {name:'Our Story', exact:true})).toHaveAttribute('href', '/our-story');
        await expect(footer.locator('nav a')).toHaveCount(13);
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
    const email = guide.locator('form').filter({has:page.getByLabel('Email address')});
    const social = guide.getByRole('group', {name:'Maker sign-in options'});
    await expect(email.locator('[name=role]')).toHaveValue('maker');
    await expect(social.locator('[name=role]')).toHaveValue('maker');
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
    // The optional product CSV makes even a manual application multipart.
    const body = request.postDataBuffer();
    if (!body) throw new Error('Missing maker application body');
    const fields = await new Response(new Uint8Array(body), {
        headers: { 'Content-Type': request.headers()['content-type'] },
    }).formData();
    expect(Object.fromEntries(fields)).toMatchObject({
        name: 'Blue Ridge', city: 'Easley', story: 'Turned bowls', maker_promise: '1', website: '',
    });
    expect(fields.has('permission')).toBe(false);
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
    await expect(page.locator('[rel=prev]')).toHaveText('Newer stories');
});
