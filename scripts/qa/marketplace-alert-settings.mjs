// Render VideoCommentsTest with VIDEO_PREFERENCES_FIXTURES=1 and a current asset build.
import {chromium, webkit} from '@playwright/test';
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {createServer} from 'node:http';
import {basename, resolve, sep} from 'node:path';

const fixtures = 'storage/framework/testing/basket-review/';
const html = stage => readFileSync(fixtures+'alert-settings-'+stage+'.html', 'utf8');
const assets = resolve('public');
const output = process.env.ALERT_SETTINGS_OUTPUT;
const notices = '/account/notifications';
const settings = notices+'/preferences';
const market = new URL(html('settings').match(/aria-label="Manage market email and text alerts" href="([^"]+)"/)[1]).pathname;
const scoped = settings + html('inbox').match(/href="https:\/\/community-market\.test\/account\/notifications\/preferences(\?video=\d+)"/)[1];
const video = new URLSearchParams(scoped.split('?')[1]).get('video');
let muted, allOff, writes;
const server = createServer(async (request,response) => {
    if (request.method === 'POST' && request.url === notices+'/video-alerts') {
        let body = '';
        for await (const chunk of request) body += chunk;
        const fields = new URLSearchParams(body);
        writes.push(fields);
        if (fields.has('video')) muted = fields.get('enabled') === '0';
        else allOff = fields.get('enabled') === '0';
        return response.writeHead(303,{Location:fields.get('view') === 'video' ? scoped : settings}).end();
    }
    if (request.method !== 'GET') return response.writeHead(405).end();
    let stage;
    if (request.url === notices) stage = 'inbox';
    if (request.url === market) stage = 'market';
    if (request.url === scoped) {
        if (allOff) stage = muted ? 'all-off-video' : 'all-off-restored';
        else stage = muted ? 'muted' : 'single';
    }
    if (request.url === settings) {
        if (allOff) stage = muted ? 'all-off-settings' : 'all-off-overview';
        else stage = muted ? 'settings' : 'restored';
    }
    if (request.url === '/before-qa') stage = 'before';
    if (!stage) return response.writeHead(404).end();
    response.writeHead(200, {'Content-Type':'text/html; charset=utf-8','Cache-Control':'private, no-store'});
    response.end(html(stage).replaceAll('https://community-market.test',origin));
});
await new Promise(ready => server.listen(0,'127.0.0.1',ready));
const origin = 'http://127.0.0.1:'+server.address().port;

