import {test, expect, type Page} from '@playwright/test';
import {readFileSync, mkdirSync, writeFileSync} from 'node:fs';
import {createHash} from 'node:crypto';
import {join} from 'node:path';

// Linux WebKit uses system codecs. Probe a plain player before loading any
// Watch code. Never switch formats because a Watch assertion or request failed.
let useWebM = false;
test.beforeAll(async ({browser, browserName}, info) => {
    if (browserName !== 'webkit' || process.platform !== 'linux') return;
    const page = await browser.newPage({baseURL: info.project.use.baseURL});
    try {
        const header = await page.request.get('/watch/1/film', {headers:{Range:'bytes=0-31'}});
        expect(header.status()).toBe(206);
        expect((await header.body()).toString('ascii', 4, 8)).toBe('ftyp');
        await page.goto('/qa/marketplace-health');
        const probe = await page.evaluate(async () => {
            const video = document.createElement('video');
            video.muted = true;
            video.playsInline = true;
            video.src = '/watch/1/film';
            document.body.append(video);
            const result = await Promise.race([
                video.play().then(() => 'playing', (e: DOMException) => e.name),
                new Promise<string>(resolve => setTimeout(() => resolve('timeout'), 5000)),
            ]);
            return {result, state:video.readyState, error:video.error?.message, width:video.videoWidth};
        });
        console.log('Standalone MP4 on Linux WebKit', probe);
        expect(['playing', 'NotSupportedError', 'timeout']).toContain(probe.result);
        useWebM = probe.result !== 'playing';
    } finally {
        await page.close();
    }
});

async function loadVideoFixture(page: Page, name: 'editor' | 'player' | 'youtube' | 'inline' | 'shorts') {
    const errors: string[] = [];
    page.on('pageerror', error => errors.push(error.message));
    // Let the browser's media process make real requests, including range seeks.
    if (name === 'shorts' || name === 'inline') {
        if (useWebM) await page.setExtraHTTPHeaders({'X-Marketplace-Clock':'webm'});
        await page.goto(name === 'shorts' ? '/qa/video' : '/qa/inline');
        return errors;
    }
    await page.route('**/*', async route => {
        const url = new URL(route.request().url());
        if (url.hostname !== '127.0.0.1') return route.abort();
        if (url.pathname === '/qa/video') {
            const html = readFileSync('storage/framework/testing/marketplace-console/video-' + name + '.html', 'utf8')
                .replaceAll('https://marketsandmakers.test', url.origin).replaceAll('http://localhost', url.origin);
            return route.fulfill({contentType: 'text/html', body: html});
        }
        if (url.pathname.endsWith('/captions.vtt')) {
            return route.fulfill({contentType:'text/vtt', body:'WEBVTT\n\n00:00.000 --> 00:04.000\nCenter the clay.\n'});
        }
        if (url.pathname.endsWith('/poster.jpg') && name === 'youtube') return route.fulfill({path:'public/images/marketplace/modern-forestry-story-cover.webp', contentType:'image/webp'});
        if (url.pathname.endsWith('/poster.jpg')) return route.fulfill({path:'public/images/marketplace/studio.jpg', contentType:'image/jpeg'});
        if (url.pathname.endsWith('/play')) return route.fulfill({status:204, body:''});
        return route.continue();
    });
    await page.goto('/qa/video');
    return errors;
}

test('phone and desktop maker editor supports adding and removing variant tags', async ({page}) => {
    const errors = await loadVideoFixture(page, 'editor');
    await expect(page.getByRole('heading', {name:'Create a video'})).toBeVisible();
    await page.getByLabel('Product or variant').selectOption({label:'Studio test cup 8 oz · Marketplace'});
    await page.getByRole('button', {name:'Add another product'}).click();
    await expect(page.getByLabel('Product or variant')).toHaveCount(2);
    await page.getByLabel('Product or variant').first().selectOption('');
    await expect(page.getByLabel('Product or variant').first()).toHaveValue('');
    await page.getByText('Import a Windows Studio export', {exact:true}).click();
    await expect(page.getByLabel('Approved public export folder')).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    expect(errors).toEqual([]);
});

