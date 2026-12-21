// Build Vite and run BasketWatchTest, VideoCommentsTest and CommunityTest with BASKET_PREVIEW_FIXTURES=1 first.
// WebKit's native decoder requests byte ranges outside the browser route interceptor.
// Serve only the small repository test movie on an ephemeral loopback port.
import {chromium, webkit} from '@playwright/test';
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {createServer} from 'node:http';
import {resolve, sep} from 'node:path';

const assets = resolve('public');
const html = name => readFileSync('storage/framework/testing/basket-review/' + name + '.html', 'utf8');
const routes = new Map([
    ['/watch', html('watch')], ['/watch/1', html('watch-long')], ['/watch/2', html('watch-short')],
    ['/stories', html('watch-community')],
]);
const playing = page => page.waitForFunction(() => [...document.querySelectorAll('video[data-watch-player]')]
    .some(video => !video.paused && video.currentTime > 0));

async function checkShortActions(page, origin) {
    let attempts = 0;
    await page.route(origin + '/watch/2', route => route.fulfill({
        contentType:'text/html; charset=UTF-8', body:html('watch-member').replaceAll('https://marketsandmakers.test', origin),
    }));
    await page.route(origin + '/makers/field-notes/follow', route => {
        assert.equal(route.request().method(), 'POST');
        return ++attempts === 1 ? route.fulfill({status:503}) : route.fulfill({json:{selected:true}});
    });
    await page.route(origin + '/watch/2/shop', route => route.fulfill({json:{html:''}}));
    await page.goto(origin + '/watch/2');
    await playing(page);
    const clip = page.locator('[data-current][data-clip]');
    const follow = clip.locator('.clip-quick [data-clip-choice] button');
    assert.equal(await follow.getAttribute('aria-label'), 'Follow');
    assert.equal(await follow.locator('.clip-plus').isVisible(), true);
    assert.equal(await clip.locator('.clip-quick [data-open-shop]').getAttribute('aria-label'), 'Shop');
    assert.equal(await clip.locator('.clip-quick [data-ask-clip]').getAttribute('aria-label'), 'Ask a question');
    await follow.click();
    await clip.locator('.clip-quick [role=status]').filter({hasText:'Try again.'}).waitFor();
    assert.equal(await follow.getAttribute('aria-pressed'), 'false');
    await follow.click();
    await clip.locator('.clip-quick [aria-pressed=true]').waitFor();
    assert.equal(await follow.getAttribute('aria-label'), 'Following');
    assert.equal(await follow.locator('.clip-check').isVisible(), true);
    assert.equal(await follow.locator('.clip-plus').isVisible(), false);
    assert.equal((await clip.locator('.clip-quick').innerText()).trim(), '');
    assert.equal(attempts, 2);
    assert.equal(await page.locator('[data-clip-choice] button[aria-pressed=true]').count(), 4);
    assert.equal(await clip.locator('video').evaluate(v => v.paused), false);
    await page.evaluate(() => document.fonts.ready);
    for (const [width,height] of [[320,680],[390,844],[640,360],[768,1024],[1440,940]]) {
        await page.setViewportSize({width,height});
        const boxes = await clip.locator('.clip-credit, .clip-quick button, button.clip-more').evaluateAll(nodes => nodes.map(node => {
            const {x,y,width,height,right,bottom} = node.getBoundingClientRect();
            return {x,y,width,height,right,bottom};
        }));
        assert.equal(boxes.length, 5);
        boxes.forEach((box,i) => {
            assert.ok(box.width >= 44 && box.height >= 44 && box.bottom <= height && box.y >= 0, JSON.stringify(box));
            assert.ok(box.x >= (boxes[i-1]?.right ?? 0) && box.right <= width && Math.abs(box.y - boxes[0].y) < 1, JSON.stringify(boxes));
        });
    }
    await clip.locator('[data-open-shop]').click();
    const drawer = clip.locator('[data-sheet=shop][open]');
    assert.equal(await drawer.locator('[data-clip-choice] button').innerText(), 'Following');
    await drawer.locator('[data-ask-clip]').click();
    await clip.locator('[data-sheet=comment][open] .clip-close').click();
    await clip.locator('.clip-quick [data-ask-clip]').click();
    await clip.locator('[data-sheet=comment][open] .clip-close').click();
    await clip.locator('button.clip-more').click();
    await clip.locator('.clip-actions [data-watch-save]').waitFor();
    await clip.locator('button.clip-more').click();
    await page.locator('.clip-stack').press('ArrowDown');
    await page.locator('[data-current][data-clip-id="3"]').waitFor();
    assert.equal(await follow.getAttribute('aria-label'), 'Following');
    assert.equal(await clip.locator('.clip-quick [data-ask-clip]').count(), 0);
}

