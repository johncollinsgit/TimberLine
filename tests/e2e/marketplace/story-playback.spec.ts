import {expect, test, type Page} from '@playwright/test';
import {readFileSync} from 'node:fs';
import {expectPlayback} from './watch-media';

type Options = {handoff?:boolean, sharing?:boolean, founder?:boolean, disabled?:boolean, invalid?:boolean, external?:boolean, revision?:number};

// Exercise the production entrypoint with a small isolated, paginated feed.
// Native media requests go to the same loopback range server as the Watch tests.
async function stories(page: Page, options: Options = {}) {
    const assets = JSON.parse(readFileSync('public/build/manifest.json', 'utf8'));
    const entry = assets['resources/js/marketplace-videos.js'];
    const head = '<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="csrf-token" content="fixture">'
        + '<link rel="stylesheet" href="/build/' + assets['resources/css/marketplace.css'].file + '">'
        + entry.css.map((file:string) => '<link rel="stylesheet" href="/build/' + file + '">').join('')
        + '<link rel="stylesheet" href="/images/marketplace/tent/welcome.css">'
        + '<script type="module" src="/build/' + entry.file + '"></script>';
    const webm = process.platform === 'linux' && page.context().browser()?.browserType().name() === 'webkit';
    const movie = webm ? '/qa/motion.webm' : '/qa/motion.mp4';
    const views: string[] = [];
    const errors: string[] = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('request', request => {
        if (request.method() === 'POST') views.push(new URL(request.url()).pathname);
    });
    await page.addInitScript(() => {
        // Record assignment before a native media loader can dispatch an out-of-process request.
        const descriptor = Object.getOwnPropertyDescriptor(HTMLMediaElement.prototype, 'src')!;
        Object.defineProperty(HTMLMediaElement.prototype, 'src', {...descriptor, set(value) {
            const id = new URL(value, location.href).searchParams.get('id');
            document.body.dataset.loads = (document.body.dataset.loads || '') + id + ',';
            descriptor.set!.call(this, value);
        }});
    });
    function card(id:number) {
        const revision = options.revision ?? 1;
        if (id === 1 && options.external) return '<article id="post-video-1" class="craft-post story-video">'
            + '<a class="post-clip" href="/watch/1"><img src="/watch/1/poster.jpg" alt="Watch imported film"></a></article>';
        if (id === 1 && options.founder) return '<article class="community-entry" id="community-1" data-watch-card>'
            + '<a class="founder-welcome" href="/watch/97?story_revision=1#clip-97" data-film="' + movie + '?id=97" data-light="' + movie + '?id=97&amp;quality=360">'
            + '<img src="/images/marketplace/tent/john-welcome.jpg" width="68" height="58" alt="">'
            + '<span><strong>John’s welcome</strong><small>Watch · 0:47</small></span><svg width="40" height="40"></svg></a></article>';
        const share = options.sharing ? '<details class="post-share" data-share-post><summary>Share video</summary>'
            + '<div><label>Link<input readonly value="/watch/' + id + '"></label>'
            + '<button hidden type="button">Share link</button><small role="status"></small></div></details>' : '';
        const source = options.invalid ? '/qa/missing' : movie;
        return '<article id="post-video-' + id + '" class="craft-post story-video">'
            + '<a href="/watch/' + id + '" aria-label="Watch clip ' + id + '" class="post-clip" data-story-video="' + source + '?id=' + id + '"'
            + ' data-story-id="' + id + '" data-story-revision="' + revision + '" data-story-captions="/watch/' + id + '/captions.vtt"'
            + ' data-play-url="/watch/' + id + '/play?story_revision=' + revision + '">'
            + '<img class="post-clip-backdrop" src="/watch/' + id + '/poster.jpg" alt="">'
            + '<img src="/watch/' + id + '/poster.jpg" width="720" height="405" alt="">'
            + '<svg aria-hidden="true"></svg><small>0:10</small></a>'
            + share + '<a class="story-find-link" href="/products/bowl">Shop this bowl</a></article>';
    }
    await page.route('**/*', route => {
        const url = new URL(route.request().url());
        if (url.hostname !== '127.0.0.1') return route.abort();
        if (url.pathname === '/products/bowl') return route.fulfill({contentType:'text/html', body:'<h1>Bowl</h1>'});
        if (/^\/watch\/\d+$/.test(url.pathname)) return route.fulfill({contentType:'text/html',
            body:'<!doctype html><html data-basket-preview><head>' + head + '</head><body><a href="/watch" data-watch-back>Back</a>'
                + (options.handoff ? '<div data-film-detail data-film-id="1" data-film-revision="1"><div data-film>'
                    + '<div class="market-film-stage" data-film-stage><a data-load-film href="' + movie + '">Play original</a>'
                    + '<template data-video-template><video data-watch-player playsinline src="' + movie + '"></video></template></div>'
                    + '</div></div>' : '') + '</body></html>'});
        if (url.pathname !== '/stories') return route.continue();
        const second = url.searchParams.get('posts') === '2';
        const html = Array.from({length:10}, (_, i) => card(i + (second ? 11 : 1))).join('');
        if (route.request().headers().accept === 'application/json') {
            return route.fulfill({json:{scope:'fixture', page:2, html, next:null}});
        }
        const next = second ? '' : '<a href="/stories?posts=2" data-feed-next>Load more</a><span data-feed-status></span>';
        const body = '<!doctype html><html data-basket-preview><head>' + head
            + '<style>body{margin:0} #feed{width:min(100%,490px);margin:auto;padding-block:30vh} #feed>article{margin-bottom:80vh}</style>'
            + '</head><body class="stories-page"' + (options.handoff ? ' data-community-stream' : '') + '><section id="feed" class="stories-stream" data-feed-scope="fixture" data-feed-page="' + (second ? 2 : 1) + '"'
            + (options.disabled ? '' : ' data-story-playback') + '>' + html + next + '</section><dialog>Discussion</dialog></body></html>';
        return route.fulfill({contentType:'text/html',body});
    });
    await page.goto('/stories');
    return {views, errors};
}

