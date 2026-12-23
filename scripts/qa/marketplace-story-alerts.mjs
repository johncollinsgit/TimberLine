// Build Vite, then run CommunityTest with STORY_ALERT_FIXTURES=1.
// HTTP tests exercise the controller. This script uses only rendered test pages and simulated navigation.
import { chromium, webkit } from '@playwright/test';
import { readFileSync, statSync } from 'node:fs';
import { resolve, sep } from 'node:path';
import assert from 'node:assert/strict';

const site = 'https://community-market.test';
const root = resolve('public');
const fixtures = resolve('storage/framework/testing/basket-review');
const read = name => readFileSync(resolve(fixtures, 'story-alert-' + name + '.html'), 'utf8');
const inbox = '/account/notifications';
const thread = read('thread');
const post = thread.match(/class="community-entry" id="community-(\d+)"/)[1];
const reply = thread.match(/community-reply" id="community-(\d+)"/)[1];
const target = '/community/posts/' + post + '?page=2#community-' + reply;
const captures = process.env.STORY_ALERT_CAPTURES;
const baseline = process.env.STORY_ALERT_BASELINE;
const sheet = JSON.parse(readFileSync(resolve(root, 'build/manifest.json'), 'utf8'))['resources/css/marketplace.css'].file;
const previous = name => readFileSync(resolve(baseline, 'before-story-alert-' + name + '.html'), 'utf8')
    .replaceAll(/\/build\/assets\/marketplace-[\w-]{8}\.css/g, '/build/' + sheet);
for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [320, 390, 768, 1440]) {
            const page = await browser.newPage({viewport: {width, height: 844}, hasTouch: width < 1024, serviceWorkers: 'block'});
            page.setDefaultTimeout(5000);
            const errors = [], writes = [];
            page.on('pageerror', error => errors.push(error.message));
            let key;
            await page.route('**/*', route => {
                const req = route.request(), url = new URL(req.url());
                const show = body => route.fulfill({contentType:'text/html', body});
                if (url.origin !== site) return route.abort();
                if (req.method() === 'POST') {
                    writes.push(url.pathname);
                    if (!key || url.pathname !== inbox + '/' + key + '/story' || new URLSearchParams(req.postData()).get('page') !== '1') return route.abort();
                    return show('<script>location.replace(' + JSON.stringify(target) + ')</script>');
                }
                if (url.pathname === '/before' && baseline) return show(previous('inbox'));
                if (url.pathname === '/community/mine' && baseline) return show(previous('mine'));
                if (url.pathname === '/pending') return show(read('pending'));
                if (url.pathname === inbox) return show(read(writes.length ? 'read' : 'inbox'));
                if (url.pathname + url.search === target.split('#')[0]) return show(thread);
                const file = resolve(root, '.' + url.pathname);
                if (!file.startsWith(root + sep) || !statSync(file, {throwIfNoEntry:false})?.isFile()) return route.abort();
                return route.fulfill({path:file});
            });
            const shot = async name => {
                await page.evaluate(() => document.fonts.ready);
                assert.ok(await page.evaluate(() => [...document.querySelectorAll('link[rel=stylesheet]')].every(link => link.sheet)), 'missing CSS ' + name);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), name);
                if (captures && engine === chromium) await page.screenshot({path:resolve(captures,'alert-' + name + '-' + width + '.png')});
            };
            const press = async button => {
                await button.scrollIntoViewIfNeeded();
                const rect = await button.boundingBox();
                assert.ok(rect && rect.height >= 44 && rect.x >= 0 && rect.x + rect.width <= width + 1, JSON.stringify(rect));
                if (width < 1024) await button.tap();
                else { await button.focus(); await page.keyboard.press('Enter'); }
            };
            if (baseline) {
                await page.goto(site + '/before');
                await shot('before');
                await page.getByRole('link', { name: 'Your contributions' }).click();
                await page.locator('.studio-mine').waitFor();
                await shot('old-destination');
            }
            await page.goto(site + '/pending');
            assert.equal(await page.getByText('Back to discussion').getAttribute('href'), site + target.split('?')[0] + '#comments');
            await shot('pending');
            await page.goto(site + inbox);
            const notice = page.locator('.story-alert').filter({hasText:'Your comment is live'});
            key = (await notice.getAttribute('id')).slice('story-notice-'.length);
            assert.match(key, /^[0-9a-f]{64}$/);
            assert.equal(await page.locator('.story-read').count(), 2);
            await shot('after');
            await press(notice.getByRole('button', {name:'View comment'}));
            await page.waitForURL(site + target);
            const back = page.locator('#community-' + reply).getByRole('link', {name:'Back to alerts'});
            await back.waitFor();
            assert.match(await page.locator('#community-' + reply).innerText(), /sea glass/);
            await shot('destination');
            await press(back);
            await page.waitForURL(site + inbox + '?page=1#story-notice-' + key);
            await notice.waitFor();
            assert.equal(await notice.locator('.story-read').count(),0);
            assert.equal(await page.locator('.story-read').count(),1);
            assert.deepEqual(writes,[inbox + '/' + key + '/story']);
            assert.deepEqual(errors, []);
            console.log(engine.name(), width, 'returned to original alert');
            await page.close();
        }
    } finally { await browser.close(); }
}
