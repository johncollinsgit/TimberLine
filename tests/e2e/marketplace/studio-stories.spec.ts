import { test, expect, Page } from '@playwright/test';
import fs from 'node:fs';

test.use({ serviceWorkers: 'block' });

// Real responses rendered by Laravel. CommunityTest and SocialNetworkTest exercise persistence and moderation.
async function show(page: Page, file: string) {
    const origin = test.info().project.use.baseURL ?? 'http://127.0.0.1:4178';
    const html = fs.readFileSync('storage/framework/testing/marketplace-console/story-'+file+'.html', 'utf8')
        .replaceAll('https://marketsandmakers.test', origin)
        .replaceAll('https://app.theeverbranch.test', origin);
    await page.route('**/*', route => {
        const request = route.request();
        const url = new URL(request.url());
        if (url.protocol === 'blob:') return route.continue();
        if (url.hostname !== '127.0.0.1' || request.method() !== 'GET') return route.abort();
        if (request.isNavigationRequest()) return route.fulfill({contentType: 'text/html; charset=utf-8', body: html});
        return route.continue();
    });
    await page.goto('/story/'+file);
}

async function fits(page: Page) {
    await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(1);
}

test('photo validation, removal, journal recovery and a reachable review button', async ({page, isMobile}) => {
    if (isMobile) await page.setViewportSize({width: 320, height: 680});
    await show(page, 'maker');
    const form = page.locator('[data-studio-post]');
    const key = await form.locator('[name=request_key]').inputValue();
    await expect(page.getByRole('link', {name:'Create a clip'})).toHaveAttribute('href', /\/studio\/new$/);
    await form.locator('[name=photo]').setInputFiles('public/images/marketplace/categories/ceramics.jpg');
    await expect(form.getByAltText('Selected photo')).toBeVisible();
    await expect(form.getByLabel('Describe your photo')).toHaveJSProperty('required',true);
    await form.getByRole('button', {name:'Remove photo'}).click();
    await expect(form.getByAltText('Selected photo')).toBeHidden();
    await form.getByText('Studio journal', {exact:true}).click();
    await form.getByLabel('Journal title').fill('At the wheel');
    await form.getByLabel('Your update').fill('Bowls by the dozen.');
    await form.getByLabel('Link a market').selectOption({index:1});
    await expect(form.locator('[data-market-label]')).toContainText('Booth B4');
    const product = form.locator('[data-pick-product]');
    // The mobile viewport shifts when the journal keyboard closes and the booth label appears.
    await form.getByLabel('Your update').blur();
    await product.scrollIntoViewIfNeeded();
    if (isMobile) await product.tap();
    else await product.click();
    const picker = page.getByRole('dialog', {name:'Link a product'});
    await expect(picker).toBeVisible();
    await picker.getByRole('button', {name:/Test market mug/}).click();
    await expect(product).toContainText('Test market mug');
    await page.reload();
    await expect(form.getByText('Draft restored.')).toBeVisible();
    await expect(form.locator('[name=request_key]')).toHaveValue(key);
    await expect(product).toContainText('Test market mug');
    await expect(form.getByLabel('Journal title')).toHaveValue('At the wheel');
    await expect(form.getByLabel('Your update')).toHaveValue('Bowls by the dozen.');
    await expect(form.locator('[data-market-label]')).toContainText('Booth B4');
    await fits(page);
    await form.evaluate(el => el.addEventListener('submit', event => {
        event.preventDefault();
        const data = new FormData(el as HTMLFormElement);
        el.setAttribute('data-checked', data.get('story_format')+' '+data.get('product'));
    }, {once:true}));
    await form.getByRole('button', {name:'Submit for review'}).click();
    await expect(form).toHaveAttribute('data-checked', /^journal marketplace:\d+$/);
});

test('market story switches fields and offers only confirmed makers', async ({page}) => {
    await show(page, 'organizer');
    const form = page.locator('[data-studio-post]');
    const vendor = form.locator('select[name=vendor]');
    await expect(vendor).toHaveJSProperty('required',true);
    await expect(vendor.locator('option')).toHaveCount(2);
    await vendor.selectOption({index:1});
    await expect(vendor.locator('option:checked')).toContainText('Booth B4');
    await form.getByText('Quick post', {exact:true}).click();
    await expect(vendor).toHaveJSProperty('required',false);
    await expect(form.locator('[name=product]')).toHaveCount(0);
    await fits(page);
});

test('recap leaves out outdated booth instructions', async ({page}) => {
    await show(page, 'recap');
    const form = page.locator('[data-studio-post]');
    const picker = form.locator('[data-recap-picker]');
    await expect(form.locator('[name=story_format]')).toHaveValue('recap');
    await picker.locator('summary').click();
    await expect(picker).not.toContainText('Booth B4');
    const maker = picker.getByRole('checkbox', {name:'Fieldwork test maker', exact:true});
    await maker.check();
    await expect(picker.locator('summary')).toContainText('1 selected');
    expect(await form.evaluate(el => new FormData(el as HTMLFormElement).getAll('vendors[]'))).toEqual([await maker.inputValue()]);
    await fits(page);
});

test('a friend request is immediately actionable', async ({page}) => {
    await show(page,'request');
    await expect(page.getByRole('button',{name:'Accept request'})).toBeInViewport();
    await expect(page.getByRole('button',{name:'Decline'})).toBeInViewport();
    await expect(page.locator('button[value=block]')).toBeHidden();
    await fits(page);
});

test('private connections, separate blocking, Top 8 and alert choices', async ({page}) => {
    await show(page,'friend');
    await expect(page.getByText('This friendship is private.')).toBeVisible();
    await expect(page.locator('[value=remove]')).toBeHidden();
    await page.getByText('Remove or block').click();
    await expect(page.locator('[value=block]')).toBeVisible();
    await page.getByRole('link',{name:'Settings', exact:true}).click();
    await expect(page.locator('input[name=share_passport]')).not.toBeChecked();
    await page.locator('input[name=notify_friend]').uncheck();
    await page.getByRole('link',{name:'Circles', exact:true}).click();
    await expect(page.locator('#connections')).toBeHidden();
    await page.goBack();
    await expect(page.locator('#preferences')).toBeVisible();
    await expect(page.locator('input[name=notify_friend]')).not.toBeChecked();
    await expect(page.getByRole('link',{name:'Top 8',exact:true})).toHaveAttribute('href', /#favorite-makers$/);
    await fits(page);
});
