// Render the isolated marketplace fixtures with BASKET_PREVIEW_FIXTURES=1 first.
// Browser traffic stays local. No accounts, provider data or browser profile required.
import {chromium, webkit} from '@playwright/test';
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';

const fixtures = resolve('storage/framework/testing/basket-review');
const assets = resolve('public');
const widths = [320, 390, 768, 800, 820, 940, 1024, 1440];

async function checkNavigation(page, height) {
    const nav = page.locator('.mh-tabs');
    await page.setViewportSize({width: page.viewportSize().width, height});
    await page.locator('.mh-main').waitFor();
    for (const progress of [0, .4, 1, 0]) {
        const result = await nav.evaluate(async (bar, offset) => {
            const main = document.querySelector('.mh-main');
            main.scrollTop = offset * (main.scrollHeight - main.clientHeight);
            await new Promise(requestAnimationFrame);
            const bounds = bar.getBoundingClientRect();
            const last = [...main.querySelectorAll('a,button,summary')].filter(el => el.offsetWidth).at(-1);
            return {
                anchored: Math.abs(bounds.bottom - innerHeight) < 1,
                separate: main.getBoundingClientRect().bottom <= bounds.top + 1,
                lastVisible: !last || last.getBoundingClientRect().bottom <= bounds.top + 1,
                reachable: [...bar.querySelectorAll('a')].every(el => el.offsetHeight >= 44 && el.offsetWidth >= 44),
            };
        }, progress);
        assert.ok(result.anchored && result.separate && result.reachable, JSON.stringify(result));
        if (progress === 1) assert.ok(result.lastVisible, 'Last maker action hidden under navigation');
    }
}

async function check(engine) {
    const browser = await engine.launch();
    try {
        const page = await browser.newPage({serviceWorkers: 'block', hasTouch: true, reducedMotion: 'reduce'});
        page.setDefaultTimeout(5000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        let html;
        await page.route('**/*', route => {
            const req = route.request();
            const url = new URL(req.url());
            if (req.method() !== 'GET') return route.abort();
            if (req.isNavigationRequest()) return route.fulfill({contentType: 'text/html', body: html});
            if (['xhr', 'fetch'].includes(req.resourceType())) return route.fulfill({json: {}});
            const file = resolve(assets, '.' + decodeURIComponent(url.pathname));
            if (file.startsWith(assets + sep) && statSync(file, {throwIfNoEntry: false})?.isFile()) {
                return route.fulfill({path: file, headers: {'Access-Control-Allow-Origin': '*'}});
            }
            return route.abort();
        });
        for (const screen of ['home', 'maker', 'organizer', 'login', 'join', 'reset', 'shop', 'cart', 'markets']) {
            html = readFileSync(resolve(fixtures, screen + '.html'), 'utf8');
            const host = html.match(/https:\/\/([\w.-]+)\/build/)?.[1] ?? 'marketsandmakers.test';
            await page.goto('https://' + host + '/review/' + screen);
            await page.locator('html[data-basket-preview]').waitFor();
            await page.evaluate(() => document.fonts.ready);
            for (const width of widths) {
                await page.setViewportSize({width, height: 844});
                const message = engine.name() + ' ' + screen + ' ' + width;
                await page.waitForFunction(() => {
                    const logo = document.querySelector('header .basket-lockup img');
                    return logo?.naturalWidth && !logo.currentSrc.includes('motion');
                });
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), message);
                if (screen === 'home') {
                    const next = page.locator('.mb-next-slide');
                    await next.tap();
                    await page.locator('[data-slide=saturdays]').waitFor();
                    await next.press('ArrowLeft');
                    await page.locator('[data-slide=discover]').waitFor();
                }
                if (screen === 'maker' && width <= 800) {
                    await checkNavigation(page, 844);
                    await checkNavigation(page, 568);
                }
            }
            await page.emulateMedia({reducedMotion: 'no-preference'});
            await page.waitForFunction(() => document.querySelector('header .basket-lockup img')?.currentSrc.includes('-motion'));
            await page.emulateMedia({reducedMotion: 'reduce'});
        }
        assert.deepEqual(errors, []);
        console.log(engine.name() + ' passed across ' + widths.length + ' widths');
    } finally {
        await browser.close();
    }
}

await check(chromium);
await check(webkit);