async function checkDiscussion(page, origin) {
    const dialog = page.locator('[data-current] [data-sheet=comment][open]');
    const form = dialog.locator('[data-public-comment]');
    const messages = [];
    await page.route(origin + '/watch/2/comments', route => {
        messages.push(route.request().postDataBuffer().toString());
        if (messages.length === 1) return route.abort();
        return route.fulfill({json:{status:'pending', next_key:'2d3fe7d2-4107-4cf1-92f8-3772559adcef'}});
    });
    await page.goto(origin + '/watch/2');
    await playing(page);
    const clip = page.locator('[data-current][data-clip-id="2"]');
    const video = await clip.locator('video').elementHandle();
    await page.evaluate(() => document.fonts.ready);
    for (const [width, height] of [[320,680],[390,844],[768,1024],[1440,940]]) {
        await page.setViewportSize({width,height});
        await clip.locator('.clip-quick [data-ask-clip]').click();
        await dialog.waitFor();
        assert.equal(await form.locator('.film-consent').isVisible(), false);
        assert.ok((await dialog.boundingBox()).height < 205);
        await form.locator('textarea').fill('Which clay did you use?');
        const submit = form.locator('[type=submit]');
        const box = await submit.boundingBox();
        assert.ok(box.height >= 44 && box.y + box.height <= height, JSON.stringify(box));
        await form.locator('.film-rules summary').click();
        assert.ok(await form.getByText('Be kind', {exact:false}).isVisible());
        assert.ok(await dialog.evaluate(d => d.scrollWidth <= d.clientWidth + 1));
        await form.locator('.film-rules summary').click();
        await submit.click();
        assert.equal(messages.length, 0);
        await dialog.locator('.clip-close').click();
        await clip.locator('.clip-quick [data-ask-clip]').click();
        assert.equal(await form.locator('textarea').inputValue(), 'Which clay did you use?');
        if (width !== 1440) {
            await form.locator('textarea').fill('');
            await dialog.locator('.clip-close').click();
        }
    }
    const key = await form.locator('[name=request_key]').inputValue();
    await form.locator('[name=promise]').check();
    await form.locator('[type=submit]').click();
    await dialog.locator('[data-comment-error]').waitFor();
    assert.equal(await form.locator('textarea').inputValue(), 'Which clay did you use?');
    await form.locator('[type=submit]').click();
    await dialog.getByText('Sent for review').waitFor();
    assert.equal(messages.length, 2);
    assert.ok(messages.every(message => message.includes(key) && message.includes('Which clay did you use?')));
    await dialog.locator('[data-continue-watching]').click();
    await playing(page);
    assert.ok(await video.evaluate(el => el.isConnected && !el.paused));
    assert.equal(page.url(), origin+'/watch/2');
    await clip.locator('.clip-quick [data-ask-clip]').click();
    assert.equal(await form.locator('textarea').inputValue(), '');
    assert.equal(await form.locator('[name=promise]').isChecked(), false);
    assert.notEqual(await form.locator('[name=request_key]').inputValue(), key);
    await dialog.locator('.clip-close').click();

    let attempts = 0;
    await page.route(origin + '/watch/1/comments/2/like', route => {
        const posted = route.request().postData();
        assert.ok(posted.includes('name="video_revision"') && posted.includes('name="liked"'));
        if (++attempts % 3 === 1) return route.fulfill({status:503});
        const liked = attempts % 3 === 2;
        return route.fulfill({json:{liked,likes:Number(liked),top:null}});
    });
    // The rendered second page is selected by the server from the approved reply ID.
    await page.route(url => url.origin === origin && url.pathname === '/watch/1' && url.searchParams.get('answer') === '2', route => route.fulfill({
        contentType:'text/html; charset=UTF-8', body:html('watch-answer').replaceAll('https://community-market.test', origin),
    }));
    for (const width of [390,1440]) {
        await page.setViewportSize({width,height:width === 390 ? 844 : 940});
        await page.goto(origin + '/stories');
        await page.goto(origin + '/watch/1?comments=1&answer=2#answer-2');
        const answer = dialog.locator('#answer-2[data-focus-answer]');
        await answer.waitFor();
        assert.ok((await answer.innerText()).includes('Carolina red clay.'));
        await page.waitForFunction(() => document.activeElement.id === 'answer-2');
        assert.ok(await answer.evaluate(el => {
            const sheet = el.closest('dialog');
            const rect = el.getBoundingClientRect();
            return rect.top >= sheet.querySelector('.clip-discussion-head').getBoundingClientRect().bottom - 1
                && rect.bottom <= sheet.getBoundingClientRect().bottom + 1;
        }));
        const heart = answer.locator('[data-comment-like] button');
        await heart.click();
        await answer.getByText('Couldn’t save your like.', {exact:false}).waitFor();
        assert.equal(await heart.getAttribute('aria-pressed'), 'false');
        await heart.click();
        await answer.getByLabel('Unlike comment').waitFor();
        assert.equal(await heart.innerText(), '1');
        await heart.click();
        await answer.getByLabel('Like comment', {exact:true}).waitFor();
        assert.ok(await dialog.evaluate(d => d.scrollWidth <= d.clientWidth + 1));
        await answer.locator('summary').click();
        await answer.getByText('Send report').waitFor();
        await answer.locator('summary').click();
        await dialog.locator('.clip-close').click();
        assert.equal(await page.locator('[data-current]').getAttribute('data-clip-id'), '1');
    }
}

