import {expect, test, type Page} from '@playwright/test';
import {readFileSync} from 'node:fs';

test.use({serviceWorkers:'block', reducedMotion:'reduce'});

async function community(page: Page, role: 'member' | 'guest' | 'author') {
    const html = readFileSync('storage/framework/testing/marketplace-console/community-' + role + '.html', 'utf8');
    let writes = 0;
    await page.route('**/*', route => {
        const url = new URL(route.request().url());
        if (url.hostname !== '127.0.0.1') return route.abort();
        if (route.request().method() === 'POST') {
            if (!url.pathname.endsWith('/follow')) return route.abort();
            writes++;
            return writes === 1 ? route.abort() : route.fulfill({json:{selected:true}});
        }
        if (url.pathname !== '/stories') return route.continue();
        return route.fulfill({contentType:'text/html; charset=utf-8',
            body:html.replace(/https?:\/\/(marketsandmakers\.test|app\.theeverbranch\.test|localhost)/g, url.origin)});
    });
    await page.goto('/stories');
    await expect(page.locator('html')).toHaveAttribute('data-market-tent', '');
    await page.evaluate(() => document.fonts.ready);
    return () => writes;
}

test('Community fits from a narrow screen to desktop, with readable controls and no streams in reduced motion', async ({page}) => {
    await community(page, 'member');
    await expect(page.locator('#feed video')).toHaveCount(0);
    await expect(page.locator('.story-video .post-title a')).toHaveCSS('color', 'rgb(31, 55, 43)');
    await expect(page.locator('.story-video .post-clip')).toHaveAttribute('href', /\/watch\/\d+$/);
    await page.locator('#feed header .post-author strong').first().evaluate(el => el.textContent = 'South Carolina woodworkers and stoneware artists collective');
    for (const width of [320,375,390,700,701,1000,1001,1440]) {
        await page.setViewportSize({width,height:844});
        expect(await page.evaluate(() => {
            const size = (e: Element) => e.getBoundingClientRect();
            const small = Array.from(document.querySelectorAll('.stories-filter a,.video-heart,.video-chat,.follow-action,.story-like,.story-comment,.story-share>summary,.story-compose>summary'))
                .filter(el => size(el).width > 0 && (size(el).width < 43.9 || size(el).height < 43.9));
            const overlaps = Array.from(document.querySelectorAll('#feed .craft-post')).some(card =>
                size(card.querySelector('.post-author')!).right > size(card.querySelector('.follow-action')!).left + 1);
            return {overflow:document.documentElement.scrollWidth > innerWidth+1, small:small.map(el=>el.className), overlaps};
        }), String(width)).toEqual({overflow:false,small:[],overlaps:false});
        await expect(page.locator('[data-friend-widget]:visible')).toHaveCount(1);
    }
    await expect(page.locator('#feed')).toHaveCSS('width', '566px');
});

test('a guest keeps original destinations without an empty suggestions panel', async ({page}) => {
    await community(page, 'guest');
    await expect(page.locator('.story-compose, .stories-shoppers')).toHaveCount(0);
    await expect(page.locator('#feed .follow-action').first()).toHaveAccessibleName(/Sign in to follow/);
    await expect(page.locator('#feed .post-clip')).toHaveAttribute('data-story-video', /story_revision=2/);
});

test('follow retries in place and updates all cards for the same shop', async ({page}) => {
    const writes = await community(page, 'member');
    const buttons = page.locator('[data-story-follow] .follow-action');
    expect(await buttons.count()).toBeGreaterThan(1);
    await buttons.first().click();
    await expect(page.locator('[data-story-follow] [role=status]').first()).toContainText('Try again');
    await expect(buttons.first()).toHaveText('Follow');
    await buttons.first().click();
    await expect(buttons.last()).toHaveText('Following');
    await expect(buttons.first()).toHaveAttribute('aria-pressed', 'true');
    expect(writes()).toBe(2);
    await expect(page).toHaveURL(/\/stories$/);
});

test('a maker chooses a posting identity, adds or removes a photo and keeps their personal draft', async ({page}) => {
    await page.setViewportSize({width:375,height:780});
    await community(page, 'author');
    const editor = page.locator('dialog.story-editor');
    await expect(editor).toBeVisible();
    const name = editor.locator('[name=public_name]');
    await expect(name).toBeVisible();
    await expect(name).toHaveCSS('border-top-width','0px');
    const identity = editor.locator('.writing-as');
    await expect(identity).toHaveCSS('flex-direction', 'row');
    expect((await identity.boundingBox())!.height).toBeLessThan(72);
    const body = editor.locator('textarea');
    await body.fill('A new glaze for Saturday');
    await editor.getByRole('button', {name:'Shop or market'}).click();
    await expect(body).toBeHidden();
    await expect(editor.getByRole('link', {name:'Add video'})).toBeVisible();
    await editor.getByRole('button',{name:'Personal', exact:true}).click();
    await editor.locator('form summary').click();
    await editor.locator('input[type=file]').setInputFiles('public/images/marketplace/categories/ceramics.jpg');
    await expect(editor.locator('.story-photo-preview')).toBeVisible();
    await expect(editor.locator('[name=feature_consent]')).not.toBeChecked();
    await editor.getByRole('button',{name:'Remove photo'}).click();
    await expect(editor.locator('[name=alt]')).not.toHaveAttribute('required','');
    await editor.getByRole('button',{name:'Close'}).click();
    const trigger = page.locator('.story-compose>summary');
    await trigger.focus();
    await page.keyboard.press('Enter');
    await expect(body).toHaveValue('A new glaze for Saturday');
    await page.keyboard.press('Escape');
    await expect(trigger).toBeFocused();
    await expect(trigger).toHaveCSS('outline-color', 'rgb(53, 98, 75)');
});