test('imports a verified PC clip and presents its own product times and captions for maker review', async ({page}, info) => {
    const errors = await loadVideoFixture(page, 'editor');
    const directory = info.outputPath('episode-revision');
    mkdirSync(directory, {recursive:true});
    const bytes = readFileSync('public/images/public-site/everbranch-studio-hero-loop.mp4');
    const text = Buffer.from('WEBVTT\n\n00:00.000 --> 00:01.000\nA hand-thrown cup.\n');
    const label = 'Studio test cup 8 oz · Marketplace';
    const key = await page.getByLabel('Product or variant').locator('option').filter({hasText:label}).getAttribute('value');
    const media = {kind:'short', path:'short-01.mp4', mime_type:'video/mp4', bytes:bytes.length, sha256:createHash('sha256').update(bytes).digest('hex')};
    const captions = {kind:'captions', path:'short-01.vtt', mime_type:'text/vtt', bytes:text.length, sha256:createHash('sha256').update(text).digest('hex'), video:media.path};
    writeFileSync(join(directory, media.path), bytes);
    writeFileSync(join(directory, captions.path), text);
    writeFileSync(join(directory, 'studio-package.json'), JSON.stringify({schema_version:1, title:'Studio clip', approval:'approved', visibility:'public', assets:[media,captions], clips:[{kind:'short', path:media.path, product_tags:[{variant_id:key, label:'Cup', start:2, end:5}]}]}));
    await page.getByText('Import a Windows Studio export', {exact:true}).click();
    await page.getByLabel('Approved public export folder').setInputFiles(directory);
    await page.getByRole('button', {name:'Verify and use this video'}).click();
    await expect(page.getByText(/verified export imported/i)).toBeVisible();
    await expect(page.getByLabel('Title', {exact:true})).toHaveValue('Studio clip');
    await expect(page.getByLabel('English captions (WebVTT)')).toHaveValue(text.toString());
    await expect(page.getByLabel('Product or variant').first()).toHaveValue(key!);
    await expect(page.getByLabel('Until (sec)').first()).toHaveValue('5');
    await expect(page.getByRole('button', {name:'Submit for review'})).toBeEnabled();
    expect(errors).toEqual([]);
});

test('shopper can find a timed product and see when its variant is unavailable', async ({page}) => {
    const errors = await loadVideoFixture(page, 'player');
    await expect(page.getByRole('heading', {name:'Throwing a cup'})).toBeVisible();
    await expect(page.getByRole('heading', {name:'Shop this video'})).toBeVisible();
    await expect(page.getByRole('link', {name:/River Fair/})).toBeVisible();
    await expect(page.getByText('Currently unavailable')).toBeVisible();
    await expect(page.getByRole('button', {name:'Shown at 00:02'})).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    expect(errors).toEqual([]);
});
test('official film starts from the cover, keeps an external fallback, and counts only provider-confirmed playback', async ({page}) => {
    const plays: string[] = [];
    page.on('request', request => { if (request.method() === 'POST' && request.url().endsWith('/play')) plays.push(request.url()); });
    await page.addInitScript(() => {
        const host = window as any;
        host.YT = {PlayerState:{PLAYING:1}, Player: class {
            constructor(_frame: HTMLIFrameElement, options: any) { host.testFilmState = options.events.onStateChange; }
        }};
    });
    await loadVideoFixture(page, 'youtube');
    await expect(page.locator('.watch-youtube iframe')).toHaveCount(0);
    const cover = page.getByRole('link', {name:'Play Modern Forestry story fixture'});
    await expect(cover).toHaveAttribute('href', 'https://www.youtube.com/watch?v=HvqxBaLTTiY');
    await cover.focus();
    await page.keyboard.press('Enter');
    const embed = page.locator('.watch-youtube iframe');
    await expect(embed).toHaveAttribute('src', /^https:\/\/www\.youtube-nocookie\.com\/embed\/HvqxBaLTTiY\?/);
    await expect(embed).toHaveAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
    await expect(page.getByRole('link', {name:'Watch on YouTube'})).toBeVisible();
    expect(plays).toHaveLength(0);
    await page.evaluate(() => { (window as any).testFilmState({data:1}); (window as any).testFilmState({data:1}); });
    await expect.poll(() => plays.length).toBe(1);
});


