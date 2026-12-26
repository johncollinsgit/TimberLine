// Build Vite and run BasketLandingTest, BasketWatchTest, VideoCommentsTest and CommunityTest with BASKET_PREVIEW_FIXTURES=1 first.
// WebKit's native decoder requests byte ranges outside the browser route interceptor.
// Serve only the small repository test movie on an ephemeral loopback port.
import {chromium, webkit} from '@playwright/test';
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {createServer} from 'node:http';
import {resolve, sep} from 'node:path';

const assets = resolve('public');
const html = name => readFileSync('storage/framework/testing/basket-review/' + name + '.html', 'utf8');
const routes = new Map([
    ['/watch', html('watch')], ['/watch/1', html('watch-long')], ['/watch/2', html('watch-short')],
    ['/stories', html('watch-community')], ['/', html('clip-home')], ['/watch/live', html('watch-live')],
]);
const playing = page => page.waitForFunction(() => [...document.querySelectorAll('video[data-watch-player]')]
    .some(video => !video.paused && video.currentTime > 0));

async function checkCommentRecovery(page, origin, engine) {
    const url = origin + '/watch/2';
    let fixture = 'member';
    const submitted = [];
    await page.route(url, route => route.fulfill({
        contentType:'text/html; charset=UTF-8', body:html('watch-retry-'+fixture).replaceAll('https://marketsandmakers.test', origin),
    }));
    await page.route(url+'/comments', async route => {
        const req = route.request();
        const form = await new Response(req.postDataBuffer(),{headers:{'content-type':req.headers()['content-type']}}).formData();
        submitted.push(form);
        if (submitted.length % 2 === 1) return route.abort();
        return route.fulfill({json:{status:'pending',next_key: '2d3fe7d2-4107-4cf1-92f8-3772559adcef'}});
    });
    const form = page.locator('[data-current] [data-sheet=comment][open] [data-public-comment]');
    const body = form.locator('textarea');
    const consent = form.getByRole('checkbox', {name:'I agree to the community rules'});
    const send = form.getByRole('button', {name:'Send',exact:true});
    const open = async member => {
        fixture = member;
        await page.goto(url);
        await page.locator('[data-current] .clip-quick [data-ask-clip]').click();
        await form.waitFor();
    };
    for (const width of [390,1440]) {
        const sample = 'Which clay did you use?';
        await page.setViewportSize({width,height:width < 500 ? 844 : 940});
        await open('member');
        await body.fill(sample);
        await consent.check();
        await send.click();
        await form.getByText('Couldn’t confirm. Retry the same message.').waitFor();
        const key = submitted.at(-1).get('request_key');
        const pending = await form.evaluate(element => JSON.parse(sessionStorage.getItem('marketplace-short-comment:'+element.dataset.commentScope)));
        assert.equal(pending.request_key,key);
        assert.ok(!('promise' in pending) && !('_token' in pending));
        if (engine === chromium && process.env.CLIP_COMMENT_OUTPUT) {
            await page.screenshot({path:process.env.CLIP_COMMENT_OUTPUT+'-interrupted-'+width+'.png',animations:'disabled'});
        }
        for (const state of ['other','edited']) {
            await open(state);
            assert.equal(await body.inputValue(),'');
            assert.equal(await form.getByText('Unconfirmed comment restored.').isVisible(),false);
        }
        await open('returning');
        await form.getByText('Unconfirmed comment restored.').waitFor();
        assert.equal(await body.inputValue(),sample);
        assert.equal(await form.locator('[name=request_key]').inputValue(),key);
        assert.equal(await consent.isChecked(),false);
        assert.ok(await form.getByRole('button',{name:'Discard draft'}).isVisible());
        const attempts = submitted.length;
        await send.click();
        assert.equal(submitted.length,attempts);
        if (engine === chromium && process.env.CLIP_COMMENT_OUTPUT) {
            await page.screenshot({path:process.env.CLIP_COMMENT_OUTPUT+'-restored-'+width+'.png',animations:'disabled'});
        }
        await consent.check();
        await send.click();
        await page.getByText('Sent for review',{exact:true}).waitFor();
        assert.equal(submitted.at(-1).get('request_key'),key);
        assert.equal(submitted.at(-1).get('body'),sample);
        assert.equal(await form.evaluate(element => sessionStorage.getItem('marketplace-short-comment:'+element.dataset.commentScope)),null);
    }

    await open('member');
    await body.fill('A different question to discard.');
    await consent.check();
    await send.click();
    await form.getByText('Couldn’t confirm. Retry the same message.').waitFor();
    const abandoned = submitted.at(-1).get('request_key');
    await open('returning');
    await form.getByRole('button',{name:'Discard draft'}).click();
    assert.equal(await body.inputValue(),'');
    assert.notEqual(await form.locator('[name=request_key]').inputValue(),abandoned);
    assert.equal(await form.evaluate(element => sessionStorage.getItem('marketplace-short-comment:'+element.dataset.commentScope)),null);
}

async function checkShortActions(page, origin) {
    let attempts = 0;
    await page.route(origin + '/watch/2', route => route.fulfill({
        contentType:'text/html; charset=UTF-8', body:html('watch-member').replaceAll('https://marketsandmakers.test', origin),
    }));
    await page.route(origin + '/makers/field-notes/follow', route => {
        assert.equal(route.request().method(), 'POST');
        return ++attempts === 1 ? route.fulfill({status:503}) : route.fulfill({json:{selected:true}});
    });
    await page.route(origin + '/watch/2/shop', route => route.fulfill({json:{html:''}}));
    await page.goto(origin + '/watch/2');
    await playing(page);
    const clip = page.locator('[data-current][data-clip]');
    const follow = clip.locator('.clip-quick [data-clip-choice] button');
    assert.equal(await follow.getAttribute('aria-label'), 'Follow');
    assert.equal(await follow.locator('.clip-plus').isVisible(), true);
    assert.equal(await clip.locator('.clip-quick [data-open-shop]').getAttribute('aria-label'), 'Shop');
    assert.equal(await clip.locator('.clip-quick [data-ask-clip]').getAttribute('aria-label'), 'Ask a question');
    await follow.click();
    await clip.locator('.clip-quick [role=status]').filter({hasText:'Try again.'}).waitFor();
    assert.equal(await follow.getAttribute('aria-pressed'), 'false');
    await follow.click();
    await clip.locator('.clip-quick [aria-pressed=true]').waitFor();
    assert.equal(await follow.getAttribute('aria-label'), 'Following');
    assert.equal(await follow.locator('.clip-check').isVisible(), true);
    assert.equal(await follow.locator('.clip-plus').isVisible(), false);
    assert.equal((await clip.locator('.clip-quick').innerText()).trim(), '');
    assert.equal(attempts, 2);
    assert.equal(await page.locator('[data-clip-choice] button[aria-pressed=true]').count(), 4);
    assert.equal(await clip.locator('video').evaluate(v => v.paused), false);
    await page.evaluate(() => document.fonts.ready);
    for (const [width,height] of [[320,680],[390,844],[640,360],[768,1024],[1440,940]]) {
        await page.setViewportSize({width,height});
        const boxes = await clip.locator('.clip-credit, .clip-quick button, button.clip-more').evaluateAll(nodes => nodes.map(node => {
            const {x,y,width,height,right,bottom} = node.getBoundingClientRect();
            return {x,y,width,height,right,bottom};
        }));
        assert.equal(boxes.length, 5);
        const counts = await clip.locator('.clip-numbers').evaluate(node => {
            const [fans, views] = [...node.children].map(el => el.getBoundingClientRect());
            return {bottom:views.bottom, sameLine:Math.abs(fans.y - views.y) < 1,
                lines:node.clientHeight / parseFloat(getComputedStyle(node).lineHeight),
                center:(fans.x + views.right) / 2};
        });
        assert.ok(counts.sameLine && counts.lines < 1.1 && counts.bottom <= boxes[1].y, JSON.stringify(counts));
        assert.ok(Math.abs(counts.center - (boxes[1].x + boxes[4].right) / 2) < 2, JSON.stringify(counts));
        boxes.forEach((box,i) => {
            assert.ok(box.width >= 44 && box.height >= 44 && box.bottom <= height && box.y >= 0, JSON.stringify(box));
            assert.ok(box.x >= (boxes[i-1]?.right ?? 0) && box.right <= width && Math.abs(box.y - boxes[0].y) < 1, JSON.stringify(boxes));
        });
    }
    await clip.locator('[data-open-shop]').click();
    const drawer = clip.locator('[data-sheet=shop][open]');
    assert.equal(await drawer.locator('[data-clip-choice] button').innerText(), 'Following');
    await drawer.locator('[data-ask-clip]').click();
    await clip.locator('[data-sheet=comment][open] .clip-close').click();
    await clip.locator('.clip-quick [data-ask-clip]').click();
    await clip.locator('[data-sheet=comment][open] .clip-close').click();
    await clip.locator('button.clip-more').click();
    await clip.locator('.clip-actions [data-watch-save]').waitFor();
    await clip.locator('button.clip-more').click();
    await page.locator('.clip-stack').press('ArrowDown');
    await page.locator('[data-current][data-clip-id="3"]').waitFor();
    assert.equal(await follow.getAttribute('aria-label'), 'Following');
    assert.equal(await clip.locator('.clip-quick [data-ask-clip]').count(), 0);
}

