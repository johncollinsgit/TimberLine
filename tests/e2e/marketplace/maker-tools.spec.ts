import { expect, test } from '@playwright/test';
import { readFileSync } from 'node:fs';

test.use({ serviceWorkers: 'block' });

const read = (file: string) => readFileSync('storage/framework/testing/marketplace-console/' + file, 'utf8');

test.beforeEach(async ({ page, baseURL }) => {
    const origin = new URL(baseURL!).origin;
    await page.route('**/*', route => {
        const request = route.request();
        const url = new URL(request.url());
        if (url.origin !== origin || request.method() !== 'GET') return route.abort();
        const name = url.pathname === '/qa/overview' ? 'maker-home-dashboard'
            : url.pathname === '/qa/draft' ? 'maker-private-draft' : null;
        if (name) {
            const body = read(name + '.html').replaceAll('https://marketsandmakers.test', origin)
                .replaceAll('https://app.theeverbranch.test', origin).replaceAll('http://localhost', origin);
            return route.fulfill({contentType: 'text/html', body});
        }
        if (url.pathname.endsWith('/activity')) {
            return route.fulfill({contentType: 'application/json', body: read('maker-activity.json')});
        }
        return route.continue();
    });
});

test('shop metrics use the active shop and provide an accessible paired report', async ({ page }) => {
    await page.goto('/qa/overview');
    await expect(page.locator('[data-metric=views] strong')).toHaveText('12');
    await page.locator('[data-metric=pickups]').click();
    await page.locator('[data-compare]').click();
    await page.getByRole('button', { name: 'Pickups and shipping together' }).click();
    await page.locator('[data-step="7"]').click();
    const chart = page.locator('[data-plot]');
    await chart.focus();
    await chart.press('ArrowRight');
    await chart.press('Enter');
    await expect(page.locator('[data-popup]')).toBeVisible();
    await expect(page.locator('[data-body]')).toContainText('Pickups');
    await expect(page.locator('[data-body]')).toContainText('Shipped');
    await page.locator('[data-close]').click();
    await expect(page.locator('[data-maker-next]')).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
});

test('draft retries a lost save without sending the application or leaving the shop', async ({ page }) => {
    let failed = false;
    const writes: string[] = [];
    await page.route('**/maker/*/my-applications/*', route => {
        if (route.request().method() !== 'POST') return route.abort();
        writes.push(new URL(route.request().url()).pathname);
        if (!failed) {
            failed = true;
            return route.abort();
        }
        return route.fulfill({json: {version:2}});
    });
    await page.goto('/qa/draft');
    await expect(page.locator('#a-name')).toHaveValue('Fieldwork test maker');
    await page.locator('#a-process').fill('Glazing by hand');
    const status = page.locator('[data-save-status]');
    expect(await status.textContent()).not.toBe('Saved privately');
    await expect(status).toContainText('Not saved');
    await expect(page.locator('#a-process')).toHaveValue('Glazing by hand');
    await page.locator('#a-process').fill('Glazing pottery by hand');
    await expect(status).toHaveText('Saved privately');
    expect(writes).toHaveLength(2);
    expect(writes[0]).toBe(writes[1]);
    await expect(page.locator('#ap-submission [name=version]')).toHaveValue('2');
    await expect(page.getByRole('button', {name:'Mark as submitted'})).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
});