try {
    for (const engine of [chromium,webkit]) {
        const browser = await engine.launch();
        try {
            for (const width of [320,390,768,1440]) {
                const page = await browser.newPage({viewport:{width,height:844}, reducedMotion:'reduce', serviceWorkers:'block'});
                const errors = [];
                writes = [];
                muted = false;
                allOff = false;
                page.setDefaultTimeout(5500);
                page.on('pageerror',error=>errors.push(error.message));
                await page.route('**/*', route => {
                    const request = route.request();
                    const url = new URL(request.url());
                    if (url.origin !== origin) return route.abort();
                    if (request.isNavigationRequest()) return route.continue();
                    if (url.pathname === notices+'/counts') return route.fulfill({json:{total:2,chats:0,shop_chats:0}});
                    const file = resolve(assets, '.'+url.pathname);
                    if (file.startsWith(assets+sep) && statSync(file,{throwIfNoEntry:false})?.isFile()) return route.fulfill({path:file});
                    if (output && /^\/build\/assets\/marketplace-\w+\.css$/.test(url.pathname)) {
                        const baseline = resolve(fixtures,basename(url.pathname));
                        if (statSync(baseline,{throwIfNoEntry:false})?.isFile()) return route.fulfill({path:baseline});
                    }
                    return route.abort();
                });
                const capture = async stage => {
                    await page.evaluate(() => document.fonts.ready);
                    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth+1));
                    if (output && engine === chromium) await page.screenshot({path:output+'-'+stage+'-'+width+'.png',animations:'disabled'});
                };
                if (output && statSync(fixtures+'alert-settings-before.html',{throwIfNoEntry:false})) {
                    await page.goto(origin+'/before-qa');
                    await page.getByText('Video alerts · On',{exact:true}).click();
                    await capture('before');
                }
                await page.goto(origin+notices);
                const card = page.locator('.notice-discussion').filter({hasText:'I used stoneware clay.'});
                const preference = card.getByRole('link',{name:'Video alerts',exact:true});
                assert.ok((await preference.boundingBox()).height >= 44);
                await capture('notification');
                await preference.click();
                await page.waitForURL(origin+scoped);
                assert.equal(writes.length,0);
                const mute = page.getByRole('button',{name:'Mute this video',exact:true});
                assert.ok((await mute.boundingBox()).height >= 44);
                await capture('video');
                await mute.click();
                await page.getByRole('button',{name:'Unmute this video'}).waitFor();
                assert.equal(writes[0].get('enabled'),'0');
                assert.equal(writes[0].get('video'),video);
                await capture('muted');
                await page.getByRole('link',{name:'All alert settings'}).click();
                const list = page.getByRole('region',{name:'Muted videos'});
                await list.getByText('Pottery demo',{exact:true}).waitFor();
                const marketSettings = page.getByRole('link',{name:'Manage market email and text alerts'});
                await marketSettings.waitFor();
                assert.ok((await marketSettings.boundingBox()).height >= 44);
                assert.ok((await marketSettings.boundingBox()).y < (await list.boundingBox()).y);
                await capture('overview');
                await marketSettings.click();
                await page.getByRole('heading',{name:'Market alerts',exact:true}).waitFor();
                await page.getByRole('heading',{name:'Text alerts',exact:true}).waitFor();
                await page.getByRole('heading',{name:'Market Monday',exact:true}).waitFor();
                for (const name of ['Browse makers','Find markets']) {
                    assert.ok((await page.getByRole('link',{name,exact:true}).boundingBox()).height >= 44);
                }
                await capture('market');
                await page.getByRole('link',{name:'All alert settings'}).click();
                assert.equal(writes.length,1);
                await list.getByRole('button',{name:'Unmute Pottery demo'}).click();
                await list.getByText('No muted videos.',{exact:true}).waitFor();
                assert.equal(writes[1].get('enabled'),'1');
                assert.equal(writes[1].get('video'),video);
                await page.getByRole('link',{name:'Notifications',exact:true}).click();
                await card.getByText('I used stoneware clay.',{exact:true}).waitFor();
                assert.equal(writes.length,2);
                await preference.click();
                await page.getByRole('button',{name:'Mute this video',exact:true}).click();
                await page.getByRole('link',{name:'All alert settings'}).click();
                await page.getByRole('button',{name:'Turn off video alerts'}).click();
                await page.getByRole('button',{name:'Turn on video alerts'}).waitFor();
                assert.equal(writes[3].has('video'),false);
                await page.goto(origin+scoped);
                await page.getByText('This video is also muted',{exact:true}).waitFor();
                await capture('video-all-off');
                await page.getByRole('button',{name:'Unmute this video',exact:true}).click();
                await page.getByText('Removed from muted videos.',{exact:true}).waitFor();
                await page.getByText('All video alerts are off',{exact:true}).waitFor();
                assert.equal(writes[4].get('video'),video);
                assert.equal(await page.getByRole('button',{name:'Mute this video',exact:true}).count(),0);
                await capture('video-unmuted-all-off');

                await page.getByRole('link',{name:'All alert settings'}).click();
                await page.getByRole('button',{name:'Turn on video alerts'}).click();
                await page.getByRole('button',{name:'Turn off video alerts'}).waitFor();
                assert.equal(writes.length,6);
                assert.equal(writes[5].has('video'),false);
                assert.deepEqual(errors,[]);
                await page.close();
                console.log(engine.name(),width,'video alert settings, mute, and restore passed');
            }
        } finally {
            await browser.close();
        }
    }
} finally {
    server.closeAllConnections();
    server.close();
}
