// First export isolated HTML with NIGHT_WATCH_GROWTH_EXPORT=1 and the NightWatchNetwork feature test.
import { chromium, webkit } from 'playwright';
import assert from 'node:assert/strict';
import { readFileSync, mkdirSync } from 'node:fs';
import path from 'node:path';
import { createServer } from 'node:http';

const out = process.argv[2] || 'storage/framework/night-watch-captures';
mkdirSync(out, {recursive:true});
const html = readFileSync('storage/framework/night-watch-growth.html', 'utf8');
const source = html.match(/<script [^>]*id="watch-data"[^>]*>(.*?)<\/script>/s)[1];

for (const [name,engine,width,height] of [['desktop',chromium,1440,930],['phone',webkit,390,844]]) {
    const browser = await engine.launch();
    try {
        const page = await browser.newPage({viewport:{width,height},hasTouch:name==='phone',isMobile:name==='phone'});
        page.setDefaultTimeout(5000);
        const errors = [];
        const data = JSON.parse(source);
        const taps = [];
        let expired = false;
        page.on('pageerror',error => { errors.push(error.message); console.error(error); });
        await page.route('**/*',async route => {
            const request = route.request();
            const url = new URL(request.url());
            if (url.pathname === '/dashboard') return route.fulfill({contentType:'text/html',body:html});
            if (url.pathname.startsWith('/images/marketplace/')) return route.fulfill({path:path.join('public',url.pathname)});
            if (url.pathname.endsWith('/activity')) {
                if (expired) return route.fulfill({status:403,body:''});
                const days = Number(url.searchParams.get('days'));
                const copy = structuredClone(data);
                copy.days = days;
                copy.series = copy.series.slice(-days);
                copy.from = copy.series[0].date;
                copy.growth.network.nodes[0].events[data.to] = {'Orders':30};
                return route.fulfill({json:copy});
            }
            return route.abort();
        });
        const q = s => page.locator(s);
        const click = s => name==='phone' ? q(s).first().tap() : q(s).first().click();
        const shot = view => page.screenshot({path:path.join(out,name+'-'+view+'.jpg'),quality:88,fullPage:true});
        async function fit() {
            const issues = await page.evaluate(() => [...document.querySelectorAll('.chrome,.nw-bar,.nw-card,.nw-summaries,.nw-title,.nw-replay,.nw-caption,.nw-columns,.nw-line,.nw-stat,#nw-growth,.nw-side,.nw-key,.nw-controls,.nw-switch,body')]
                .filter(n=>n.clientWidth && n.scrollWidth>n.clientWidth+2)
                .map(n=>[n.id||n.className,n.clientWidth,n.scrollWidth]));
            assert.deepEqual(issues,[]);
        }
        await page.goto('https://owner.test/dashboard');
        await q('#nw-overview .nw-stat').first().waitFor();
        await shot('overview');
        await click('#nw-overview [data-stat=visits]');
        assert(page.url().endsWith('#growth/traffic'));
        await fit();
        await click('#nw-traffic [data-stat=views]');
        await click('#nw-ranking button');
        assert.match(await q('#nw-trend h3').textContent(),/Page views · /);
        await click('#nw-traffic [data-stat=clicks]');
        await shot('traffic');
        await click('#nw-trend input');
        await q('#nw-trend .nw-line:has-text("All days")').waitFor();
        await click('#nw-traffic [data-stat=orders]');
        await click('#nw-ranking button');
        await q('.nw-point[aria-pressed=true]').waitFor();
        assert.equal(await q('.nw-point').count(),data.growth.network.nodes.length);
        await shot('network');
        await fit();
        await click('#nw-pending');
        assert.equal(await q('.nw-point').count(),data.growth.network.nodes.filter(n=>n.status==='pending').length);
        assert.equal(await q('#nw-selection a').first().textContent(),'Review shop');
        await click('[data-kind=market]');
        assert.equal(await q('.nw-point.nw-maker').count(),0);
        await click('[data-kind=all]');
        await click('#nw-plus');
        assert.equal(await q('#nw-fit').textContent(),'150%');
        await click('#nw-fit');
        await q('#nw-search').fill('Copper Fern');
        assert.equal(await q('.nw-point').count(),1);
        await q('#nw-search').fill('');
        await click('.nw-point.nw-market');
        await click('#nw-selection summary');
        assert((await q('#nw-selection details[open] a').count())>0);
        await click('#nw-refresh');
        await q('.nw-point.nw-new').first().waitFor({state:'attached'});
        await page.emulateMedia({reducedMotion:'reduce'});
        assert.equal(await q('.nw-point.nw-new i').first().evaluate(node =>getComputedStyle(node).animationName),'none');
        await click('#nw-play');
        assert.equal(await q('#nw-play').textContent(),'Pause');
        await click('#nw-now');
        assert.equal(await q('#nw-play').textContent(),'Replay');
        await click('[data-days="7"]');
        await q('#nw-day[max="7"]').waitFor();
        await click('[data-days="1"]');
        await q('#nw-day[max="1"]').waitFor();
        assert(await q('#nw-play').isDisabled());
        await click('[data-days="30"]');
        await q('#nw-day[max="30"]').waitFor();
        await click('[data-panel=makers]');
        for (const metric of ['abandoned','product','sale','plus']) {
            await click('#nw-milestones [data-stat='+metric+']');
            assert.equal(await q('#nw-detail h3').textContent(),await q('#nw-milestones [data-stat='+metric+'] span').textContent());
        }
        await fit();
        await shot('journey');
        await click('#nw-milestones [data-stat=sale]');
        await click('#nw-detail .nw-list button');
        assert.equal(await q('#nw-selection h3').textContent(),'Copper Fern');
        for (const w of name==='phone'?[320,360,430]:[768,900,1024,1280]) {
            await page.setViewportSize({width:w,height});
            for (const tab of ['network','traffic','makers']) {
                await click('[data-panel='+tab+']');
                await fit();
            }
        }
        expired = true;
        await click('#nw-refresh');
        await q('text=Access expired. Sign in again.').waitFor();
        assert.equal(await q('#nw-growth').count(),0);
        // Use a loopback server so we test real browser Origin and Referer headers.
        const local = createServer((req,res) => {
            if (req.url === '/tap') {
                let body = '';
                req.on('data', chunk => {body += chunk;});
                req.on('end', () => {taps.push({origin:req.headers.origin,referrer:req.headers.referer,body:JSON.parse(body)});res.writeHead(204);res.end();});
            } else if (req.url === '/test.js') {
                res.setHeader('Content-Type','text/javascript');
                res.end(readFileSync('public/images/marketplace/night/engagement.js'));
            } else {
                res.setHeader('Content-Type','text/html');
                res.end('<meta name="viewport" content="width=device-width"><script src="/test.js" data-engagement="/tap"></script><button>Private content</button><a style="display:block;padding:20px" href="/join/maker" onclick="return false">Join</a>');
            }
        });
        try {
            await new Promise(resolve=>local.listen(0,'127.0.0.1',resolve));
            const origin = 'http://127.0.0.1:'+local.address().port;
            const controls = await browser.newPage();
            await controls.goto(origin+'/controls?private=ignored');
            await controls.evaluate(()=>document.querySelector('button').click());
            await controls.locator('button').click();
            await controls.locator('a').click();
            await controls.waitForLoadState('networkidle');
            assert.deepEqual(taps.map(t=>t.body.kind).sort(),['button','join']);
            for (const tap of taps) {
                assert.equal(tap.origin,origin);
                assert(!tap.referrer || tap.referrer === origin+'/');
                assert.deepEqual(Object.keys(tap.body).sort(),['event','kind']);
            }
        } finally { local.close(); }
        assert.deepEqual(errors,[]);
        console.log(name,'passed');
    } finally {
        await browser.close();
    }
}
