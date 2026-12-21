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
