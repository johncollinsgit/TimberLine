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
    for (const width of [320, 390, 768, 1280, 1920, 2560, 3840]) {
        await page.setViewportSize({width, height: 900});
        const metrics = await cards.evaluateAll(nodes => ({
            narrowest: Math.min(...nodes.map(node => node.getBoundingClientRect().width)),
            clipped: nodes.some(node => {
                const intro = node.querySelector<HTMLElement>('.directory-story p');
                return !intro || intro.scrollHeight > intro.clientHeight + 1 || intro.scrollWidth > intro.clientWidth + 1;
            }),
            overflow: document.documentElement.scrollWidth - innerWidth,
            bounds: nodes.map(node => node.getBoundingClientRect().toJSON()),
            controls: nodes.map(node => Array.from(node.querySelectorAll('.directory-actions a'), link => {
                const rect = link.getBoundingClientRect();
                return rect.height >= 44 && rect.width >= 44 && link.scrollWidth <= link.clientWidth + 1;
            })),
        }));
        if (width <= 560) {
            const [first, second, third] = metrics.bounds;
            expect(metrics.narrowest).toBeGreaterThanOrEqual(140);
            expect(first.top).toBe(second.top);
            expect(first.right).toBeLessThan(second.left);
            expect(first.bottom).toBeLessThan(third.top);
            expect(third.left).toBe(first.left);
        } else {
            expect(metrics.narrowest, 'profile width at ' + width).toBeGreaterThanOrEqual(258);
        }
        for (const actions of metrics.controls) expect(actions, 'Visit and Follow at ' + width).toEqual([true, true]);
        expect(metrics.clipped, 'complete introductions at ' + width).toBe(false);
        expect(metrics.overflow, 'horizontal overflow at ' + width).toBeLessThanOrEqual(1);
    }
    const weaver = cards.filter({has: page.getByRole('heading', {name: 'Weaver 1', exact: true})});
    const portrait = weaver.getByRole('link', {name: 'Meet Weaver 1', exact: true});
    await expect(portrait.locator('.craft-avatar')).toBeVisible();
    await expect(portrait).toHaveAttribute('href', /\/makers\/weaver-1$/);
    await expect(weaver.getByRole('link', {name: 'Visit shop for Weaver 1', exact: true})).toHaveAttribute('href', /\/makers\/weaver-1$/);
    await expect(weaver.getByRole('link', {name: 'Follow Weaver 1', exact: true})).toHaveAttribute('href', /maker=weaver-1&follow=1/);
});
