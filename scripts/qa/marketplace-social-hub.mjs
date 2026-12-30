// Build Vite and run SocialNetworkTest with SOCIAL_HUB_FIXTURES=1 before running this file.
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';
import {chromium, expect, webkit} from '@playwright/test';

const root = resolve('public');
const origin = 'https://circle.test';
const hub = origin+'/community/network';
const fixture = name => readFileSync('storage/framework/testing/basket-review/social-hub-'+name+'.html','utf8');
const pages = Object.fromEntries(
    ['guest','initial','invite','member','accepted','updated','top-eight'].map(name => [name,fixture(name)]),
);

for (const [engine,width] of [[webkit,320],[webkit,390],[chromium,1440]]) {
    const browser = await engine.launch();
    try {
        const page = await browser.newPage({viewport:{width,height:width < 600 ? 844 : 960}, hasTouch:width < 600,
            reducedMotion:'reduce', serviceWorkers:'block'});
        const errors = [];
        let accepted = false;
        let invitePath;
        let memberPath;
        page.on('pageerror', error => errors.push(error.message));
        await page.route('**/*', route => {
            const request = route.request();
            const url = new URL(request.url());
            if (url.origin !== origin) return route.abort();
            if (request.method() === 'POST' && url.pathname === invitePath+'/members') {
                accepted = true;
                return route.fulfill({contentType:'text/html',body:pages.accepted});
            }
            if (request.method() !== 'GET') return route.abort();
            if (url.href === hub+'?guest') return route.fulfill({contentType:'text/html',body:pages.guest});
            if (url.href === hub) return route.fulfill({contentType:'text/html',body:accepted ? pages.updated : pages.initial});
            if (url.pathname === invitePath || url.pathname === memberPath || url.pathname === '/account/favorites') {
                const name = url.pathname === invitePath ? 'invite' : url.pathname === memberPath ? 'member' : 'top-eight';
                return route.fulfill({contentType:'text/html',body:pages[name]});
            }
            const file = resolve(root,'.'+decodeURIComponent(url.pathname));
            if (file.startsWith(root+sep) && statSync(file,{throwIfNoEntry:false})?.isFile()) return route.fulfill({path:file});
            return route.abort();
        });
        const shot = async name => {
            await page.evaluate(() => document.fonts.ready);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth+1));
            if (process.env.SOCIAL_HUB_CAPTURE) {
                await page.screenshot({path:process.env.SOCIAL_HUB_CAPTURE+'-'+name+'-'+width+'.png',animations:'disabled'});
            }
        };
        await page.goto(hub+'?guest');
        const join = page.getByRole('link',{name:'Join the community',exact:true});
        await expect(join).toHaveText('Join free');
        await expect(join).toHaveAttribute('href', /\/join\/shopper$/);
        await expect(join).toHaveCSS('color','rgb(255, 255, 255)');
        await expect(join).toHaveCSS('background-color','rgb(20, 59, 48)');
        assert.ok((await join.boundingBox()).height >= 44);
        await expect(page.getByRole('link',{name:'Explore market updates'})).toBeVisible();
        await shot('guest');
        await page.goto(hub);
        const nav = page.getByRole('navigation',{name:'Community pages'});
        await expect(nav.getByRole('link',{name:/Friends/})).toHaveAttribute('aria-current','page');
        const safety = page.locator('.friend-controls details');
        const block = safety.getByRole('button',{name:'Block profile',exact:true});
        await expect(block).toBeHidden();
        await safety.locator('summary').click();
        await expect(block).toBeVisible();
        await safety.locator('summary').click();
        await shot('friends');
        await nav.getByRole('link',{name:/Circles/}).click();
        await shot('circles');
        const tabs = await nav.getByRole('link').evaluateAll(links => links.map(link => link.getBoundingClientRect().toJSON()));
        assert.ok(tabs.every(tab => Math.abs(tab.width-tabs[0].width)<1 && tab.height>=44));
        const mine = page.getByRole('region',{name:'Your circles'});
        const invite = mine.getByRole('link',{name:/Kiln Club.*Review invite/});
        const member = mine.getByRole('link',{name:/Sunday Pottery.*Open discussion/});
        await expect(mine.getByRole('link',{name:/Glaze Notes.*View request/})).toBeVisible();
        await expect(mine.getByText('Made in the Foothills')).toHaveCount(0);

        invitePath = new URL(await invite.getAttribute('href')).pathname;
        memberPath = new URL(await member.getAttribute('href')).pathname;
        await member.click();
        await page.waitForURL(url => url.pathname === memberPath && url.hash === '#discussion');
        await expect(page.getByRole('heading',{name:'Circle discussion'})).toBeVisible();
        await page.goBack();
        await invite.click();
        const posted = page.waitForRequest(request => request.method() === 'POST' && request.isNavigationRequest());
        await page.locator('form.circle-membership').filter({hasText:'Jess Harper'}).getByRole('button',{name:'Accept invitation',exact:true}).click();
        assert.match((await posted).postData(), /(?:^|&)action=accept(?:&|$)/);
        await expect(page.getByText('Member · Jess Harper',{exact:true})).toBeVisible();
        await page.goto(hub+'#circles');
        await expect(mine.getByRole('link',{name:/Kiln Club.*Open discussion/})).toBeVisible();
        await expect(mine.getByRole('link',{name:/Review invite/})).toHaveCount(0);

        await nav.getByRole('link',{name:'Top 8'}).click();
        await page.waitForURL(url => url.searchParams.get('view')==='makers' && url.hash==='#favorite-makers');
        await expect(page.getByRole('heading',{name:'Your Top 8 makers'})).toBeVisible();
        await expect(page.getByRole('button',{name:/Create share link/})).toBeVisible();
        assert.deepEqual(errors,[]);
        console.log(engine.name(),width,'circle membership, invitations, friends and private Top 8 passed');
    } finally {
        await browser.close();
    }
}