async function checkDiscussion(page, origin) {
    const dialog = page.locator('[data-current] [data-sheet=comment][open]');
    const form = dialog.locator('[data-public-comment]');
    const messages = [];
    await page.route(origin + '/watch/2/comments', route => {
        messages.push(route.request().postDataBuffer().toString());
        if (messages.length === 1) return route.abort();
        return route.fulfill({json:{status:'pending', next_key:'2d3fe7d2-4107-4cf1-92f8-3772559adcef'}});
    });
    await page.goto(origin + '/watch/2');
    await playing(page);
    const clip = page.locator('[data-current][data-clip-id="2"]');
    const video = await clip.locator('video').elementHandle();
    await page.evaluate(() => document.fonts.ready);
    for (const [width, height] of [[320,680],[390,844],[768,1024],[1440,940]]) {
        await page.setViewportSize({width,height});
        await clip.locator('.clip-quick [data-ask-clip]').click();
        await dialog.waitFor();
        assert.equal(await form.locator('.film-consent').isVisible(), false);
        assert.ok((await dialog.boundingBox()).height < 205);
        await form.locator('textarea').fill('Which clay did you use?');
        const submit = form.locator('[type=submit]');
        const box = await submit.boundingBox();
        assert.ok(box.height >= 44 && box.y + box.height <= height, JSON.stringify(box));
        await form.locator('.film-rules summary').click();
        assert.ok(await form.getByText('Be kind', {exact:false}).isVisible());
        assert.ok(await dialog.evaluate(d => d.scrollWidth <= d.clientWidth + 1));
        await form.locator('.film-rules summary').click();
        await submit.click();
        assert.equal(messages.length, 0);
        await dialog.locator('.clip-close').click();
        await clip.locator('.clip-quick [data-ask-clip]').click();
        assert.equal(await form.locator('textarea').inputValue(), 'Which clay did you use?');
        if (width !== 1440) {
            await form.locator('textarea').fill('');
            await dialog.locator('.clip-close').click();
        }
    }
    const key = await form.locator('[name=request_key]').inputValue();
    await form.locator('[name=promise]').check();
    await form.locator('[type=submit]').click();
    await dialog.locator('[data-comment-error]').waitFor();
    assert.equal(await form.locator('textarea').inputValue(), 'Which clay did you use?');
    await form.locator('[type=submit]').click();
    await dialog.getByText('Sent for review').waitFor();
    assert.equal(messages.length, 2);
    assert.ok(messages.every(message => message.includes(key) && message.includes('Which clay did you use?')));
    await dialog.locator('[data-continue-watching]').click();
    await playing(page);
    assert.ok(await video.evaluate(el => el.isConnected && !el.paused));
    assert.equal(page.url(), origin+'/watch/2');
    await clip.locator('.clip-quick [data-ask-clip]').click();
    assert.equal(await form.locator('textarea').inputValue(), '');
    assert.equal(await form.locator('[name=promise]').isChecked(), false);
    assert.notEqual(await form.locator('[name=request_key]').inputValue(), key);
    await dialog.locator('.clip-close').click();

    let attempts = 0;
    await page.route(origin + '/watch/1/comments/2/like', route => {
        const posted = route.request().postData();
        assert.ok(posted.includes('name="video_revision"') && posted.includes('name="liked"'));
        if (++attempts % 3 === 1) return route.fulfill({status:503});
        const liked = attempts % 3 === 2;
        return route.fulfill({json:{liked,likes:Number(liked),top:null}});
    });
    // The rendered second page is selected by the server from the approved reply ID.
    await page.route(url => url.origin === origin && url.pathname === '/watch/1' && url.searchParams.get('answer') === '2', route => route.fulfill({
        contentType:'text/html; charset=UTF-8', body:html('watch-answer').replaceAll('https://community-market.test', origin),
    }));
    for (const width of [390,1440]) {
        await page.setViewportSize({width,height:width === 390 ? 844 : 940});
        await page.goto(origin + '/stories');
        await page.goto(origin + '/watch/1?comments=1&answer=2#answer-2');
        const answer = dialog.locator('#answer-2[data-focus-answer]');
        await answer.waitFor();
        assert.ok((await answer.innerText()).includes('Carolina red clay.'));
        await page.waitForFunction(() => document.activeElement.id === 'answer-2');
        assert.ok(await answer.evaluate(el => {
            const sheet = el.closest('dialog');
            const rect = el.getBoundingClientRect();
            return rect.top >= sheet.querySelector('.clip-discussion-head').getBoundingClientRect().bottom - 1
                && rect.bottom <= sheet.getBoundingClientRect().bottom + 1;
        }));
        const heart = answer.locator('[data-comment-like] button');
        await heart.click();
        await answer.getByText('Couldn’t save your like.', {exact:false}).waitFor();
        assert.equal(await heart.getAttribute('aria-pressed'), 'false');
        await heart.click();
        await answer.getByLabel('Unlike comment').waitFor();
        assert.equal(await heart.innerText(), '1');
        await heart.click();
        await answer.getByLabel('Like comment', {exact:true}).waitFor();
        assert.ok(await dialog.evaluate(d => d.scrollWidth <= d.clientWidth + 1));
        await answer.locator('summary').click();
        await answer.getByText('Send report').waitFor();
        await answer.locator('summary').click();
        await dialog.locator('.clip-close').click();
        assert.equal(await page.locator('[data-current]').getAttribute('data-clip-id'), '1');
    }
}

async function checkCommentHearts(page, origin) {
    const local = html => html.replaceAll('https://community-market.test', origin);
    await page.route(origin + '/community/entries/*/photo', route => route.fulfill({path:'public/images/marketplace/categories/ceramics.jpg'}));
    await page.route(origin + '/community/posts/1', route => route.fulfill({contentType:'text/html; charset=UTF-8',body:local(html('comment-thread'))}));
    await page.route(origin + '/community/entries/1', route => route.fulfill({contentType:'application/json',body:local(JSON.stringify(JSON.parse(readFileSync('storage/framework/testing/basket-review/comment-photo.json','utf8'))))}));
    let votes;
    await page.route(origin + '/community/entries/2/like', route => route.fulfill({json:votes.shift()}));
    for (const width of [320,390,1440]) {
        await page.setViewportSize({width,height:844});
        votes = [
            {liked:false,likes:0,top:22},
            {liked:true,likes:1,top:2},
            {liked:false,likes:0,top:null},
        ];
        await page.goto(origin + '/community/posts/1');
        const first = page.locator('#community-2');
        await first.locator('[data-top-comment]').waitFor();
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
        await page.waitForSelector('dialog.mm-gallery', {state:'attached'});
        await page.locator('#community-1 .community-picture').click();
        await page.locator('.mm-gallery [data-discuss]').click();
        const row = page.locator('.mg-note').first();
        await row.locator('.comment-award').waitFor();
        await row.getByLabel('Unlike comment').click();
        await row.getByLabel('Like comment',{exact:true}).waitFor();
        assert.equal(await row.locator('.comment-award').count(), 0);
        await page.keyboard.press('Escape');
        await page.keyboard.press('Escape');
        await first.getByLabel('Like comment',{exact:true}).waitFor();
        assert.equal(await first.locator('[data-top-comment]').isVisible(), false);
        const link = page.locator('[data-top-link]');
        await link.waitFor();
        assert.equal(await link.getAttribute('href'), origin + '/community/entries/22');
        await first.getByLabel('Like comment',{exact:true}).click();
        await first.locator('[data-top-comment]').waitFor();
        assert.equal(await link.isVisible(), false);
        assert.equal(await link.getAttribute('href'), null);
        await first.getByLabel('Unlike comment').click();
        await first.locator('[data-top-comment]').waitFor({state:'hidden'});
        assert.equal(await link.isVisible(), false);
        assert.equal(votes.length, 0);
    }
}


