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
    const count = page.locator('.story-video .video-views');
    await expect(count).toHaveText('125 views');
    await expect(count).toHaveCSS('opacity', '1');
    await expect(count).toHaveCSS('font-size', '15px');
    await expect(page.locator('.story-video .post-title a')).toHaveCSS('color', 'rgb(31, 55, 43)');
    await expect(page.locator('.story-video .post-clip')).toHaveAttribute('href', /\/watch\/\d+$/);
    await page.locator('#feed header .post-author strong').first().evaluate(el => el.textContent = 'South Carolina woodworkers and stoneware artists collective');
    for (const width of [320,375,390,700,701,1000,1001,1440,1920]) {
        await page.setViewportSize({width,height:844});
        expect(await page.evaluate(() => {
            const size = (e: Element) => e.getBoundingClientRect();
            const small = Array.from(document.querySelectorAll('.stories-filter a,.video-heart,.video-chat,.follow-action,.story-like,.story-comment,.story-share>summary,.story-compose>summary'))
                .filter(el => size(el).width > 0 && (size(el).width < 43.9 || size(el).height < 43.9));
            const overlaps = Array.from(document.querySelectorAll('#feed .craft-post')).some(card =>
                size(card.querySelector('.post-author')!).right > size(card.querySelector('.follow-action')!).left + 1);
            return {overflow:document.documentElement.scrollWidth > innerWidth+1, small:small.map(el=>el.className), overlaps};
        }), String(width)).toEqual({overflow:false,small:[],overlaps:false});
        const edges = await page.locator('#feed .story-video').first().evaluate(card =>
            ['.post-clip', '.post-title h2', '.video-views', '.story-preview small'].map(selector =>
                card.querySelector(selector)!.getBoundingClientRect().left));
        expect(Math.max(...edges) - Math.min(...edges), 'Feed alignment at ' + width + ' ' + edges.join(',')).toBeLessThanOrEqual(1);
        await expect(page.locator('[data-friend-widget]:visible')).toHaveCount(1);
    }
    await expect(page.locator('#feed')).toHaveCSS('width', '700px');
});

test('Follow sits beside the name even when the date is wider, with separate Share and Follow targets', async ({page}) => {
    await community(page, 'member');
    const card = page.locator('#feed .story-video').first();
    await card.locator('.post-author strong').evaluate(el => el.textContent = 'Clay');
    for (const width of [320,390,768,1440]) {
        await page.setViewportSize({width, height:840});
        // Compare the three targets in one layout frame as the responsive rails move.
        const [name,follow,share] = await card.evaluate(el =>
            ['.post-author strong','.follow-action','.post-share summary'].map(selector =>
                el.querySelector(selector)!.getBoundingClientRect().toJSON()));
        expect(name.width).toBeGreaterThan(0);
        expect(name.height).toBeGreaterThan(0);
        expect(follow.x - name.x - name.width).toBeGreaterThanOrEqual(0);
        expect(follow.x - name.x - name.width).toBeLessThan(12);
        expect(Math.abs(follow.y + follow.height/2 - name.y - name.height/2)).toBeLessThan(3);
        expect(follow.x + follow.width).toBeLessThanOrEqual(share.x);
        for (const target of [follow,share]) expect(Math.min(target.width, target.height)).toBeGreaterThanOrEqual(44);
    }
});

test('a video shares its own address without obscuring the post or opening a low-contrast panel', async ({page}) => {
    await page.addInitScript(() => {
        Object.defineProperty(navigator, 'share', {value:undefined});
        Object.defineProperty(navigator, 'clipboard', {value:{writeText: async (url:string) => { document.body.dataset.copied = url; }}});
    });
    await page.setViewportSize({width:320,height:750});
    await community(page, 'member');
    const card = page.locator('#feed .story-video').first();
    const button = card.getByLabel('Share video');
    const original = await button.boundingBox();
    await button.click();
    const link = card.getByRole('textbox', {name:'Link'});
    await expect(link).toHaveCSS('color','rgb(35, 63, 46)');
    await expect(link).toHaveCSS('background-color','rgb(255, 255, 255)');
    expect((await button.boundingBox())!.y).toBeCloseTo(original!.y,0);
    expect((await link.boundingBox())!.y).toBeGreaterThan(original!.y + original!.height);
    await card.getByRole('button',{name:'Copy link'}).click();
    await expect(page.locator('body')).toHaveAttribute('data-copied', (await card.locator('.post-clip').getAttribute('href'))!);
    await expect(card.locator('.post-share [role=status]')).toHaveText('Link copied');
    await button.click();
    await expect(link).toBeHidden();
});

