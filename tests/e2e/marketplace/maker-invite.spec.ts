import { expect, test } from '@playwright/test';

test.use({ serviceWorkers: 'block' });

test('the maker QR opens signup with optional guest browsing and app instructions', async ({ page, isMobile }) => {
    await page.goto('/qa/maker-invite');
    const signup = page.locator('.maker-invite-entry');
    const form = signup.locator('#community-access');
    await expect(form).toHaveAttribute('action', /\/join\/maker$/);
    await expect(form).toHaveAttribute('method', 'post');
    await expect(form.locator('input[name=role]')).toHaveValue('maker');
    await expect(form.getByLabel('Email address')).toBeVisible();
    await expect(form.getByRole('button', { name: 'Email me a link' })).toBeEnabled();
    await expect(signup.getByRole('link', { name: 'Browse first' })).toHaveJSProperty('href', new URL('/', page.url()).href);
    await expect(page.locator('#install')).toHaveCount(0);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await signup.getByRole('link', { name: 'Get the app' }).click();
    await expect(page).toHaveURL(/\/get-app$/);
    await expect(page.locator('link[rel=manifest]')).toHaveAttribute('href', '/images/marketplace/app.webmanifest');
    await expect(page.getByRole('link', { name: 'Explore first' })).toHaveJSProperty('href', new URL('/', page.url()).href);
    await expect(page.getByRole('link', { name: 'Start my maker page' })).toHaveAttribute('href', /\/join\/maker$/);
    await expect(page.locator('input[type=email]')).toHaveCount(0);
    for (const path of ['markets', 'makers', 'watch']) {
        await expect(page.getByRole('navigation').locator('a[href$="/' + path + '"]')).toBeVisible();
    }
    await page.locator('#install summary').click();
    await expect(page.locator('[data-device]:visible')).toHaveCount(1);
    await expect(page.locator(isMobile ? '[data-device=ios]' : '[data-device=desktop]')).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
});

test('native install waits for a tap, can be declined and hides after installation', async ({ page }) => {
    await page.goto('/get-app');
    const action = page.locator('#install summary');
    const prompt = () => page.evaluate(() => {
        const event = Object.assign(new Event('beforeinstallprompt', { cancelable: true }), {
            prompt: async () => { document.body.dataset.prompted = 'yes'; },
            userChoice: Promise.resolve({ outcome: 'dismissed' }),
        });
        window.dispatchEvent(event);
        return event.defaultPrevented;
    });
    expect(await prompt()).toBe(true);
    await expect(page.locator('body')).not.toHaveAttribute('data-prompted', 'yes');
    await action.click();
    await expect(page.locator('body')).toHaveAttribute('data-prompted', 'yes');
    await expect(page.getByRole('status')).toContainText('exploring');
    await expect(page.getByRole('link', { name: 'Explore first' })).toBeVisible();
    await page.evaluate(() => window.dispatchEvent(new Event('appinstalled')));
    await expect(action).toBeHidden();
    await expect(page.getByRole('status')).toContainText('is installed');
});

test('the app opens without repeat install controls in standalone mode', async ({ page }) => {
    await page.addInitScript(() => Object.defineProperty(navigator, 'standalone', { value: true }));
    await page.goto('/get-app');
    await expect(page.locator('#install')).toBeHidden();
    await expect(page.getByRole('link', { name: 'Explore first' })).toBeVisible();
});
