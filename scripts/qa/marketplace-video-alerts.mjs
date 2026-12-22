// Build Vite and run VideoCommentsTest with BASKET_PREVIEW_FIXTURES=1 first.
// Laravel tests cover writes, authorization and moderation. Only rendered fixtures are used here.
import {chromium, webkit} from '@playwright/test';
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {createServer} from 'node:http';
import {resolve, sep} from 'node:path';

const assets = resolve('public');
const html = file => readFileSync('storage/framework/testing/basket-review/video-alert-'+file+'.html','utf8');
const outputs = process.env.VIDEO_ALERT_OUTPUT;
const roles = [
    {name:'shopper', action:'Read reply', id:2, text:'Carolina red clay.'},
    {name:'maker', action:'Open question', id:1, text:'What clay did you use?'},
];

async function answerQuestion(page, panel, origin, width, engine) {
    const form = panel.locator('[data-public-comment]');
    const body = form.locator('[name=body]');
    const actor = form.locator('[name=actor]');
    const agree = form.locator('[name=promise]');
    const key = form.locator('[name=request_key]');
    const rootKey = await key.inputValue();
    const reply = panel.locator('[data-reply-to="1"]');
    assert.equal(await reply.innerText(),'Reply as maker');
    assert.ok(await reply.evaluate(b=>b.closest('.answer-tools').offsetHeight<=46));
    assert.equal(await actor.inputValue(),'customer');
    await body.fill('A separate personal thought.');
    await reply.click();
    assert.equal(await form.locator('[data-question-text]').innerText(),'What clay did you use?');
    assert.equal(await actor.inputValue(),'maker:1');
    assert.equal(await form.locator('.film-name').isVisible(),false);
    assert.equal(await body.inputValue(),'');
    const answerKey = await key.inputValue();
    assert.notEqual(answerKey,rootKey);
    await body.fill('Carolina red clay.');
    assert.ok((await form.locator('[data-stop-reply]').boundingBox()).width>=44);
    assert.ok(await panel.evaluate(p=>p.scrollWidth<=p.clientWidth+1));
    if (engine===chromium && process.env.MAKER_RESPONSE_OUTPUT) {
        await page.screenshot({path:process.env.MAKER_RESPONSE_OUTPUT+'-'+width+'.png',animations:'disabled'});
    }

    // An unrelated question from another "Market member" must start a separate reply.
    await panel.locator('[data-reply-to="3"]').click();
    assert.equal(await body.inputValue(),'');
    assert.equal(await form.locator('[data-question-text]').innerText(),'Next visitor 0');
    await actor.selectOption('customer');
    await form.locator('.film-name summary').click();
    await form.locator('[name=public_name]').fill('Juniper');
    await body.fill('Another answer.');
    await form.locator('[data-stop-reply]').click();
    assert.equal(await key.inputValue(),rootKey);
    assert.equal(await body.inputValue(),'A separate personal thought.');
    assert.equal(await actor.inputValue(),'customer');
    assert.equal(await reply.innerText(),'Resume reply');
    await reply.click();
    assert.equal(await actor.inputValue(),'maker:1');
    assert.equal(await key.inputValue(),answerKey);
    assert.equal(await body.inputValue(),'Carolina red clay.');
    assert.equal(await form.locator('[name=public_name]').inputValue(),'');
    assert.equal(await agree.isChecked(),false);
    await agree.check();
    const sends = [];
    await page.route(origin+'/watch/1/comments', route => {
        sends.push(route.request().postData());
        return sends.length===1 ? route.abort() : route.fulfill({json:{status:'pending',next_key:rootKey}});
    });
    const submit = form.locator('[type=submit]');
    await submit.click();
    await form.locator('[data-comment-error]').waitFor();
    await form.locator('[data-stop-reply]').click();
    await reply.click();
    await submit.click();
    await panel.getByText('Sent for review',{exact:true}).waitFor();
    assert.equal(sends.length,2);
    for (const payload of sends) {
        for (const [field,value] of Object.entries({actor:'maker:1',body:'Carolina red clay.',request_key:answerKey,reply_to:1,promise:1})) {
            assert.ok(payload.includes('name="'+field+'"\r\n\r\n'+value+'\r\n'),field);
        }
        assert.ok(!payload.includes('Juniper'));
    }
    assert.equal(await actor.inputValue(),'customer');
    assert.equal(await body.inputValue(),'A separate personal thought.');
    assert.equal(await agree.isChecked(),false);
}

