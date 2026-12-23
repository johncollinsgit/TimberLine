// Build Vite and export CommunityTest with STORY_VIDEO_FIXTURES=1.
import { chromium, expect, webkit } from '@playwright/test';
import assert from 'node:assert/strict';
import { readFileSync, statSync } from 'node:fs';
import { createServer } from 'node:http';
import { resolve, sep } from 'node:path';

const fixtureOrigin = 'https://community-market.test';
const output = process.env.STORY_VIDEO_OUTPUT;
const publicRoot = resolve('public');
const fixture = name => readFileSync('storage/framework/testing/basket-review/story-video-' + name + '.html', 'utf8');
const message = 'Here is how I glaze the breakfast bowls.';
const film = readFileSync('tests/e2e/marketplace/fixtures/motion.mp4');

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [320, 390, 768, 1440]) {
            const mobile = width <= 390;
            const page = await browser.newPage({ viewport: { width, height: mobile ? 844 : 920 }, hasTouch: mobile,
                isMobile: mobile, serviceWorkers: 'block', reducedMotion: 'reduce' });
            const errors = [];
            const sent = [];
            page.on('pageerror', error => errors.push(error.message));
            const editor = '/maker/1/update';
            const post = '/community/posts/1';
            let before = true;
            let withdrawn = false;
            // WebKit's decoder may make its own byte-range requests.
            const server = createServer((request, response) => {
                if (!/^\/watch\/\d+\/film(?:\?|$)/.test(request.url)) return response.writeHead(404).end();
                const range = request.headers.range?.match(/^bytes=(\d+)-(\d*)$/);
                const start = Number(range?.[1] || 0);
                const end = Math.min(Number(range?.[2] || film.length - 1), film.length - 1);
                response.writeHead(range ? 206 : 200, { 'Content-Type': 'video/mp4', 'Accept-Ranges': 'bytes',
                    'Content-Length': end - start + 1, ...range && { 'Content-Range': `bytes ${start}-${end}/${film.length}` } });
                response.end(film.subarray(start, end + 1));
            });
            await new Promise(ready => server.listen(0, '127.0.0.1', ready));
            server.unref();
            page.on('close', () => { server.closeAllConnections(); server.close(); });
            const origin = 'http://127.0.0.1:' + server.address().port;
            await page.route('**/*', route => {
                const request = route.request();
                const url = new URL(request.url());
                if (url.origin !== origin) return route.abort();
                const show = name => route.fulfill({ contentType: 'text/html; charset=utf-8', body: fixture(name).replaceAll(fixtureOrigin, origin) });
                if (request.method() === 'POST' && url.pathname === editor) {
                    sent.push(request.postData());
                    return route.fulfill({ status: 204 });
                }
                if (request.method() !== 'GET') return route.abort();
                if (url.pathname === editor) return show(before ? 'before' : 'editor');
                if (url.pathname === post) return show(withdrawn ? 'withdrawn' : 'post');
                if (url.pathname === '/community/posts/2') return show('long-post');
                if (url.pathname === '/stories') return show('feed');
                if (url.pathname === '/watch/1') return show('short');
                if (url.pathname === '/watch/2') return show('long');
                if (/^\/watch\/\d+\/film$/.test(url.pathname)) return route.continue();
                if (/^\/watch\/\d+\/poster\.jpg$/.test(url.pathname)) {
                    return route.fulfill({ path: resolve(publicRoot, 'images/marketplace/categories/ceramics.jpg') });
                }
                const path = resolve(publicRoot, '.' + url.pathname);
                if (path.startsWith(publicRoot + sep) && statSync(path, { throwIfNoEntry: false })?.isFile()) return route.fulfill({ path });
                return route.abort();
            });

            async function capture(name, fullPage = false) {
                await page.evaluate(() => document.fonts.ready);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                if (output && engine === chromium && [390, 1440].includes(width)) {
                    await page.screenshot({ path: output + '-' + name + '-' + width + '.png', animations: 'disabled', fullPage });
                }
            }

            await page.goto(origin + editor);
            const form = page.locator('[data-studio-post]');
            await form.getByRole('textbox', { name: 'Your update' }).fill(message);
            await expect(form.getByLabel('Link a video')).toHaveCount(0);
            await form.getByRole('button', { name: 'Submit for review' }).scrollIntoViewIfNeeded();
            await capture('before');
            before = false;
            await page.reload();
            const video = form.getByLabel('Link a video');
            await expect(form.getByRole('textbox', { name: 'Your update' })).toHaveValue(message);
            await video.selectOption({ label: 'Short · Glazing the breakfast bowl' });
            await page.reload();
            await expect(video).toHaveValue('1:2');
            assert.ok((await video.boundingBox()).height >= 44);
            await form.locator('[data-pick-product]').click();
            await page.getByRole('button', { name: /Breakfast bowl/ }).click();
            await form.getByLabel('Link a market').selectOption('1');
            const submit = form.getByRole('button', { name: 'Submit for review' });
            await submit.scrollIntoViewIfNeeded();
            await capture('composer');
            await submit.click();
            assert.match(sent[0], /name="video_ref"\r\n\r\n1:2/);
            assert.match(sent[0], /name="product"\r\n\r\nmarketplace:1/);
            assert.match(sent[0], /name="market"\r\n\r\n1/);

            await page.goto(origin + '/stories');
            const card = page.locator('#community-1');
            const watch = card.getByRole('link', { name: /Watch Short/ });
            await page.evaluate(async () => {
                await document.fonts.ready;
                const story = document.getElementById('community-1');
                window.scrollBy(0, story.getBoundingClientRect().top - 100);
                story.addEventListener('click', () => {
                    sessionStorage.setItem('tested-story-top', story.getBoundingClientRect().top);
                }, { once: true });
            });
            await watch.click();
            const top = parseFloat(await page.evaluate(() => sessionStorage.getItem('tested-story-top')));
            assert.ok(Number.isFinite(top));
            await expect(page.locator('[data-clips]')).toBeVisible();
            await page.getByRole('link', { name: 'Play Glazing the breakfast bowl' }).click();
            const clip = page.locator('[data-clips] video[aria-label="Glazing the breakfast bowl"]');
            await expect(clip).toBeVisible();
            await clip.evaluate(video => { video.muted = true; return video.play(); });
            await expect.poll(() => clip.evaluate(video => video.currentTime)).toBeGreaterThan(0);
            await expect(page.getByRole('link', { name: 'Back to Community' })).toBeVisible();
            await page.getByRole('link', { name: 'Back to Community' }).click();
            await expect(page).toHaveURL(/\/stories#community-1$/);
            await expect.poll(async () => Math.abs((await card.boundingBox()).y - top)).toBeLessThan(6);

            await page.goto(origin + post);
            await capture('published', true);
            await watch.click();
            await page.getByRole('link', { name: 'Back to post' }).click();
            await expect(page).toHaveURL(/\/community\/posts\/1#community-1$/);
            withdrawn = true;
            await page.reload();
            await expect(watch).toHaveCount(0);
            await expect(card.getByText(/The oatmeal glaze comes out a little different every time/)).toBeVisible();

            await page.goto(origin + '/community/posts/2');
            await page.getByRole('link', { name: /Watch video/ }).click();
            await page.getByRole('link', { name: 'Play From clay to kiln' }).click();
            const player = page.locator('video[data-watch-player]');
            await expect(player).toBeVisible();
            await player.evaluate(video => { video.muted = true; return video.play(); });
            await expect.poll(() => player.evaluate(video => video.currentTime)).toBeGreaterThan(0);
            await page.getByRole('link', { name: 'Back to post' }).click();
            await expect(page).toHaveURL(/\/community\/posts\/2#community-2$/);
            assert.deepEqual(errors, []);
            console.log(engine.name(), width, 'draft recovery, three links, Short and film return');
            await page.close();
        }
    } finally {
        await browser.close();
    }
}
