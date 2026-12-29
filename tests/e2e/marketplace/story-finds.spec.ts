import {expect, test, type Page} from '@playwright/test';
import {readFileSync} from 'node:fs';

test.use({serviceWorkers: 'block', reducedMotion: 'reduce'});

// MarketManagementTest exercises the real POST endpoints and captures these
// Laravel responses before and after saving. Browser writes stay on loopback.
async function openStories(page: Page) {
    const pages: Record<string, string> = {
        '/stories': 'feed', '/products/blue-cup': 'cup', '/products/small-cup': 'variant',
        '/account/my-markets': 'markets', '/account/favorites': 'favorites',
    };
    const writes: string[] = [];
    await page.route('**/*', route => {
        const request = route.request();
        const url = new URL(request.url());
        if (url.hostname !== '127.0.0.1') return route.abort();
        if (request.method() === 'POST') {
            writes.push(url.pathname);
            if (/^\/account\/my-markets\/save\/\d+$/.test(url.pathname) || url.pathname === '/products/blue-cup/preferences/saved') {
                return route.fulfill({json: {selected: true}});
            }
            return route.abort();
        }
        const name = pages[url.pathname];
        if (!name) return route.continue();
        const body = readFileSync('storage/framework/testing/marketplace-console/story-finds/' + name + '.html', 'utf8')
            .replaceAll('https://marketsandmakers.test', url.origin)
            .replaceAll('https://app.theeverbranch.test', url.origin);
        return route.fulfill({contentType: 'text/html; charset=utf-8', body});
    });
    await page.goto('/stories');
    await expect(page.locator('.story-find').first()).toHaveCSS('display', 'grid');
    return writes;
}

test('a tagged cup opens its exact option and Back restores the original story after changing sizes', async ({page}) => {
    const writes = await openStories(page);
    const post = page.locator('#feed article.story-video');
    const cup = post.getByRole('link', {name: /Cobalt cup · Large/});
    await expect(cup).toContainText('$31.00');
    await cup.evaluate(el => el.scrollIntoView({block: 'center', behavior: 'instant'}));
    // The QA router serves a landscape placeholder even for a vertical clip.
    // Measure the reader's position after its intrinsic dimensions have settled.
    // WebKit can abort decode() while the lazy poster is selecting its source.
    // Require a loaded, successfully decoded image before measuring the card.
    const poster = post.locator('.post-clip img').last();
    await expect.poll(() => poster.evaluate(async (image: HTMLImageElement) => {
        if (!image.complete || !image.naturalWidth) return false;
        const src = image.currentSrc;
        try {
            await image.decode();
            return image.currentSrc === src && image.naturalWidth > 0;
        } catch (error) {
            if (error instanceof DOMException && error.name === 'EncodingError') return false;
            throw error;
        }
    })).toBe(true);
    await page.evaluate(() => document.fonts.ready);
    const before = await post.evaluate(el => el.getBoundingClientRect().top);
    await cup.click();
    const options = page.getByRole('navigation', {name: 'Product options'});
    await expect(options.locator('[aria-current=true]')).toContainText('Large');
    await options.getByRole('link', {name: /Small/}).click();
    await expect(options.locator('[aria-current=true]')).toContainText('Small');
    await page.goBack();
    await page.goBack();
    await expect(page).toHaveURL(/\/stories#post-video-\d+$/);
    await expect.poll(() => post.evaluate((el, y) => Math.abs(el.getBoundingClientRect().top - y), before)).toBeLessThan(4);
    expect(writes).toEqual([]);
    await post.getByRole('button', {name: /Save item privately/}).click();
    await post.getByRole('link', {name: /View saved products/}).click();
    await expect(page.locator('section[aria-labelledby="saved-products"]')).toContainText('Cobalt cup · Large');
    expect(writes).toEqual(['/products/blue-cup/preferences/saved']);
});

test('saving an upcoming booth date privately leads to My Markets without an RSVP', async ({page, isMobile}) => {
    if (isMobile) await page.setViewportSize({width: 320, height: 690});
    const writes = await openStories(page);
    const date = page.locator('.community-entry .story-find').filter({hasText: 'Booth B4'});
    await expect(date).toContainText('Saturday gathering');
    await expect(date.locator('.story-find-link')).toHaveAttribute('href', /maker=fieldwork-test-maker#directory$/);
    const button = date.getByRole('button', {name: /Save date privately/});
    expect((await button.boundingBox())!.height).toBeGreaterThanOrEqual(44);
    expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(1);
    await button.press('Enter');
    const saved = date.getByRole('link', {name: /View My Markets/});
    await expect(saved).toBeVisible();
    await saved.click();
    await expect(page.locator('section').filter({has: page.getByRole('heading', {name: 'Saved dates'})})).toContainText('Saturday gathering');
    expect(writes).toEqual([expect.stringMatching(/^\/account\/my-markets\/save\/\d+$/)]);
});