async function checkLongReply(page, origin, width, engine) {
    const film = page.locator('video[data-watch-player]');
    const url = origin+'/watch/1?comments=1&answer=1#answer-1';
    await page.route(origin+'/watch/1?comments=1&answer=1', route => route.fulfill({
        contentType:'text/html; charset=utf-8', body:html('long').replaceAll('https://community-market.test',origin),
    }));
    await page.goto(url);
    await page.evaluate(()=>document.fonts.ready);
    await page.locator('[data-load-film]').click();
    await page.waitForFunction(()=>document.querySelector('video[data-watch-player]')?.readyState>=2);
    const position = await film.evaluate(async video=>{
        video.pause();
        video.currentTime = Math.min(video.duration/2,3);
        await new Promise(resolve=>video.addEventListener('seeked',resolve,{once:true}));
        return video.currentTime;
    });
    const panel = page.locator('[data-video-thread]');
    const form = panel.locator('[data-public-comment]');
    const reply = panel.locator('[data-reply-to="1"]');
    assert.ok(await reply.evaluate(b=>b.closest('.answer-tools').offsetHeight<=46));
    await reply.click();
    assert.equal(await form.locator('[data-question-text]').innerText(),'What clay did you use?');
    assert.equal(await form.locator('[name=actor]').inputValue(),'maker:1');
    await form.locator('textarea').fill('Carolina red clay.');
    await form.evaluate(f=>f.scrollIntoView({block:'center',behavior:'instant'}));
    assert.ok(await panel.evaluate(p=>p.scrollWidth<=p.clientWidth+1));
    if (engine===chromium && process.env.LONG_RESPONSE_OUTPUT) {
        await page.screenshot({path:process.env.LONG_RESPONSE_OUTPUT+'-'+width+'.png',animations:'disabled'});
    }
    await form.locator('[name=promise]').check();
    let sends=0;
    await page.route(origin+'/watch/1/comments', route=>{
        const data = route.request().postData();
        assert.ok(data.includes('name="actor"\r\n\r\nmaker:1\r\n'));
        assert.ok(data.includes('name="reply_to"\r\n\r\n1\r\n'));
        sends++;
        return route.fulfill({json:{status:'pending',next_key:'new-reply'}});
    });
    await form.locator('[type=submit]').click();
    await panel.getByText('Sent for review',{exact:true}).waitFor();
    assert.equal(sends,1);
    assert.equal(page.url(),url);
    assert.ok(await film.evaluate((v,time)=>v.paused&&Math.abs(v.currentTime-time)<0.2,position));
    await panel.getByRole('button',{name:'Write another'}).click();
    assert.equal(await form.locator('[name=actor]').inputValue(),'customer');
    assert.equal(await form.locator('[name=promise]').isChecked(),false);
    assert.equal(await form.locator('textarea').inputValue(),'');
}

async function checkLongSignIn(page, origin, width, engine) {
    const url = origin+'/watch/1?comments=1';
    const signin = origin+'/account?role=customer&return_to=film-1';
    const film = page.locator('video[data-watch-player]');
    let signedIn = false;
    for (const [path, fixture] of [[url, () => signedIn ? 'long-returned' : 'long-guest'],[signin, () => 'long-signin']]) {
        await page.route(path, route => route.fulfill({contentType:'text/html; charset=utf-8',
            body:html(fixture()).replaceAll('https://community-market.test', origin)}));
    }
    await page.route(origin+'/account/password', route => {
        const fields = new URLSearchParams(route.request().postData());
        assert.equal(fields.get('return_to'), 'film-1');
        assert.equal(fields.get('role'), 'customer');
        signedIn = true;
        return route.fulfill({contentType:'text/html', body:'<script>location.replace("/watch/1?comments=1#video-comments-1")</script>'});
    });
    await page.goto(url);
    await page.locator('[data-load-film]').click();
    await page.waitForFunction(()=>document.querySelector('video[data-watch-player]')?.currentTime >= 2.05);
    await film.evaluate(video => video.pause());
    await page.getByRole('link', {name:'Sign in to comment'}).click();
    await page.waitForURL(signin);
    await page.waitForFunction(()=>JSON.parse(sessionStorage.getItem('mm.film.sign-in.v1'))?.at === '2');
    await page.locator('input[name=email]').fill('nonpublic@example.test');
    await page.locator('input[name=password]').fill('fictional-watch-only');
    await page.getByRole('button',{name:'Sign in',exact:true}).click();
    await page.waitForURL(url+'#video-comments-1');
    await page.locator('[data-video-thread][open] [data-public-comment]').waitFor();
    assert.equal(await film.count(),0);
    assert.equal(await page.locator('textarea[name=body]').inputValue(),'');
    assert.equal(await page.locator('input[name=promise]').isChecked(),false);
    const play = page.locator('[data-load-film]');
    await play.getByText('Play from 0:02',{exact:true}).waitFor();
    assert.match(await play.textContent(), /Play from 0:02/);
    if (engine===chromium && process.env.LONG_SIGNIN_OUTPUT) {
        await play.scrollIntoViewIfNeeded();
        await page.screenshot({path:process.env.LONG_SIGNIN_OUTPUT+'-'+width+'.png',animations:'disabled'});
    }
    await page.evaluate(()=>{
        document.addEventListener('seeked', event => {
            if (event.target.matches('video[data-watch-player]')) event.target.dataset.resumedAt = String(event.target.currentTime);
        }, {capture:true});
    });
    await play.click();
    await page.waitForFunction(()=>{
        const time = Number(document.querySelector('video[data-watch-player]')?.dataset.resumedAt);
        return time >= 1.9 && time < 2.6;
    });
    await page.reload();
    assert.doesNotMatch(await play.textContent(), /Play from 0:02/);
}