async function checkClipSignIn(page, origin, engine) {
    const view = name => ({contentType:'text/html; charset=utf-8',body:html(name).replaceAll('https://marketsandmakers.test',origin)});
    const frame = page.locator('[data-current][data-clip]');
    const back = page.getByRole('link',{name:'Back to Community'});
    const movie = frame.locator('video[data-watch-player]');
    let panel, member;
    const capture = async name => {
        if (process.env.CLIP_LOGIN_OUTPUT && engine===chromium) {
            for(const [width,height] of [[390,844],[1440,900]]) {
                await page.setViewportSize({width,height});
                await page.waitForTimeout(180);
                await page.screenshot({path:process.env.CLIP_LOGIN_OUTPUT+name+'-'+width+'.png',animations:'disabled'});
            }
            await page.setViewportSize({width:390,height:844});
        }
    };
    const writes = [];
    page.on('request', request => {
        if (request.method() === 'POST' && !/\/(?:play|password)$/.test(request.url())) writes.push(new URL(request.url()).pathname);
    });
    await page.route(origin+'/watch/2', route => route.fulfill(view(member ? 'return-member-'+panel : 'return-guest')));
    await page.route(origin+'/account?**', route => {
        assert.equal(new URL(route.request().url()).searchParams.get('return_clip'), '2-'+panel);
        return route.fulfill(view('return-login-'+panel));
    });
    await page.route(origin+'/account/password', route => {
        const data = new URLSearchParams(route.request().postData());
        assert.equal(data.get('return_clip'),'2-'+panel);
        assert.equal(data.get('follow'),panel === 'follow' ? '1' : null);
        member = true;
        return route.continue();
    });
    for (panel of ['follow','comments','like','report']) {
        member = false;
        await page.setViewportSize({width:390,height:844});
        await page.goto(origin+'/stories');
        const post = page.locator('#post-video-2');
        await page.evaluate(()=>document.fonts.ready);
        await post.locator('.post-clip').evaluate(el=>el.scrollIntoView({block:'center',behavior:'instant'}));
        await page.waitForTimeout(250);
        const top = (await post.boundingBox()).y;
        await post.locator('.post-clip').click();
        await playing(page);
        const time = await movie.evaluate(async v=>{
            v.pause();
            v.currentTime=Math.min(v.duration/2,3);
            await new Promise(resolve=>v.addEventListener('seeked',resolve,{once:true}));
            return v.currentTime;
        });
        if (panel==='comments') await frame.locator('.clip-quick [data-ask-clip]').click();
        if (panel==='like') await frame.locator('button.clip-more').click();
        if (panel==='report') await frame.locator('[data-clip-open]').click();
        await capture('guest-'+panel);
        const control = {comments:'[data-sheet=comment] a',follow:'.clip-quick a',report:'[data-sheet=more] a',like:'button'}[panel];
        await frame.locator(control+'[data-clip-login]').click();
        const signIn = page.locator('form[action$="/account/password"] .button');
        await signIn.waitFor();
        if(panel==='follow') assert.equal((await signIn.innerText()).trim(),'Sign in and follow');
        await page.locator('[name=email]').fill('robin@example.test');
        await page.locator('input[name=password]').fill('test-sign-in');
        await signIn.click();
        await page.waitForURL(origin+'/watch/2#clip-2');
        await back.waitFor();
        if(panel==='follow') {
            await page.getByText('Following Field Notes',{exact:true}).waitFor();
            assert.equal(await frame.locator('.clip-quick [aria-pressed=true]').getAttribute('aria-label'),'Following');
        }
        if(panel==='comments') await frame.locator('[data-sheet=comment][open] textarea[name=body]').waitFor();
        if(panel==='report') {
            const report = frame.locator('[data-sheet=more][open] .report-concern[open]');
            await report.locator('select').waitFor();
            const send = report.getByRole('button',{name:'Send report'});
            await send.waitFor();
            await page.waitForFunction(()=>document.querySelector('[data-report-return] .report-concern button').getBoundingClientRect().bottom<=innerHeight);
        }
        if(panel==='like') await frame.locator('[data-video-like][aria-pressed=false]:focus').waitFor();
        await page.waitForFunction(t=>{
            const video = document.querySelector('[data-current] video[data-watch-player]');
            return video?.paused && Math.abs(video.currentTime-t)<0.15;
        },time);
        await capture(panel);
        if (panel==='comments' || panel==='report') await frame.locator('dialog[open] .clip-close').click();
        await back.click();
        await page.waitForURL(origin+'/stories#post-video-2');
        await page.waitForFunction(y=>Math.abs(document.querySelector('#post-video-2').getBoundingClientRect().top-y)<5,top);
        assert.deepEqual(writes,[]);
    }
}


