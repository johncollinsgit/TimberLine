// Build Vite and run WatchLibraryTest with WATCH_BLOCK_FIXTURES=1.
import {chromium, webkit} from '@playwright/test';
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';

const base = 'https://marketsandmakers.test';
const watch = base + '/watch';
const assets = resolve('public');
const fixtures = 'storage/framework/testing/basket-review/watch-block-';
const html = Object.fromEntries(['before', 'after', 'manage'].map(name =>
    [name, readFileSync(fixtures + name, 'utf8')]));
const catalog = Object.fromEntries(['before', 'after'].map(name =>
    [name, JSON.parse(readFileSync(fixtures + name + 'Library', 'utf8'))]));
const scope = html.before.match(/data-watch-tools data-scope="([^"]+)"/)[1];
const key = 'mm.watch.v1.' + scope;
const ids = catalog.before.videos.map(video => video.id);

for (const [engine, width] of [[webkit, 390], [chromium, 1440]]) {
    const browser = await engine.launch();
    try {
        const page = await browser.newPage({viewport:{width,height:880}, hasTouch:width < 700,
            reducedMotion:'reduce', serviceWorkers:'block'});
        let blocked = false;
        let unblocks = 0;
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.addInitScript(({key,ids}) => {
            if (location.pathname !== '/watch' || sessionStorage.getItem('watch-block-seeded')) return;
            sessionStorage.setItem('watch-block-seeded', '1');
            localStorage.setItem(key, JSON.stringify({queue:ids, remember:false}));
        }, {key,ids});
        await page.route('**/*', async route => {
            const request = route.request();
            const url = new URL(request.url());
            if (url.origin !== base) return route.abort();
            if (url.pathname === '/watch') {
                return route.fulfill({contentType:'text/html', body:html[blocked ? 'after' : 'before']});
            }
            if (url.pathname === '/watch/library') {
                const asked = new Set(request.postDataJSON().ids);
                const videos = catalog[blocked ? 'after' : 'before'].videos.filter(video => asked.has(video.id));
                return route.fulfill({json:{videos, unavailable:[]}});
            }
            if (url.pathname === '/community/network') return route.fulfill({contentType:'text/html', body:html.manage});
            if (request.method() === 'POST' && url.pathname.endsWith('/friend')) {
                const fields = new URLSearchParams(request.postData());
                assert.equal(fields.get('action'), 'unblock');
                unblocks++;
                blocked = false;
                return route.fulfill({contentType:'text/html',body:'<script>location.replace("/watch")</script>'});
            }
            if (request.method() !== 'GET') return route.fulfill({json:{}});
            if (url.pathname.endsWith('/poster.jpg')) {
                const poster = url.pathname === '/watch/' + ids[0] + '/poster.jpg' ? 'welcome/market.webp' : 'pottery-workbench.webp';
                return route.fulfill({path:resolve(assets,'images/marketplace',poster), contentType:'image/webp'});
            }
            const path = resolve(assets, '.' + decodeURIComponent(url.pathname));
            if (path.startsWith(assets + sep) && statSync(path,{throwIfNoEntry:false})?.isFile()) return route.fulfill({path});
            return route.abort();
        });

        const library = page.locator('.cinema-library > summary');
        const queue = page.getByRole('button',{name:/Watch later \d/,exact:false});
        const published = page.locator('.cinema-body').getByText('Paper flower workshop',{exact:true});
        const shoot = async phase => {
            await page.evaluate(() => document.fonts.ready);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            if (process.env.WATCH_BLOCK_CAPTURE) {
                await page.screenshot({path:process.env.WATCH_BLOCK_CAPTURE + '-' + phase + '-' + width + '.png', animations:'disabled'});
            }
        };
        await page.goto(watch);
        await published.first().waitFor();
        await shoot('before');
        await library.click();
        await queue.first().click();
        const saved = page.locator('[data-list="queue"]');
        await saved.getByText('Paper flower workshop',{exact:false}).waitFor();
        blocked = true;
        await page.reload();
        await page.locator('.cinema-body').getByText('Clay at the wheel',{exact:true}).first().waitFor();
        assert.equal(await published.count(),0);
        await shoot('after');
        await library.click();
        await queue.first().click();
        await saved.getByText('Clay at the wheel',{exact:false}).waitFor();
        assert.equal(await saved.getByText('Paper flower workshop',{exact:false}).count(),0);
        assert.equal(await saved.getByRole('button',{name:/Move (earlier|later)/}).count(),0);
        assert.deepEqual(await page.evaluate(key => JSON.parse(localStorage.getItem(key)).queue,key),ids);
        await page.getByText('Storage and privacy',{exact:true}).click();
        const manage = page.getByRole('link',{name:'Manage blocks',exact:true});
        await manage.waitFor();
        assert.ok((await manage.boundingBox()).height >= 44);
        await shoot('privacy');
        await manage.click();
        await page.waitForURL(base+'/community/network#connections');
        await page.getByRole('heading',{name:'Blocked profiles'}).waitFor();
        await page.getByRole('button',{name:'Unblock',exact:true}).click();
        await page.waitForURL(watch);
        await published.first().waitFor();
        await library.click();
        await queue.first().click();
        await saved.getByText('Paper flower workshop',{exact:false}).waitFor();
        assert.equal(unblocks,1);
        assert.deepEqual(errors,[]);
        console.log(engine.name(), width, 'discover, saved queue, manage blocks, unblock and return passed');
    } finally {
        await browser.close();
    }
}