for (const role of roles) {
    const inbox = '/account/notifications';
    const target = '/watch/1?comments=1&answer='+role.id;
    const writes = [];
    const server = createServer((req, res) => {
        if (req.method === 'POST' && /^\/account\/notifications\/[a-f0-9]{64}\/discussion$/.test(req.url)) {
            req.resume();
            writes.push(req.url);
            return res.writeHead(303,{Location:target+'#answer-'+role.id}).end();
        }
        if (req.method !== 'GET') return res.writeHead(405).end();
        if (req.url === '/watch/1/film') {
            const ext = req.headers['user-agent']?.includes('Linux') && !req.headers['user-agent'].includes('Chrome') ? 'webm' : 'mp4';
            const movie = readFileSync('tests/e2e/marketplace/fixtures/motion.'+ext);
            const range = req.headers.range?.match(/^bytes=(\d+)-(\d*)$/);
            const start = Number(range?.[1] || 0);
            const end = Math.min(Number(range?.[2] || movie.length-1),movie.length-1);
            if (start>end) return res.writeHead(416).end();
            res.writeHead(range ? 206 : 200, {'Content-Type':'video/'+ext,'Accept-Ranges':'bytes',
                'Content-Length':end-start+1,...range && {'Content-Range':'bytes '+start+'-'+end+'/'+movie.length}});
            return res.end(movie.subarray(start,end+1));
        }
        const file = req.url === inbox ? role.name : req.url === target ? 'open-'+role.name : null;
        if (!file) return res.writeHead(404).end();
        res.writeHead(200, {'Content-Type':'text/html; charset=utf-8','Cache-Control':'private, no-store'});
        res.end(html(file).replaceAll('https://community-market.test',origin));
    });
    await new Promise(ready=>server.listen(0,'127.0.0.1',ready));
    const origin = 'http://127.0.0.1:'+server.address().port;
    try {
        for (const engine of [chromium,webkit]) {
            const browser = await engine.launch();
            try {
                for (const [width,height] of [[320,680],[390,844],[768,1024],[1440,900]]) {
                    const mobile = width<=390;
                    const page = await browser.newPage({viewport:{width,height},hasTouch:mobile,isMobile:mobile,
                        serviceWorkers:'block', reducedMotion:'reduce'});
                    const errors = [];
                    page.on('pageerror',e=>errors.push(e.message));
                    page.setDefaultTimeout(7500);
                    await page.route('**/*',route=>{
                        const req = route.request(), url = new URL(req.url());
                        if (url.origin !== origin) return route.abort();
                        const path = url.pathname;
                        if (path==='/watch/1/film' || req.isNavigationRequest()) return route.continue();
                        if (path===inbox+'/counts') return route.fulfill({json:{total:2,chats:0,shop_chats:0}});
                        if (path.endsWith('/poster.jpg')) return route.fulfill({path:resolve(assets,'images/marketplace/categories/ceramics.jpg')});
                        const file = resolve(assets,'.'+path);
                        if (file.startsWith(assets+sep) && statSync(file,{throwIfNoEntry:false})?.isFile()) return route.fulfill({path:file});
                        return route.abort();
                    });
                    writes.length=0;
                    await page.goto(origin+inbox);
                    await page.evaluate(()=>document.fonts.ready);
                    const card = page.locator('#video-notice-'+role.id);
                    const button = card.getByRole('button',{name:role.action,exact:true});
                    assert.ok((await card.innerText()).includes(role.text));
                    assert.ok((await button.boundingBox()).height >= 44);
                    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth <= innerWidth+1));
                    assert.equal(writes.length,0);
                    if (outputs && engine===chromium) {
                        await page.screenshot({path:outputs+role.name+'-'+width+'.png',fullPage:true,animations:'disabled'});
                    }
                    const url = await button.evaluate(b=>new URL(b.form.action).pathname);
                    if (mobile) await button.tap();
                    else await button.click();
                    await page.waitForURL(origin+target+'#answer-'+role.id);
                    assert.deepEqual(writes,[url]);
                    const panel = page.locator('[data-sheet=comment][open]');
                    await panel.locator('[data-focus-answer]#answer-'+role.id).waitFor();
                    await page.waitForFunction(id=>document.activeElement.id==='answer-'+id,role.id);
                    if (role.name==='maker') await answerQuestion(page,panel,origin,width,engine);
                    await panel.locator('.clip-close').click();
                    await page.getByRole('link',{name:'Back to notifications'}).click();
                    await page.waitForURL(origin+inbox+'#video-notice-'+role.id);
                    await card.waitFor();
                    assert.deepEqual(writes,[url]);
                    if (role.name==='maker') {
                        await checkLongReply(page,origin,width,engine);
                        await checkLongSignIn(page,origin,width,engine);
                    }
                    assert.deepEqual(errors,[]);
                    await page.close();
                }
                console.log(engine.name(),role.name,'passed at four widths');
            } finally { await browser.close(); }
        }
    } finally {
        server.closeAllConnections();
        server.close();
    }
}