async function center(page:Page, id:number) {
    await page.locator('#post-video-' + id).evaluate(post => post.scrollIntoView({block:'center', behavior:'instant'}));
}

test('one visible stream after dwell, including the next ten clips, with no autoplay views', async ({page}) => {
    const {views, errors} = await stories(page);
    const player = page.locator('#feed video');
    await expectPlayback(player);
    await expect(player).toHaveJSProperty('muted', true);
    await expect(page.locator('body')).toHaveAttribute('data-loads', '1,');
    await page.getByRole('button', {name:'Captions'}).click();
    const cue = page.locator('.feed-frame.seen .feed-cue');
    await expect(cue).toHaveText('Clay & water.');
    expect((await cue.boundingBox())!.y + (await cue.boundingBox())!.height)
        .toBeLessThan((await page.getByRole('button', {name:'Pause'}).boundingBox())!.y);
    await page.getByRole('button', {name:'Turn sound on'}).click();
    await expect.poll(() => views).toEqual(['/watch/1/play']);
    // A quick swipe across intermediate cards must not start any of them.
    await page.evaluate(async () => {
        for (let id = 2; id <= 10; id++) {
            document.getElementById('post-video-' + id)!.scrollIntoView({block:'center', behavior:'instant'});
            await new Promise(requestAnimationFrame);
        }
    });
    await expectPlayback(page.locator('#post-video-10 video'));
    await expect(player).toHaveCount(1);
    await expect(page.locator('body')).toHaveAttribute('data-loads', '1,10,');
    await expect(player).toHaveJSProperty('muted', false);
    await expect(page.getByRole('button', {name:'Captions'})).toHaveAttribute('aria-pressed', 'true');
    await expect(page.locator('#post-video-20')).toHaveAttribute('data-feed-page', '2');
    await center(page, 20);
    await expectPlayback(page.locator('#post-video-20 video'));
    await expect(player).toHaveCount(1);
    expect(views).toEqual(['/watch/1/play']);
    expect(errors).toEqual([]);
});

