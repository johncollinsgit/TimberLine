// Build Vite and run CommunityTest with RECAP_FIXTURES=1. No outside requests.
import { chromium, webkit } from '@playwright/test';
import { readFileSync, statSync } from 'node:fs';
import { resolve, sep } from 'node:path';
import assert from 'node:assert/strict';

const origin = 'https://community-market.test';
const root = resolve('public');
const date = '/markets/spring-market';
const nextDate = '/markets/spring-market-next-date';
const message = 'Thanks for joining us at the pottery table.';
const output = process.env.RECAP_OUTPUT;
for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [320, 390, 768, 1440]) {
            const page = await browser.newPage({viewport:{width,height:width < 600 ? 844 : 930}, hasTouch:true, serviceWorkers:'block'});
            page.setDefaultTimeout(5000);
            const submissions = [], errors = [];
            page.on('pageerror', error => errors.push(error.message));
            let claimed = true;
            await page.route('**/*', async route => {
                const request = route.request(), url = new URL(request.url());
                if (url.origin !== origin) return route.abort();
                const show = name => route.fulfill({contentType:'text/html', body:readFileSync('storage/framework/testing/basket-review/recap-' + name + '.html')});
                if (request.method() === 'POST') {
                    assert.match(url.pathname, /^\/organizer\/markets\/\d+\/story$/);
                    const data = await new Response(request.postDataBuffer(), {headers:{'content-type':request.headers()['content-type']}}).formData();
                    submissions.push(data);
                    return route.fulfill({contentType:'text/html',body:'<p>Fixture received</p>'});
                }
                if (url.pathname === '/organizer') return show('dashboard');
                if (/^\/organizer\/markets\/\d+\/story$/.test(url.pathname)) return show('editor');
                if (url.pathname === date && url.searchParams.has('before')) return show('guide-before');
                if (url.pathname === date) return show(claimed ? 'guide' : 'standard');
                if (url.pathname === nextDate) return show('next');
                if (/^\/community\/posts\/\d+$/.test(url.pathname)) return show('post');
                if (url.pathname === '/makers/cedar') return show('shop');
                if (url.pathname === '/makers/loom-and-pine') return show('weaver');
                const file = resolve(root, '.' + url.pathname);
                if (!file.startsWith(root+sep) || !statSync(file,{throwIfNoEntry:false})?.isFile()) return route.abort();
                return route.fulfill({path:file});
            });
            async function fit() {
                await page.waitForLoadState('load');
                await page.evaluate(() => document.fonts.ready);
                assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),page.url());
            }
            async function capture(stage) {
                if (output && engine === chromium) await page.screenshot({path:output+'-'+stage+'-'+width+'.png',animations:'disabled'});
            }
            await page.goto(origin+'/organizer?when=past');
            await page.getByRole('link',{name:'Write a recap'}).first().tap();
            const editor = page.locator('[data-studio-post]');
            await editor.waitFor();
            await fit();
            const picker = editor.locator('[data-recap-picker] summary');
            await picker.tap();
            const maker = editor.getByRole('checkbox',{name:'Clay Studio'});
            const weaver = editor.getByRole('checkbox',{name:'Loom & Pine'});
            const makers = [await maker.inputValue(), await weaver.inputValue()];
            await maker.check();
            await weaver.check();
            await editor.locator('[name=body]').fill(message);
            await page.reload();
            await picker.getByText('2 selected').waitFor();
            await picker.tap();
            assert.equal(await maker.isChecked(),true);
            assert.equal(await weaver.isChecked(),true);
            assert.equal(await editor.locator('[name=body]').inputValue(),message);
            await editor.getByRole('button',{name:'Submit for review'}).tap();
            await page.getByText('Fixture received').waitFor();
            assert.equal(submissions.length,1);
            const data = submissions[0];
            assert.deepEqual(data.getAll('vendors[]'),makers);
            assert.equal(data.get('story_format'),'recap');
            assert.equal(data.get('body'),message);
            assert.ok(data.get('request_key'));
            // The PHP test approves the exact fixture, then renders the public views.
            await page.goto(origin+date+'?before=1');
            await fit();
            assert.equal(await page.getByRole('link',{name:/Next market/}).count(),0);
            await page.getByRole('link',{name:'Read recap'}).scrollIntoViewIfNeeded();
            await capture('before');
            await page.goto(origin+date);
            await fit();
            const recap = page.getByRole('link',{name:'Read recap'});
            const next = page.getByRole('link',{name:/Next market/});
            assert.equal(await next.getAttribute('href'),origin+nextDate);
            await next.scrollIntoViewIfNeeded();
            assert((await next.boundingBox()).height >= 44);
            await capture('after');
            const visit = page.locator('#directory .visit-maker').first();
            for (const item of [recap, visit]) assert((await item.boundingBox()).height >= 44);
            const save = page.locator('#grid .fav').first();
            await visit.scrollIntoViewIfNeeded();
            const saveRect = await save.boundingBox(), visitRect = await visit.boundingBox();
            assert(visitRect.y + visitRect.height <= page.viewportSize().height);
            assert(saveRect.y + saveRect.height <= visitRect.y || saveRect.x + saveRect.width <= visitRect.x);
            await save.tap();
            assert.equal(await save.getAttribute('aria-pressed'), 'true');
            await recap.tap();
            await page.getByText(message).waitFor();
            await fit();
            const followDate = page.locator('.studio-links a[href$="/markets/spring-market"]');
            assert.equal(await page.getByText('Booth B4',{exact:false}).count(),0);
            await page.locator('.studio-links a[href$="/makers/cedar"]').tap();
            await page.waitForURL(origin+'/makers/cedar');
            await page.goBack();
            await page.locator('.studio-links a[href$="/makers/loom-and-pine"]').tap();
            await page.waitForURL(origin+'/makers/loom-and-pine');
            await page.goBack();
            await followDate.tap();
            await page.waitForURL(origin+date);
            await visit.tap();
            await page.waitForURL(origin+'/makers/cedar');
            claimed = false;
            await page.goto(origin+date);
            await fit();
            assert.equal(await recap.count(),0);
            await next.tap();
            await page.waitForURL(origin+nextDate);
            await page.getByRole('heading',{name:'Spring Market Next Date'}).first().waitFor();
            await page.goBack();
            await page.locator('a.board-maker').tap();
            await page.waitForURL(origin+'/makers/cedar');
            assert.deepEqual(errors,[]);
            console.log(engine.name(),width,'passed');
            await page.close();
        }
    } finally { await browser.close(); }
}
