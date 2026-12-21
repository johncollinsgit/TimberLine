// Build Vite and run BasketWatchTest with BASKET_PREVIEW_FIXTURES=1 first.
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
            if (mode === 'muted') await checkShortActions(page, origin);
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