async function checkCommentHearts(page, origin) {
    const local = html => html.replaceAll('https://community-market.test', origin);
    await page.route(origin + '/community/entries/*/photo', route => route.fulfill({path:'public/images/marketplace/categories/ceramics.jpg'}));
    await page.route(origin + '/community/posts/1', route => route.fulfill({contentType:'text/html; charset=UTF-8',body:local(html('comment-thread'))}));
    await page.route(origin + '/community/entries/1', route => route.fulfill({contentType:'application/json',body:local(JSON.stringify(JSON.parse(readFileSync('storage/framework/testing/basket-review/comment-photo.json','utf8'))))}));
    await page.route(origin + '/community/entries/2/like', route => route.fulfill({json:{liked:false,likes:0,top:null}}));
    for (const width of [320,390,1440]) {
        await page.setViewportSize({width,height:844});
        await page.goto(origin + '/community/posts/1');
        const first = page.locator('#community-2');
        await first.locator('[data-top-comment]').waitFor();
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
        await page.waitForSelector('dialog.mm-gallery', {state:'attached'});
        await page.locator('#community-1 .community-picture').click();
        await page.locator('.mm-gallery [data-discuss]').click();
        const row = page.locator('.mg-note').first();
        await row.locator('.comment-award').waitFor();
        await row.getByLabel('Unlike comment').click();
        await row.getByLabel('Like comment',{exact:true}).waitFor();
        assert.equal(await row.locator('.comment-award').count(), 0);
        await page.keyboard.press('Escape');
        await page.keyboard.press('Escape');
        await first.getByLabel('Like comment',{exact:true}).waitFor();
        assert.equal(await first.locator('[data-top-comment]').isVisible(), false);
    }
}

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    const ext = engine === webkit && process.platform === 'linux' ? 'webm' : 'mp4';
    const movie = readFileSync('tests/e2e/marketplace/fixtures/motion.' + ext);
    const server = createServer((req, res) => {
        if (!/^\/watch\/\d+\/film$/.test(req.url)) return res.writeHead(404).end();
        const range = req.headers.range?.match(/^bytes=(\d+)-(\d*)$/);
        const start = Number(range?.[1] || 0);
        const end = Math.min(Number(range?.[2] || movie.length - 1), movie.length - 1);
        if (start > end) return res.writeHead(416).end();
        res.writeHead(range ? 206 : 200, {'Content-Type':'video/' + ext, 'Accept-Ranges':'bytes',
            'Content-Length':end - start + 1,
            ...range && {'Content-Range':'bytes ' + start + '-' + end + '/' + movie.length}});
        res.end(movie.subarray(start, end + 1));
    });
    await new Promise(ready => server.listen(0, '127.0.0.1', ready));
    const origin = 'http://127.0.0.1:' + server.address().port;
    try {
        for (const mode of ['muted', 'reduce', 'save', 'blocked']) {
            const page = await browser.newPage({serviceWorkers:'block', viewport:{width:390, height:740},
                reducedMotion: mode === 'reduce' ? 'reduce' : 'no-preference'});
            const errors = [];
            let plays = 0;
            page.setDefaultTimeout(5500);
            page.on('pageerror', e => errors.push(e.message));
            await page.route('**/*', route => {
                const request = route.request();
                const url = new URL(request.url());
                if (url.protocol === 'blob:') return route.continue();
                if (url.origin !== origin) return route.abort();
                if (request.method() === 'POST' && /^\/watch\/\d+\/play$/.test(url.pathname)) {
                    return route.fulfill({status:204, headers:{'X-Video-Views':String(++plays)}});
                }
                if (request.method() !== 'GET') return route.abort();
                if (request.isNavigationRequest() && routes.has(url.pathname)) {
                    const body = routes.get(url.pathname).replaceAll('https://marketsandmakers.test', origin);
                    return route.fulfill({contentType:'text/html; charset=UTF-8', body});
                }
                if (/^\/watch\/\d+\/film$/.test(url.pathname)) return route.continue();
                if (/^\/watch\/\d+\/poster\.jpg$/.test(url.pathname)) {
                    return route.fulfill({path:resolve(assets,'images/marketplace/categories/ceramics.jpg')});
                }
                const path = resolve(assets, '.' + url.pathname);
                if (path.startsWith(assets + sep) && statSync(path, {throwIfNoEntry:false})?.isFile()) return route.fulfill({path});
                return route.abort();
            });
            if (mode === 'save') await page.addInitScript(() => Object.defineProperty(navigator, 'connection', {value:{saveData:true}}));
            if (mode === 'blocked') await page.addInitScript(() => {
                const play = HTMLMediaElement.prototype.play;
                HTMLMediaElement.prototype.play = function () {
                    HTMLMediaElement.prototype.play = play;
                    return Promise.reject(new DOMException('Automatic play declined', 'NotAllowedError'));
                };
            });
            await page.goto(origin + '/watch');
            await page.locator('.cinema-lead [data-watch-save]').waitFor();
            const lead = page.locator('.cinema-lead video');
            if (mode === 'muted') {
                await playing(page);
                assert.equal(await lead.evaluate(v => v.muted), true);
            } else {
                if (mode === 'blocked') {
                    assert.equal(await lead.evaluate(v => v.paused), true);
                    await page.locator('.cinema-lead [data-mm-action="toggle"]').first().click();
                } else {
                    assert.equal(await lead.count(), 0);
                    assert.equal(plays, 0);
                    await page.locator('.cinema-lead [data-load-film]').click();
                }
                await playing(page);
            }
            await page.waitForFunction(() => document.querySelector('.cinema-lead [data-video-views]')?.textContent.includes('1 view'));
            assert.equal(plays, 1);
            if (mode === 'muted') {
                for (const [source, id, selector] of [
                    ['/watch', 'watch-card-1', '.watch-open'], ['/watch', 'watch-card-2', '.cinema-frame'],
                    ['/stories', 'post-video-1', '.post-clip'], ['/stories', 'post-video-2', '.post-clip'],
                ]) {
                    await page.goto(origin + source);
                    const card = page.locator('#' + id);
                    await card.evaluate(async node => {
                        await document.fonts.ready;
                        node.scrollIntoView({block:'center', inline:'nearest', behavior:'instant'});
                    });
                    const before = await card.boundingBox();
                    await card.locator(selector).click();
                    const back = page.locator('[data-watch-back]');
                    await back.waitFor();
                    const label = source === '/watch' ? 'Back to Watch' : 'Back to Community';
                    await page.waitForFunction(value => document.querySelector('[data-watch-back]')?.getAttribute('aria-label') === value, label);
                    if (id.endsWith('-2')) {
                        await playing(page);
                        await page.locator('.clip-stack').press('ArrowDown');
                        await page.waitForSelector('[data-current][data-clip-id="3"]');
                    } else {
                        await page.locator('.watch-long [data-load-film]').click();
                        await playing(page);
                    }
                    await back.click();
                    await page.waitForURL(origin + source + '#' + id);
                    await page.waitForFunction(({id, before}) => {
                        const rect = document.getElementById(id)?.getBoundingClientRect();
                        return rect && Math.abs(rect.top - before.y) < 4 && Math.abs(rect.left - before.x) < 4;
                    }, {id, before});
                    if (source === '/watch') assert.equal(await lead.count(), 0);
                }
            }
            if (mode === 'muted') {
                await checkShortActions(page, origin);
                await checkDiscussion(page, origin);
                await checkCommentHearts(page, origin);
            }
            assert.deepEqual(errors, []);
            await page.close();
            console.log(engine.name(), mode, 'passed');
        }
    } finally {
        await browser.close();
        server.closeAllConnections();
        server.close();
    }
}