test('Share pauses the current clip and dismisses on scroll, including appended cards', async ({page}) => {
    const {views, errors} = await stories(page, {sharing:true});
    for (const id of [1, 12]) {
        if (id === 12) {
            await center(page, 10);
            await expect(page.locator('#post-video-12')).toBeAttached();
            await center(page, id);
        }
        const card = page.locator('#post-video-' + id);
        const player = card.locator('video');
        const share = card.locator('summary');
        await expectPlayback(player);
        await share.click();
        await expect(card.getByRole('textbox', {name:'Link'})).toHaveValue('/watch/' + id);
        await expect(player).toHaveJSProperty('paused', true);
        await center(page, id + 1);
        await expect(card.locator('details')).toHaveJSProperty('open', false);
        await expectPlayback(page.locator('#post-video-' + (id + 1) + ' video'));
        await expect(page.locator('#feed video')).toHaveCount(1);
    }
    expect(views).toEqual([]);
    expect(errors).toEqual([]);
});

test('canceling native share offers explicit Copy and Escape returns to the share trigger', async ({page}) => {
    await page.addInitScript(() => {
        Object.defineProperty(navigator, 'share', {value:async () => { throw new DOMException('Canceled', 'AbortError'); }});
        Object.defineProperty(navigator, 'clipboard', {value:{writeText:async (link:string) => { document.body.dataset.copied = link; }}});
    });
    await stories(page, {sharing:true});
    const card = page.locator('#post-video-1');
    const trigger = card.locator('summary');
    await trigger.click();
    await card.getByRole('button', {name:'Share link'}).click();
    await expect(card.getByRole('status')).toHaveText('Sharing canceled');
    await expect(page.locator('body')).not.toHaveAttribute('data-copied');
    const copy = card.getByRole('button', {name:'Copy link'});
    await copy.click();
    await expect(page.locator('body')).toHaveAttribute('data-copied', '/watch/1');
    await expect(card.getByRole('status')).toHaveText('Link copied');
    await copy.press('Escape');
    await expect(trigger).toBeFocused();
    await trigger.click();
    await expect(card.getByRole('button', {name:'Share link'})).toBeVisible();
});

test('visibility thresholds, a hidden page, dialogs and manual pause govern the same player', async ({page}) => {
    const {views, errors} = await stories(page);
    const player = page.locator('#feed video');
    const fraction = (shown:number) => page.locator('.post-clip').first().evaluate((clip, shown) => {
        const rect = clip.getBoundingClientRect();
        scrollBy({top:rect.top + rect.height * (1 - shown), behavior:'instant'});
    }, shown);
    await expectPlayback(player);
    await fraction(.5);
    await page.waitForTimeout(300);
    await expect(player).toHaveJSProperty('paused', false);
    await fraction(.3);
    await expect(player).toHaveCount(0);
    await fraction(.5);
    await page.waitForTimeout(300);
    await expect(player).toHaveCount(0);
    await center(page, 1);
    await expectPlayback(player);
    await page.locator('dialog').evaluate((d:HTMLDialogElement) => d.showModal());
    await expect(player).toHaveJSProperty('paused', true);
    await page.locator('dialog').evaluate((d:HTMLDialogElement) => d.close());
    await expectPlayback(player);
    for (const hidden of [true, false]) {
        await page.evaluate(hidden => {
            Object.defineProperty(document, 'hidden', {configurable:true, value:hidden});
            document.dispatchEvent(new Event('visibilitychange'));
        }, hidden);
        await expect(player).toHaveJSProperty('paused', hidden);
    }
    await page.getByRole('button', {name:'Pause'}).click();
    await expect(player).toHaveJSProperty('paused', true);
    await center(page, 2);
    await expectPlayback(page.locator('#post-video-2 video'));
    await center(page, 1);
    await expect(player).toHaveCount(0);
    await page.waitForTimeout(300);
    await expect(player).toHaveCount(0);
    await page.getByRole('button', {name:'Play', exact:true}).press('Enter');
    await expectPlayback(player);
    await expect.poll(() => views).toEqual(['/watch/1/play']);
    expect(errors).toEqual([]);
});

