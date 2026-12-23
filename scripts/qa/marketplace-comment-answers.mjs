// Run CommunityTest with ANSWER_CAPTURE=after after a Vite build. No external requests.
import {chromium, webkit} from '@playwright/test';
import {readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';
import assert from 'node:assert/strict';

const site = 'https://community-market.test';
const root = resolve('public');
const fixture = key => readFileSync(resolve('storage/framework/testing/basket-review/answer-' + key + '.html'), 'utf8');
const captures = process.env.ANSWER_SCREENS;
const manifest = Object.values(JSON.parse(readFileSync(resolve(root, 'build/manifest.json'), 'utf8')));
const baseline = () => fixture('before-thread').replace(/\/build\/assets\/([\w-]+)-[\w-]{8}\.(css|js)/g, (url, name, ext) => {
    const entry = manifest.find(i => i.file.startsWith('assets/' + name + '-') && i.file.length === url.length - 7 && i.file.endsWith('.' + ext));
    return entry ? '/build/' + entry.file : url;
});
for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [320, 390, 768, 1440]) {
            const page = await browser.newPage({viewport:{width,height:844},hasTouch:width<1024,serviceWorkers:'block'});
            page.setDefaultTimeout(4500);
            const errors = [];
            page.on('pageerror', err => errors.push(err.message));
            await page.route('**/*', route => {
                const request = route.request(), url = new URL(request.url());
                if (url.origin !== site || request.method() !== 'GET') return route.abort();
                const show = body => route.fulfill({contentType:'text/html',body});
                if (url.pathname === '/before' && captures) return show(baseline());
                if (url.pathname === '/thread') return show(fixture('after-thread'));
                if (url.pathname === '/published') return show(fixture('after-published'));
                const file = resolve(root, '.' + url.pathname);
                if (!file.startsWith(root + sep) || !statSync(file,{throwIfNoEntry:false})?.isFile()) return route.abort();
                return route.fulfill({path:file});
            });
            const shot = async name => {
                await page.evaluate(()=>document.fonts.ready);
                assert.ok(await page.evaluate(()=>[...document.querySelectorAll('link[rel=stylesheet]')].every(link=>!!link.sheet)),name);
                assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1), name);
                if (captures && engine===chromium) await page.screenshot({path:resolve(captures,'answer-'+name+'-'+width+'.png')});
            };
            if (captures) {
                await page.goto(site+'/before');
                await shot('before');
            }
            await page.goto(site+'/thread');
            await shot('thread');
            const press = async link => {
                const rect = await link.boundingBox();
                assert.ok(rect?.height>=44 && rect.x>=0 && rect.x+rect.width<=width+1,JSON.stringify(rect));
                if (width<1024) await link.tap();
                else {await link.focus(); await page.keyboard.press('Enter');}
            };
            const robin = page.getByLabel('Reply to Robin');
            const mae = page.getByLabel('Reply to Mae');
            const target = page.locator('input[name=reply_to_id]');
            const form = page.locator('.community-form');
            const field = form.locator('textarea');
            const body = 'Yes, the whole collection is dishwasher safe.';
            await press(robin);
            await page.getByText('Replying to Robin').waitFor();
            assert.ok(await field.evaluate(el=>document.activeElement===el));
            await form.locator('select').selectOption({label:'Spruce Studio'});
            assert.equal(await form.locator('[data-personal-name]').isVisible(), false);
            await form.locator('select').selectOption('customer');
            assert.equal(await form.locator('[data-personal-name]').isVisible(), true);
            await form.locator('select').selectOption({label:'Spruce Studio'});
            await field.fill(body);
            await press(mae);
            assert.equal(await target.inputValue(),await mae.getAttribute('data-answer'));
            await press(page.getByText('Cancel',{exact:true}));
            assert.equal(await target.inputValue(),'');
            assert.equal(await field.inputValue(),body);
            assert.ok(await mae.evaluate(el=>document.activeElement===el));
            await press(robin);
            assert.equal(await target.inputValue(),await robin.getAttribute('data-answer'));
            assert.equal(await field.inputValue(),body);
            assert.equal(await form.locator('select option:checked').innerText(),'Spruce Studio');
            await page.evaluate(()=>window.scrollTo(0,0));
            await shot('writing');
            if (width >= 768) {
                const box = await form.boundingBox();
                const send = await form.locator('button.button').boundingBox();
                assert.ok(box.x + box.width - send.x - send.width < 24, 'Reply must align with the right edge');
            }
            await page.goto(site+'/published');
            await page.getByRole('link',{name:'to Robin',exact:true}).waitFor();
            assert.equal(await page.getByLabel('Reply to Spruce Studio').count(),0);
            await shot('published');
            assert.deepEqual(errors,[]);
            console.log(engine.name(),width,'choose, switch, cancel, restore and read');
            await page.close();
        }
    } finally { await browser.close(); }
}
