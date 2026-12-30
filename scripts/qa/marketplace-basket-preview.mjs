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
            if (url.hostname === 'tile.openstreetmap.org') {
                return route.fulfill({contentType: 'image/svg+xml', body: '<svg xmlns="http://www.w3.org/2000/svg" width="256" height="256"/>'});
            }
            const file = resolve(assets, '.' + decodeURIComponent(url.pathname));
            if (file.startsWith(assets + sep) && statSync(file, {throwIfNoEntry: false})?.isFile()) {
                return route.fulfill({path: file, headers: {'Access-Control-Allow-Origin': '*'}});
            }
            return route.abort();
        });
        for (const screen of ['home', 'maker', 'organizer', 'login', 'join', 'reset', 'shop', 'cart', 'markets', 'community-after']) {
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
                for (const selector of ['.mb-explore nav:first-child', '.market-tabs', '.mh-tabs', '.stories-filter']) {
                    const aligned = await page.locator(selector + ' > a').evaluateAll(links => {
                        const visible = links.filter(link => link.offsetWidth);
                        return visible.every(link => Math.abs(link.offsetWidth - visible[0].offsetWidth) <= 1
                            && link.scrollWidth <= link.clientWidth + 1);
                    });
                    assert.ok(aligned, message + ' uneven tabs in ' + selector);
                }
                if (screen === 'community-after') {
                    const cards = await page.locator('.stories-stream > :is(.community-entry,.craft-post)').evaluateAll(posts =>
                        posts.map(post => {
                            const style = getComputedStyle(post);
                            const rect = post.getBoundingClientRect();
                            return {top: rect.top, bottom: rect.bottom, left: rect.left, right: rect.right,
                                corners: [style.borderTopLeftRadius, style.borderTopRightRadius,
                                    style.borderBottomLeftRadius, style.borderBottomRightRadius]};
                        }));
                    assert.ok(cards.length >= 3, message + ' needs mixed post types');
                    for (const [index, card] of cards.entries()) {
                        assert.ok(card.corners.every(radius => radius === '16px'), message + ' square post ' + index);
                        assert.ok(card.left >= 10 && card.right <= width - 10, message + ' missing gutter');
                        if (index) assert.ok(card.top - cards[index - 1].bottom >= 10, message + ' posts touch');
                    }
                }
                if (screen === 'home') {
                    const dots = page.locator('.mb-film-dot');
                    const next = dots.nth(1);
                    const ctas = page.locator('.mb-feature-actions a');
                    assert.equal(await ctas.count(), 3);
                    const start = page.locator('.mb-feature-actions .mb-start-shop');
                    assert.equal(await start.innerText(), 'Start a shop');
                    assert.equal(await start.evaluate(a => new URL(a.href).pathname), '/join/maker');
                    assert.ok(await start.evaluate(a => {
                        const rect = a.getBoundingClientRect();
                        return rect.height >= 44 && rect.top >= 0 && rect.bottom <= innerHeight
                            && rect.left >= 0 && rect.right <= innerWidth;
                    }), message + ' maker signup should be visible without scrolling');
                    const buttons = await ctas.evaluateAll(links => links.map(a => a.getBoundingClientRect().top));
                    assert.equal(buttons[0], buttons[1], message + ' wrapped homepage links');
                    assert.equal(await page.locator('.mb-feature-copy p').count(), 0);
                    assert.equal(await page.locator('.mb-crafts nav a').count(), 4);
                    assert.ok(await dots.evaluateAll(items => items.every(b => b.offsetHeight >= 44 && b.offsetWidth >= 32)), message + ' small film controls');
                    const search = page.locator('.mb-search-row input[name=find]');
                    await search.fill('clay');
                    await search.press('ArrowLeft');
                    assert.equal(await search.evaluate(field => field.selectionStart), 3, message + ' search lost its caret');
                    assert.ok(await page.locator('[data-slide=travelers-rest]').isVisible(), message + ' search changed the banner');
                    const ribbon = page.locator('.mb-search-row');
                    const before = await ribbon.boundingBox();
                    await next.tap();
                    await page.locator('[data-slide=greenville]').waitFor();
                    assert.equal(await search.inputValue(), 'clay', message + ' search reset on slide change');
                    assert.deepEqual(await ribbon.boundingBox(), before, message + ' search moved on slide change');
                    await next.press('ArrowLeft');
                    await page.locator('[data-slide=travelers-rest]').waitFor();
                    await search.clear();
                    const films = page.locator('.mb-slide[data-film]');
                    const player = page.locator('video.mb-film');
                    assert.equal(await films.count(), 5, message + ' local market films');
                    assert.equal(await player.count(), 1, message + ' shared inline market player');
                    for (const [index, id] of ['anderson', 'saluda', 'banner-elk', 'travelers-rest'].entries()) {
                        await page.locator('.mb-film-dot').nth((index + 2) % 5).tap();
                        await page.locator('[data-slide=' + id + ']').waitFor();
                        assert.equal(await page.locator('.mb-film-still.is-current').getAttribute('src'), '/images/marketplace/films/' + id + '.webp');
                        const place = await page.locator('.mb-slide:visible .mb-film-place').boundingBox();
                        const gap = place.y - before.y - before.height;
                        assert.ok(gap >= 0 && gap <= 16, message + ' location separated from search');
                        assert.equal(await page.locator('.mb-slide:visible').count(), 1, message + ' multiple actions');
                        assert.deepEqual(await ribbon.boundingBox(), before, message + ' search shifted');
                    }
                    assert.ok(await films.evaluateAll(items => items.every(f => f.dataset.poster && f.dataset.film)), message + ' missing scene assets');
                    assert.ok(await player.evaluate(f => !f.src && !f.autoplay && f.paused), message + ' reduced motion downloaded video');
                    await dots.first().press('ArrowLeft');
                    await page.locator('[data-slide=banner-elk]').waitFor();
                    await dots.last().press('ArrowRight');
                    await page.locator('[data-slide=travelers-rest]').waitFor();
                }
                if (screen === 'maker') {
                    const rows = page.locator('.mb-maker-dates a');
                    assert.equal(await rows.count(), 4, message + ' expected two confirmed and two applied dates');
                    assert.ok(await rows.evaluateAll(links => links.every(a =>
                        a.hash.startsWith('#market-') && a.search === '?tab=markets' && a.offsetHeight >= 44)), message + ' broken market destination');
                    assert.ok(await page.locator('.mb-maker-week').getByText('$18.00').isVisible(), message + ' net sales missing');
                    const [schedule, tools] = await Promise.all(['.mb-maker-schedule', '.mb-maker-tools'].map(s => page.locator(s).boundingBox()));
                    if (width >= 1200) assert.ok(schedule.x + schedule.width < tools.x, message + ' maker workspace should share the row');
                    if (width <= 700) assert.ok(schedule.y + schedule.height < tools.y, message + ' maker workspace should stack');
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
        // Load the server's next page in place. Reject a stale session before a successful retry.
        html = readFileSync(resolve(fixtures, 'community-following.html'), 'utf8');
        const more = JSON.parse(readFileSync(resolve(fixtures, 'community-next.json'), 'utf8'));
        const first = 'https://marketsandmakers.test/stories?feed=following';
        let attempts = 0;
        await page.route('**/stories?*', route => {
            const request = route.request();
            if (request.isNavigationRequest()) return route.fallback();
            const params = new URL(request.url()).searchParams;
            assert.equal(params.get('feed'), 'following');
            assert.equal(params.get('posts'), '2');
            return route.fulfill({json: ++attempts === 1 ? {...more, scope: 'expired'} : more});
        });
        await page.setViewportSize({width: 390, height: 844});
        await page.goto(first);
        await page.locator('[data-feed-next]').scrollIntoViewIfNeeded();
        await page.getByRole('link', {name: 'Try again', exact: true}).waitFor();
        const items = page.locator('.stories-stream > article');
        const original = await items.count();
        await items.first().evaluate(post => post.dataset.original = 'yes');
        await page.locator('[data-feed-next]').tap();
        await page.locator('.stories-stream > article[data-feed-page="2"] [data-community-like][data-mounted]').first().waitFor();
        assert.equal(page.url(), first);
        assert.ok(await items.count() > original);
        assert.equal(await items.first().getAttribute('data-original'), 'yes');
        assert.ok(await items.evaluateAll(posts => new Set(posts.map(post => post.id)).size === posts.length));
        assert.equal(attempts, 2);
        await page.unroute('**/stories?*');
        html = readFileSync(resolve(fixtures, 'event.html'), 'utf8');
        const host = html.match(/https:\/\/([\w.-]+)\/build/)?.[1] ?? 'marketsandmakers.test';
        await page.goto('https://' + host + '/review/event');
        const full = page.locator('[data-event-full]');
        const level = z => full.locator('.leaflet-tile[src*=".org/' + z + '/"]').first().waitFor({state:'attached'});
        const checkGooglePlace = async (link, expectedPoint) => {
            assert.equal(await link.count(), 1);
            const url = new URL(await link.getAttribute('href'));
            assert.equal(url.origin + url.pathname, 'https://www.google.com/maps/search/');
            assert.equal(url.searchParams.get('api'), '1');
            assert.deepEqual(url.searchParams.get('query').split(',').map(Number), expectedPoint);
            assert.equal(await link.getAttribute('target'), '_blank');
            assert.match(await link.getAttribute('rel'), /\bnoopener\b/);
            assert.ok(await link.evaluate(el => el.offsetWidth >= 108 && el.offsetHeight >= 44 &&
                el.offsetHeight <= 64 && el.scrollWidth <= el.clientWidth + 1), 'Google Maps stays a legible touch target');
            await link.tap({trial: true}); // Check the touch target without leaving the isolated fixture.
        };
        for (const width of [320, 390, 768, 1440]) {
            await page.setViewportSize({width, height: 844});
            await page.locator('[data-event-expand]').tap();
            await level(16);
            await checkGooglePlace(page.locator('.mb-map-actions [data-google-place]'), [28.016458, -82.145239]);
            const directions = page.locator('.mb-map-actions [data-event-directions]');
            const destination = new URL(await directions.getAttribute('href'));
            assert.equal(destination.origin + destination.pathname, 'https://www.google.com/maps/dir/');
            assert.equal(destination.searchParams.get('destination'), await page.locator('.mb-dialog-directions p').innerText());
            await directions.tap({trial: true});
            await full.locator('[data-map-step="-1"]').tap();
            await level(15);
            await full.locator('[data-map-step="1"]').tap();
            await level(16);
            await full.locator('[data-map-step="1"]').tap();
            await level(17);
            await full.locator('[data-map-center]').tap();
            await level(16);
            assert.ok(await full.evaluate(el => el.closest('dialog').scrollWidth <= el.closest('dialog').clientWidth + 1));
            await page.keyboard.press('Escape');
            await page.locator('[data-event-frame] .leaflet-marker-icon').waitFor();
        }
        html = readFileSync(resolve(fixtures, 'atlas.html'), 'utf8');
        for (const width of [320, 390, 768, 1440]) {
            await page.setViewportSize({width, height: 844});
            await page.goto('https://' + host + '/markets');
            const pins = page.locator('[data-market-map] .market-pin');
            await pins.first().waitFor();
            assert.equal(await pins.count(), 2);
            const list = page.locator('[data-market-list]');
            const panel = page.locator('.market-map-panel');
            const card = list.locator('[data-market-card]').first();
            const festival = page.locator('[data-market-map] [title*="Florida Strawberry Festival"]');
            await page.evaluate(() => document.fonts.ready);
            const mapBox = await panel.boundingBox();
            const listBox = await list.boundingBox();
            const toolbar = await panel.locator('.market-map-tools').boundingBox();
            const canvas = await panel.locator('[data-market-map]').boundingBox();
            assert.ok(toolbar.y + toolbar.height <= canvas.y + 1, 'Map controls leave pins and popups unobstructed');
            if (width > 760) {
                assert.ok(listBox.x + listBox.width <= mapBox.x && Math.abs(mapBox.y - listBox.y) < 2, 'Cards and map stay side by side');
                const point = await festival.boundingBox();
                await card.hover();
                assert.ok(await festival.evaluate(el => el.classList.contains('market-pin-active')), 'Hover highlights the pin');
                await page.locator('[data-list-view]').hover();
                await card.locator('[data-event-link]').focus();
                assert.ok(await festival.evaluate(el => el.classList.contains('market-pin-active')), 'Focus highlights the pin');
                assert.deepEqual(await festival.boundingBox(), point, 'Hover and focus do not pan the map');
                assert.equal(await page.locator('.market-map-popup').count(), 0);
                await page.locator('[data-list-view]').focus();
                assert.ok(!await festival.evaluate(el => el.classList.contains('market-pin-active')));
                await list.evaluate(el => { el.scrollTop = el.scrollHeight; });
                assert.ok(await list.evaluate(el => el.scrollTop > 0));
                await festival.tap();
                assert.ok(await card.evaluate(el => el.classList.contains('is-selected')));
                assert.ok(await card.evaluate(el => {
                    const row = el.getBoundingClientRect();
                    const bounds = el.closest('[data-market-list]').getBoundingClientRect();
                    return row.top >= bounds.top - 1 && row.bottom <= bounds.bottom + 1;
                }), 'Pin selection reveals the matching card');
                assert.ok(Math.abs((await panel.boundingBox()).y - mapBox.y) < 2, 'The map stays in place');
                await checkGooglePlace(page.locator('.market-map-popup [data-google-place]'), [28.016458, -82.145239]);
                await page.locator('[data-fit-events]').tap();
                await page.locator('.market-map-popup').waitFor({state:'hidden'});
            } else {
                assert.ok(mapBox.y + mapBox.height <= listBox.y + 1, 'The map and results stack on phones');
                await festival.tap();
                await checkGooglePlace(page.locator('.market-map-popup [data-google-place]'), [28.016458, -82.145239]);
                const show = page.locator('.market-map-popup [data-popup-event] + button').first();
                assert.ok(await show.evaluate(el => el.offsetHeight >= 44));
                await show.tap();
                assert.ok(await panel.isHidden());
                assert.ok(await card.evaluate(el => el.classList.contains('is-selected') && el.contains(document.activeElement)));
                await page.locator('[data-map-view]').tap();
                await page.locator('[data-fit-events]').tap();
                await page.locator('.market-map-popup').waitFor({state:'hidden'});
            }
            await page.locator('[data-market-map] [title*="Fair 60"]').tap();
            await page.locator('.market-map-popup a', {hasText:'Fair 61'}).waitFor();
            assert.equal(await page.locator('.market-map-popup a[href*="/markets/fair-"]').count(), 2);
            const event = page.locator('.market-map-popup [data-popup-event][href$="/markets/fair-60"]');
            assert.match(await event.innerText(), /View market/);
            await event.tap({trial: true});
            await checkGooglePlace(page.locator('.market-map-popup [data-google-place]'), [34.83, -82.6]);
            await page.locator('[data-list-view]').tap();
            assert.ok(await page.locator('.market-map-panel').isHidden());
            await page.locator('[data-map-view]').tap();
            await pins.first().waitFor();
        }
        // Simulate a browser denying the first muted autoplay. The first deliberate
        // tap should attempt playback immediately, without a pause/play cycle.
        html = readFileSync(resolve(fixtures, 'home.html'), 'utf8');
        await page.setViewportSize({width: 320, height: 690});
        await page.emulateMedia({reducedMotion:'no-preference'});
        await page.addInitScript(() => {
            window.playAttempts = [];
            HTMLMediaElement.prototype.play = function () {
                window.playAttempts.push(this.src);
                if (window.playAttempts.length === 1) {
                    return Promise.reject(new DOMException('Gesture required', 'NotAllowedError'));
                }
                return Promise.resolve();
            };
        });
        await page.goto('https://marketsandmakers.test/review/retry');
        await page.locator('.mb-feature.uses-photos').waitFor();
        assert.equal(await page.getByRole('button', {name:'Play video', exact:true}).count(), 0);
        assert.equal(await page.locator('.mb-feature .home-personal').count(), 0);
        assert.ok(await page.locator('.mb-film-controls').evaluate(el => el.scrollWidth <= el.clientWidth + 1));
        await page.locator('.mb-feature h1').tap();
        await page.getByRole('button', {name:'Pause slideshow'}).waitFor();
        const played = await page.evaluate(() => window.playAttempts);
        assert.equal(played.length, 2);
        assert.match(played[0], /travelers-rest-portrait\.mp4$/);
        assert.equal(played[1], played[0]);
        assert.deepEqual(errors, []);
        console.log(engine.name() + ' passed across ' + widths.length + ' widths');
    } finally {
        await browser.close();
    }
}

await check(chromium);
await check(webkit);