// Use the existing loopback movie and isolated BasketWatchTest pages.
async function checkQuestionReturn(page, origin, engine) {
    const body = name => html('short-question-'+name).replaceAll('https://marketsandmakers.test',origin);
    const path = '/products/speckled-cup';
    const room = '/account/makers/1/messages';
    const output = process.env.CLIP_QUESTION_OUTPUT;
    const baseline = process.env.CLIP_QUESTION_BEFORE;
    const draft = 'Can you make a matching saucer?';
    const follow = page.getByRole('button',{name:'Follow & ask about this item'});
    let followed = false, sends = 0;
    let skipProductModule = false;
    const posts = [];
    const render = (route,name) => route.fulfill({contentType:'text/html',body:body(name)});
    await page.route(origin+'/watch/2',route=>render(route,'clip'));
    await page.route(origin+'/watch/2/shop',route=>route.fulfill({json:{html:body('drawer')}}));
    await page.route(origin+path,route=>{
        if (!skipProductModule) return render(route,followed?'following':'product');
        skipProductModule = false;
        const product = body('product');
        const serverRendered = product.replace(/<script\b[^>]*src="[^"]*\/marketplace-mobile-menu-[\w-]+\.js"[^>]*><\/script>/,'');
        assert.notEqual(serverRendered,product);
        return route.fulfill({contentType:'text/html',body:serverRendered});
    });
    await page.route(origin+room+'*',route=>{
        const req = route.request();
        if (req.method()==='POST') {
            const data = new URLSearchParams(req.postData());
            posts.push(data);
            if (data.get('action')==='follow_to_chat') {
                followed = true;
                return route.continue();
            }
            sends++;
            return route.continue();
        }
        return render(route,req.url().includes('product=')?'draft':'sent');
    });

    const drawer = page.locator('[data-current] [data-sheet=shop][open]');
    const row = drawer.locator('[data-clip-product]').first();
    const back = page.getByRole('link',{name:'Back to video',exact:true});
    const video = page.locator('[data-current] video[data-watch-player]');
    const post = page.locator('#post-video-2');
    for (const [width,height] of [[390,844],[1440,900],[320,680],[768,1024]]) {
        async function capture(name) {
            await page.evaluate(async()=>{await document.fonts.ready;await Promise.allSettled([...document.images].filter(i=>i.getBoundingClientRect().height).map(i=>i.decode()))});
            assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
            if (output && engine===chromium) await page.screenshot({path:output+'-'+name+'-'+width+'.png',animations:'disabled'});
        }
        followed = false;
        sends = 0;
        posts.length = 0;
        await page.setViewportSize({width,height});
        const cursor = width === 1440 && !baseline
            ? Buffer.from(JSON.stringify({posted_at:'2026-05-02 10:00:00',kind:'video',id:22,_pointsToNextItems:true})).toString('base64url')
            : null;
        const feed = origin + '/stories' + (cursor ? '?feed=following' : '');
        await page.goto(feed);
        if (cursor) await post.evaluate((card, position) => {
            card.dataset.feedPage = '2';
            card.dataset.feedCursor = position;
        }, cursor);
        await page.evaluate(()=>document.fonts.ready);
        await post.locator('.post-clip').evaluate(el=>el.scrollIntoView({block:'center',behavior:'instant'}));
        await page.waitForTimeout(200);
        const position = await post.boundingBox();
        await post.locator('.post-clip').click();
        await playing(page);
        const second = await video.evaluate(async v => {
            v.pause();
            v.currentTime = Math.min(v.duration/2, 3.5);
            await new Promise(resolve => v.addEventListener('seeked',resolve,{once:true}));
            return v.currentTime;
        });
        await page.locator('[data-current] [data-clip-cues]').click();
        const source = await page.waitForFunction(() => {
            const clip = document.querySelector('[data-current][data-clip-id]');
            const product = clip?.querySelector('[data-sheet=shop][open] [data-clip-product]');
            return product && [clip.dataset.clipId, clip.dataset.clipEdition, product.id.replace('watch-product-', '')].join(':');
        });
        const clipSource = await source.jsonValue();
        await source.dispose();
        const earlyQuestion = !baseline && width===1440;
        skipProductModule = earlyQuestion;
        await row.locator('.clip-shop-row').click();
        if (!earlyQuestion) await back.waitFor();
        await follow.click();
        const text = page.locator('.mm-ask-item textarea');
        await text.waitFor();
        assert.equal(new URL(page.url()).searchParams.get('product'),'listing:1');
        assert.equal(posts[0].get('action'),'follow_to_chat');
        assert.equal(sends,0);
        assert.equal(skipProductModule,false);
        await capture('draft');
        if (!baseline) assert.equal(await back.evaluate(a=>a.href),origin+'/watch/2');
        await page.getByRole('link',{name:'Cancel',exact:true}).click();
        await page.waitForURL(origin+path);
        if (!baseline) await back.waitFor();
        await page.getByRole('link',{name:'Ask about this item'}).click();
        await text.fill(draft);
        await page.evaluate(()=>{
            document.addEventListener('submit',()=>{
                sessionStorage.setItem('qa:handoff',sessionStorage.getItem('marketplace:clip-to-item') || '');
            },{once:true});
        });
        await page.getByRole('button',{name:'Send question'}).click();
        await page.locator('.chat-body').filter({hasText:draft}).waitFor();
        assert.equal(sends,1);
        assert.equal(posts[1].get('body'),draft);
        assert.equal(posts[1].get('product'),'listing:1');
        if (!baseline) assert.equal(posts[1].get('clip_source'),clipSource);
        assert.equal(posts.length,2);
        const handedOff = await page.evaluate(()=>{
            const saved = sessionStorage.getItem('qa:handoff');
            sessionStorage.removeItem('qa:handoff');
            return saved;
        });
        if (!baseline) assert.equal(JSON.parse(handedOff).submitted,true);
        assert.ok(!handedOff.includes(draft) && !handedOff.includes('request_id'));
        await capture('sent');
        if (baseline) continue;
        assert.equal(await back.evaluate(a=>a.href),origin+'/watch/2');
        assert.ok((await back.boundingBox()).height>=44);
        await back.click();
        await page.waitForURL(origin+'/watch/2');
        await row.waitFor();
        assert.match(await row.innerText(), /Speckled cup/);
        await page.waitForFunction(t=>{
            const v = document.querySelector('[data-current] video[data-watch-player]');
            return v?.paused && Math.abs(v.currentTime-t)<0.15;
        }, second);
        await drawer.locator('.clip-close').click();
        assert.equal(await video.evaluate(v=>v.paused),true);
        await page.locator('[data-watch-back]').click();
        await page.waitForURL(feed + (cursor ? '&posts=2&after=' + cursor : '') + '#post-video-2');
        await page.waitForFunction(y=>Math.abs(document.querySelector('#post-video-2').getBoundingClientRect().top-y)<4,position.y);
        assert.ok(!await page.evaluate(value=>JSON.stringify(sessionStorage).includes(value),draft));
        await page.goto(origin+room);
        assert.equal(await back.count(),0);
    }
}

// Browser handoff only. CustomerFavoritesTest exercises the real authentication and database writes.
async function checkGuestReturn(page, origin, engine) {
    const local = name => html('tagged-'+name).replaceAll('https://marketsandmakers.test', origin);
    const show = name => ({contentType:'text/html; charset=utf-8', body:local(name)});
    const live = process.env.CLIP_LIVE_ONLY;
    let member = false, saves = 0;
    if (live) await page.route(origin+'/watch/2/products/2', route => route.continue());
    await page.route(origin+'/watch/2', route => route.fulfill(show(member ? 'film' : 'preview')));
    await page.route(origin+'/watch/2/shop', route => route.fulfill({json:{html:local(saves ? 'saved' : live ? 'live' : member ? 'shop' : 'browse')}}));
    await page.route(origin+'/products/cup-oat', route => route.fulfill(show(member ? 'member' : 'guest')));
    await page.route(origin+'/account?role=customer&return_item=2', route => route.fulfill(show('login')));
    await page.route(origin+'/account/password', route => {
        const data = new URLSearchParams(route.request().postData());
        assert.equal(data.get('return_item'),'2');
        assert.equal(data.get('role'),'customer');
        member = true;
        return route.continue();
    });
    await page.route(origin+'/products/cup-oat/preferences/saved', route => {
        saves++;
        return route.fulfill({json:{selected:true}});
    });
    await page.setViewportSize({width:390,height:844});
    await page.goto(origin+'/stories');
    await page.locator('#post-video-2 .post-clip').click();
    await playing(page);
    const elapsed = await page.locator('[data-current] video[data-watch-player]').evaluate(async v => {
        v.pause();
        v.currentTime = Math.min(v.duration/2, 3.5);
        await new Promise(resolve => v.addEventListener('seeked',resolve,{once:true}));
        return v.currentTime;
    });
    await page.locator('[data-current] [data-clip-cues]').click();
    const drawer = page.locator('[data-current] [data-sheet=shop][open]');
    if (live) await drawer.locator('[data-clip-destination$="/products/cup-oat"] button').click();
    else await drawer.locator('a[href="/products/cup-oat"]').click();
    const login = page.locator('[data-item-login]');
    await login.waitFor();
    await page.getByRole('link',{name:'Back to video'}).waitFor();
    const checkSizes = async (selector, step) => {
        await page.evaluate(()=>document.fonts.ready);
        for (const [width,height] of [[320,680],[768,1024],[1440,900],[390,844]]) {
            await page.setViewportSize({width,height});
            await page.waitForTimeout(150);
            const rect = await selector.boundingBox();
            assert.ok(rect.height >= 44 && rect.x >= 0 && rect.x+rect.width<=width+1, step+' '+width);
            assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
            if (engine===chromium && process.env.GUEST_OUTPUT) {
                await page.screenshot({path:process.env.GUEST_OUTPUT+step+'-'+width+'.png',animations:'disabled',fullPage:true});
            }
        }
    };
    await checkSizes(login,'guest-product');
    await login.click();
    await page.getByText('Stoneware cup · Oat').waitFor();
    await checkSizes(page.locator('form[action$="/account/password"] button:not([type=button])'),'guest-login');
    await page.getByLabel('Email address',{exact:true}).fill('pottery@example.test');
    await page.locator('input[name=password]').fill('test-sign-in');
    await page.locator('form[action$="/account/password"] button:not([type=button])').first().click();
    await page.waitForURL(origin+'/products/cup-oat#product-actions');
    const save = page.getByRole('button',{name:'Save product',exact:true});
    await save.waitFor();
    assert.equal(saves,0);
    await checkSizes(save,'guest-signed');
    await save.click();
    await page.getByRole('button',{name:'Unsave product',exact:true}).waitFor();
    assert.equal(saves,1);
    await page.getByRole('link',{name:'Back to video'}).click();
    await drawer.getByRole('button',{name:'Saved privately'}).waitFor();
    await page.waitForFunction(t=>{
        const v = document.querySelector('[data-current] video[data-watch-player]');
        return v?.paused && Math.abs(v.currentTime-t)<0.15;
    },elapsed);
    await page.getByRole('link',{name:'Back to Community'}).waitFor();
    await page.reload();
    await playing(page);
    assert.equal(await drawer.count(),0);
}

