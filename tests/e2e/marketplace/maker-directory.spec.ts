import {expect, test} from '@playwright/test';
import {readFileSync} from 'node:fs';

test('maker profiles and follow actions stay readable from phones to ultrawide screens', async ({page, baseURL}) => {
    const origin = new URL(baseURL!).origin;
    const html = readFileSync('storage/framework/testing/marketplace-console/maker-directory.html', 'utf8')
        .replaceAll('https://marketsandmakers.test', origin).replaceAll('http://localhost', origin);
    await page.route('**/qa/directory', route => route.fulfill({contentType: 'text/html', body: html}));
    await page.goto('/qa/directory');
    const cards = page.locator('.directory-card');
    await expect(cards).toHaveCount(6);
    for (const width of [390, 768, 1280, 1920, 2560, 3840]) {
        await page.setViewportSize({width, height: 900});
        const metrics = await cards.evaluateAll(nodes => ({
            narrowest: Math.min(...nodes.map(node => node.getBoundingClientRect().width)),
            overflow: document.documentElement.scrollWidth - innerWidth,
        }));
        expect(metrics.narrowest, 'profile width at ' + width).toBeGreaterThanOrEqual(258);
        expect(metrics.overflow, 'horizontal overflow at ' + width).toBeLessThanOrEqual(1);
    }
    const weaver = cards.filter({has: page.getByRole('heading', {name: 'Weaver 1', exact: true})});
    await expect(weaver.getByRole('link', {name: 'Meet the maker'})).toHaveAttribute('href', /\/makers\/weaver-1$/);
    await expect(weaver.getByRole('link', {name: '+ Follow', exact: true})).toHaveAttribute('href', /maker=weaver-1&follow=1/);
});
