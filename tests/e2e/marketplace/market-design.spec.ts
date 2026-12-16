import { expect, test } from '@playwright/test';

test('market design keeps the preview readable beside the controls or above them', async ({ page, isMobile }) => {
    await page.goto('/qa/market-design');
    const title = page.locator('.example h3');
    await expect(title).toHaveText('Travelers Rest Farmers Market');
    await page.evaluate(() => document.fonts.ready);
    const form = (await page.locator('#design').boundingBox())!;
    const preview = (await page.locator('.example').boundingBox())!;
    expect(preview.width).toBeGreaterThan(isMobile ? 300 : 420);
    if (isMobile) {
        expect(preview.y + preview.height).toBeLessThan(form.y);
    } else {
        expect(preview.x).toBeGreaterThan(form.x + form.width);
    }
    expect(await title.evaluate(el => el.clientHeight / parseFloat(getComputedStyle(el).lineHeight))).toBeLessThan(3.1);
    expect((await page.getByText('Hex', { exact: true }).boundingBox())!.height).toBeLessThan(26);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.getByLabel('Market name').fill('TR Saturday Market');
    await expect(title).toHaveText('TR Saturday Market');
    await page.getByLabel('Market name').clear();
    await expect(title).toHaveText('Travelers Rest Farmers Market');
    await expect(page.getByRole('heading', { name: 'Upcoming events' })).toBeVisible();
    await expect(page.getByText('No upcoming events published yet.')).toBeVisible();
    await page.getByText('Market details', { exact: true }).click();
    await expect(page.getByRole('link', { name: 'Directions' })).toBeVisible();
    await page.getByRole('button', { name: 'Marigold' }).click();
    await expect(page.getByLabel('Hex color')).toHaveValue('#eeb845');
    await page.getByLabel('Welcome message').fill('See you at the pavilion.');
    await expect(page.locator('[data-welcome]')).toHaveText('See you at the pavilion.');
    await expect(page.locator('[data-logo]')).toHaveJSProperty('complete', true);
    expect(await page.locator('[data-logo]').evaluate((img: HTMLImageElement) => img.naturalWidth)).toBeGreaterThan(0);
});
