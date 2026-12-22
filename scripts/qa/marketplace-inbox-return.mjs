// Build Vite, then run MakerConversationsTest with MARKETPLACE_INBOX_RETURN_FIXTURES=1.
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';
import {chromium, webkit} from '@playwright/test';

const origin = 'https://marketsandmakers.test';
const assets = resolve('public');
const fixtureDirectory = 'storage/framework/testing/marketplace-messages';

for (const [engine, width] of [[webkit, 320], [webkit, 390], [chromium, 768], [chromium, 1440]]) {
    const browser = await engine.launch();
    try {
        for (const role of ['shopper', 'maker']) {
            const read = screen => readFileSync(`${fixtureDirectory}/inbox-return-${role}-${screen}.html`, 'utf8');
            const signIn = read('signin');
            const thread = read('thread');
            const handle = signIn.match(/name="return_to" value="(inbox-[A-Za-z0-9]{24})"/)[1];
            const focusedId = thread.match(/id="message-(\d+)" class="chat-received chat-focused"/)[1];
            const threadUrl = new URL(thread.match(/action="([^"]+\/messages(?:\/\d+)?)"/)[1]);
            threadUrl.searchParams.set(role === 'shopper' ? 'reply' : 'message', focusedId);
            const signInUrl = new URL(`/account?role=customer&return_to=${handle}#account-entry-title`, origin);
            const context = await browser.newContext({viewport:{width,height:width < 600 ? 844 : 960},
                hasTouch:width < 600,reducedMotion:'reduce',serviceWorkers:'block'});
            const page = await context.newPage();
            page.setDefaultTimeout(6000);
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            let signedIn = false;
            // Playwright routing can serve navigation fixtures as HTML but cannot always follow a synthetic 302.
            const navigate = (route, destination) => route.fulfill({contentType:'text/html',
                body:`<script>location.replace(${JSON.stringify(destination)})</script>`});
            await page.route('**/*', route => {
                const request = route.request();
                const url = new URL(request.url());
                if (url.origin !== origin) return route.abort();
                if (request.method() === 'POST' && url.pathname === '/account/password') {
                    const form = new URLSearchParams(request.postData());
                    assert.equal(form.get('return_to'), handle);
                    assert.equal(form.get('role'), 'customer');
                    assert.ok(!['reply','question','message'].some(name => form.has(name)));
                    signedIn = true;
                    return navigate(route, `${threadUrl.href}#message-${focusedId}`);
                }
                if (request.method() !== 'GET') return route.abort();
                if (url.pathname === threadUrl.pathname) {
                    return signedIn
                        ? route.fulfill({contentType:'text/html',body:thread})
                        : navigate(route, signInUrl.href);
                }
                if (url.pathname === signInUrl.pathname) return route.fulfill({contentType:'text/html',body:signIn});
                const path = resolve(assets,'.' + decodeURIComponent(url.pathname));
                if (path.startsWith(assets + sep) && statSync(path,{throwIfNoEntry:false})?.isFile()) return route.fulfill({path});
                if (request.resourceType() === 'fetch') return route.fulfill({json:{}});
                return route.abort();
            });
            const capture = async screen => {
                await page.evaluate(() => document.fonts.ready);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                if (process.env.INBOX_RETURN_CAPTURE) {
                    await page.screenshot({path:`${process.env.INBOX_RETURN_CAPTURE}-${role}-${screen}-${width}.png`,
                        animations:'disabled'});
                }
            };
            await page.goto(threadUrl.href);
            await page.getByText('Sign in to open your messages.',{exact:true}).waitFor();
            assert.equal(await page.getByText('Yes, it comes with an oak frame.',{exact:true}).count(),0);
            await capture('signin');
            await page.getByLabel('Email address').fill(role === 'shopper' ? 'buyer@example.test' : 'owner@example.test');
            await page.getByLabel('Password',{exact:true}).fill('private-message-fixture');
            await page.getByRole('button',{name:'Sign in',exact:true}).click();
            await page.waitForURL(`${threadUrl.href}#message-${focusedId}`);
            const focus = page.locator('.chat-focused');
            await focus.getByText(role === 'shopper' ? 'Yes, it comes with an oak frame.' : 'Does the print come framed?',
                {exact:true}).waitFor();
            assert.equal(await page.locator(':target').getAttribute('id'), 'message-' + focusedId);
            await page.waitForFunction(() => {
                const header = document.querySelector('.chat-header').getBoundingClientRect();
                const history = document.querySelector('.chat-scroll').getBoundingClientRect();
                const focused = document.querySelector('.chat-focused').getBoundingClientRect();
                return header.top >= 0 && focused.top >= history.top - 1 && focused.top < history.bottom;
            });
            await capture('thread');
            assert.deepEqual(errors,[]);
            console.log(engine.name(), width, role, 'signed in and reached the selected private message');
            await context.close();
        }
    } finally {
        await browser.close();
    }
}
