import {expect, test} from '@playwright/test';
import {readFileSync} from 'node:fs';

test.use({serviceWorkers: 'block'});

test('makers can filter, review, save and reopen a private plan without changing confirmed dates', async ({page}) => {
    const posts: URLSearchParams[] = [];
    const errors: string[] = [];
    page.on('pageerror', error => errors.push(error.message));
    const planPath = /^\/maker\/\d+\/markets\/plan$/;
    await page.route('**/*', route => {
        const request = route.request();
        const url = new URL(request.url());
        if (url.hostname !== '127.0.0.1') return route.abort();
        if (!planPath.test(url.pathname)) return request.method() === 'GET' ? route.continue() : route.abort();

        let step = posts.length ? 'return' : 'select';
        if (request.method() === 'POST') {
            const data = new URLSearchParams(request.postData() || '');
            posts.push(data);
            step = data.get('action') === 'review' ? 'review' : 'saved';
        }
        const html = readFileSync('storage/framework/testing/marketplace-console/plan-' + step + '.html', 'utf8')
            .replaceAll('https://marketsandmakers.test', url.origin)
            .replaceAll('http://localhost', url.origin);
        return route.fulfill({contentType:'text/html', body:html});
    });

    await page.goto('/maker/1/markets/plan');
    const plan = page.locator('[data-market-plan]');
    const dates = plan.locator('[data-plan-date]');
    const confirmed = dates.filter({hasText:'Greenville Saturday Market'});
    const chosen = dates.filter({hasText:'Travelers Rest Farmers Market'});
    const unchosen = dates.filter({hasText:'Greer Farmers Market'});
    const search = plan.locator('[data-plan-search]');
    const checkbox = chosen.getByRole('checkbox');
    const fits = async () => expect.poll(() => page.locator('html').evaluate(el => el.scrollWidth <= innerWidth + 1)).toBe(true);

    await expect(search).toBeVisible();
    await expect(dates).toHaveCount(3);
    await expect(confirmed.getByRole('checkbox')).toBeDisabled();
    await expect(confirmed.getByRole('checkbox')).toBeChecked();
    await expect(confirmed).toContainText('C8');
    await expect(checkbox).not.toBeChecked();
    await expect.poll(() => chosen.locator('img').evaluate((img: HTMLImageElement) => img.naturalWidth)).toBeGreaterThan(0);
    const revision = await plan.locator('input[name=revision]').inputValue();
    const value = await checkbox.inputValue();
    await fits();

    await search.fill('June');
    await expect(unchosen).toBeVisible();
    await expect(chosen).toBeHidden();
    await search.fill('Travelers Rest');
    await expect(confirmed).toBeHidden();
    await chosen.getByText('Travelers Rest Farmers Market').click();
    await expect(checkbox).toBeChecked();
    await expect(plan.locator('[data-plan-count]')).toContainText('1');
    await search.fill('no such market');
    await expect(plan.locator('[data-plan-none]')).toBeVisible();
    await plan.locator('[data-plan-reset]').click();
    await expect(search).toHaveValue('');
    await expect(unchosen).toBeVisible();
    await plan.locator('[data-plan-only]').click();
    await expect(unchosen).toBeHidden();
    await expect(confirmed).toBeVisible();
    await expect(checkbox).toBeChecked();
    expect(posts).toHaveLength(0);

    await plan.locator('button[value=review]').click();
    await expect(plan.locator('button[value=save]')).toBeVisible();
    await expect(dates).toHaveCount(2);
    await expect(chosen).toBeVisible();
    await expect(confirmed).toContainText('C8');
    expect(posts[0].get('action')).toBe('review');
    expect(posts[0].getAll('choices[]')).toEqual([value]);
    const receipt = await plan.locator('input[name=receipt]').inputValue();
    expect(receipt).toHaveLength(64);
    await fits();

    await plan.locator('button[value=save]').click();
    const edit = plan.getByRole('link', {name:'Edit dates'});
    await expect(edit).toBeVisible();
    expect(posts).toHaveLength(2);
    expect(posts[1].get('action')).toBe('save');
    expect(posts[1].get('receipt')).toBe(receipt);
    for (const post of posts) {
        expect(post.get('revision')).toBe(revision);
        expect(post.getAll('choices[]')).toEqual([value]);
        expect(post.get('_token')).toBeTruthy();
    }
    await expect(unchosen).toHaveCount(0);
    await expect(chosen.getByRole('link', {name:'Market details'})).toHaveAttribute('href', /\/markets\/travelers-rest-farmers-market$/);
    await fits();
    await edit.click();
    await expect(dates).toHaveCount(3);
    await expect(checkbox).toBeChecked();
    await expect(confirmed.getByRole('checkbox')).toBeDisabled();
    await expect(unchosen.getByRole('checkbox')).not.toBeChecked();
    await expect(plan.locator('input[name=revision]')).not.toHaveValue(revision);
    expect(errors).toEqual([]);
});
