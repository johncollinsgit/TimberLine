import {test, expect, type Page} from '@playwright/test';
import {readFileSync, mkdirSync, writeFileSync} from 'node:fs';
import {createHash} from 'node:crypto';
import {join} from 'node:path';
import {configureWatchFixture, expectPlayback, type WatchFixture} from './watch-media';

async function loadVideoFixture(page: Page, name: WatchFixture) {
    const errors: string[] = [];
    page.on('pageerror', error => errors.push(error.message));
    await configureWatchFixture(page, name);
    await page.goto('/qa/video');
    return errors;
}

test('phone and desktop maker editor supports adding and removing variant tags', async ({page}) => {
    const errors = await loadVideoFixture(page, 'editor');
    await expect(page.getByRole('heading', {name:'Create a video'})).toBeVisible();
    await page.getByRole('button', {name:/Elements/}).click();
    await page.getByLabel('Product or variant').selectOption({label:'Studio test cup 8 oz · Marketplace'});
    await page.getByRole('button', {name:'Add another product'}).click();
    await expect(page.getByLabel('Product or variant')).toHaveCount(2);
    await page.getByLabel('Product or variant').first().selectOption('');
    await expect(page.getByLabel('Product or variant').first()).toHaveValue('');
    await page.getByRole('button', {name:/Details/}).click();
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
    writeFileSync(join(directory, 'studio-package.json'), JSON.stringify({schema_version:1, title:'Studio clip', approval:'approved', visibility:'public',
        assets:[media,captions], clips:[{kind:'short', path:media.path, product_tags:[
            {variant_id:key, label:'Cup', start:2, end:5}, {variant_id:'unknown-fixture-item', label:'Matching saucer'},
        ]}]}));
    await page.getByText('Import a Windows Studio export', {exact:true}).click();
    await page.getByLabel('Approved public export folder').setInputFiles(directory);
    const verify = page.getByRole('button', {name:'Verify and use this video'});
    await expect(verify).toBeEnabled();
    await expect(verify).toBeInViewport();
    await expect.poll(() => verify.evaluate(el => {
        const box = el.getBoundingClientRect();
        return document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2) === el;
    })).toBe(true);
    await verify.click();
    await expect(page.getByRole('button', {name:/Elements/})).toBeFocused();
    await expect(page.getByRole('heading', {name:'Video elements'})).toBeVisible();
    await expect(page.getByText(/verified export imported.*matching saucer/i)).toBeVisible();
    await expect(page.getByLabel('Title', {exact:true})).toHaveValue('Studio clip');
    await expect(page.getByLabel('English captions (WebVTT)')).toBeVisible();
    await expect(page.getByLabel('English captions (WebVTT)')).toHaveValue(text.toString());
    await expect(page.getByLabel('Product or variant').first()).toHaveValue(key!);
    await expect(page.getByLabel('Until (sec)').first()).toHaveValue('5');
    await page.getByRole('button', {name:/Visibility/}).click();
    await expect(page.getByRole('heading', {name:'Visibility'})).toBeVisible();
    await expect(page.getByRole('button', {name:'Submit for review'})).toBeEnabled();
    expect(errors).toEqual([]);
});

test('the maker can set a cover, chapters, captions and release settings without losing edits', async ({page}) => {
    const errors = await loadVideoFixture(page, 'editor');
    const step = (name:RegExp) => page.getByRole('button', {name}).click();
    await page.locator('[data-video-file]').setInputFiles('public/images/public-site/everbranch-studio-hero-loop.mp4');
    await page.getByLabel('Title', {exact:true}).fill('A new mug');
    await page.getByLabel('Upload thumbnail').setInputFiles('public/images/marketplace/studio.jpg');
    await expect(page.getByAltText('Thumbnail preview')).toBeVisible();
    await step(/Elements/);
    await page.getByLabel('Chapter title').fill('Start throwing');
    await step(/Add at playhead/);
    await page.locator('[data-vtt-file]').setInputFiles({name:'clip.srt', mimeType:'text/plain', buffer:Buffer.from('1\n00:00:00,000 --> 00:00:01,000\nA mug.\n')});
    await expect(page.getByLabel('English captions (WebVTT)')).toHaveValue(/^WEBVTT[\s\S]*00:00:01\.000/);
    await step(/Checks/);
    await page.getByLabel('Made for children').check();
    await expect(page.getByRole('combobox', {name:'Comments'})).toBeDisabled();
    await step(/Visibility/);
    await page.getByRole('radio', {name:/Unlisted/}).check();
    await expect(page.getByRole('button', {name:'Submit for review'})).toBeInViewport();
    await page.getByRole('combobox', {name:'Release'}).selectOption('schedule');
    await expect(page.locator('[name="publish_at"]')).toBeVisible();
    await step(/Checks/);
    await expect(page.getByLabel('Made for children')).toBeChecked();
    await step(/Details/);
    await expect(page.getByLabel('Title', {exact:true})).toHaveValue('A new mug');
    await expect(page.locator('textarea[name="description"]')).toHaveValue('0:00 Start throwing');
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    expect(errors).toEqual([]);
});

