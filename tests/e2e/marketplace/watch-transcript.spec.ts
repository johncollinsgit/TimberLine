import {test, expect, type Page} from '@playwright/test';
import {configureWatchFixture, expectPlayback} from './watch-media';

async function openGuide(page: Page, retry = false, clips = false) {
    const requests = {captions: 0, film: 0};
    const errors: string[] = [];
    let shopLoads = 0;
    page.on('pageerror', error => errors.push(error.message));
    page.on('request', request => {
        const path = new URL(request.url()).pathname;
        if (path.endsWith('/captions.vtt')) requests.captions++;
        if (path === '/qa/motion.mp4' || path === '/qa/motion.webm') requests.film++;
        if (path.endsWith('/shop')) shopLoads++;
    });
    // Media goes directly to the loopback server, including out-of-process
    // WebKit range requests. Keep interception confined to the retry test.
    await configureWatchFixture(page, 'player');
    if (retry) await page.route('**/captions.vtt', route => route.fulfill({status:503, body:''}), {times:1});
    await page.goto('/qa/guide' + (clips ? '?clips=1' : ''));
    return {requests, errors, guide:page.locator('[data-mm-guide]'), shopLoads:()=>shopLoads};
}

test('clips open muted, swipe between films and load comments, saves and shopping in place', async ({page, isMobile}) => {
    test.setTimeout(60_000);
    await page.addInitScript(() => {
        Object.defineProperty(navigator, 'share', {value:async ({url}: ShareData) => {
            document.body.dataset.sharedClip=url;
        }});
    });
    const {errors,shopLoads} = await openGuide(page,false,true);
    const active = page.locator('[data-clip][data-current]');
    const current = active.locator('[data-watch-player]');
    await expect(current).toHaveJSProperty('muted', true);
    await expect(active.locator('.clip-name')).toHaveText('Second studio film');
    const share=active.getByRole('button', {name:'Share video',exact:true});
    const profile=active.locator('.clip-maker');
    await expect(active.locator('.clip-top a')).toHaveCount(0);
    await expect(active.locator('.clip-maker .craft-avatar')).toBeVisible();
    await expect(page.locator('.clip-back')).toHaveAccessibleName('Back to Watch');
    await expect(page.locator(isMobile ? '.clip-back > svg' : '.clip-back .watch-tent img')).toBeVisible();
    if (isMobile) {
        await expect(page.locator('.clip-back .watch-tent')).toBeHidden();
        const back = page.locator('.clip-back');
        await expect(back.locator(':scope > svg')).toHaveCSS('color','rgb(255, 255, 255)');
        await expect(back).toHaveCSS('background-color',await share.evaluate(el=>getComputedStyle(el).backgroundColor));
        await expect(back).toHaveCSS('border-radius','50%');
        await expect(back).toHaveCSS('width','44px');
        await expect(back).toHaveCSS('height','44px');
        const bounds=await active.locator('.clip-screen').boundingBox();
        expect(bounds!.y).toBeCloseTo(0,0);
        expect(bounds!.height).toBeCloseTo(page.viewportSize()!.height,0);
        expect(bounds!.x).toBeCloseTo(0,0);
        expect(bounds!.width).toBeCloseTo(page.viewportSize()!.width,0);
        expect((await page.locator('.clip-back').boundingBox())!.width).toBeLessThanOrEqual(46);
    }
    await expect(active.locator('img[src*="markets-makers-wordmark"]')).toHaveCount(0);
    await expect(share).toBeInViewport();
    await expect(profile).toHaveAttribute('href', /\/makers\//);
    expect((await profile.boundingBox())!.y).toBeGreaterThan((await share.boundingBox())!.y);
    await share.click();
    await expect(page.locator('body')).toHaveAttribute('data-shared-clip', (await active.getAttribute('data-share-url'))!);
    const toggle=active.locator('button.clip-more');
    const comment=active.locator('button.clip-comment');
    const like = active.locator('[data-video-like]');
    const publicViews = active.locator('.clip-numbers [data-video-views]');
    const detailViews = active.locator('[data-sheet="more"] [data-video-views]');
    await expect(publicViews).toBeVisible();
    await expect(active.locator('[data-clip-followers]')).toBeVisible();
    await expect(detailViews).toBeHidden();
    await expect(page.locator('.market-masthead,.site-footer')).toHaveCount(0);
    await expect(like).toBeHidden();
    await page.route('**/watch/*/like', route => route.fulfill({json:{liked:true, likes:1}}));
    await expect(comment).toBeHidden();
    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-expanded','true');
    await expect(comment).toBeVisible();
    const saveButton = active.locator('[data-watch-save]');
    await expect(saveButton).toBeVisible();
    expect(await saveButton.evaluate(button => {
        const rect = button.getBoundingClientRect();
        const target = document.elementFromPoint(rect.x + rect.width / 2, rect.y + rect.height / 2);
        return {touchSize: rect.width >= 44 && rect.height >= 44, hit: !!target && button.contains(target)};
    })).toEqual({touchSize: true, hit: true});
    await like.click();
    await expect(like).toHaveText('1');
    await expect(like).toHaveAttribute('aria-pressed','true');
    await expect(active.locator('[data-watch-save]')).toHaveAttribute('aria-pressed','false');
    await toggle.click();
    await expect(comment).toBeHidden();
    await toggle.click();
    await comment.click();
    await expect(active.locator('[data-sheet="comment"] .film-comments')).toBeVisible();
    await page.keyboard.press('Escape');
    expect(shopLoads()).toBe(0);
    await active.locator('button.clip-shop').click();
    await expect(page.getByText('Saturday booth')).toBeVisible();
    await page.keyboard.press('Escape');
    await active.locator('[data-watch-save]').click();
    await expect(active.locator('[data-watch-save]')).toHaveAttribute('aria-pressed','true');
    await page.keyboard.press('ArrowDown');
    await expect(active.locator('.clip-name')).toHaveText('Throwing a cup');
    if (isMobile) {
        for (const size of [{width:360,height:800},{width:390,height:664}]) {
            await page.setViewportSize(size);
            await expect.poll(async()=>Math.round((await active.locator('.clip-screen').boundingBox())!.y)).toBe(0);
            await expect(active.locator('.clip-name')).toHaveText('Throwing a cup');
            expect((await active.locator('.clip-screen').boundingBox())!.width).toBeCloseTo(size.width,0);
        }
    }
    await expect(page.locator('[data-clip]').first().locator('[data-watch-player]')).toHaveJSProperty('paused',true);
    await expect(comment).toBeHidden();
    await expect(toggle).toHaveAttribute('aria-expanded', 'false');
    await expect(saveButton).toBeHidden();
    await share.click();
    await expect(page.locator('body')).toHaveAttribute('data-shared-clip', (await active.getAttribute('data-share-url'))!);
    // The expanded action menu occupies the space above the icons. Read the
    // public count on this clip while it is still visible to the viewer.
    await expect(publicViews).toBeVisible();
    const displayedViews = (await publicViews.innerText()).trim();
    expect(displayedViews).toMatch(/^\d[\d,]* views?$/);
    await toggle.click();
    await expect(publicViews).toBeHidden();
    await active.locator('button.clip-info').click();
    await expect(detailViews).toBeVisible();
    await expect(detailViews).toHaveText(displayedViews);
    await expect(active.locator('[data-mm-view="chapters"]')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(detailViews).toBeHidden();
    await toggle.click();
    await expect(publicViews).toBeVisible();
    await expect(publicViews).toHaveText(displayedViews);
    await page.keyboard.press('ArrowUp');
    await expect(active.locator('[data-watch-save]')).toHaveAttribute('aria-pressed','true');
    expect(errors).toEqual([]);
});

test('one timed product opens a small drawer and keeps a paused clip in place', async ({page}) => {
    const {errors, shopLoads} = await openGuide(page, false, true);
    const active = page.locator('[data-clip][data-current]');
    await page.keyboard.press('ArrowDown');
    await expect(active.locator('.clip-name')).toHaveText('Throwing a cup');
    const video = active.locator('video[data-watch-player]');
    await expectPlayback(video);
    // The tag is hidden at the opening frame too. A hidden tag alone can't tell us
    // the first seek finished before WebKit receives the next one.
    await expect.poll(() => video.evaluate((v: HTMLVideoElement) =>
        v.seekable.length ? v.seekable.end(v.seekable.length - 1) : 0
    )).toBeGreaterThanOrEqual(4.5);
    await video.evaluate((v: HTMLVideoElement) => v.pause());
    await expect(active.getByRole('button', {name:'Play (K)', exact:true})).toBeAttached();
    const seekPaused = async (seconds: number) => {
        await video.evaluate((v: HTMLVideoElement, time) => { v.currentTime = time; }, seconds);
        await expect.poll(() => video.evaluate((v: HTMLVideoElement) =>
            v.paused && !v.seeking ? v.currentTime : -1
        )).toBeCloseTo(seconds, 1);
    };
    const tag = active.locator('[data-clip-cues]');
    await seekPaused(1);
    await expect(tag).toBeHidden();
    await seekPaused(2.5);
    await expect(tag).toBeVisible();
    await expect(tag).toContainText('Studio test cup');
    await expect(tag).toContainText('$20.00');
    await expect(tag.locator('img')).toBeVisible();
    expect((await tag.boundingBox())!.y).toBeLessThan((await active.locator('.clip-maker').boundingBox())!.y);
    expect(shopLoads()).toBe(0);
    const id = await active.locator('[data-clip-product]').getAttribute('id');
    await page.route('**/watch/*/shop', route => route.fulfill({json:{html:
        '<div id="'+id+'" data-clip-product><a href="/products/studio-test-cup"><strong>Studio test cup</strong> 8 oz</a></div>'}}));
    await tag.click();
    const drawer = active.locator('dialog[data-sheet="shop"]');
    await expect(drawer.getByRole('link', {name:/8 oz/})).toBeVisible();
    await expect(drawer.locator('.clip-shop-maker')).toBeHidden();
    await expect(video).toHaveJSProperty('paused', true);
    await page.keyboard.press('Escape');
    await expect(video).toHaveJSProperty('paused', true);
    await seekPaused(4.5);
    await expect(tag).toBeHidden();
    await active.locator('button.clip-more').click();
    await active.locator('button.clip-shop').click();
    await expect(drawer.getByRole('link', {name:/8 oz/})).toBeVisible();
    await expect(drawer.locator('.clip-shop-maker')).toBeVisible();
    expect(errors).toEqual([]);
});

test('custom player starts on request and keeps playback controls accessible on narrow and wide screens', async ({page}) => {
    const {requests, errors} = await openGuide(page);
    const detail = page.locator('[data-film-detail]');
    const video = detail.locator('[data-watch-player]');
    const fits = () => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1);
    await expect(video).toHaveCount(0);
    expect(requests).toEqual({captions:0, film:0});
    await detail.getByRole('link', {name:'Play Throwing a cup'}).click();
    const controls = detail.getByRole('group', {name:'Throwing a cup video controls'});
    await expectPlayback(video);
    await controls.getByRole('button', {name:'Pause (K)'}).click();
    await expect(video).toHaveJSProperty('paused', true);
    await controls.press('5');
    await expect.poll(() => video.evaluate((v:HTMLVideoElement) => v.currentTime / v.duration)).toBeCloseTo(.5, 2);
    await controls.getByRole('button', {name:'Playback settings'}).click();
    const settings = controls.getByRole('group', {name:'Playback settings'});
    await settings.getByRole('combobox', {name:'Speed'}).selectOption('1.5');
    await expect(video).toHaveJSProperty('playbackRate', 1.5);
    await settings.getByRole('checkbox', {name:'Loop'}).check();
    await expect(video).toHaveJSProperty('loop', true);
    expect(await fits()).toBe(true);
    const captions = controls.getByRole('button', {name:'Captions (C)'});
    const enabled = await captions.getAttribute('aria-pressed') === 'true';
    await captions.click();
    await expect(captions).toHaveAttribute('aria-pressed', String(!enabled));
    await expect.poll(() => video.evaluate((v:HTMLVideoElement) => v.textTracks[0].mode !== 'disabled')).toBe(!enabled);
    await controls.press('Escape');
    await expect(settings).toBeHidden();
    await controls.press('t');
    await expect(detail).toHaveClass(/mm-theater/);
    expect(await fits()).toBe(true);
    await controls.press('Escape');
    await expect(detail).not.toHaveClass(/mm-theater/);
    expect(errors).toEqual([]);
});

test('the paused player timeline, chapter title and transcript follow exact native seek positions', async ({page}) => {
    const {guide, errors} = await openGuide(page);
    const detail = page.locator('[data-film-detail]');
    const video = detail.locator('[data-watch-player]');
    const seek = detail.getByRole('slider', {name:'Seek', exact:true});
    await guide.getByRole('button', {name:'Transcript'}).click();
    await expect(guide.getByText('Clay & water.')).toBeVisible();
    await detail.getByRole('link', {name:'Play Throwing a cup'}).click();
    await expectPlayback(video);
    await detail.getByRole('button', {name:'Pause (K)'}).click();
    for (const [seconds, chapter, cue] of [[7, 'Shaping the rim', '6.25'], [1, 'Preparing the clay', '0']] as const) {
        await video.evaluate((v: HTMLVideoElement, time) => { v.currentTime = time; }, seconds);
        await expect.poll(() => video.evaluate((v: HTMLVideoElement) => !v.seeking && v.paused)).toBe(true);
        await expect(seek).toHaveValue(String(seconds));
        await expect(seek).toHaveAttribute('aria-valuetext', new RegExp(chapter));
        await expect(guide.locator('[data-mm-cues] [aria-current="time"]')).toHaveAttribute('data-seconds', cue);
    }
    expect(errors).toEqual([]);
});

test('watch guide searches plain text, seeks between cues, chapters and products and follows playback', async ({page}) => {
    const {requests, errors, guide} = await openGuide(page);
    await guide.getByRole('button', {name:/Chapters/}).click();
    await expect(guide.locator('[data-mm-chapter]')).toHaveCount(2);
    expect(requests).toEqual({captions:0, film:0});
    await guide.getByRole('button', {name:'Transcript'}).click();
    const query = guide.getByRole('searchbox', {name:'Search transcript'});
    await expect(guide.getByText('Clay & water.')).toBeVisible();
    await query.fill('missing');
    await expect(guide.getByRole('status')).toContainText('No matching lines');
    await query.fill('THE   <rim>');
    const cue = guide.locator('[data-mm-cues] button');
    await expect(cue).toHaveCount(1);
    await expect(cue).toHaveAttribute('data-seconds', '6.25');
    await expect(guide.locator('rim')).toHaveCount(0);
    expect(requests).toEqual({captions:1, film:0});
    await expect(page.locator('[data-film-detail] video')).toHaveCount(0);
    await cue.press('Enter');
    const video = page.locator('[data-film-detail] [data-watch-player]');
    await expect(video).toHaveCount(1);
    await expect(cue).toHaveAttribute('aria-current', 'time', {timeout: 12000});
    await video.evaluate((v:HTMLVideoElement) => v.pause());
    await query.clear();
    await guide.getByRole('button', {name:/Chapters/}).click();
    await expect(guide.locator('[data-mm-chapter][aria-current="time"]')).toContainText('Shaping the rim');
    await guide.locator('[data-mm-chapter]').first().click();
    await expect(guide.locator('[data-mm-chapter][aria-current="time"]')).toContainText('Preparing the clay');
    await guide.getByRole('button', {name:/Shop moments/}).click();
    const product = guide.getByRole('button', {name:/Studio test cup/});
    await product.click();
    await expect(product).toHaveAttribute('aria-current', 'time');
    await guide.getByRole('link', {name:/Details for Studio test cup/}).click();
    await expect(page.locator('.watch-product:target')).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    expect(errors).toEqual([]);
});

test('captions failure can be retried and the transcript reused without loading the film', async ({page}) => {
    const {requests, errors, guide} = await openGuide(page, true);
    const toggle = guide.getByRole('button', {name:'Transcript'});
    await toggle.click();
    await guide.getByRole('button', {name:'Try loading captions again'}).click();
    await expect(guide.getByText('Clay & water.')).toBeVisible();
    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-expanded', 'false');
    await toggle.click();
    await expect(guide.getByText('Clay & water.')).toBeVisible();
    expect(requests).toEqual({captions:2, film:0});
    expect(errors).toEqual([]);
});