test('only the selected inline upload plays and sharing keeps its watch address', async ({page}) => {
    await loadVideoFixture(page, 'inline');
    const covers = page.locator('[data-load-film]');
    await expect(covers).toHaveCount(2);
    await expect(page.locator('video')).toHaveCount(0);
    await covers.nth(0).click();
    const first = page.locator('video').first();
    await expect.poll(() => first.evaluate((v: HTMLVideoElement) => !v.paused && v.currentTime > 0), {timeout:10000}).toBe(true);
    await covers.nth(1).click();
    await expect.poll(() => first.evaluate((v: HTMLVideoElement) => v.paused)).toBe(true);
    const current = page.locator('video').nth(1);
    await expect.poll(() => current.evaluate((v: HTMLVideoElement) => !v.paused && v.currentTime > 0), {timeout:10000}).toBe(true);
    await page.getByText('Share video', {exact:true}).nth(1).click();
    await expect(page.getByRole('textbox', {name:'Video link'}).nth(0)).toHaveValue(/\/watch\/\d+/);
});

test('shorts scroll through a single feed and keep just the visible movie playing', async ({page}) => {
    const errors = await loadVideoFixture(page, 'shorts');
    const cards = page.locator('[data-short-item]');
    const active = page.locator('[data-short-active]');
    const next = page.getByRole('button', {name:'Next short'});
    await expect(cards).toHaveCount(6);
    await expect(active.locator('h2')).toHaveText('Making a cup 8');
    await expect(page.locator('video')).toHaveCount(1);
    const first = active.locator('video');
    await expect.poll(() => first.evaluate((video: HTMLVideoElement) => ({
        muted: video.muted, playing: !video.paused, advancing: video.currentTime > 0,
        loaded: video.readyState >= 2, hasFrame: video.videoWidth > 0 && video.videoHeight > 0,
        error: video.error?.message ?? '',
        source: new URL(video.currentSrc || location.href).pathname,
    })), {timeout: 10000}).toEqual({
        muted:true, playing:true, advancing:true, loaded:true, hasFrame:true, error:'',
        source: expect.stringMatching(useWebM ? /^\/watch\/\d+\/film\.webm$/ : /^\/watch\/\d+\/film$/),
    });
    const sound = active.locator('[data-short-sound]');
    await expect(sound).toHaveAttribute('aria-pressed', 'false');
    await expect(first.locator('track')).not.toHaveAttribute('default', '');
    await sound.click();
    await expect(sound).toHaveAttribute('aria-pressed', 'true');
    await expect(first).toHaveJSProperty('muted', false);
    const level = await first.evaluate((v: HTMLVideoElement) => {
        v.volume = 0.36;
        return v.volume;
    });
    await first.evaluate((video: HTMLVideoElement) => video.textTracks[0].mode = 'showing');
    await next.click();
    await expect(active.locator('h2')).toHaveText('Making a cup 7');
    await expect(sound).toHaveAttribute('aria-pressed', 'true');
    await expect(first).toHaveJSProperty('muted', false);
    await expect(first).toHaveJSProperty('volume', level);
    await expect.poll(() => first.evaluate((video: HTMLVideoElement) => video.textTracks[0].mode)).toBe('showing');
    await expect.poll(() => cards.nth(0).locator('video').evaluate((video: HTMLVideoElement) => video.paused)).toBe(true);
    await expect.poll(() => active.locator('video').evaluate((video: HTMLVideoElement) => !video.paused)).toBe(true);
    await page.keyboard.press('ArrowUp');
    await expect(active.locator('h2')).toHaveText('Making a cup 8');
    for (let index = 7; index > 0; index--) {
        await next.click();
        await expect(active.locator('h2')).toHaveText('Making a cup ' + index);
    }
    await expect(next).toBeDisabled();
    await expect(sound).toHaveAttribute('aria-pressed', 'true');
    await expect(first).toHaveJSProperty('muted', false);
    await expect(first).toHaveJSProperty('volume', level);
    await expect.poll(() => page.locator('video').evaluateAll(videos =>
        videos.filter(video => !(video as HTMLVideoElement).paused).length)).toBe(1);
    await expect(cards).toHaveCount(8);
    expect(await page.locator('video').count()).toBeLessThanOrEqual(3);
    const details = active.locator('[data-short-expand]');
    if (await details.isVisible()) await details.click();
    await expect(active.getByRole('link', {name:/River Fair/})).toBeVisible();
    await active.getByText('Share video', {exact:true}).click();
    const url = await active.locator('h2 a').getAttribute('href');
    await expect(active.getByRole('textbox', {name:'Video link'})).toHaveValue(url!);
    await expect(page).toHaveURL(/\/qa\/video$/);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    expect(errors).toEqual([]);
});