test('the audience setting stays under the first tap when Checks opens on a phone', async ({page, isMobile}) => {
    await page.setViewportSize({width:390, height:664});
    await loadVideoFixture(page, 'editor');
    const audience = page.getByLabel('Made for children');
    // Tap where the control first appears. Locator actionability would wait out a moving target.
    const position = await audience.evaluate(async input => {
        await document.fonts.ready;
        window.scrollTo({top:0, behavior:'instant'});
        document.querySelector<HTMLButtonElement>('[data-step="2"]')!.click();
        const frame = () => new Promise<void>(resolve => requestAnimationFrame(() => resolve()));
        await frame();
        const box = input.getBoundingClientRect();
        await frame();
        await frame();
        return {x: box.left + box.width / 2, y: box.top + box.height / 2, drift: Math.abs(input.getBoundingClientRect().top - box.top)};
    });
    expect(position.drift).toBeLessThanOrEqual(1);
    if (isMobile) await page.touchscreen.tap(position.x, position.y);
    else await page.mouse.click(position.x, position.y);
    await expect(audience).toBeChecked();
    const comments = page.getByRole('combobox', {name:'Comments'});
    await expect(comments).toBeDisabled();
    await audience.uncheck();
    await expect(comments).toBeEnabled();
});

test('shopper can find a timed product and see when its variant is unavailable', async ({page, isMobile}) => {
    const errors = await loadVideoFixture(page, 'player');
    await expect(page.getByRole('heading', {name:'Throwing a cup'})).toBeVisible();
    const comments = page.locator('.watch-long .watch-about').first();
    await expect(comments).toHaveCSS('background-color', 'rgb(38, 40, 38)');
    await expect(comments.locator('summary').first()).toHaveCSS('color', 'rgb(248, 247, 238)');
    await expect(page.getByRole('link', {name:/River Fair/})).toHaveAttribute('href', /\/markets\/river-fair$/);
    await expect(page.getByRole('link', {name:/Explore this maker/})).toHaveAttribute('href', /\/makers\//);
    if (isMobile) {
        await page.getByRole('link', {name:'Shop this video'}).click();
        await expect(page).toHaveURL(/#watch-shop$/);
    }
    await expect(page.getByRole('region', {name:'Featured products'})).toBeInViewport();
    await expect(page.getByRole('heading', {name:'Shop this video'})).toBeVisible();
    await expect(page.getByText('Currently unavailable')).toBeVisible();
    await expect(page.getByRole('button', {name:'Shown at 00:02'})).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    expect(errors).toEqual([]);
});

test('the phone player keeps navigation and theater controls clear of the centered logo', async ({page}) => {
    await loadVideoFixture(page, 'player');
    const header = page.locator('.cinema-bar');
    const menu = header.locator('[data-market-menu] > summary');
    const brand = header.getByRole('link', {name:'Markets and Makers home'}).locator('img');
    const back = header.getByRole('link', {name:'Back to Watch'});
    const search = header.locator('.cinema-find > summary');
    const library = header.locator('.cinema-library > summary');
    for (const width of [320, 390]) {
        await page.setViewportSize({width, height: 700});
        await page.evaluate(() => document.fonts.ready);
        const controls = [menu, back, brand, search, library];
        for (const control of controls) await expect(control).toBeInViewport();
        const boxes = await Promise.all(controls.map(async control => (await control.boundingBox())!));
        const logo = boxes[2];
        expect(Math.abs(logo.x + logo.width / 2 - width / 2)).toBeLessThanOrEqual(1);
        for (const left of boxes.slice(0, 2)) expect(left.x + left.width).toBeLessThanOrEqual(logo.x + 1);
        for (const right of boxes.slice(3)) expect(right.x).toBeGreaterThanOrEqual(logo.x + logo.width - 1);
        expect((await header.boundingBox())!.height).toBeLessThanOrEqual(52);
        await menu.click();
        await expect(header.getByRole('navigation', {name:'Mobile navigation'}).getByRole('link', {name:'Clips', exact:true})).toBeVisible();
        await page.keyboard.press('Escape');
        await expect(menu).toBeFocused();
        await search.click();
        await expect(header.getByRole('searchbox', {name:'Search videos and makers'})).toBeVisible();
        await page.keyboard.press('Escape');
        await library.click();
        await expect(header.getByRole('navigation', {name:'Browse videos'})).toBeVisible();
        await page.keyboard.press('Escape');
    }
});

function shortViewer(page: Page) {
    const root = page.locator('[data-clips]');
    const stack = root.locator('.clip-stack');
    const cards = stack.locator(':scope > [data-clip]');
    const current = stack.locator('[data-clip][data-current]');
    const video = current.locator('video[data-watch-player]');
    const stage = current.locator('[data-film-stage]');
    const title = current.locator('.clip-name');
    const sound = stage.locator('[data-mm-action="mute"]');
    const next = root.locator('.clip-nav .clip-next');
    return {root, stack, cards, current, video, stage, title, sound, next};
}

test('clips scroll through a single feed and keep just the visible movie playing', async ({page, isMobile}) => {
    test.setTimeout(60_000);
    await page.addInitScript(() => {
        Object.defineProperty(navigator, 'share', {value: async ({url}: ShareData) => {
            document.body.dataset.sharedShort = url ?? '';
        }});
    });
    const cursors: string[] = [];
    const shops: string[] = [];
    page.on('request', request => {
        const url = new URL(request.url());
        if (url.pathname === '/watch' && url.searchParams.has('cursor')) cursors.push(url.href);
        if (url.pathname.endsWith('/shop')) shops.push(url.pathname);
    });
    const errors = await loadVideoFixture(page, 'shorts');
    const {root, stack, cards, current, title, video, next, stage, sound} = shortViewer(page);
    const advance = () => isMobile ? page.keyboard.press('ArrowDown') : next.click();
    const initialHistory = await page.evaluate(() => history.length);
    await expect(root).toHaveClass(/clip-enhanced/);
    await expect(page.locator('body.shorts-viewer')).toHaveCSS('background-color', 'rgb(0, 0, 0)');
    await expect(page.locator('.site-header:visible, .mobile-dock:visible, .site-footer:visible, .cinema-bar:visible')).toHaveCount(0);
    await expect(cards).toHaveCount(6);
    await expect(title).toHaveText('Making a cup 8');
    await expect(page.locator('video')).toHaveCount(1);
    await expectPlayback(video);
    await expect.poll(() => video.evaluate((v: HTMLVideoElement) =>
        v.readyState >= 2 && v.videoWidth > 0 && v.videoHeight > 0 && !v.error
        && new URL(v.currentSrc).pathname === '/qa/clock.mp4')).toBe(true);
    await expect(video.locator('track')).not.toHaveAttribute('default', '');
    const back = root.locator('.clip-back');
    await expect(back).toHaveAttribute('href', /\/watch$/);
    if (isMobile) {
        const arrow = back.locator(':scope > svg');
        await expect(arrow).toHaveCSS('width', '24px');
        await expect(arrow).toHaveCSS('height', '24px');
        await expect(arrow).toHaveCSS('color', 'rgb(255, 255, 255)');
        await expect(back).toHaveCSS('background-color', await current.locator('.clip-share').evaluate(el => getComputedStyle(el).backgroundColor));
        await expect(back.locator('.watch-tent')).toBeHidden();
        const frame = (await current.locator('.clip-screen').boundingBox())!;
        expect(frame.x).toBeCloseTo(0, 0);
        expect(frame.width).toBeCloseTo(page.viewportSize()!.width, 0);
        await expect(stage.locator('[data-mm-fit]')).toHaveValue(await video.evaluate(el => getComputedStyle(el).objectFit));
    }
    await expect(video).toHaveJSProperty('muted', true);
    await stage.press('m');
    await expect(sound).toHaveAccessibleName('Mute (M)');
    await stage.press('m');
    await expect(sound).toHaveAccessibleName('Unmute (M)');
    await sound.click();
    await expect(video).toHaveJSProperty('muted', false);
    const level = await video.evaluate((v: HTMLVideoElement) => {
        v.volume = 0.36;
        return v.volume;
    });
    const cc = stage.locator('[data-mm-action="captions"]');
    await stage.press('c');
    await expect(cc).toHaveAttribute('aria-pressed', 'true');
    await advance();
    await expect(title).toHaveText('Making a cup 7');
    await expect(cc).toHaveAttribute('aria-pressed', 'true');
    await expect(cards.first().locator('video')).toHaveJSProperty('paused', true);
    await expectPlayback(video);
    await page.keyboard.press('ArrowUp');
    await expect(title).toHaveText('Making a cup 8');
    for (let index = 7; index > 0; index--) {
        await advance();
        await expect(title).toHaveText('Making a cup ' + index);
    }
    await expect(next).toBeDisabled();
    await expect(sound).toHaveAccessibleName('Mute (M)');
    await expect(video).toHaveJSProperty('muted', false);
    await expect(video).toHaveJSProperty('volume', level);
    await expect(cc).toHaveAttribute('aria-pressed', 'true');
    await expectPlayback(video);
    await expect.poll(() => page.locator('video').evaluateAll(videos =>
        videos.filter(video => !(video as HTMLVideoElement).paused).length)).toBe(1);
    await expect(cards).toHaveCount(8);
    expect(cursors).toHaveLength(1);
    expect(new Set(await cards.evaluateAll(list => list.map(card => card.getAttribute('data-clip-id')))).size).toBe(8);
    expect(await page.locator('video').count()).toBeLessThanOrEqual(3);
    await expect(stack).not.toHaveAttribute('data-scrolling', '');
    const id = await current.getAttribute('data-clip-id');
    const url = new URL('/watch/' + id, page.url());
    await expect(page).toHaveURL(new URL('/qa/video#clip-' + id, page.url()).href);
    expect(await page.evaluate(() => history.length)).toBe(initialHistory);
    const share = current.locator('.clip-top').getByRole('button', {name:'Share video', exact:true});
    await expect(share).toBeInViewport();
    const profile = current.locator('.clip-maker');
    await expect(current.locator('.clip-top a')).toHaveCount(0);
    await expect(profile.locator('.craft-avatar')).toBeVisible();
    await expect(profile).toHaveAttribute('href', /\/makers\//);
    expect((await profile.boundingBox())!.y).toBeGreaterThan((await share.boundingBox())!.y);
    await share.click();
    await expect(title).toHaveText('Making a cup 1');
    await expect(page.locator('body')).toHaveAttribute('data-shared-short', url.href);
    // Exercise a newly appended frame, including its dynamically bound tools.
    await current.locator('.clip-tools .clip-more').click();
    const save = current.locator('[data-watch-save]');
    await save.click();
    await expect(save).toHaveAttribute('aria-pressed', 'true');
    expect(shops).toEqual([]);
    const shop = current.locator('dialog[data-sheet="shop"]');
    await current.locator('.clip-tools button.clip-shop').click();
    await expect(shop).toBeVisible();
    await expect(shop.getByRole('link', {name:/River Fair/})).toHaveAttribute('href', /\/markets\/river-fair$/);
    await expect(shop.locator('[data-clip-shop-items]')).toContainText('Saturday booth');
    expect(shops).toEqual(['/watch/' + id + '/shop']);
    await page.keyboard.press('Escape');
    await expect(shop).toBeHidden();
    await page.keyboard.press('Escape');
    await title.click();
    const details = current.locator('dialog[data-sheet="more"]');
    await expect(details).toBeVisible();
    await expect(details.locator('[data-video-views]')).toBeVisible();
    await details.locator('[data-mm-view="transcript"]').click();
    await expect(details.locator('[data-mm-cues]')).toContainText('Clay & water.');
    await details.locator('[data-open-library]').click();
    const library = root.locator('[data-clip-library]');
    await expect(library).toBeVisible();
    await library.locator('[data-panel="queue"]').click();
    await expect(library.locator('[data-list="queue"]')).toContainText('Making a cup 1');
    await page.keyboard.press('Escape');
    await expect(title).toHaveText('Making a cup 1');
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    expect(errors).toEqual([]);
});

test('only the next clip warms after playback and reuses the same video without an extra view', async ({page}) => {
    const plays: string[] = [];
    page.on('request', request => {
        const path = new URL(request.url()).pathname;
        if (request.method() === 'POST' && path.endsWith('/play')) plays.push(path);
    });
    await page.addInitScript(() => {
        const load = HTMLMediaElement.prototype.load;
        HTMLMediaElement.prototype.load = function () {
            if (this.matches('[data-watch-player]') && !this.isConnected && this.hasAttribute('src')) {
                const counter = document.documentElement.dataset;
                counter.preparations = String(Number(counter.preparations ?? 0) + 1);
                this.dataset.prepared = this.preload;
            }
            return load.call(this);
        };
    });
    const errors = await loadVideoFixture(page, 'shorts');
    const {video, title} = shortViewer(page);
    await expectPlayback(video);
    await expect(page.locator('html')).toHaveAttribute('data-preparations', '1');
    await expect.poll(() => plays.length).toBe(1);
    await page.keyboard.press('ArrowDown');
    await expect(title).toHaveText('Making a cup 7');
    await expectPlayback(video);
    await expect(video).toHaveAttribute('data-prepared', 'metadata');
    await expect(page.locator('html')).toHaveAttribute('data-preparations', '2');
    await expect.poll(() => plays.length).toBe(2);
    await page.keyboard.press('ArrowUp');
    await expect(title).toHaveText('Making a cup 8');
    await expectPlayback(video);
    await expect(page.locator('html')).toHaveAttribute('data-preparations', '2');
    expect(new Set(plays).size).toBe(2);
    expect(plays).toHaveLength(2);
    expect(errors).toEqual([]);
});

test('data saver waits for a tap on each clip and never fetches the next movie', async ({page}) => {
    await page.addInitScript(() => {
        Object.defineProperty(navigator, 'connection', {value:{saveData:true}});
        const load = HTMLMediaElement.prototype.load;
        HTMLMediaElement.prototype.load = function () {
            if (!this.isConnected && this.hasAttribute('src')) document.documentElement.dataset.warmed = 'true';
            return load.call(this);
        };
    });
    const errors = await loadVideoFixture(page, 'shorts');
    const {video, title, current} = shortViewer(page);
    await expect(title).toHaveText('Making a cup 8');
    await expect(video).toHaveCount(0);
    await current.getByRole('link', {name:'Play Making a cup 8'}).click();
    await expectPlayback(video);
    await page.keyboard.press('ArrowDown');
    await expect(title).toHaveText('Making a cup 7');
    await expect(video).toHaveCount(0);
    await expect(page.locator('html')).not.toHaveAttribute('data-warmed', 'true');
    expect(errors).toEqual([]);
});

test('clips respect reduced motion and still allow moving through the feed', async ({page}) => {
    await page.emulateMedia({reducedMotion:'reduce'});
    const errors = await loadVideoFixture(page, 'shorts');
    const {stack, title, current, video} = shortViewer(page);
    await expect(title).toHaveText('Making a cup 8');
    await stack.evaluate(track => track.scrollTop = track.clientHeight);
    await expect(title).toHaveText('Making a cup 7');
    await expect(page.locator('video')).toHaveCount(0);
    await current.getByRole('link', {name:'Play Making a cup 7'}).click();
    await expectPlayback(video);
    await page.keyboard.press('ArrowDown');
    await expect(title).toHaveText('Making a cup 6');
    await expect(video).toHaveCount(0);
    expect(errors).toEqual([]);
});

test('a size notification during native scrolling only realigns Clips when slide height changes', async ({page}) => {
    await page.emulateMedia({reducedMotion:'reduce'});
    const errors = await loadVideoFixture(page, 'shorts');
    const {stack, title} = shortViewer(page);
    await expect(title).toHaveText('Making a cup 8');
    // Force a real observer notification in the same frame as a native scroll,
    // just as when WebKit delivers the first measurement after the first swipe.
    await stack.evaluate(track => {
        track.style.width = '98%';
        track.scrollTop = track.clientHeight;
    });
    await expect(title).toHaveText('Making a cup 7');
    const originalHeight = await stack.evaluate(track => track.clientHeight);
    await stack.evaluate(track => { track.style.height = '85%'; });
    await expect.poll(() => stack.evaluate(track => track.clientHeight)).toBeLessThan(originalHeight);
    await expect.poll(() => stack.evaluate(track => Math.abs(track.scrollTop - track.clientHeight))).toBeLessThanOrEqual(1);
    await expect(title).toHaveText('Making a cup 7');
    await expect(page.locator('video')).toHaveCount(0);
    expect(errors).toEqual([]);
});

test('a shared moment starts the chosen short at that time only', async ({page}) => {
    const errors = await loadVideoFixture(page, 'shorts');
    const {cards, title, current, video} = shortViewer(page);
    const selected = await cards.nth(1).getAttribute('data-clip-id');
    // Serve the rendered fixture at a real clip path so replacement of the
    // address and cleanup of the original time can be tested together.
    await page.route(/\/watch\/clips\?/, async route => {
        const response = await route.fetch({url: new URL('/qa/video', route.request().url()).href});
        await route.fulfill({response});
    });
    await page.goto('/watch/clips?first=' + selected + '&t=5');
    await expect(title).toHaveText('Making a cup 7');
    await expect.poll(() => video.evaluate((v: HTMLVideoElement) => v.currentTime), {timeout:3500}).toBeGreaterThanOrEqual(5);
    await page.keyboard.press('ArrowDown');
    await expect(title).toHaveText('Making a cup 6');
    const id = await current.getAttribute('data-clip-id');
    await expect(page).toHaveURL(new URL('/watch/' + id + '#clip-' + id, page.url()).href);
    await expectPlayback(video);
    expect(await video.evaluate((v: HTMLVideoElement) => v.currentTime)).toBeLessThan(5);
    expect(errors).toEqual([]);
});

test('a swipe or wheel gesture settles on one film and rapid key presses reach the intended one', async ({page, isMobile}) => {
    const errors = await loadVideoFixture(page, 'shorts');
    const {stack, title, current} = shortViewer(page);
    await expect(title).toHaveText('Making a cup 8');
    const frame = current.locator('.clip-screen');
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
    await expect(title).toHaveText('Making a cup 7');
    await expect(stack).not.toHaveAttribute('data-scrolling', '');
    await page.keyboard.press('ArrowDown');
    await page.keyboard.press('ArrowDown');
    await expect(title).toHaveText('Making a cup 5');
    await expect(stack).not.toHaveAttribute('data-scrolling', '');
    await expect.poll(() => stack.evaluate(el => Math.abs(el.scrollTop - (el.querySelector<HTMLElement>('[data-clip][data-current]')?.offsetTop ?? -1)))).toBeLessThan(1);
    expect(errors).toEqual([]);
});

test('provider films link out and never count a local play', async ({page}) => {
    const plays: string[] = [];
    page.on('request', request => { if (request.method() === 'POST' && request.url().endsWith('/play')) plays.push(request.url()); });
    await loadVideoFixture(page, 'youtube');
    const cover = page.getByRole('link', {name:'Watch Modern Forestry story fixture on YouTube'});
    await expect(cover).toHaveAttribute('href', 'https://www.youtube.com/watch?v=HvqxBaLTTiY');
    await expect(cover).toHaveAttribute('target', '_blank');
    await expect(cover).toHaveAttribute('rel', /noopener/);
    await expect(page.locator('.watch-youtube iframe, .watch-youtube [data-load-film]')).toHaveCount(0);
    await expect(page.getByText('Opens on YouTube')).toBeVisible();
    expect(plays).toHaveLength(0);
});

test('the theater leads with the film and keeps browsing and preferences out of the way', async ({page, isMobile}) => {
    const errors = await loadVideoFixture(page, 'inline');
    const hero = page.locator('.cinema-lead');
    const cover = hero.locator('.market-film-stage');
    const viewport = page.viewportSize()!;
    const bounds = (await cover.boundingBox())!;
    const channels = page.getByRole('navigation', {name:'Video channels'});
    await expect(channels.getByRole('link')).toHaveText(['Watch', 'Clips', 'Live', 'Upload']);
    const upload = channels.getByRole('link', {name:'Upload'});
    await expect(upload).toHaveAttribute('href', /\/maker\/\d+\/studio$/);
    await expect(upload).toBeInViewport({ratio:1});
    await expect(channels.getByRole('link', {name:'Watch'})).toHaveAttribute('aria-current', 'page');
    const bar = (await page.locator('.cinema-bar').boundingBox())!;
    if (isMobile) {
        // The browsing surface has a second row. The player keeps its single 52px row.
        const tabs = (await channels.boundingBox())!;
        expect(tabs.y).toBeCloseTo(53, 0);
        expect(tabs.height).toBeCloseTo(44, 0);
        expect(bar.height).toBeCloseTo(106, 0);
        expect(bounds.y).toBeCloseTo(bar.y + bar.height, 0);
        expect(bounds.x).toBeCloseTo(0, 0);
        expect(bounds.width).toBeCloseTo(viewport.width, 0);
    } else {
        expect(bounds.y).toBeLessThan(80);
        expect((await page.locator('.cinema-shorts').boundingBox())!.x).toBeGreaterThan(bounds.x + bounds.width);
    }
    const rail = page.locator('.cinema-rail').first();
    expect(await rail.evaluate(e => e.scrollWidth > e.clientWidth)).toBe(true);
    await expect(rail.locator('a').first()).toHaveAttribute('href', /\/watch\/\d+/);
    await expect(rail.locator('a').first()).toHaveAccessibleName(/Play .+ in Clips/);
    await expect(page.getByText('Watch in Clips', {exact:true})).toHaveCount(0);
    await expect(page.getByText('All themes')).toHaveCount(0);
    await expect(hero.locator('.cinema-meta .cinema-maker')).toContainText('Pilot maker');
    for (const card of [hero, rail.locator('.cinema-clip').first()]) {
        const screen = (await card.locator('.cinema-screen').boundingBox())!;
        for (const control of ['.cinema-share summary', '[data-watch-save]']) {
            const button = card.locator(control);
            await expect(button).toBeVisible();
            const box = (await button.boundingBox())!;
            expect(box.y).toBeGreaterThanOrEqual(screen.y);
            expect(box.y + box.height).toBeLessThanOrEqual(screen.y + screen.height);
            expect(box.x + box.width).toBeLessThanOrEqual(screen.x + screen.width + 1);
        }
    }
    const firstClip = rail.locator('.cinema-clip').first();
    for (const width of [320,390,1024,1440]) {
        await page.setViewportSize({width, height:844});
        const clear = await firstClip.evaluate(card => {
            const frame = card.querySelector('.cinema-frame')!.getBoundingClientRect();
            const tools = card.querySelector('.cinema-tools')!.getBoundingClientRect();
            const duration = card.querySelector('.cinema-frame span')!.getBoundingClientRect();
            return tools.top > frame.top + frame.height * .7 && duration.right <= tools.left && tools.height >= 44;
        });
        expect(clear, 'Clip artwork and duration at ' + width).toBe(true);
    }
    await page.setViewportSize(viewport);
    const shelf = page.locator('#watch-shorts');
    const back = shelf.getByRole('button', {name:'Previous clips'});
    await expect(back).toBeDisabled();
    await shelf.getByRole('button', {name:'Next clips'}).click();
    await expect.poll(() => rail.evaluate(node => node.scrollLeft)).toBeGreaterThan(80);
    await back.click();
    await expect.poll(() => rail.evaluate(node => node.scrollLeft)).toBeLessThan(1);
    const short = rail.locator('.cinema-clip').first();
    await short.locator('[data-watch-save]').click();
    await expect(page.locator('[data-library-count]')).toHaveText('1');
    await expect(short.locator('[data-watch-save]')).toHaveAttribute('aria-pressed','true');
    await short.locator('.cinema-share summary').click();
    await expect(short.getByRole('textbox', {name:'Video link'})).toBeInViewport();
    await page.keyboard.press('Escape');
    await expect(hero.locator('time')).toHaveAttribute('datetime', '2022-06-01');
    await expect(hero.locator('time')).toBeHidden();
    await expect(hero.locator('.video-social')).toBeHidden();
    await expect(hero.locator('.cinema-maker')).toHaveAttribute('href', /\/makers\//);
    const remember = page.getByLabel('Remember my place on this browser');
    await expect(remember).toBeHidden();
    await hero.locator('[data-watch-save]').click();
    await expect(hero.locator('[data-watch-save]')).toHaveAttribute('aria-pressed', 'true');
    await page.locator('.cinema-library > summary').click();
    await expect(remember).toBeVisible();
    await page.locator('[data-panel="queue"]').click();
    await expect(page.locator('[data-list="queue"]')).toContainText('Second studio film');
    await page.keyboard.press('Escape');
    await expect(remember).toBeHidden();
    if (isMobile) await page.locator('.cinema-find > summary').click();
    const search = page.getByRole('searchbox', {name:'Search videos and makers'});
    await expect(search).toBeVisible();
    await search.fill('ceramics');
    await expect(search).toHaveValue('ceramics');
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    expect(errors).toEqual([]);
});

test('only the selected inline upload plays and sharing keeps its watch address', async ({page}) => {
    await loadVideoFixture(page, 'inline');
    const covers = page.locator('[data-load-film]');
    await expect(covers).toHaveCount(2);
    await expect(page.locator('video')).toHaveCount(0);
    await covers.nth(0).click();
    const first = page.locator('video').first();
    await expectPlayback(first);
    await covers.nth(1).click();
    await expect.poll(() => first.evaluate((v: HTMLVideoElement) => v.paused)).toBe(true);
    const current = page.locator('video').nth(1);
    await expectPlayback(current);
    await page.locator('.cinema-video .cinema-share summary').nth(1).click();
    await expect(page.getByRole('textbox', {name:'Video link'}).nth(0)).toHaveValue(/\/watch\/\d+/);
});

test('sound follows native controls, can be muted again and starts muted on a fresh visit', async ({page}) => {
    const errors = await loadVideoFixture(page, 'shorts');
    const {video, title, sound, stage} = shortViewer(page);
    await expect(video).toHaveJSProperty('muted', true);
    await stage.focus();
    await sound.click();
    await expect(video).toHaveJSProperty('muted', false);
    await video.evaluate((v: HTMLVideoElement) => { v.muted = true; });
    await expect(sound).toHaveAccessibleName('Unmute (M)');
    await page.keyboard.press('ArrowDown');
    await expect(title).toHaveText('Making a cup 7');
    await expect(video).toHaveJSProperty('muted', true);
    await stage.press('m');
    await expect(video).toHaveJSProperty('muted', false);
    await page.keyboard.press('ArrowUp');
    await expect(title).toHaveText('Making a cup 8');
    await expect(video).toHaveJSProperty('muted', false);
    await page.reload();
    await expect(video).toHaveJSProperty('muted', true);
    expect(errors).toEqual([]);
});

test('the long player counts actual playback, updates likes separately from saves and opens comments', async ({page}) => {
    let plays = 0, writes = 0;
    await page.route('**/watch/*/play', route => {
        plays++;
        return route.fulfill({status:204, headers:{'X-Video-Views':'1234'}});
    });
    await page.route('**/watch/*/like', route => {
        writes++;
        const body = route.request().postDataJSON();
        expect(body.video_revision).toBe(1);
        if (writes === 1) return route.fulfill({status:503, body:''});
        return route.fulfill({json:{liked:body.liked, likes:body.liked ? 1 : 0}});
    });
    const errors = await loadVideoFixture(page, 'player');
    const card = page.locator('.watch-long-screen');
    const views = card.locator('[data-video-views]');
    const heart = card.locator('[data-video-like]');
    await expect(views).toHaveText('0 views');
    await expect(heart).toHaveText('0');
    await heart.click();
    await expect(card.locator('.video-like-status')).toContainText('try again');
    await expect(heart).toHaveAttribute('aria-pressed','false');
    await heart.click();
    await expect(heart).toHaveText('1');
    await expect(heart).toHaveAttribute('aria-pressed','true');
    await expect(card.locator('[data-watch-save]')).toHaveAttribute('aria-pressed','false');
    await heart.click();
    await expect(heart).toHaveText('0');
    expect(plays).toBe(0);
    await card.locator('[data-load-film]').click();
    await expect(views).toHaveText('1,234 views', {timeout:12000});
    expect(plays).toBe(1);
    await card.locator('[data-video-comment]').click();
    await expect(page.locator('[data-video-thread] .film-comments')).toBeInViewport();
    expect(errors).toEqual([]);
});

test('shared clip can open its own comments without advancing to another video', async ({page}) => {
    const errors = await loadVideoFixture(page, 'shorts');
    const {cards, current, title} = shortViewer(page);
    const id = await cards.nth(1).getAttribute('data-clip-id');
    await page.goto('/qa/video?comments=' + id + '#clip-' + id);
    const dialog = current.locator('dialog[data-sheet="comment"]');
    await expect(title).toHaveText('Making a cup 7');
    await expect(dialog.locator('#video-comments-' + id)).toBeInViewport();
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await current.locator('.clip-tools .clip-more').click();
    await current.locator('[data-video-comment]').click();
    await expect(dialog.locator('.film-comments')).toBeInViewport();
    await page.keyboard.press('ArrowDown');
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(current).toHaveAttribute('data-clip-id', id!);
    expect(errors).toEqual([]);
});

test('Watch shares desktop destinations, keeps mobile channels and links to the maker', async ({page, isMobile}) => {
    const errors = await loadVideoFixture(page, 'navigation');
    await expect(page.locator('html')).toHaveAttribute('data-market-tent', '');
    await expect(page.locator('.cinema-brand img')).toHaveAttribute('alt', 'Markets & Makers');
    await expect(page.locator('.cinema-brand img')).toBeVisible();
    const nav = page.locator('.cinema-primary');
    const lead = page.locator('.cinema-lead');
    const queue = page.locator('.cinema-up-next');
    const title = lead.locator('.cinema-title');
    await expect(title).toBeVisible();
    await expect(lead.locator('.cinema-interact [data-watch-save]')).toBeVisible();
    await expect(lead.locator('.cinema-place')).toHaveText('Easley');
    const titleBox = (await title.boundingBox())!;
    expect(titleBox.width).toBeGreaterThan((await lead.boundingBox())!.width * 0.85);
    expect((await lead.locator('.cinema-byline').boundingBox())!.y).toBeGreaterThanOrEqual(titleBox.y + titleBox.height);
    await expect(lead.locator('.cinema-meet')).toHaveAttribute('href', /\/makers\//);
    await expect(queue).toBeVisible();
    if (isMobile) {
        await expect(nav).toBeHidden();
        await expect(page.locator('.cinema-destinations a')).toHaveText(['Watch','Clips','Live','Upload']);
    } else {
        await expect(nav.getByRole('link')).toHaveText(['Home','Markets','Shop','Watch','Community']);
        await expect(nav.locator('[aria-current]')).toHaveText('Watch');
        await expect(nav.getByText('Community')).toHaveAttribute('href', /\/stories$/);
        expect((await queue.boundingBox())!.x).toBeGreaterThan((await lead.boundingBox())!.width);
    }
    await page.locator('.cinema-find summary').click();
    await expect(page.getByRole('searchbox', {name:'Search videos and makers'})).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    expect(errors).toEqual([]);
});

test('Watch keeps a non-interactive poster until the film is ready', async ({page}) => {
    await page.emulateMedia({reducedMotion:'reduce'});
    await loadVideoFixture(page, 'navigation');
    const lead = page.locator('[data-watch-lead]');
    // Hold the source locally so this handshake also runs in WebKit's separate media process.
    const src = await lead.locator('template[data-video-template]').evaluate((template: HTMLTemplateElement) => {
        const video = template.content.querySelector('video')!;
        const src = video.src;
        video.removeAttribute('src');
        return src;
    });
    await lead.locator('.mm-poster [data-mm-action=toggle]').click();
    const poster = lead.locator('.film-first-frame');
    await expect(poster).toBeVisible();
    await expect(poster).toHaveCSS('pointer-events','none');
    await expect(poster).toHaveAttribute('src', (await lead.locator('.film-cover img').getAttribute('src'))!);
    const video = lead.locator('video[data-watch-player]');
    await video.evaluate((v: HTMLVideoElement, src) => { v.muted = true; v.src = src; return v.play(); }, src);
    await expectPlayback(video);
    await expect(poster).toHaveCount(0);
});

test('Watch poster offers controls before loading media and keeps explicit autoplay consent', async ({page}) => {
    await page.emulateMedia({reducedMotion:'reduce'});
    await configureWatchFixture(page, 'navigation');
    await page.route('**/watch', route => route.continue({url:new URL('/qa/video', route.request().url()).href}));
    await page.goto('/watch');
    const lead = page.locator('[data-watch-lead]');
    const next = page.locator('[data-queue-auto] input');
    await expect(next).toBeVisible();
    await expect(next).not.toBeChecked();
    await next.check();
    await expect(lead.locator('video')).toHaveCount(0);
    await expect(lead.locator('.mm-poster [data-mm-progress]')).toBeVisible();
    await lead.locator('.mm-poster [data-mm-action=toggle]').click();
    await expect(lead.locator('.mm-poster')).toHaveCount(0);
    await expect(lead.locator('[data-mm-action=autoplay]')).toBeChecked();
    await next.uncheck();
    await expect(lead.locator('[data-mm-action=autoplay]')).not.toBeChecked();
    await expectPlayback(lead.locator('video[data-watch-player]'));
});

test('Watch starts away from the badge and supports touch controls across the picture', async ({page, isMobile}) => {
    await page.emulateMedia({reducedMotion:'reduce'});
    const errors = await loadVideoFixture(page, 'navigation');
    const lead = page.locator('[data-watch-lead]');
    const stage = lead.locator('.market-film-stage');
    const video = stage.locator('video[data-watch-player]');
    const hit = async (fraction: number) => {
        const rect = (await stage.boundingBox())!;
        const x = rect.x + rect.width * fraction;
        const y = rect.y + rect.height / 2;
        if (isMobile) await page.touchscreen.tap(x, y);
        else await page.mouse.click(x, y);
    };
    await hit(.16);
    await expectPlayback(video);
    if (isMobile) {
        await expect(stage).toHaveClass(/mm-sleep/, {timeout:5000});
        await hit(.5);
        await expect(stage).not.toHaveClass(/mm-sleep/);
        await expect(video).toHaveJSProperty('paused', false);
    }
    await hit(.5);
    await expect(video).toHaveJSProperty('paused', true);
    await expect(stage.locator('.cinema-resume')).toBeVisible();
    if (isMobile) {
        // The ten-second fixture clamps each skip at its start or end.
        for (const direction of [1, -1]) {
            const side = direction > 0 ? .83 : .17;
            await hit(side);
            await hit(side);
            await expect(stage.locator('.mm-toast')).toHaveText(direction > 0 ? '+10 s' : '-10 s');
            await expect.poll(() => video.evaluate((v: HTMLVideoElement, dir) =>
                Math.abs(v.currentTime - (dir > 0 ? v.duration : 0)), direction)).toBeLessThan(.2);
        }
    }
    await hit(.5);
    await expectPlayback(video);
    expect(errors).toEqual([]);
});
