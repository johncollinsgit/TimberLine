import { expect, test } from '@playwright/test';
import { readFileSync } from 'node:fs';

test.use({ serviceWorkers: 'block' });

test('maker can find a specific date, see offers and return through a date link', async ({page, baseURL}) => {
    const origin = new URL(baseURL!).origin;
    const fixture = readFileSync('storage/framework/testing/marketplace-console/maker-commands-markets.html', 'utf8')
        .replaceAll('https://marketsandmakers.test', origin).replaceAll('http://localhost', origin);
    const popup = readFileSync('storage/framework/testing/marketplace-console/maker-popup.html', 'utf8')
        .replaceAll('https://marketsandmakers.test', origin).replaceAll('http://localhost', origin);
    let response = popup;
    const errors: string[] = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/*', route => {
        const request = route.request();
        const url = new URL(request.url());
        if (request.method() !== 'GET') {
            errors.push(request.method());
            return route.abort();
        }
        if (url.origin !== origin) return route.abort();
        if (url.pathname === '/maker/1') return route.fulfill({contentType: 'text/html', body: fixture});
        if (/^\/markets\/\d+\/apply$/.test(url.pathname) && url.searchParams.get('popup') === '1')
            return route.fulfill({contentType: 'text/html', body: response});
        return route.continue();
    });
    for (const width of [320, 390, 1024]) {
        await page.setViewportSize({width, height: 820});
        await page.goto('/maker/1?tab=markets');
        const finder = page.locator('[data-event-finder]');
        const matches = finder.locator('[data-event-card]:visible');
        const search = finder.getByRole('searchbox');
        await expect(search).toBeVisible();
        await expect(finder.getByText('Booth fee · $45 per booth')).toBeVisible();
        await expect(finder.getByText('What will you demonstrate?')).toBeHidden();
        const apply = finder.getByRole('link', {name: 'Apply as a maker'});
        await expect(apply).toHaveAttribute('aria-haspopup', 'dialog');
        const cardBounds = (await apply.locator('xpath=ancestor::article').boundingBox())!;
        const buttonBounds = (await apply.boundingBox())!;
        expect(cardBounds.x + cardBounds.width - buttonBounds.x - buttonBounds.width).toBeLessThan(22);
        expect(cardBounds.y + cardBounds.height - buttonBounds.y - buttonBounds.height).toBeLessThan(22);
        expect(buttonBounds.height).toBeGreaterThanOrEqual(44);
        await apply.click();
        const dialog = page.getByRole('dialog', {name: 'Maker application'});
        await expect(dialog).toBeVisible();
        const form = dialog.frameLocator('iframe');
        await expect(form.getByText('What will you demonstrate?')).toBeVisible();
        await expect(form.locator('[name="answers[price_range]"]')).toBeVisible();
        await expect(form.locator('#maker-application')).toHaveAttribute('action', /popup=1/);
        await expect.poll(() => form.locator('html').evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
        await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
        await form.locator('[name=answer]').fill('Throwing a tall vase');
        await form.locator('#answer-price_range').fill('15 to 45');
        const terms = form.locator('label:has([name=agree])');
        expect((await terms.boundingBox())!.height).toBeGreaterThanOrEqual(44);
        await terms.click({position: {x: 8, y: 8}});
        await expect(terms.getByRole('checkbox')).toBeChecked();
        await form.locator('[name="answer"]').press('Escape');
        await expect(dialog).toBeHidden();
        await expect(apply).toBeFocused();
        await expect(page.locator('[data-application-dialog] iframe')).toHaveCount(0);
        await apply.click();
        await expect(form.locator('[name=answer]')).toHaveValue('Throwing a tall vase');
        await expect(form.locator('#answer-price_range')).toHaveValue('15 to 45');
        await expect(form.locator('[name=agree]')).not.toBeChecked();
        await dialog.getByRole('button', {name:'Close application'}).click();
        await expect(page.locator('[data-application-dialog] iframe')).toHaveCount(0);
        expect(await page.evaluate(() => JSON.stringify([localStorage, sessionStorage]))).not.toContain('Throwing a tall vase');
        // A changed owner, date or revision is supplied a new scope by the server.
        response = popup.replace(/data-answer-scope="[^"]+"/, 'data-answer-scope="different"');
        await apply.click();
        await expect(form.locator('[name=answer]')).toHaveValue('');
        await expect(form.locator('#answer-price_range')).toHaveValue('');
        await dialog.getByRole('button', {name:'Close application'}).click();
        response = popup;
        await search.fill('riverbank');
        await expect(matches).toHaveCount(1);
        const image = matches.locator('img');
        await expect(image).toHaveAttribute('src', /categories\/vegetables\.jpg$/);
        await expect(image).toHaveJSProperty('loading', 'eager');
        await expect.poll(() => image.evaluate((el: HTMLImageElement) => el.naturalWidth)).toBeGreaterThan(0);
        await matches.getByText('All 2 dates').click();
        await expect(matches.locator('.me-dates a')).toHaveCount(2);
        await search.fill('Jan 9 Easley');
        await expect(matches).toHaveCount(1);
        await expect(matches.locator('.me-link')).toHaveAttribute('href', /fixture-riverbank-9$/);
        await expect(finder.locator('.me-dates')).toHaveCount(0);
        const target = await finder.locator('[data-event-card]').filter({has: page.locator('[href$="fixture-riverbank-19"]')}).getAttribute('id');
        await finder.getByRole('button', {name:'My events'}).click();
        await finder.getByRole('button', {name:'Show all events'}).click();
        await finder.getByRole('button', {name:'My events'}).click();
        await expect(finder.getByText('Accept invitation')).toBeVisible();
        await expect(finder.getByText('Apply as a maker')).toBeHidden();
        await page.goto('/maker/1?tab=markets#' + target);
        await expect(page.locator('#' + target)).toBeVisible();
        await expect(search).toHaveValue('');
        await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
        await finder.locator('.me-tools summary').click();
        await expect(finder.getByRole('link', {name:'Pickups'})).toBeVisible();
        await page.keyboard.press('Escape');
        await expect(finder.getByRole('link', {name:'Pickups'})).toBeHidden();
    }
    expect(errors).toEqual([]);
});

test('filtering restores a market cover after an interrupted first request', async ({page, baseURL}) => {
    const origin = new URL(baseURL!).origin;
    const html = readFileSync('storage/framework/testing/marketplace-console/maker-commands-markets.html', 'utf8')
        .replaceAll('https://marketsandmakers.test', origin).replaceAll('http://localhost', origin);
    let interrupted = true;
    let attempts = 0;
    await page.route('**/*', route => {
        const url = new URL(route.request().url());
        if (url.origin !== origin || route.request().method() !== 'GET') return route.abort();
        if (url.pathname === '/maker/1') return route.fulfill({contentType: 'text/html', body: html});
        if (url.pathname.endsWith('/categories/vegetables.jpg')) {
            attempts++;
            if (interrupted) return route.abort('connectionreset');
        }
        return route.continue();
    });
    await page.goto('/maker/1?tab=markets');
    const card = page.locator('[data-event-card]:visible').filter({hasText: 'Riverbank Growers Market'});
    const cover = card.locator('img');
    await card.scrollIntoViewIfNeeded();
    await expect(cover).toHaveJSProperty('hidden', true);
    const search = page.locator('[data-event-search]');
    await search.fill('fixture');
    await expect(card).toHaveCount(0);
    interrupted = false;
    const initial = attempts;
    await search.fill('riverbank');
    await expect(cover).toBeVisible();
    await expect.poll(() => cover.evaluate((el: HTMLImageElement) => el.naturalWidth)).toBeGreaterThan(0);
    expect(attempts).toBe(initial + 1);
});

