import { expect, test, type Page } from '@playwright/test';
import { readFileSync } from 'node:fs';

async function directory(page: Page) {
    const source = readFileSync('storage/framework/testing/marketplace-console/public-markets.html', 'utf8');
    await page.route('**/*', async route => {
        const url = new URL(route.request().url());
        if (url.hostname !== '127.0.0.1') return route.abort();
        if (url.pathname !== '/markets') return route.continue();
        let html = source.replaceAll('https://marketsandmakers.test', url.origin).replaceAll('http://localhost', url.origin);
        // Page two intentionally omits the saved event from page one.
        if (url.searchParams.has('page')) html = html.replace(/<article class="market-result"[\s\S]*?<\/article>/, '');
        return route.fulfill({contentType: 'text/html', body: html});
    });
    await page.goto('/markets');
}

test('stops span directory pages, can be reordered and export only public details', async ({page}) => {
    await page.addInitScript(() => {
        Object.defineProperty(navigator, 'share', {value: undefined});
        Object.defineProperty(navigator, 'clipboard', {value: undefined});
        localStorage.setItem('unrelated-private-value', 'never-share-this');
    });
    await directory(page);
    const planner = page.getByRole('region', {name:'Weekend planner'});
    await page.locator('.market-options summary').first().click();
    const first = page.locator('[data-add-stop]').first();
    await first.focus();
    await page.keyboard.press('Enter');
    await expect(first).toHaveAttribute('aria-pressed', 'true');
    await page.goto('/markets?page=2&q=private-search');
    await expect(page.locator('[data-event-link]')).toHaveCount(2);
    await page.locator('.market-options summary').last().click();
    await page.locator('[data-add-stop]').last().click();
    await page.locator('[data-open-stops]').last().click();
    const rows = planner.locator('li');
    await expect(rows).toHaveCount(2);
    await expect(rows.first()).toContainText('Fixture market 1');
    // The same button must stay under a finger from press to release as the plan opens.
    await rows.last().getByRole('button', {name:/earlier/}).click({delay: 65});
    await expect(rows.first()).toContainText('Fixture market 3');
    await expect(rows.first().getByRole('link').first()).toBeFocused();
    await expect(rows.first().getByRole('link', {name:/Directions/})).toHaveAttribute('href', /^https:\/\/www\.google\.com\/maps\/dir\/\?api=1&destination=/);
    await planner.getByRole('button', {name:'Copy plan'}).click();
    const text = await planner.locator('textarea').inputValue();
    expect(text).toContain('1. Fixture market 3');
    expect(text).toContain('2. Fixture market 1');
    expect(text).toContain('123 Fictional Street');
    expect(text).toContain('Hours and locations can change');
    expect(text).toContain('Listing checked');
    expect(text).not.toMatch(/never-share-this|private-search|@|session|csrf/);
    const download = page.waitForEvent('download');
    await planner.getByRole('button', {name:'Download offline guide'}).click();
    const file = await download;
    expect(file.suggestedFilename()).toBe('Markets-and-Makers-stops.txt');
    expect(readFileSync(await file.path(), 'utf8')).toContain('2. Fixture market 1');
    await planner.getByRole('button', {name:'Map my stops'}).click();
    await expect(page.locator('.market-stop-pin')).toHaveCount(2);
    await page.reload();
    await planner.locator('summary').click();
    await expect(rows.first()).toContainText('Fixture market 3');
    await rows.first().getByRole('button', {name:/Remove/}).click();
    await rows.first().getByRole('button', {name:/Remove/}).click();
    await expect(planner.locator('summary')).toBeFocused();
    expect(await page.evaluate(() => localStorage.getItem('mm-public-stops-v1'))).toBeNull();
});

test('a shared pin offers the right dates, handles blocked storage and preserves keyboard access', async ({page}) => {
    await page.addInitScript(() => Object.defineProperty(window, 'localStorage', { get() { throw new DOMException('Disabled', 'SecurityError'); } }));
    await directory(page);
    await page.locator('.market-options summary').first().click();
    await page.getByRole('button', {name:'Show on map'}).first().click();
    const popup = page.locator('.leaflet-popup-content');
    await popup.getByRole('button', {name:/Add stop · Fixture market 2/}).click();
    await popup.getByRole('button', {name:'View plan'}).click();
    const planner = page.getByRole('region', {name:'Weekend planner'});
    await expect(planner.locator('summary')).toBeFocused();
    await expect(planner).toContainText('Browser storage is unavailable');
    await expect(planner.locator('li')).toHaveCount(1);
    await expect(planner.locator('li')).toContainText('Fixture market 2');
    await page.setViewportSize({width:320,height:680});
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(321);
});

test('reopening an older page does not overwrite a newer listing from another tab', async ({page}) => {
    await directory(page);
    await page.locator('.market-options summary').first().click();
    await page.locator('[data-add-stop]').first().click();
    await page.evaluate(() => {
        const key = 'mm-public-stops-v1';
        const [event] = JSON.parse(localStorage.getItem(key)!);
        event.listed += 60000;
        event.address = 'Updated venue on Main Street';
        localStorage.setItem(key, JSON.stringify([event]));
    });
    await page.reload();
    await page.locator('[data-stop-planner] summary').click();
    await expect(page.locator('[data-stop-list]')).toContainText('Updated venue on Main Street');
});

test('expired and untrusted entries are dropped when opening a plan', async ({page}) => {
    await page.addInitScript(() => {
        const visit = {title: 'Old visit', when: 'Yesterday', address: 'Main Street', listed: Date.now(), ends: Date.now() - 1};
        localStorage.setItem('mm-public-stops-v1', JSON.stringify([
            {...visit, path:'/markets/expired'},
            {...visit, ends:Date.now() + 60000, path:'//untrusted.test/redirect'},
            {...visit, ends:Date.now() + 60000, path:'/account/private'},
        ]));
    });
    await directory(page);
    await page.locator('[data-stop-planner] summary').click();
    await expect(page.locator('[data-stop-count]')).toHaveText('0 stops');
    await expect(page.locator('[data-stop-list] a')).toHaveCount(0);
    await expect(page.locator('[data-stop-actions]')).toBeHidden();
});