async function checkConnectedReturn(page, origin, engine) {
    const local = name => html('connected-'+name).replaceAll('https://marketsandmakers.test', origin);
    const show = name => ({contentType:'text/html; charset=utf-8', body:local(name)});
    let signedIn = false, saved = false, saves = 0;
    await page.route(origin+'/watch/2', route => route.fulfill(show(signedIn ? 'film' : 'preview')));
    await page.route(origin+'/watch/2/shop', route => route.fulfill({json:{html:local(saved ? 'saved' : signedIn ? 'shop' : 'browse')}}));
    await page.route(origin+'/watch/2/products/1', route => route.continue());
    await page.route(origin+'/account?role=customer&return_store=1', route => route.fulfill(show('login')));
    await page.route(origin+'/account/password', route => {
        assert.equal(new URLSearchParams(route.request().postData()).get('return_store'), '1');
        signedIn = true;
        return route.continue();
    });
    const save = route => {
        assert.ok(signedIn);
        saves++;
        saved = /name="selected"\r?\n\r?\n1/.test(route.request().postData());
        return route.fulfill({json:{selected:saved}});
    };
    await page.route(origin+'/shop/store/1/save', save);
    await page.route(origin+'/watch/2/products/1/save', save);
    await page.goto(origin+'/stories');
    await page.locator('#post-video-2 .post-clip').click();
    await playing(page);
    const elapsed = await page.locator('[data-current] video[data-watch-player]').evaluate(async video => {
        video.pause();
        video.currentTime = Math.min(video.duration/2, 3.5);
        await new Promise(resolve => video.addEventListener('seeked', resolve, {once:true}));
        return video.currentTime;
    });
    await page.locator('[data-current] [data-clip-cues]').click();
    const drawer = page.locator('[data-current] [data-sheet=shop][open]');
    await drawer.locator('[data-clip-destination] button').click();
    await page.waitForURL(origin+'/shop/store/1');
    await page.route(origin+'/shop/store/1', route => route.continue());
    await page.route(origin+'/shop/store/2', route => route.fulfill(show('moss')));
    const options = page.locator('[data-store-options]');
    for (const id of ['2','1']) {
        await options.selectOption(id);
        await page.waitForURL(origin+'/shop/store/'+id);
        assert.ok((await page.locator('[data-item-login]').getAttribute('href')).endsWith('return_store='+id));
    }
    await page.getByRole('link',{name:'Back to video'}).waitFor();
    await page.getByRole('link',{name:'Sign in to save'}).click();
    await page.getByText('Stoneware cup · Oat').waitFor();
    await page.getByLabel('Email address',{exact:true}).fill('pottery@example.test');
    await page.locator('input[name=password]').fill('test-sign-in');
    await page.locator('form[action$="/account/password"] button:not([type=button])').first().click();
    await page.waitForURL(origin+'/shop/store/1#product-actions');
    assert.equal(saves,0);
    await page.getByRole('button',{name:'Save product',exact:true}).click();
    const bookmarked = page.getByRole('button',{name:'Remove from favorites',exact:true});
    await bookmarked.waitFor();
    assert.equal(saves,1);
    assert.equal(await bookmarked.locator('svg').getAttribute('fill'),'currentColor');
    const back = page.getByRole('link',{name:'Back to video'});
    for (const [width,height] of [[320,680],[768,1024],[1440,900],[390,844]]) {
        await page.setViewportSize({width,height});
        await page.evaluate(()=>document.fonts.ready);
        for (const button of [back,bookmarked]) {
            const box = await button.boundingBox();
            assert.ok(box && box.height >= 44 && box.x >= 0 && box.x+box.width<=width+1);
        }
        assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
        if (engine === chromium && process.env.CONNECTED_OUTPUT) {
            await page.screenshot({path:process.env.CONNECTED_OUTPUT+'-'+width+'.png', animations:'disabled',fullPage:true});
        }
    }
    // Reopen the same saved option from the private list in a second tab.
    const favorites = await page.context().newPage();
    try {
        await favorites.route('**/*', route => {
            const url = new URL(route.request().url());
            if (url.origin !== origin || route.request().method() !== 'GET') return route.abort();
            if (url.pathname === '/account/favorites') return route.fulfill(show('favorites'));
            if (url.pathname === '/shop/store/1') return route.fulfill(show('bookmarked'));
            const path = resolve(assets, '.' + url.pathname);
            if (path.startsWith(assets + sep) && statSync(path, {throwIfNoEntry:false})?.isFile()) return route.fulfill({path});
            return route.abort();
        });
        await favorites.goto(await page.getByRole('link',{name:'View saved items'}).getAttribute('href'));
        const option = favorites.locator('.favorite-products .shop-product-link');
        assert.match(await option.innerText(), /Stoneware cup · Oat[\s\S]*\$24.00/);
        await option.click();
        await favorites.waitForURL(origin+'/shop/store/1');
        await favorites.getByRole('button',{name:'Remove from favorites'}).waitFor();
        assert.equal(await favorites.getByRole('link',{name:'Back to video'}).count(),0);
    } finally {
        await favorites.close();
        await page.bringToFront();
    }
    await back.click();
    await drawer.getByRole('button',{name:'Saved privately'}).click();
    await drawer.getByRole('button',{name:'Save privately'}).waitFor();
    assert.equal(saves,2);
    assert.equal(saved,false);
    await page.waitForFunction(t=>{
        const video = document.querySelector('[data-current] video[data-watch-player]');
        return video?.paused && Math.abs(video.currentTime-t)<0.15;
    },elapsed);
    const community = page.getByRole('link',{name:'Back to Community'});
    await drawer.evaluate(d=>d.close());
    await community.click();
    await page.locator('#post-video-2 .post-clip').waitFor();
}

async function checkExpiredChoices(page, origin, engine) {
    const local = name => html(name).replaceAll('https://marketsandmakers.test', origin);
    let saves = 0, follows = 0, likes = 0;
    const film = page.locator('[data-current] video[data-watch-player]');
    const drawer = page.locator('[data-current] [data-sheet=shop][open]');
    const follow = page.locator('[data-current] .clip-quick [data-clip-choice] button');
    await page.route(origin+'/watch/2', route => route.fulfill({contentType:'text/html',body:local('tagged-film')}));
    await page.route(origin+'/watch/2/shop', route => route.fulfill({json:{html:local(saves > 1 ? 'tagged-saved' : 'tagged-shop')}}));
    await page.route(origin+'/products/cup-oat', route => route.continue());
    await page.route(origin+'/products/cup-oat/preferences/saved', route => {
        assert.match(route.request().postData(),/name="selected"\r?\n\r?\n1/);
        return ++saves === 1 ? route.fulfill({status:419}) : route.fulfill({json:{selected:true}});
    });
    await page.route(origin+'/makers/field-notes/follow', route => {
        return ++follows === 1 ? route.fulfill({status:403}) : route.fulfill({json:{selected:true}});
    });
    await page.route(origin+'/products/cup-oat/preferences/liked', route => {
        return ++likes === 1 ? route.fulfill({status:419}) : route.fulfill({json:{selected:true}});
    });
    await page.route(origin+'/account?role=customer&return_item=2', route =>
        route.fulfill({contentType:'text/html',body:local('tagged-login')}));
    for (const panel of ['shop','follow']) {
        await page.route(origin+'/account?role=customer&return_clip=2-'+panel, route =>
            route.fulfill({contentType:'text/html',body:local('expiry-login-'+panel)}));
    }
    await page.route(origin+'/account/password', route => {
        const form = new URLSearchParams(route.request().postData());
        if (form.has('return_clip')) assert.match(form.get('return_clip'),/^2-(shop|follow)$/);
        else assert.equal(form.get('return_item'),'2');
        assert.equal(form.has('follow'),false);
        return route.continue();
    });
    const capture = async (name, control) => {
        const width = page.viewportSize().width;
        await page.evaluate(() => document.fonts.ready);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
        const box = await control.boundingBox();
        assert.ok(box && box.x >= 0 && box.x+box.width <= width+1);
        if (process.env.CLIP_EXPIRY_OUTPUT) {
            await page.screenshot({path:process.env.CLIP_EXPIRY_OUTPUT+'-'+name+'-'+width+'.png',animations:'disabled'});
        }
    };
    const signIn = async panel => {
        await page.getByLabel('Email address',{exact:true}).fill('pottery@example.test');
        await page.locator('input[name=password]').fill('test-sign-in');
        await page.locator('form[action$="/account/password"] button:not([type=button])').first().click();
        if (panel) await page.waitForURL(url => url.pathname === '/watch/2' && ['#resume-'+panel,'#clip-2'].includes(url.hash));
        else await page.waitForURL(origin+'/products/cup-oat#product-actions');
    };
    await page.setViewportSize({width:engine === webkit ? 390 : 1440,height:900});
    await page.goto(origin+'/stories');
    await page.locator('#post-video-2 .post-clip').click();
    await playing(page);
    const elapsed = await film.evaluate(async video => {
        video.pause();
        const sought = new Promise(resolve => video.addEventListener('seeked',resolve,{once:true}));
        video.currentTime = Math.min(video.duration / 2, 3.5);
        await sought;
        return video.currentTime;
    });
    await page.locator('[data-current] [data-clip-cues]').click();
    const save = drawer.locator('#watch-product-2').getByRole('button',{name:'Save privately',exact:true});
    await save.click();
    const shopRecovery = drawer.getByRole('link',{name:'Sign in again',exact:true});
    await shopRecovery.waitFor();
    const recoveryBox = await shopRecovery.boundingBox();
    const productBox = await drawer.locator('#watch-product-2 .clip-shop-row').boundingBox();
    assert.ok(recoveryBox.height >= 44 && Math.abs(recoveryBox.y-productBox.y) < 1);
    assert.ok(Math.abs(recoveryBox.height-productBox.height) < 1 && Math.abs(recoveryBox.width-productBox.width) < 1);
    await capture('recover',shopRecovery);
    await shopRecovery.click();
    await signIn('shop');
    await save.waitFor();
    assert.equal(saves,1);
    await page.waitForFunction(t => {
        const v = document.querySelector('[data-current] video[data-watch-player]');
        return v?.paused && Math.abs(v.currentTime-t) < 0.15;
    },elapsed);
    await save.click();
    const saved = drawer.locator('#watch-product-2').getByRole('button',{name:'Saved privately',exact:true});
    await saved.waitFor();
    assert.equal(saves,2);
    await capture('saved',saved);
    await drawer.locator('#watch-product-2 .clip-shop-row').click();
    const like = page.getByRole('button',{name:'Like product',exact:true});
    await like.click();
    await page.getByRole('link',{name:'Sign in again',exact:true}).click();
    await signIn();
    assert.equal(likes,1);
    await like.click();
    await page.getByRole('button',{name:'Unlike product',exact:true}).waitFor();
    assert.equal(likes,2);
    await page.getByRole('link',{name:'Back to video'}).click();
    await saved.waitFor();
    await drawer.locator('.clip-close').click();
    await follow.click();
    const followRecovery = page.locator('[data-current] .clip-quick').getByRole('link',{name:'Sign in again',exact:true});
    await followRecovery.waitFor();
    assert.ok((await followRecovery.boundingBox()).height >= 44);
    await followRecovery.click();
    await signIn('follow');
    assert.equal(follows,1);
    assert.equal(await follow.getAttribute('aria-pressed'),'false');
    await follow.click();
    await page.locator('[data-current] .clip-quick [aria-pressed=true]').waitFor();
    assert.equal(follows,2);
    await page.getByRole('link',{name:'Back to Community'}).click();
    await page.waitForURL(origin+'/stories#post-video-2');
}

