// Build Vite and run ShopAgainTest with BASKET_PREVIEW_FIXTURES=1.
// This checks the actual rendered sign-in controls. Password and email submissions run in the HTTP suite.
import {chromium, webkit} from '@playwright/test';
import {readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';
import assert from 'node:assert/strict';

const origin = 'https://marketsandmakers.test';
const root = resolve('public');
const fixture = name => readFileSync(resolve('storage/framework/testing/basket-review/again-' + name + '.html'),'utf8');
const output = process.env.ORDER_RETURN_SCREENS;
const account = origin + '/account';
for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [320,390,768,1440]) {
            const page = await browser.newPage({viewport:{width,height:844},hasTouch:width<1024,serviceWorkers:'block'});
            const problems = [];
            page.on('pageerror', error=>problems.push(error.message));
            page.setDefaultTimeout(4000);
            await page.route('**/*', route=>{
                const req = route.request(), url = new URL(req.url());
                if (url.origin !== origin || req.method() !== 'GET') return route.abort();
                const show = name => route.fulfill({contentType:'text/html',body:fixture(name)});
                if (url.pathname === '/before' && process.env.ORDER_RETURN_BASELINE) return show('before-again');
                if (url.pathname === '/account') {
                    const target = url.searchParams.get('return_to').split('-')[0];
                    return show((url.searchParams.get('access') === 'email' ? 'email-' : 'login-') + target);
                }
                if (url.pathname === '/review') return show('resumed-again');
                const file = resolve(root,'.'+url.pathname);
                if (!file.startsWith(root+sep) || !statSync(file,{throwIfNoEntry:false})?.isFile()) return route.abort();
                return route.fulfill({path:file});
            });
            async function shot(name) {
                await page.evaluate(()=>document.fonts.ready);
                assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),name);
                assert.ok(await page.evaluate(()=>[...document.querySelectorAll('link[rel=stylesheet]')].every(el=>el.sheet)),name);
                if (output && engine === chromium) await page.screenshot({path:resolve(output,'order-'+name+'-'+width+'.png')});
            }
            const press = async name=>{
                const link = page.getByRole('link',{name,exact:true});
                if(width<1024) await link.tap();
                else {await link.focus();await page.keyboard.press('Enter');}
            };
            if (process.env.ORDER_RETURN_BASELINE) {
                await page.goto(origin+'/before');
                await shot('before');
            }
            for (const type of ['orders','again','receipt']) {
                const key = fixture('login-'+type).match(/name="return_to" value="([^"]+)"/)[1];
                const url = account+'?role=customer&return_to='+key;
                await page.goto(url);
                const destination = page.locator('form[action$="/account/password"] [name=return_to]');
                assert.equal(await destination.inputValue(),key);
                assert.doesNotMatch(await page.locator('body').innerText(),/MB-1042|Wick trimmer/);
                await shot('login-'+type);
                await press('Email me a sign-in link');
                await page.waitForURL(url+'&access=email');
                assert.equal(await page.locator('form[action$="/account/link"] [name=return_to]').inputValue(),key);
                await press('Back to sign in');
                await page.waitForURL(url);
                assert.equal(await destination.inputValue(),key);
            }
            await page.goto(origin+'/review');
            await page.getByText('$16.20 each',{exact:true}).waitFor();
            await shot('review');
            assert.deepEqual(problems,[]);
            console.log(engine.name(),width,'receipt, order list and Shop again destinations retained');
            await page.close();
        }
    } finally {await browser.close();}
}
