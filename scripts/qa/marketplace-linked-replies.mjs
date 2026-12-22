// Run BringToMarketTest with MARKETPLACE_LINKED_REPLY_FIXTURES=1 after building Vite.
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';
import {chromium, webkit} from '@playwright/test';

const root = resolve('public');
const html = Object.fromEntries(['before', 'question', 'answer'].map(name => [name,
    readFileSync(`storage/framework/testing/marketplace-messages/linked-${name}.html`, 'utf8')]));
const thread = new URL(html.question.match(/action="([^"]+\/account\/makers\/\d+\/messages)"/)[1]);
const focusedId = (page, kind) => page.match(new RegExp(`id="message-(\\d+)" class="chat-${kind} chat-focused"`))[1];
const question = new URL(`?question=${focusedId(html.question, 'sent')}#message-${focusedId(html.question, 'sent')}`,thread);
const answer = new URL(`?reply=${focusedId(html.answer, 'received')}#message-${focusedId(html.answer, 'received')}`,thread);

for (const [engine, width] of [[webkit, 320], [webkit, 390], [chromium, 1440]]) {
    const browser = await engine.launch();
    try {
        const page = await browser.newPage({viewport:{width,height:width < 600 ? 844 : 960},hasTouch:width < 600,
            reducedMotion:'reduce',serviceWorkers:'block'});
        page.setDefaultTimeout(6000);
        const errors = [];
        let before = true;
        page.on('pageerror', error => errors.push(error.message));
        await page.route('**/*', route => {
            const request = route.request();
            const url = new URL(request.url());
            if (url.origin !== thread.origin || request.method() !== 'GET') return route.abort();
            if (url.pathname === thread.pathname) {
                const name = url.searchParams.has('reply') ? 'answer' : before ? 'before' : 'question';
                return route.fulfill({contentType:'text/html',body:html[name]});
            }
            const file = resolve(root,'.' + decodeURIComponent(url.pathname));
            if (file.startsWith(root + sep) && statSync(file,{throwIfNoEntry:false})?.isFile()) return route.fulfill({path:file});
            if (request.resourceType() === 'fetch') return route.fulfill({json:{}});
            return route.abort();
        });
        const capture = async name => {
            await page.evaluate(() => document.fonts.ready);
            await page.waitForFunction(() => {
                const header = document.querySelector('.chat-header').getBoundingClientRect();
                const history = document.querySelector('.chat-scroll').getBoundingClientRect();
                const focused = document.querySelector('.chat-focused').getBoundingClientRect();
                return header.top >= 0 && focused.top >= history.top - 1 && focused.top < history.bottom;
            });
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            if (process.env.LINKED_REPLY_CAPTURE) {
                await page.screenshot({path:process.env.LINKED_REPLY_CAPTURE + '-' + name + '-' + width + '.png',animations:'disabled'});
            }
        };
        const focus = page.locator('.chat-focused');
        await page.goto(question.href);
        await focus.getByText('Is the blue glaze food safe?',{exact:true}).waitFor();
        assert.equal(await focus.getByRole('link',{name:'View latest reply'}).count(),0);
        await capture('before');
        before = false;
        await page.reload();
        const latest = focus.getByRole('link',{name:'View latest reply',exact:true});
        assert.equal(await latest.getAttribute('href'),answer.href);
        assert.ok((await latest.boundingBox()).height >= 44);
        await capture('question');

        await latest.click();
        await page.waitForURL(answer.href);
        await focus.getByText('Reply to your question',{exact:true}).waitFor();
        await focus.getByText('The blue glaze is food safe and dishwasher safe.',{exact:true}).waitFor();
        assert.equal(await page.getByRole('link',{name:'Back to alerts'}).count(),0);
        assert.equal(await page.locator(':target').getAttribute('id'),answer.hash.slice(1));
        await capture('answer');

        await focus.getByRole('link',{name:'View question',exact:true}).click();
        await page.waitForURL(question.href);
        await focus.getByText('Original question',{exact:true}).waitFor();
        assert.equal(await page.locator(':target').getAttribute('id'),question.hash.slice(1));
        assert.deepEqual(errors,[]);
        console.log(engine.name(),width,'question, latest linked reply and return passed');
    } finally {
        await browser.close();
    }
}
