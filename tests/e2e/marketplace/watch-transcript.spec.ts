import {test, expect, type Page} from '@playwright/test';
import {readFileSync} from 'node:fs';

async function openGuide(page: Page, retry = false, clips = false) {
    const requests = {captions: 0, film: 0};
    // Exercise native playback with the same ten-second clip in both formats.
    // Linux WebKit runners use GStreamer's VP9 decoder. Windows WebKit fetches
    // media directly from the loopback server, bypassing route interception.
    const useWebm = process.platform === 'linux' && page.context().browser()?.browserType().name() === 'webkit';
    const extension = useWebm ? 'webm' : 'mp4';
    const contentType = 'video/' + extension;
    const film = '/images/public-site/everbranch-studio-hero-loop.' + extension;
    const errors: string[] = [];
    let shopLoads = 0;
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/*', async route => {
        const url = new URL(route.request().url());
        if (url.hostname !== '127.0.0.1') return route.abort();
        if (url.pathname === '/qa/guide') {
            const html = readFileSync('storage/framework/testing/marketplace-console/video-'+(clips?'clips':'player')+'.html', 'utf8')
                .replaceAll('https://marketsandmakers.test', url.origin).replaceAll('http://localhost', url.origin)
                .replace(/\/watch\/\d+\/film/g, film)
                .replaceAll('type="video/mp4"', 'type="' + contentType + '"');
            return route.fulfill({contentType:'text/html', body: html});
        }
        if (url.pathname.endsWith('/shop')) {
            shopLoads++;
            return route.fulfill({json:{html:'<div>Saturday booth</div>'}});
        }
        if (url.pathname.endsWith('/captions.vtt')) {
            requests.captions++;
            if (retry && requests.captions === 1) return route.fulfill({status:503, body:''});
            const body = 'WEBVTT\n\n00:00.000 --> 00:03.000\nClay &amp; water.\n\n00:00:06.250 --> 00:00:09.000\nShape the\n&lt;rim&gt;.\n';
            return route.fulfill({contentType:'text/vtt', body});
        }
        if (url.pathname === film) {
            requests.film++;
            const bytes = readFileSync('public' + film);
            const range = route.request().headers().range?.match(/^bytes=(\d+)-(\d*)$/);
            if (!range) return route.fulfill({body:bytes, contentType});
            const start = Number(range[1]);
            const end = range[2] ? Math.min(bytes.length - 1, Number(range[2])) : bytes.length - 1;
            return route.fulfill({
                status:206, contentType, body:bytes.subarray(start, end + 1),
                headers:{'accept-ranges':'bytes', 'content-range':'bytes ' + start + '-' + end + '/' + bytes.length},
            });
        }
        if (url.pathname.endsWith('/poster.jpg')) return route.fulfill({path:'public/images/marketplace/studio.jpg', contentType:'image/jpeg'});
        if (url.pathname.endsWith('/play')) return route.fulfill({status:204, body:''});
        return route.continue();
    });
    await page.goto('/qa/guide');
    return {requests, errors, guide:page.locator('[data-mm-guide]'), shopLoads:()=>shopLoads};
}

test('clips open muted, swipe between films and load comments, saves and shopping in place', async ({page}) => {
    const {errors,shopLoads} = await openGuide(page,false,true);
    const active = page.locator('[data-clip][data-current]');
    const current = active.locator('[data-watch-player]');
    await expect(current).toHaveJSProperty('muted', true);
    await expect(active.locator('.clip-name')).toHaveText('Second studio film');
    await active.locator('button.clip-comment').click();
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
    await expect(page.locator('[data-clip]').first().locator('[data-watch-player]')).toHaveJSProperty('paused',true);
    await active.locator('button.clip-more').click();
    await expect(active.locator('[data-mm-view="chapters"]')).toBeVisible();
    await page.keyboard.press('Escape');
    await page.keyboard.press('ArrowUp');
    await expect(active.locator('[data-watch-save]')).toHaveAttribute('aria-pressed','true');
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
    await expect.poll(() => video.evaluate((v:HTMLVideoElement) => !v.paused && v.currentTime > 0), {timeout: 12000}).toBe(true);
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