test('an interrupted resume keeps the same visible clip and its Pause control', async ({page}) => {
    const {views, errors} = await stories(page);
    const player = page.locator('#post-video-1 video');
    await expectPlayback(player);
    const dialog = page.locator('dialog');
    await dialog.evaluate((d:HTMLDialogElement) => d.showModal());
    await expect(player).toHaveJSProperty('paused', true);
    // A browser can still be winding down the pause when the page comes back.
    await player.evaluate((video:HTMLVideoElement) => {
        const play = video.play.bind(video);
        video.play = () => {
            video.play = play;
            return Promise.reject(new DOMException('Interrupted during resume', 'AbortError'));
        };
    });
    await dialog.evaluate((d:HTMLDialogElement) => d.close());
    const pause = page.getByRole('button', {name:'Pause', exact:true});
    await expect(pause).toBeVisible();
    await expectPlayback(player);
    await expect(page.locator('body')).toHaveAttribute('data-loads','1,');
    await pause.click();
    await expect(player).toHaveJSProperty('paused', true);
    expect(views).toEqual([]);
    expect(errors).toEqual([]);
});

test('a second interruption leaves Play available for a deliberate tap', async ({page}) => {
    const {views, errors} = await stories(page);
    const player = page.locator('#post-video-1 video');
    await expectPlayback(player);
    const dialog = page.locator('dialog');
    await dialog.evaluate((d:HTMLDialogElement) => d.showModal());
    await expect(player).toHaveJSProperty('paused', true);
    await player.evaluate((video:HTMLVideoElement) => {
        const play = video.play.bind(video);
        let attempts = 0;
        video.play = () => {
            if (++attempts === 2) video.play = play;
            video.dataset.attempts = String(attempts);
            return Promise.reject(new DOMException('Still interrupted', 'AbortError'));
        };
    });
    await dialog.evaluate((d:HTMLDialogElement) => d.close());
    await expect(player).toHaveAttribute('data-attempts','2');
    const play = page.getByRole('button', {name:'Play', exact:true});
    await expect(play).toBeVisible();
    await expect(player).toHaveJSProperty('paused', true);
    expect(views).toEqual([]);
    await play.click();
    await expectPlayback(player);
    await expect.poll(() => views).toEqual(['/watch/1/play']);
    expect(errors).toEqual([]);
});

