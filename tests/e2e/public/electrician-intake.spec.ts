import { test, expect } from '@playwright/test';
for (const path of ['/platform/request-access', '/platform/demo']) {
    test(`electrician can select the supported industry on ${path}`, async ({ page }) => {
        const posts: string[] = [];
        await page.route('**/*', route => {
            const req = route.request();
            if (req.method() !== 'GET') { posts.push(req.url()); return route.fulfill({status: 204, body: ''}); }
            if (new URL(req.url()).hostname !== '127.0.0.1') return route.abort();
            return route.continue();
        });
        await page.goto(path);
        await page.getByLabel('Business type', { exact: true }).selectOption('electrician');
        await expect(page.getByLabel('Business type', { exact: true })).toHaveValue('electrician');
        if (path === '/platform/request-access') {
            await expect(page.getByRole('checkbox', { name: 'My business is based in the United States.' })).toHaveJSProperty('required', true);
            await expect(page.locator('[data-public-offer]')).toBeVisible();
            await expect(page.locator('[data-public-offer]')).toContainText('Additional text, email, and AI usage fees may apply.');
        } else {
            await expect(page.locator('[name=us_business]')).toHaveCount(0);
            await expect(page.getByRole('heading', { name: 'See Everbranch in action.' })).toBeVisible();
        }
        expect(posts).toEqual([]);
    });
}

test('public plan consultations and Enterprise pricing require a US business', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.route('**/*', route => {
        const request = route.request();
        return request.method() === 'GET' && new URL(request.url()).hostname === '127.0.0.1'
            ? route.continue() : route.abort();
    });
    await page.goto('/platform/contact');
    await expect(page.locator('[name=us_business]')).toHaveCount(0);
    for (const offer of ['solo', 'signature', 'enterprise']) {
        const mobile = page.viewportSize()!.width < 500;
        if (offer === 'enterprise' && mobile) await page.setViewportSize({ width: 320, height: 800 });
        await page.goto('/platform/contact?intent=walkthrough&offer=' + offer);
        const form = page.locator('.fb-contact-form');
        expect(await form.evaluate(element => element.closest('[data-reveal], [data-premium-surface]') === null),
            'The consultation form must stay still while visitors tap its controls').toBe(true);
        if (offer === 'enterprise') {
            await expect(page.getByRole('heading', { name: 'Tell us about your team' })).toBeVisible();
            await expect(page.getByText('Priced per department workspace. Unlimited seats per department.')).toBeVisible();
            await expect(form.locator('[name=source_page]')).toHaveValue('everbranch_walkthrough_enterprise');
            const submit = form.getByRole('button', { name: 'Request Enterprise pricing' });
            await expect(submit).toBeVisible();
            expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(page.viewportSize()!.width + 1);
            const box = (await submit.boundingBox())!;
            expect(box.height).toBeGreaterThanOrEqual(48);
            expect(box.x + box.width).toBeLessThanOrEqual(page.viewportSize()!.width + 1);
        }
        await form.locator('[name=name]').fill('Fictional Contractor');
        await form.locator('[name=email]').fill('contractor@example.test');
        await form.locator('[name=pain_point]').fill('Organize service calls.');
        const confirmation = form.getByRole('checkbox', { name: 'My business is based in the United States.' });
        await expect(confirmation).not.toBeChecked();
        expect(await form.evaluate((element: HTMLFormElement) => element.checkValidity())).toBe(false);
        const confirmationLabel = form.getByText('My business is based in the United States.', { exact: true });
        if (mobile) await confirmationLabel.tap();
        else await confirmationLabel.click();
        await expect(confirmation).toBeChecked();
        expect(await form.evaluate((element: HTMLFormElement) => element.checkValidity())).toBe(true);
    }
});