test('a guest keeps original destinations without an empty suggestions panel', async ({page}) => {
    await community(page, 'guest');
    const join = page.locator('.stream-join a');
    await expect(join).toHaveAttribute('href', /join\/shopper.*return_to=following/);
    await expect(join).toBeInViewport();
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

test('Desktop Community shortcut opens the same draft and gives focus back on dismissal', async ({page}) => {
    await page.setViewportSize({width:1440,height:900});
    await community(page, 'member');
    const heading = page.locator('.stream-heading h1');
    const shortcut = page.locator('[data-stream-create]');
    const editor = page.locator('dialog.story-editor');
    await expect(heading).toBeVisible();
    await shortcut.click();
    await editor.locator('textarea').fill('See you at the pottery booth!');
    await page.keyboard.press('Escape');
    await expect(shortcut).toBeFocused();
    await page.locator('.story-compose > summary').click();
    await expect(editor.locator('textarea')).toHaveValue('See you at the pottery booth!');
    await page.keyboard.press('Escape');
    await page.setViewportSize({width:390,height:844});
    await expect(shortcut).toBeHidden();
    await expect(page.locator('.story-compose > summary')).toBeVisible();
});

test('Community opens on the feed with one set of navigation and a direct photo action', async ({page}) => {
    await community(page, 'member');
    await expect(page.locator('.stories-filter a')).toHaveText(['For you', 'Following', 'Circles']);
    await expect(page.locator('.stories-filter a').last()).toHaveAttribute('href', /network#circles$/);
    for (const width of [320,390,700,701,900,1001,1440]) {
        await page.setViewportSize({width,height:844});
        const phone = width <= 700;
        const menu = page.locator('.site-header .market-tabs');
        await expect(page.locator('a[href$="/community/people"]:visible')).toHaveCount(1);
        await expect(page.locator('a.stream-date:visible').first()).toHaveAttribute('href',/markets\/upcoming-tr$/);
        await expect(page.locator('.stream-dates')).toHaveCount(1);
        const media = page.locator('#feed article').first();
        await expect(media).toBeInViewport();
        const box = await media.boundingBox();
        const bar = await page.locator('.story-compose>summary').boundingBox();
        expect(Math.abs(box!.x - bar!.x)).toBeLessThan(1);
        expect(Math.abs(box!.width - bar!.width)).toBeLessThan(1);
        if (phone) {
            expect(box!.y).toBeLessThan(195);
            await expect(page.locator('.stories-inbox')).toBeVisible();
            await expect(menu.getByRole('link')).toHaveCount(5);
            await expect(menu).toHaveCSS('position', 'fixed');
            await page.evaluate(()=>scrollTo({top:480,behavior:'instant'}));
            await expect(menu).toBeInViewport({ratio:0.99});
            await page.evaluate(()=>scrollTo({top:0,behavior:'instant'}));
        }
        if (width > 1000) {
            for (const side of ['.stories-shortcuts','.stories-neighbors']) await expect(page.locator(side)).toHaveCSS('position','sticky');
            await expect(page.getByRole('navigation',{name:'Community shortcuts'}).getByText('My profile')).toBeVisible();
        }
    }
    const shortcut = page.getByRole('button', {name:'Add a photo to a personal post'});
    const [picker] = await Promise.all([page.waitForEvent('filechooser'), shortcut.click()]);
    await picker.setFiles('public/images/marketplace/categories/ceramics.jpg');
    await expect(page.locator('dialog.story-editor .story-photo-preview')).toBeVisible();
    await expect(page.locator('dialog.story-editor [name=feature_consent]')).not.toBeChecked();
    await page.keyboard.press('Escape');
    await expect(shortcut).toBeFocused();
});