test('Watch returns to a manually paused post at its own playback time and revision', async ({page}) => {
    const {errors} = await stories(page);
    await center(page, 10);
    await expect(page.locator('#post-video-20')).toBeAttached();
    await center(page, 15);
    const link = page.locator('#post-video-15 a.post-clip');
    const player = link.locator('video');
    await expectPlayback(player);
    await page.getByRole('button', {name:'Pause'}).click();
    await player.evaluate((video:HTMLVideoElement) => { video.currentTime = 4; });
    await expect(link).toHaveAttribute('href', '/watch/15');
    const top = (await link.boundingBox())!.y;
    await link.click();
    await page.getByRole('link', {name:'Back to Community'}).click();
    await expect(page).toHaveURL(/\/stories\?posts=2#post-video-15$/);
    await expect.poll(async () => Math.abs((await link.boundingBox())!.y - top)).toBeLessThan(3);
    // A late fragment scroll can follow native history traversal, even on a paused post.
    await page.locator('#post-video-15').evaluate(node => node.scrollIntoView({block:'start', behavior:'instant'}));
    await expect.poll(async () => Math.abs((await link.boundingBox())!.y - top)).toBeLessThan(3);
    await expect(page.getByRole('button', {name:'Play', exact:true})).toBeVisible();
    await page.getByRole('button', {name:'Play', exact:true}).click();
    await expectPlayback(player);
    expect(await player.evaluate((v:HTMLVideoElement) => v.currentTime)).toBeGreaterThanOrEqual(3.9);
    expect(errors).toEqual([]);
});

for (const disabled of [false, true]) {
    test('Back from Shop and Watch restores a later ' + (disabled ? 'poster' : 'inline video') + ' card', async ({page}) => {
        if (page.context().browser()?.browserType().name() === 'webkit') {
            await page.addInitScript(() => Object.defineProperty(window, 'navigation', {value:undefined}));
        }
        const {errors} = await stories(page, {disabled});
        await center(page, 10);
        await expect(page.locator('#post-video-20')).toBeAttached();
        await center(page, 15);
        const post = page.locator('#post-video-15');
        if (!disabled) await expectPlayback(post.locator('video'));
        const top = (await post.boundingBox())!.y;
        const restored = async () => {
            await expect(page).toHaveURL(/\/stories\?posts=2#post-video-15$/);
            await expect.poll(async () => Math.abs((await post.boundingBox())!.y - top)).toBeLessThan(3);
            if (disabled) await expect(page.locator('#feed video')).toHaveCount(0);
            else await expectPlayback(post.locator('video'));
        };
        await post.getByText('Shop this bowl').click();
        await expect(page).toHaveURL(/\/products\/bowl$/);
        await page.goBack();
        await restored();
        // Native Back can apply the Shop return fragment after pageshow, too.
        if (page.context().browser()?.browserType().name() === 'webkit') {
            await post.evaluate(node => node.scrollIntoView({block:'start', behavior:'instant'}));
            await restored();
        }
        await post.locator('a.post-clip').click();
        await page.getByRole('link', {name:'Back to Community'}).click();
        await restored();
        // Older WebKit can follow the link as a fresh page and apply its fragment late.
        if (page.context().browser()?.browserType().name() === 'webkit') {
            await post.evaluate(node => node.scrollIntoView({block:'start', behavior:'instant'}));
            await restored();
        }
        expect(errors).toEqual([]);
    });
}

test('a new edition does not inherit an earlier pause or timestamp', async ({page}) => {
    const options = {revision:1};
    const {errors} = await stories(page, options);
    const player = page.locator('#feed video');
    await expectPlayback(player);
    await page.getByRole('button', {name:'Pause'}).click();
    await player.evaluate((v:HTMLVideoElement) => { v.currentTime = 6; });
    await page.locator('.post-clip').first().click();
    const back = await page.getByRole('link', {name:'Back to Community'}).getAttribute('href');
    options.revision = 2;
    // Simulate a discarded tab (a true navigation, not a cached document).
    await page.goto(back!);
    await expectPlayback(player);
    await expect(page.locator('.post-clip').first()).toHaveAttribute('data-story-revision', '2');
    expect(await player.evaluate((v:HTMLVideoElement) => v.currentTime)).toBeLessThan(5);
    expect(errors).toEqual([]);
});

test('scrolling past a slow start releases it before another player starts', async ({page}) => {
    await page.addInitScript(() => {
        const play = HTMLMediaElement.prototype.play;
        HTMLMediaElement.prototype.play = function () {
            if (!this.src.endsWith('?id=1')) return play.call(this);
            const stalled = this;
            return new Promise((_, reject) => {
                window.addEventListener('cancel-stall', () => {
                    document.body.dataset.stalled = stalled.hasAttribute('src') || !stalled.paused ? 'active' : 'released';
                    reject(new DOMException('Late rejection', 'AbortError'));
                }, {once:true});
            });
        };
    });
    const {views, errors} = await stories(page);
    await expect(page.locator('#post-video-1 video')).toHaveCount(1);
    await expect(page.locator('#post-video-1 .post-clip img').last()).toBeVisible();
    await center(page, 2);
    const next = page.locator('#post-video-2 video');
    await expectPlayback(next);
    await page.evaluate(() => dispatchEvent(new Event('cancel-stall')));
    await expect(page.locator('body')).toHaveAttribute('data-stalled', 'released');
    await expect(next).toHaveJSProperty('paused', false);
    expect(views).toEqual([]);
    expect(errors).toEqual([]);
});

test('the welcome uses its light rendition inline and keeps the original Watch destination', async ({page}) => {
    const {views, errors} = await stories(page, {founder:true});
    const link = page.locator('a.founder-welcome');
    await expectPlayback(link.locator('video'));
    await expect(link.locator('video')).toHaveAttribute('src', /quality=360/);
    await expect(link.getByText('John’s welcome')).toBeVisible();
    await expect(page.locator('#feed video')).toHaveCount(1);
    await link.click();
    await expect(page).toHaveURL(/\/watch\/97\?story_revision=1#clip-97$/);
    expect(views).toEqual([]);
    expect(errors).toEqual([]);
});

for (const mode of ['reduced motion', 'data saver', 'disabled', 'imported film', 'offline', 'blocked', 'missing media']) {
    test('Watch poster survives ' + mode, async ({page}) => {
        if (mode === 'reduced motion') await page.emulateMedia({reducedMotion:'reduce'});
        if (mode === 'data saver') await page.addInitScript(() => Object.defineProperty(navigator, 'connection', {value:{saveData:true}}));
        if (mode === 'offline') await page.addInitScript(() => Object.defineProperty(navigator, 'onLine', {configurable:true, value:false}));
        if (mode === 'blocked') await page.addInitScript(() => {
            HTMLMediaElement.prototype.play = () => Promise.reject(new DOMException('Blocked', 'NotAllowedError'));
        });
        const {views, errors} = await stories(page, {disabled:mode === 'disabled', external:mode === 'imported film', invalid:mode === 'missing media'});
        const link = page.locator('a.post-clip').first();
        if (mode === 'blocked' || mode === 'missing media') await expect(page.locator('body')).toHaveAttribute('data-loads', '1,');
        else {
            await page.waitForTimeout(450);
            await expect(page.locator('body')).not.toHaveAttribute('data-loads', /.+/);
        }
        await expect(page.locator('#feed video')).toHaveCount(0);
        await expect(link).toHaveAttribute('href', '/watch/1');
        await expect(link.locator('img:not(.post-clip-backdrop)')).toBeVisible();
        if (mode === 'offline') {
            await page.evaluate(() => {
                Object.defineProperty(navigator, 'onLine', {value:true});
                dispatchEvent(new Event('online'));
            });
            await expectPlayback(link.locator('video'));
        }
        expect(views).toEqual([]);
        expect(errors).toEqual([]);
    });
}

test('Community toggles inline and hands the current frame to Watch and back', async ({page}) => {
    const {errors} = await stories(page, {handoff:true});
    const card = page.locator('#post-video-1');
    const video = card.locator('video');
    await expectPlayback(video);
    const originalTop = (await card.boundingBox())!.y;
    await card.locator('.post-clip').click();
    await expect(video).toHaveJSProperty('paused', true);
    await video.evaluate((player:HTMLVideoElement) => {player.currentTime = 2;});
    await card.getByRole('link', {name:'Open in Watch'}).click();
    const film = page.locator('video[data-watch-player]');
    await expectPlayback(film);
    await expect.poll(() => film.evaluate((player:HTMLVideoElement) => player.currentTime)).toBeGreaterThanOrEqual(1.9);
    await film.evaluate((player:HTMLVideoElement) => {player.pause(); player.currentTime = 5;});
    await expect.poll(() => film.evaluate((player:HTMLVideoElement) => player.seeking)).toBe(false);
    await page.getByRole('link', {name:'Back to Community'}).click();
    await expect(page).toHaveURL(/\/stories#post-video-1$/);
    await card.getByRole('button', {name:'Play', exact:true}).click();
    // A late WebKit fragment scroll after the tap must keep this post in focus.
    await card.evaluate(el => el.scrollIntoView({block:'start', behavior:'instant'}));
    await expect.poll(async () => Math.abs((await card.boundingBox())!.y - originalTop)).toBeLessThan(3);
    await expectPlayback(video);
    expect(await video.evaluate((player:HTMLVideoElement) => player.currentTime)).toBeGreaterThanOrEqual(4.9);
    expect(errors).toEqual([]);
});
