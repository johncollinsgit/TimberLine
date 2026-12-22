// Run BringToMarketTest with MARKETPLACE_LINKED_REPLY_FIXTURES=1 after building Vite.
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';
import {chromium, webkit} from '@playwright/test';

const root = resolve('public');
const html = Object.fromEntries(['before', 'question', 'answer', 'alert-answer', 'answer-without-video', 'renamed-item', 'watch'].map(name => [name,
    readFileSync(`storage/framework/testing/marketplace-messages/linked-${name}.html`, 'utf8')]));
const thread = new URL(html.question.match(/action="([^"]+\/account\/makers\/\d+\/messages)"/)[1]);
const focusedId = (page, kind) => page.match(new RegExp(`id="message-(\\d+)" class="chat-${kind} chat-focused"`))[1];
const question = new URL(`?question=${focusedId(html.question, 'sent')}#message-${focusedId(html.question, 'sent')}`,thread);
const answer = new URL(`?reply=${focusedId(html.answer, 'received')}#message-${focusedId(html.answer, 'received')}`,thread);
const alertAnswer = new URL(`?message=${focusedId(html.answer, 'received')}&alerts=messages&alerts_page=2#message-${focusedId(html.answer, 'received')}`,thread);
const watch = new URL(html['alert-answer'].match(/href="([^"]+\/watch\/\d+#clip-\d+)">Watch original Short/)[1]);

for (const [engine, width] of [chromium, webkit].flatMap(engine => [320, 390, 768, 1440].map(width => [engine, width]))) {
    const browser = await engine.launch();
    try {
        const page = await browser.newPage({viewport:{width,height:width < 600 ? 844 : 960},hasTouch:width < 600,
            reducedMotion:'reduce',serviceWorkers:'block'});
        page.setDefaultTimeout(6000);
        const errors = [];
        let before = true;
        let alertFixture = 'alert-answer';
        page.on('pageerror', error => errors.push(error.message));
        await page.route('**/*', route => {
            const request = route.request();
            const url = new URL(request.url());
            if (url.origin !== thread.origin || request.method() !== 'GET') return route.abort();
            if (url.pathname === thread.pathname) {
                const name = url.searchParams.has('message') ? alertFixture
                    : url.searchParams.has('reply') ? 'answer' : before ? 'before' : 'question';
                return route.fulfill({contentType:'text/html',body:html[name]});
            }
            if (url.pathname === watch.pathname) return route.fulfill({contentType:'text/html', body:html.watch});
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
            if (engine === chromium && process.env.LINKED_REPLY_CAPTURE) {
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

        alertFixture = 'answer-without-video';
        await page.goto(alertAnswer.href);
        await focus.getByText('The blue glaze is food safe and dishwasher safe.',{exact:true}).waitFor();
        assert.equal(await focus.getByRole('link',{name:'Watch original Short'}).count(),0);
        await capture('alert-before');
        alertFixture = 'alert-answer';
        await page.reload();
        const watchLink = focus.getByRole('link',{name:'Watch original Short'});
        assert.equal(await watchLink.getAttribute('href'),watch.href);
        assert.ok((await watchLink.boundingBox()).height >= 44);
        assert.ok(await page.getByRole('link',{name:'Back to alerts'}).isVisible());
        await capture('alert-after');

        alertFixture = 'renamed-item';
        await page.reload();
        await focus.getByText('River bowl (Blue)',{exact:true}).waitFor();
        assert.equal(await focus.getByText('Renamed river bowl',{exact:true}).count(),0);
        assert.equal(await watchLink.getAttribute('href'),watch.href);
        await capture('renamed-item');
        await watchLink.click();
        await page.waitForURL(watch.href);
        const clip = page.locator(watch.hash + '[data-current]');
        await clip.waitFor();
        assert.equal(await clip.getAttribute('aria-label'),'Glazing a River Bowl');
        assert.equal(await page.getByText('The blue glaze is food safe and dishwasher safe.',{exact:true}).count(),0);
        assert.deepEqual(errors,[]);
        console.log(engine.name(),width,'question, alert reply and original Short passed');
    } finally {
        await browser.close();
    }
}