test('shorts respect reduced motion and still allow moving through the feed', async ({page}) => {
    await page.emulateMedia({reducedMotion:'reduce'});
    const errors = await loadVideoFixture(page, 'shorts');
    await expect(page.locator('[data-short-active] h2')).toHaveText('Making a cup 8');
    await page.locator('[data-shorts-track]').evaluate(track => track.scrollTop = track.clientHeight);
    await expect(page.locator('[data-short-active] h2')).toHaveText('Making a cup 7');
    await expect(page.locator('video')).toHaveCount(0);
    await page.getByRole('link', {name:'Play Making a cup 7'}).click();
    await expect.poll(() => page.locator('video').evaluate((video: HTMLVideoElement) => !video.paused)).toBe(true);
    expect(errors).toEqual([]);
});
test('a shared moment starts the chosen short at that time only', async ({page}) => {
    const errors = await loadVideoFixture(page, 'shorts');
    await page.goto('/qa/video?t=5');
    const video = page.locator('[data-short-active] video');
    await expect.poll(() => video.evaluate((v: HTMLVideoElement) => v.currentTime), {timeout:10000}).toBeGreaterThanOrEqual(5);
    await page.getByRole('button', {name:'Next short'}).click();
    await expect(page.locator('[data-short-active] h2')).toHaveText('Making a cup 7');
    await expect.poll(() => video.evaluate((v: HTMLVideoElement) => v.currentTime)).toBeGreaterThan(0);
    expect(await video.evaluate((v: HTMLVideoElement) => v.currentTime)).toBeLessThan(5);
    expect(errors).toEqual([]);
});

test('a swipe or wheel gesture settles on one film and rapid key presses reach the intended one', async ({page, isMobile}) => {
    const errors = await loadVideoFixture(page, 'shorts');
    const track = page.locator('[data-shorts-track]');
    const active = page.locator('[data-short-active] h2');
    await expect(active).toHaveText('Making a cup 8');
    const frame = page.locator('[data-short-active] .short-frame');
    if (isMobile) {
        // WebKit has no Playwright swipe primitive. Exercise the same touch
        // handlers with a drag and release on the active frame.
        await frame.evaluate(el => {
            for (const [type, y] of [['touchstart', 510], ['touchmove', 455], ['touchmove', 335], ['touchend', 335]] as const) {
                const event = new Event(type, {bubbles:true, cancelable:true});
                Object.defineProperty(event, 'touches', {value:type === 'touchend' ? [] : [{clientX:180, clientY:y}]});
                el.dispatchEvent(event);
            }
        });
    } else {
        await frame.hover();
        await page.mouse.wheel(0, 110);
        await page.mouse.wheel(0, 58);
        await page.mouse.wheel(0, 19);
    }
    await expect(active).toHaveText('Making a cup 7');
    await expect(track).not.toHaveAttribute('data-scrolling', '');
    await page.keyboard.press('ArrowDown');
    await page.keyboard.press('ArrowDown');
    await expect(active).toHaveText('Making a cup 5');
    await expect(track).not.toHaveAttribute('data-scrolling', '');
    await expect.poll(() => track.evaluate(el => Math.abs(el.scrollTop - (el.querySelector<HTMLElement>('[data-short-active]')?.offsetTop ?? -1)))).toBeLessThan(1);
    expect(errors).toEqual([]);
});

test('sound follows native controls, can be muted again and starts muted on a fresh visit', async ({page}) => {
    const errors = await loadVideoFixture(page, 'shorts');
    const active = page.locator('[data-short-active]');
    const player = active.locator('video');
    const sound = active.locator('[data-short-sound]');
    await expect(player).toHaveJSProperty('muted', true);
    await sound.click();
    await expect(player).toHaveJSProperty('muted', false);
    await player.evaluate((v: HTMLVideoElement) => { v.muted = true; });
    await expect(sound).toHaveAttribute('aria-pressed', 'false');
    await page.getByRole('button', {name:'Next short'}).click();
    await expect(active.locator('h2')).toHaveText('Making a cup 7');
    await expect(player).toHaveJSProperty('muted', true);
    await page.keyboard.press('m');
    await expect(player).toHaveJSProperty('muted', false);
    await page.keyboard.press('ArrowUp');
    await expect(active.locator('h2')).toHaveText('Making a cup 8');
    await expect(player).toHaveJSProperty('muted', false);
    await page.reload();
    await expect(player).toHaveJSProperty('muted', true);
    expect(errors).toEqual([]);
});
