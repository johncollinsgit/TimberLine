// Use BASKET_PREVIEW_FIXTURES=1 with HomeStoriesTest. Browser writes stay on local fixtures.
import {chromium, webkit} from '@playwright/test';
import {readFileSync, statSync} from 'node:fs';
import {basename, resolve, sep} from 'node:path';
import assert from 'node:assert/strict';

const origin = 'https://marketsandmakers.test';
const base = origin + '/stories?feed=following';
const market = origin + '/markets/example-market';
const assets = resolve('public');
const pageHtml = name => readFileSync('storage/framework/testing/basket-review/start-' + name + '.html','utf8');
const marketHtml = name => readFileSync('storage/framework/testing/basket-review/follow-market-' + name + '.html','utf8');
const nextTimeline = JSON.parse(readFileSync('storage/framework/testing/basket-review/start-timeline-next.json','utf8'));
for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        const page = await browser.newPage({hasTouch:true, serviceWorkers:'block', reducedMotion:'reduce'});
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        page.setDefaultTimeout(5000);
        let requests, choices, signedIn, marketMode, marketFollow, timelineMode, pickerMarket, pickerRequests, townSaved, withdrawn, localMode, localSaved, localFollowed;
        const localShop = new URL(pageHtml('local-after').match(/data-new-nearby>\s*<a href="([^"]+)"/)[1]);
        await page.route('**/*', async route => {
            const request = route.request();
            const url = new URL(request.url());
            if (url.origin !== origin) return route.abort();
            if (request.method() === 'POST' && /^\/makers\/(example-clay|handwoven)\/follow$/.test(url.pathname)) {
                const fields = await new Response(request.postDataBuffer(), {
                    headers:{'content-type':request.headers()['content-type']},
                }).formData();
                assert.deepEqual([...fields.keys()].sort(), ['_token','feed','following']);
                assert.equal(fields.get('feed'), 'following');
                const selected = fields.get('following') === '1';
                requests.push([url.pathname, selected]);
                if (selected) choices.add(url.pathname);
                else choices.delete(url.pathname);
                if (requests.length === 1) return route.abort(); // Lost confirmation after the save.
                return route.fulfill({json:{selected}});
            }
            const render = name => route.fulfill({contentType:'text/html; charset=utf-8', body:pageHtml(name)});
            const renderMarket = name => route.fulfill({contentType:'text/html; charset=utf-8', body:marketHtml(name)});
            if (localMode) {
                if (request.method() === 'POST' && url.pathname === '/stories/town') {
                    const fields = new URLSearchParams(request.postData());
                    assert.deepEqual([...fields.keys()].sort(), ['_token','action','town']);
                    assert.equal(fields.get('action'),'save');
                    assert.equal(fields.get('town'),'gReEnViLLe');
                    localSaved = true;
                    return route.fulfill({contentType:'text/html',body:'<script>location.replace("/stories?feed=following&find=1#local-town")</script>'});
                }
                if (request.method() === 'POST' && url.pathname === localShop.pathname+'/follow') {
                    const fields = await new Response(request.postDataBuffer(), {
                        headers:{'content-type':request.headers()['content-type']},
                    }).formData();
                    assert.deepEqual([...fields.keys()].sort(), ['_token','feed','following']);
                    assert.equal(fields.get('feed'),'following');
                    localFollowed = fields.get('following') === '1';
                    return route.fulfill({json:{selected:localFollowed}});
                }
                if (url.pathname === '/stories') {
                    const finder = url.searchParams.get('find') === '1';
                    return render('local-'+(finder ? (localSaved ? 'finder' : 'setup') : (localSaved ? 'after' : 'before')));
                }
                if (url.href === localShop.href) return render('local-profile');
            }
            if (request.method() === 'POST' && url.pathname === '/stories/town') {
                const form = new URLSearchParams(request.postData());
                assert.equal(form.get('town'), 'Greenville, SC');
                townSaved = true;
                return route.fulfill({contentType:'text/html',body:'<script>location.replace("/stories?feed=following&find=1#feed")</script>'});
            }
            if (request.method() === 'POST' && /^\/markets\/venues\/market-\d+\/follow$/.test(url.pathname)) {
                if (request.headers().accept === 'application/json') {
                    const fields = await new Response(request.postDataBuffer(), {
                        headers:{'content-type':request.headers()['content-type']},
                    }).formData();
                    assert.equal(fields.get('feed'), 'following');
                    assert.equal(fields.get('date'), url.pathname.match(/market-(\d+)/)[1]);
                    pickerMarket = fields.get('following') === '1';
                    pickerRequests.push([...fields]);
                    if (pickerRequests.length === 1) return route.abort();
                    return route.fulfill({json:{selected:pickerMarket}});
                }
                const fields = new URLSearchParams(request.postData());
                assert.equal(fields.get('following'), marketFollow ? '0' : '1');
                marketFollow = !marketFollow;
                return renderMarket(marketFollow ? 'selected' : 'guide');
            }
            if (url.pathname === '/account' && url.search === '?role=customer&return_to=following') return render('login');
            if (url.pathname === '/account/password' && request.method() === 'POST') {
                const form = new URLSearchParams(request.postData());
                assert.equal(form.get('return_to'), 'following');
                assert.equal(form.get('role'), 'customer');
                assert.equal(form.has('follow'), false);
                signedIn = true;
                // A browser follows an intercepted 303 outside Playwright's routes. Keep the next request on fixtures.
                return route.fulfill({contentType:'text/html',body:'<script>location.replace("/stories?feed=following")</script>'});
            }
            if (request.method() !== 'GET') return route.abort();
            if (url.pathname === '/start-market-before') return render('market-before');
            if (timelineMode && url.pathname === '/stories') {
                if (url.searchParams.has('after') && request.headers().accept === 'application/json') return route.fulfill({json:nextTimeline});
                const stage = url.searchParams.has('after') ? (withdrawn ? 'without-post' : 'stable') : url.searchParams.has('posts') ? 'offset' : 'first';
                const body = pageHtml('timeline-' + stage).replace('<head>',
                    '<head><script>Object.defineProperty(navigator,"connection",{value:{saveData:true}})</script>');
                return route.fulfill({contentType:'text/html; charset=utf-8',body});
            }
            if (timelineMode && /^\/community\/posts\/\d+$/.test(url.pathname)) {
                if (withdrawn) {
                    return route.fulfill({status:404, contentType:'text/html; charset=utf-8', body:pageHtml('timeline-unavailable')});
                }
                return render(url.searchParams.has('after') ? 'timeline-discussion' : 'timeline-discussion-before');
            }
            if (marketMode && url.href === market) return renderMarket(marketFollow ? 'selected' : 'guide');
            if (marketMode && /^\/community\/posts\/\d+$/.test(url.pathname)) return renderMarket('discussion');
            if (url.pathname === '/stories' && url.searchParams.get('feed') === 'following') {
                if (!signedIn) return render('guest');
                if (marketMode) return renderMarket(marketFollow ? 'stream' : 'unfollowed');
                const near = url.searchParams.get('near');
                const find = url.searchParams.get('find') === '1';
                if (pickerMarket) return render(find ? 'market-selected' : 'market-only');
                if (townSaved && !near) return render('market-after-town');
                const name = near === 'Easley' ? 'easley' : near === 'River' && find ? 'existing' :
                    choices.size === 2 ? (find ? 'more' : 'two') : choices.size ? 'stream' : 'following';
                return render(name);
            }
            const path = resolve(assets, '.' + decodeURIComponent(url.pathname));
            if (path.startsWith(assets + sep) && statSync(path,{throwIfNoEntry:false})?.isFile()) return route.fulfill({path});
            if (process.env.FOLLOW_OUTPUT && /^\/build\/assets\/marketplace-\w+\.css$/.test(url.pathname)) {
                const baseline = resolve('storage/framework/testing/basket-review', basename(url.pathname));
                if (statSync(baseline,{throwIfNoEntry:false})?.isFile()) return route.fulfill({path:baseline});
            }
            return route.abort();
        });
        for (const width of [320,390,768,1440]) {
            signedIn = false;
            marketMode = false;
            timelineMode = false;
            townSaved = false;
            withdrawn = false;
            localMode = localSaved = localFollowed = false;
            marketFollow = false;
            pickerMarket = false;
            pickerRequests = [];
            requests = [];
            choices = new Set();
            await page.setViewportSize({width, height:844});
            const check = async stage => {
                await page.evaluate(() => document.fonts.ready);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                assert.ok(await page.locator('.following-welcome a, .start-maker button, .start-next a:visible, .following-tools a, .following-local a, .following-local button').evaluateAll(nodes =>
                    nodes.every(node => node.offsetHeight >= 44 && node.getBoundingClientRect().right <= innerWidth + 1)));
                if (engine === chromium && process.env.FOLLOW_OUTPUT) {
                    await page.screenshot({path:process.env.FOLLOW_OUTPUT+'-'+stage+'-'+width+'.png', animations:'disabled'});
                }
            };
            await page.goto(base);
            await check('guest');
            await page.locator('.following-welcome').getByRole('link',{name:'Sign in'}).tap();
            await page.locator('input[type=password]').waitFor();
            await check('login');
            await page.locator('input[type=email]').fill('neighbor@example.test');
            await page.locator('input[type=password]').fill('local-fixture-only');
            await page.getByRole('button',{name:'Sign in', exact:true}).tap();
            await page.waitForURL(base);
            await page.locator('[data-first-follow]').waitFor();
            assert.equal(requests.length,0);
            const see = page.getByRole('link',{name:'See posts', exact:true});
            const field = page.getByRole('searchbox',{name:'City, maker or market name'});
            const search = async term => {
                await field.fill(term);
                await page.locator('.start-search button').tap();
                await page.waitForURL(url => url.searchParams.get('near') === term && url.searchParams.get('find') === '1');
            };
            await search('Easley');
            await page.getByText('Ember & Wick',{exact:true}).waitFor();
            await page.locator('[data-clear]').tap();
            const maker = page.getByRole('button',{name:'Follow Example Clay Studio',exact:true});
            const river = page.getByRole('button',{name:'Follow River Loom',exact:true});
            await maker.waitFor();
            assert.ok(await see.isHidden());
            const where = page.url();
            await check('start');
            await maker.tap();
            await page.getByText(/Couldn’t confirm/).waitFor();
            assert.ok(await see.isHidden());
            await maker.tap();
            await see.waitFor();
            assert.deepEqual(requests[0],requests[1]);
            assert.equal(await maker.getAttribute('aria-pressed'),'true');
            await maker.tap();
            await see.waitFor({state:'hidden'});
            await maker.tap();
            await see.waitFor();
            await river.tap();
            await page.waitForFunction(() => document.querySelectorAll('.start-maker [aria-pressed=true]').length === 2);
            const contrasts = await page.locator('.start-maker [aria-pressed=true]').evaluateAll(nodes => nodes.map(node => {
                const style = getComputedStyle(node);
                return [style.color,style.backgroundColor];
            }));
            for (const [ink, paper] of contrasts) {
                const light = color => color.match(/\d+/g).slice(0,3).map(x => Number(x)/255)
                    .map(x => x <= .04045 ? x/12.92 : ((x+.055)/1.055)**2.4)
                    .reduce((sum, v, i) => sum + v*[.2126,.7152,.0722][i],0);
                assert.ok((light(paper)+.05)/(light(ink)+.05) >= 4.5, ink+' on '+paper);
            }
            assert.equal(page.url(),where);
            assert.equal(choices.size,2);
            await check('selected');
            await see.tap();
            await page.waitForURL(base);
            await page.getByText('New mugs',{exact:true}).first().waitFor();
            await check('feed');
            await page.locator('.following-tools a').tap();
            await page.getByText('Meadow Stems',{exact:true}).waitFor();
            await search('River');
            await page.locator('.start-added').waitFor();
            assert.equal(await page.locator('.start-maker button').count(),0);
            await check('existing');
            await see.tap();
            await page.waitForURL(base);
            assert.equal(requests.length,5);

            marketMode = true;
            await page.goto(market);
            const marketForm = page.locator('.venue-follow:visible').first();
            await marketForm.getByRole('button',{name:'Follow Example Saturday Market',exact:true}).tap();
            const updates = marketForm.getByRole('link',{name:'See updates',exact:true});
            await updates.waitFor();
            assert.ok((await updates.boundingBox()).height >= 44);
            await check('market-guide');
            await updates.tap();
            await page.waitForURL(base);
            const stories = page.locator('#feed .community-entry');
            const storiesText = await stories.allTextContents();
            assert.match(storiesText[0], /Fresh from the kiln/);
            assert.match(storiesText[1], /Meet the neighbors/);
            await check('market-feed');
            const comments = stories.nth(1).getByRole('link',{name:'Comments',exact:true});
            const destination = await comments.getAttribute('href');
            await comments.tap();
            await page.waitForURL(destination);
            await page.getByText('Meet the neighbors behind your favorite local shops.',{exact:true}).waitFor();

            await page.goto(market);
            await marketForm.getByRole('button',{name:'Unfollow Example Saturday Market',exact:true}).tap();
            await updates.waitFor({state:'hidden'});
            await page.goto(base);
            await page.getByText(/Fresh from the kiln/).first().waitFor();
            assert.equal(await page.getByText(/Meet the neighbors/).count(),0);

            timelineMode = true;
            await page.goto(base + '&posts=2#feed');
            await page.getByText('Timeline story 9.',{exact:true}).scrollIntoViewIfNeeded();
            assert.equal(await page.getByText('Timeline story 10.',{exact:true}).count(),0);
            await check('timeline-offset');
            await page.goto(base);
            const load = page.getByRole('link',{name:'Load more',exact:true});
            const continuation = new URL(await load.getAttribute('href'));
            assert.ok(continuation.searchParams.has('after'));
            await load.tap();
            const post = page.locator('#feed .community-entry').filter({hasText:'Timeline story 10.'});
            await post.waitFor();
            assert.equal(await post.getAttribute('data-feed-cursor'), continuation.searchParams.get('after'));
            assert.equal(await page.getByText('Timeline story 11.',{exact:true}).count(),1);
            assert.equal(await page.getByText('A new post arrived.',{exact:true}).count(),0);
            await check('timeline-stable');
            const showComments = post.getByRole('link', {name:'Comments', exact:true});
            const thread = new URL(await showComments.getAttribute('href'));
            const anchor = '#' + await post.getAttribute('id');
            assert.equal(thread.searchParams.get('after'), continuation.searchParams.get('after'));
            if (process.env.FOLLOW_OUTPUT && engine === chromium) {
                await page.goto(thread.origin + thread.pathname);
                await check('thread-before');
                await page.goto(continuation.href);
                await post.waitFor();
            }
            await showComments.tap();
            await page.waitForURL(thread.href);
            const returnLink = page.getByRole('link', {name:'Back to Following', exact:true});
            const backUrl = new URL(await returnLink.getAttribute('href'));
            assert.equal(backUrl.searchParams.get('after'), continuation.searchParams.get('after'));
            assert.equal(backUrl.hash, anchor);
            const returnBounds = await returnLink.boundingBox();
            assert.ok(await page.evaluate(() => scrollY > 60));
            assert.ok(returnBounds.height >= 44 && returnBounds.y >= 0 && returnBounds.y < 20);
            await page.evaluate(() => window.scrollTo({top:0, behavior:'instant'}));
            await check('thread-return');
            await returnLink.tap();
            await page.waitForURL(backUrl.href);
            await post.waitFor();
            await showComments.tap();
            await page.waitForURL(thread.href);
            await page.goBack();
            await page.waitForURL(url=>url.searchParams.get('after') === continuation.searchParams.get('after') && url.hash.startsWith('#'));
            await page.reload();
            await post.waitFor();

            withdrawn = true;
            assert.equal((await page.goto(thread.href)).status(),404);
            await page.getByRole('heading', {name:'This discussion is unavailable'}).waitFor();
            assert.equal(await page.getByText('Timeline story 10.', {exact:true}).count(),0);
            const recover = page.getByRole('link', {name:'Back to Following', exact:true});
            assert.ok((await recover.boundingBox()).height >= 44);
            await check('thread-unavailable');
            await recover.tap();
            await page.waitForURL(continuation.href);
            await page.getByText('Timeline story 9.', {exact:true}).waitFor();
            assert.equal(await post.count(),0);
            withdrawn = false;

            timelineMode = false;
            marketMode = false;
            choices.clear();
            await page.goto(origin+'/start-market-before');
            const town = page.locator('.start-town');
            await town.getByText('Choose town',{exact:true}).tap();
            await town.getByRole('textbox',{name:'Town',exact:true}).fill('Greenville, SC');
            await check('local-market-before');
            await town.getByRole('button',{name:'Save town'}).tap();
            await page.waitForURL(base+'&find=1#feed');
            const pickerUrl = page.url();
            const marketCard = page.locator('.start-market');
            await marketCard.getByRole('link',{name:/Example Saturday Market/}).waitFor();
            await marketCard.scrollIntoViewIfNeeded();
            await check('local-market-picker');
            const followMarket = marketCard.getByRole('button',{name:'Follow Example Saturday Market',exact:true});
            await followMarket.tap();
            await marketCard.getByText('Couldn’t confirm. Try again.').waitFor();
            await followMarket.tap();
            await marketCard.getByRole('button',{name:'Unfollow Example Saturday Market',exact:true}).waitFor();
            assert.deepEqual(pickerRequests[0],pickerRequests[1]);
            assert.equal(page.url(),pickerUrl);
            await see.tap();
            await page.getByText('Meet the neighbors behind your favorite local shops.',{exact:true}).waitFor();
            assert.equal(await page.getByText(/Fresh from the kiln/).count(),0);
            await check('local-market-feed');
            await page.locator('.following-tools a').tap();
            await marketCard.getByRole('button',{name:'Unfollow Example Saturday Market',exact:true}).tap();
            await followMarket.waitFor();
            assert.equal(pickerRequests.at(-1).find(([name]) => name === 'following')[1],'0');
            await page.goto(base);
            assert.equal(await page.getByText(/Meet the neighbors/).count(),0);
            assert.deepEqual(errors,[]);
            timelineMode = marketMode = false;
            localMode = true;
            await page.goto(base);
            const nearby = page.locator('[data-new-nearby]');
            assert.equal(await nearby.count(),0);
            await check('local-before');
            const postsBefore = await stories.allTextContents();
            await page.getByRole('link',{name:'Find makers & markets',exact:true}).tap();
            await page.getByText('Choose town',{exact:true}).tap();
            await page.getByRole('textbox',{name:'Town',exact:true}).fill('gReEnViLLe');
            await page.getByRole('button',{name:'Save town',exact:true}).tap();
            await page.getByText('Change town',{exact:true}).waitFor();
            await page.getByRole('link',{name:'See posts',exact:true}).tap();
            await page.waitForURL(base);
            await nearby.waitFor();
            assert.deepEqual(await stories.allTextContents(),postsBefore);
            assert.equal(await page.getByText('gReEnViLLe',{exact:true}).count(),0);
            assert.equal(await nearby.locator('img').evaluate(img=>img.decode().then(()=>img.naturalWidth>0)),true);
            await check('local-after');
            await nearby.getByRole('link').tap();
            await page.waitForURL(localShop.href);
            await page.goBack();
            await nearby.waitFor();
            const followNearby = nearby.getByRole('button',{name:/^Follow /});
            await followNearby.tap();
            const followingNearby = nearby.getByRole('button',{name:/^Following /});
            await followingNearby.waitFor();
            assert.equal(await followingNearby.getAttribute('aria-pressed'),'true');
            assert.equal(page.url(),base);
            assert.equal(localFollowed,true);
            assert.deepEqual(await stories.allTextContents(),postsBefore);
            await check('local-followed');
            assert.deepEqual(errors,[]);
            console.log(engine.name(),width,'follows, chronological updates, stable continuation, discussion return and local discovery passed');
        }
    } finally {
        await browser.close();
    }
}