async function checkTaggedReturn(page, origin, engine) {
    const local = name => html('tagged-'+name).replaceAll('https://marketsandmakers.test', origin);
    let selection = 'shop', offline = false;
    let firstShopRequest = true;
    let releaseFirstShop;
    const firstShop = new Promise(resolve => { releaseFirstShop = resolve; });
    const saves = [];
    const drawer = page.locator('[data-current] [data-sheet=shop][open]');
    const row = drawer.locator('[data-clip-product]').first();
    const video = page.locator('[data-current] video[data-watch-player]');
    await page.route(origin+'/watch/2', route => route.fulfill({contentType:'text/html',body:local('film')}));
    await page.route(origin+'/watch/2/shop', async route => {
        if (firstShopRequest) {
            firstShopRequest = false;
            await firstShop;
            return route.abort();
        }
        return offline ? route.abort() : route.fulfill({json:{html:local(selection)}});
    });
    await page.route(origin+'/products/cup-oat/preferences/saved', route => {
        assert.equal(route.request().method(),'POST');
        saves.push(route.request().postData());
        const selected = /name="selected"\r\n\r\n1/.test(saves.at(-1));
        selection = selected ? 'saved' : 'shop';
        return route.fulfill({json:{selected}});
    });
    let likes = 0;
    await page.route(origin+'/products/cup-oat/preferences/liked', route => {
        assert.equal(route.request().headers().accept, 'application/json');
        return ++likes === 1 ? route.abort() : route.fulfill({json:{selected:true}});
    });
    await page.route(origin+'/products/cup-oat', route => route.fulfill({contentType:'text/html',body:local('product')}));
    await page.goto(origin+'/stories');
    const post = page.locator('#post-video-2');
    await page.evaluate(()=>document.fonts.ready);
    await post.locator('.post-clip').evaluate(el=>el.scrollIntoView({block:'center',behavior:'instant'}));
    await page.waitForTimeout(250);
    const position = await post.boundingBox();
    await post.locator('.post-clip').click();
    await playing(page);
    const second = await video.evaluate(async v => {
        v.pause();
        v.currentTime = Math.min(v.duration/2, 3.5);
        await new Promise(resolve => v.addEventListener('seeked',resolve,{once:true}));
        return v.currentTime;
    });
    await page.locator('[data-current] [data-clip-cues]').click();
    if (process.env.CLIP_REFRESH_OUTPUT && engine === chromium) {
        for (const [width, height] of [[390,844],[1440,900]]) {
            await page.setViewportSize({width,height});
            await page.screenshot({path:process.env.CLIP_REFRESH_OUTPUT+'-'+width+'.png',animations:'disabled'});
        }
        await page.setViewportSize({width:390,height:740});
    }
    try {
        await drawer.getByText('Checking products and dates…').waitFor({timeout:2000});
        assert.equal(await drawer.locator('[data-clip-product]').count(),0);
        await drawer.getByRole('link',{name:/Visit shop/}).waitFor();
    } finally {
        releaseFirstShop();
    }
    const refreshRetry = drawer.getByRole('button',{name:'Try again'});
    await refreshRetry.waitFor();
    assert.equal(await drawer.locator('[data-clip-product]').count(),0);
    await refreshRetry.click();
    await row.getByRole('button',{name:'Save privately'}).click();
    await row.getByRole('button',{name:'Saved privately'}).waitFor();
    assert.ok((await row.innerText()).includes('Oat'));
    assert.equal(saves.length,1);
    assert.match(saves[0],/name="selected"\r?\n\r?\n1/);
    assert.equal(await row.getByRole('button').getAttribute('aria-pressed'),'true');
    for (const [width,height] of [[320,680],[390,844],[768,1024],[1440,900]]) {
        await page.setViewportSize({width,height});
        await page.waitForTimeout(250);
        if(process.env.CLIP_ITEM_OUTPUT && engine===chromium) {
            await page.screenshot({path:process.env.CLIP_ITEM_OUTPUT+'-'+width+'.png',animations:'disabled'});
        }
        assert.ok(await drawer.evaluate(el=>el.scrollWidth<=el.clientWidth+1), 'shop width '+width);
        const action = await row.locator('.clip-shop-row').boundingBox();
        const save = await row.locator('.clip-choice button').boundingBox();
        const card = await row.boundingBox();
        assert.ok(action.height >= 44 && save.height >= 44 && Math.abs(action.width-save.width)<1);
        assert.ok(Math.abs(action.y-save.y)<1 && Math.abs(card.x+card.width-save.x-save.width)<1);
    }
    await page.setViewportSize({width:390,height:740});
    await row.locator('.clip-shop-row').click();
    await page.waitForURL(origin+'/products/cup-oat');
    await page.getByRole('button',{name:'Unsave product'}).waitFor();
    const returnLink = page.getByRole('link',{name:'Back to video'});
    await returnLink.waitFor();
    const like = page.getByRole('button',{name:'Like product', exact:true});
    await like.click();
    await page.getByText('Couldn’t confirm. Try again.').waitFor();
    assert.equal(await like.getAttribute('aria-pressed'),'false');
    await like.click();
    await page.getByRole('button',{name:'Unlike product',exact:true}).waitFor();
    await page.getByRole('button',{name:'Unsave product',exact:true}).click();
    await page.getByRole('button',{name:'Save product',exact:true}).click();
    await page.getByRole('button',{name:'Unsave product',exact:true}).waitFor();
    assert.equal(saves.length,3);
    assert.equal(await returnLink.getAttribute('href'), origin+'/watch/2');
    if (engine===chromium) await returnLink.click();
    else await page.goBack();
    await row.getByRole('button',{name:'Saved privately'}).waitFor();
    await page.waitForFunction(time=>{
        const v = document.querySelector('[data-current] video[data-watch-player]');
        return v?.paused && Math.abs(v.currentTime-time)<0.15;
    }, second).catch(async error => {
        console.log(engine.name(), 'restore expected',second,await video.evaluate(v=>({paused:v.paused, time:v.currentTime, state:v.readyState, duration:v.duration, source:v.currentSrc})));
        throw error;
    });
    assert.equal(await page.locator('[data-current]').getAttribute('data-clip-id'),'2');
    await drawer.locator('.clip-close').click();
    assert.equal(await video.evaluate(v=>v.paused),true);
    // Now leave while playing and lose the item while away. Retry can only offer the maker's shop.
    await video.evaluate(v => v.play());
    await playing(page);
    await page.locator('[data-current] [data-clip-cues]').click();
    await row.getByRole('button',{name:'Saved privately'}).waitFor();
    await row.locator('.clip-shop-row').click();
    await page.waitForURL(origin+'/products/cup-oat');
    offline = true;
    await page.goBack();
    const retry=drawer.getByRole('button',{name:'Try again'});
    await retry.waitFor();
    assert.equal(await drawer.locator('[data-clip-product]').count(),0);
    selection = 'sold';
    offline = false;
    await retry.click();
    await drawer.getByText('This option is no longer available.',{exact:false}).first().waitFor();
    assert.equal(await drawer.locator('[data-clip-product]').count(),0);
    assert.equal(await drawer.getByRole('link',{name:/Visit shop/}).count(),1);
    await drawer.locator('.clip-close').click();
    await playing(page);
    const back = page.locator('[data-watch-back]');
    assert.equal(await back.getAttribute('aria-label'),'Back to Community');
    await back.click();
    await page.waitForURL(origin+'/stories#post-video-2');
    await page.waitForFunction(y=>Math.abs(document.querySelector('#post-video-2').getBoundingClientRect().top-y)<4,position.y).catch(async error=>{
        console.log(engine.name(),'card expected',position.y,'found',(await post.boundingBox()).y,await page.evaluate(()=>history.state?.watchPlace));
        throw error;
    });

    // Simulate entering from a featured shelf with a cursor and no Navigation API.
    // The explicit return must open this Short, even if the feed order changes.
    const feed = origin+'/watch/clips?theme=behind-the-scenes&cursor=first-page';
    const exactClip = origin+'/watch/2?theme=behind-the-scenes';
    await page.route(feed, route => route.fulfill({contentType:'text/html',body:local('film')}));
    await page.route(exactClip, route => route.fulfill({contentType:'text/html',body:local('film')}));
    selection = 'saved';
    await page.goto(feed);
    await playing(page);
    await page.locator('[data-current] [data-open-shop]').click();
    const {time:shopTime, paused} = await video.evaluate(v => ({time:v.currentTime, paused:v.paused}));
    assert.equal(paused, true, 'Shop must pause the active Short');
    await drawer.locator('[data-clip-product]').filter({hasText:'Oat'}).first().locator('.clip-shop-row').click();
    await page.waitForURL(origin+'/products/cup-oat');
    await returnLink.waitFor();
    assert.equal(await returnLink.getAttribute('href'), exactClip);
    await page.evaluate(() => Object.defineProperty(window, 'navigation', {value:undefined, configurable:true}));
    await returnLink.click();
    await page.waitForURL(exactClip);
    await drawer.getByRole('button',{name:'Saved privately'}).first().waitFor();
    await page.waitForFunction(time => {
        const v = document.querySelector('[data-current] video[data-watch-player]');
        return v?.paused && Math.abs(v.currentTime - time) < 0.15;
    }, shopTime);
    if (process.env.CLIP_ITEM_OUTPUT) {
        await page.screenshot({path:process.env.CLIP_ITEM_OUTPUT + '-exact-' + engine.name() + '.png', animations:'disabled'});
    }
    await drawer.locator('.clip-close').click();
    await playing(page);
}

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    const ext = engine === webkit && process.platform === 'linux' ? 'webm' : 'mp4';
    const movie = readFileSync('tests/e2e/marketplace/fixtures/motion.' + ext);
    let resumedPanel, connectedMember = false, nativeMember = false;
    const server = createServer((req, res) => {
        if (req.method === 'POST' && req.url === '/watch/2/products/2' && process.env.CLIP_LIVE_ONLY) {
            return res.writeHead(303, {Location:'/products/cup-oat'}).end();
        }
        if (req.url === '/watch/2/products/1' && process.env.CLIP_STORE_ONLY) {
            res.writeHead(req.method === 'POST' ? 303 : 302, {Location: req.method === 'POST' ? req.url : '/shop/store/1'}).end();
            return;
        }
        if (req.url === '/shop/store/1' && process.env.CLIP_STORE_ONLY) {
            res.writeHead(200, {'Content-Type':'text/html; charset=utf-8'});
            return res.end(html(connectedMember ? 'connected-product' : 'connected-guest').replaceAll('https://marketsandmakers.test', origin));
        }
        // Use the loopback server for a real form redirect across both browser engines.
        if (process.env.CLIP_QUESTION_ONLY && req.method==='POST' && req.url==='/account/makers/1/messages') {
            let form = '';
            req.on('data', part => {form += part;});
            return req.on('end', () => {
                const follow = new URLSearchParams(form).get('action')==='follow_to_chat';
                res.writeHead(303, {Location:req.url+(follow?'?product=listing%3A1':'')}).end();
            });
        }
        if (process.env.CLIP_QUESTION_ONLY && req.method==='GET' && /^\/account\/makers\/1\/messages(?:\?|$)/.test(req.url)) {
            const view = req.url.includes('product=') ? 'draft' : 'sent';
            res.writeHead(200, {'Content-Type':'text/html; charset=utf-8'});
            return res.end(html('short-question-'+view).replaceAll('https://marketsandmakers.test',origin));
        }
        if (req.method === 'POST' && req.url === '/account/password') {
            let form = '';
            req.on('data', part => { form += part; });
            return req.on('end', () => {
                if (new URLSearchParams(form).get('return_store') === '1') {
                    connectedMember = true;
                    return res.writeHead(303, {Location:'/shop/store/1#product-actions'}).end();
                }
                nativeMember = true;
                const clip = new URLSearchParams(form).get('return_clip');
                resumedPanel = clip?.match(/^2-(comments|like|report|follow|shop)$/)?.[1];
                res.writeHead(303, {Location:resumedPanel ? '/watch/2#resume-'+resumedPanel : '/products/cup-oat#product-actions'}).end();
            });
        }
        // Redirect targets can bypass the route interceptor.
        if (req.url === '/watch/2' && resumedPanel) {
            res.writeHead(200, {'Content-Type':'text/html; charset=utf-8'});
            return res.end(html(process.env.CLIP_EXPIRY_ONLY ? 'tagged-film' : 'return-member-'+resumedPanel)
                .replaceAll('https://marketsandmakers.test',origin));
        }
        if (req.url === '/products/cup-oat') {
            res.writeHead(200, {'Content-Type':'text/html; charset=utf-8'});
            return res.end(html(process.env.CLIP_LIVE_ONLY && !nativeMember ? 'tagged-guest' : 'tagged-member').replaceAll('https://marketsandmakers.test',origin));
        }
        if (!/^\/watch\/\d+\/film$/.test(req.url)) return res.writeHead(404).end();
        const range = req.headers.range?.match(/^bytes=(\d+)-(\d*)$/);
        const start = Number(range?.[1] || 0);
        const end = Math.min(Number(range?.[2] || movie.length - 1), movie.length - 1);
        if (start > end) return res.writeHead(416).end();
        res.writeHead(range ? 206 : 200, {'Content-Type':'video/' + ext, 'Accept-Ranges':'bytes',
            'Content-Length':end - start + 1,
            ...range && {'Content-Range':'bytes ' + start + '-' + end + '/' + movie.length}});
        res.end(movie.subarray(start, end + 1));
    });
    await new Promise(ready => server.listen(0, '127.0.0.1', ready));
    const origin = 'http://127.0.0.1:' + server.address().port;
    try {
        for (const mode of ['muted', 'reduce', 'save', 'blocked']) {
            const context = await browser.newContext({serviceWorkers:'block', viewport:{width:390, height:740},
                reducedMotion: mode === 'reduce' ? 'reduce' : 'no-preference'});
            const page = await context.newPage();
            const errors = [];
            let plays = 0;
            page.setDefaultTimeout(5500);
            page.on('pageerror', e => errors.push(e.message));
            await page.route('**/*', route => {
                const request = route.request();
                const url = new URL(request.url());
                if (url.protocol === 'blob:') return route.continue();
                if (url.origin !== origin) return route.abort();
                if (request.method() === 'POST' && /^\/watch\/\d+\/play$/.test(url.pathname)) {
                    return route.fulfill({status:204, headers:{'X-Video-Views':String(++plays)}});
                }
                if (request.method() !== 'GET') return route.abort();
                if (request.isNavigationRequest() && routes.has(url.pathname)) {
                    const body = routes.get(url.pathname).replaceAll('https://marketsandmakers.test', origin);
                    return route.fulfill({contentType:'text/html; charset=UTF-8', body});
                }
                if (/^\/watch\/\d+\/film$/.test(url.pathname)) return route.continue();
                if (/^\/watch\/\d+\/poster\.jpg$/.test(url.pathname)) {
                    return route.fulfill({path:resolve(assets,'images/marketplace/categories/ceramics.jpg')});
                }
                const path = resolve(assets, '.' + url.pathname);
                if (path.startsWith(assets + sep) && statSync(path, {throwIfNoEntry:false})?.isFile()) return route.fulfill({path});
                return route.abort();
            });
            if (process.env.CLIP_STORE_ONLY) {
                await checkConnectedReturn(page, origin, engine);
                assert.deepEqual(errors, []);
                await context.close();
                console.log(engine.name(), 'connected option passed');
                break;
            }
            if (process.env.CLIP_LOGIN_ONLY) {
                await checkClipSignIn(page, origin, engine);
                assert.deepEqual(errors, []);
                await context.close();
                console.log(engine.name(), 'clip login passed');
                break;
            }
            if (process.env.CLIP_GUEST_ONLY || process.env.CLIP_LIVE_ONLY) {
                await checkGuestReturn(page, origin, engine);
                assert.deepEqual(errors, []);
                await context.close();
                console.log(engine.name(), 'guest sign-in passed');
                break;
            }
            if (process.env.CLIP_ITEM_ONLY) {
                await checkTaggedReturn(page, origin, engine);
                assert.deepEqual(errors, []);
                await context.close();
                console.log(engine.name(), 'tagged item passed');
                break;
            }
            if (process.env.CLIP_EXPIRY_ONLY) {
                await checkExpiredChoices(page, origin, engine);
                assert.deepEqual(errors, []);
                await context.close();
                console.log(engine.name(), 'expired shopping choices passed');
                break;
            }
            if (process.env.CLIP_QUESTION_ONLY) {
                await checkQuestionReturn(page, origin, engine);
                assert.deepEqual(errors, []);
                await page.context().close();
                console.log(engine.name(), 'Short question return at four widths passed');
                break;
            }
            if (process.env.CLIP_COMMENT_RECOVERY_ONLY) {
                await checkCommentRecovery(page, origin, engine);
                assert.deepEqual(errors, []);
                await context.close();
                console.log(engine.name(), 'interrupted comment restored without reusing consent');
                break;
            }
            if (mode === 'save') await page.addInitScript(() => Object.defineProperty(navigator, 'connection', {value:{saveData:true}}));
            if (mode === 'blocked') await page.addInitScript(() => {
                const play = HTMLMediaElement.prototype.play;
                HTMLMediaElement.prototype.play = function () {
                    HTMLMediaElement.prototype.play = play;
                    return Promise.reject(new DOMException('Automatic play declined', 'NotAllowedError'));
                };
            });
            await page.goto(origin + '/watch');
            await page.locator('.cinema-lead [data-watch-save]').waitFor();
            const lead = page.locator('.cinema-lead video');
            if (mode === 'muted') {
                await playing(page);
                assert.equal(await lead.evaluate(v => v.muted), true);
            } else {
                if (mode === 'blocked') {
                    assert.equal(await lead.evaluate(v => v.paused), true);
                    await page.locator('.cinema-lead [data-mm-action="toggle"]').first().click();
                } else {
                    assert.equal(await lead.count(), 0);
                    assert.equal(plays, 0);
                    await page.locator('.cinema-lead [data-load-film]').click();
                }
                await playing(page);
            }
            await page.waitForFunction(() => document.querySelector('.cinema-lead [data-video-views]')?.textContent.includes('1 view'));
            assert.equal(plays, 1);
            if (mode === 'muted') {
                const channels = page.getByRole('navigation', {name:'Video channels'});
                await channels.getByRole('link', {name:'Live'}).click();
                await page.waitForURL(origin + '/watch/live');
                assert.equal(await channels.locator('[aria-current=page]').innerText(), 'Live');
                for (const width of [320, 390, 768, 1024, 1440]) {
                    await page.setViewportSize({width, height:width < 500 ? 780 : 940});
                    await page.evaluate(() => document.fonts.ready);
                    const areas = await channels.locator('a').evaluateAll(items => items.map(el => el.getBoundingClientRect().toJSON()));
                    assert.equal(areas.length, 3);
                    assert.ok(areas.every((a,i) => a.x >= 0 && a.right <= width && a.height >= 44 && (!i || a.x >= areas[i-1].right)));
                    await page.locator('.cinema-library > summary').click();
                    await page.locator('.cinema-library [data-watch-tools]').waitFor();
                    await page.locator('.cinema-library > summary').click();
                }
                await page.setViewportSize({width:390, height:740});
                await channels.getByRole('link', {name:'Watch'}).click();
                await page.waitForURL(origin + '/watch');
                for (const [source, id, selector] of [
                    ['/watch', 'watch-card-1', '.watch-open'], ['/watch', 'watch-card-2', '.cinema-frame'],
                    ['/stories', 'post-video-1', '.post-clip'], ['/stories', 'post-video-2', '.post-clip'],
                    ['/', 'home-feature-2', null],
                ]) {
                    await page.goto(origin + source);
                    const card = page.locator('#' + id);
                    await card.evaluate(async node => {
                        await document.fonts.ready;
                        node.scrollIntoView({block:'center', inline:'nearest', behavior:'instant'});
                    });
                    const before = await card.boundingBox();
                    await (selector ? card.locator(selector) : card).click();
                    const back = page.locator('[data-watch-back]');
                    await back.waitFor();
                    const label = source === '/' ? 'Back to Home' : source === '/watch' ? 'Back to Watch' : 'Back to Community';
                    await page.waitForFunction(value => document.querySelector('[data-watch-back]')?.getAttribute('aria-label') === value, label);
                    if (id.endsWith('-2')) {
                        await playing(page);
                        await page.locator('.clip-stack').press('ArrowDown');
                        await page.waitForSelector('[data-current][data-clip-id="3"]');
                    } else {
                        await page.locator('.watch-long [data-load-film]').click();
                        await playing(page);
                    }
                    await back.click();
                    await page.waitForURL(origin + source + '#' + id);
                    await page.waitForFunction(({id, before}) => {
                        const rect = document.getElementById(id)?.getBoundingClientRect();
                        return rect && Math.abs(rect.top - before.y) < 4 && Math.abs(rect.left - before.x) < 4;
                    }, {id, before});
                    if (source === '/watch') assert.equal(await lead.count(), 0);
                }
            }
            if (mode === 'muted') {
                await page.goto(origin + '/watch/1');
                const shelf = page.locator('.watch-maker-strip');
                assert.equal(await shelf.locator('a').count(), 3);
                await shelf.locator('a').first().click();
                await page.waitForURL(origin + '/watch/2?maker=field-notes');
                await playing(page);
                await page.keyboard.press('ArrowDown');
                await page.waitForSelector('[data-current][data-clip-id="3"]');
                await page.getByRole('link', {name:'Back to video', exact:true}).click();
                await page.waitForURL(origin + '/watch/1');
                await shelf.waitFor();
                await checkShortActions(page, origin);
                await checkDiscussion(page, origin);
                await checkCommentHearts(page, origin);
                await page.setViewportSize({width:390, height:740});
                await checkTaggedReturn(page, origin, engine);
                await checkGuestReturn(page, origin, engine);
                await checkClipSignIn(page, origin, engine);
            }
            assert.deepEqual(errors, []);
            await context.close();
            console.log(engine.name(), mode, 'passed');
        }
    } finally {
        await browser.close();
        server.closeAllConnections();
        server.close();
    }
}