test('pickup setup restores a complete cutoff for this revision and refreshes the checkout preview', async ({page, baseURL}) => {
    const origin = new URL(baseURL!).origin;
    const fixture = readFileSync('storage/framework/testing/marketplace-console/maker-delivery.html', 'utf8')
        .replaceAll('https://marketsandmakers.test', origin).replaceAll('http://localhost', origin);
    await page.route('**/*', route => {
        const url = new URL(route.request().url());
        if (url.origin !== origin || route.request().method() !== 'GET') return route.abort();
        if (url.pathname === '/maker/1/delivery') return route.fulfill({contentType:'text/html', body:fixture});
        return route.continue();
    });
    await page.goto('/maker/1/delivery');
    const days = page.locator('[name=order_days_before]');
    const time = page.locator('[name=order_time]');
    const preview = page.locator('#event-order-help [data-lead]');
    await page.locator('[name=method][value=pickup]').check();
    await days.fill('2');
    await time.fill('00:03');
    await expect(preview).toContainText('previous day');
    const message = await preview.innerText();
    await page.reload();
    await expect(days).toHaveValue('2');
    await expect(time).toHaveValue('00:03');
    await expect(preview).toHaveText(message);
    await days.fill('');
    await page.reload();
    await expect(days).toHaveValue('');
    await expect(time).toHaveValue('');
    await days.fill('91');
    await time.fill('10:15');
    await page.reload();
    await expect(days).toHaveValue('');
    await expect(time).toHaveValue('');
    await days.fill('1');
    await time.fill('10:15');
    await page.locator('[name=method][value=shipping]').check();
    await page.reload();
    await expect(days).toBeDisabled();
    await expect(time).toBeDisabled();
    await expect(time).toHaveValue('');
});

test('pickup hours follow the server clock and only the expiring option closes', async ({page, baseURL}) => {
    const origin = new URL(baseURL!).origin;
    const read = (name: string) => readFileSync('storage/framework/testing/marketplace-console/' + name + '.html', 'utf8')
        .replaceAll('https://marketsandmakers.test', origin).replaceAll('http://localhost', origin);
    const clock = read('maker-pickup-clock');
    const html = read('maker-commands-markets').replace('</body>',
        '<div class="delivery-option">' + clock + '<button>Pickup</button></div>' +
        '<div class="delivery-option"><button>Ship</button></div></body>');
    await page.route('**/*', route => {
        const url = new URL(route.request().url());
        if (url.origin !== origin || route.request().method() !== 'GET') return route.abort();
        if (url.pathname === '/clock') return route.fulfill({contentType: 'text/html', body: html});
        return route.continue();
    });
    await page.emulateMedia({reducedMotion:'reduce'});
    await page.clock.install({time: new Date('2032-02-01T08:00:00Z')});
    await page.goto('/clock');
    const option = page.locator('.delivery-option').first();
    await expect(option.locator('[data-remaining]')).toHaveText(/m \d+s left/);
    await expect(option.locator('.pickup-hand')).toHaveCSS('animation-name', 'none');
    await page.clock.fastForward(120000);
    await expect(option.getByRole('button')).toBeEnabled();
    await page.clock.fastForward(62000);
    await expect(option.locator('[data-remaining]')).toHaveText('Pickup orders closed');
    await expect(option.getByRole('button')).toBeDisabled();
    await expect(page.locator('.delivery-option').last().getByRole('button')).toBeEnabled();
});
