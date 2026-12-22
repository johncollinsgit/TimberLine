// Build Vite and run CommunityTest with STUDIO_RECOVERY_FIXTURES=1.
import {chromium, webkit} from '@playwright/test';
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';

const origin = 'https://community-market.test';
const mine = origin + '/community/mine';
const assets = resolve('public');
const output = process.env.UNSENT_POSTS_OUTPUT;
const fixture = (role, state) => readFileSync(
    'storage/framework/testing/basket-review/studio-' + role + '-' + state + '.html', 'utf8',
);

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const role of ['maker', 'organizer']) {
            const organizer = role === 'organizer';
            const compose = fixture(role, 'start').match(/action="([^"]+)" enctype="multipart\/form-data" data-studio-post/)[1];
            const intro = organizer ? fixture(role, 'introduction') : null;
            const vendor = intro?.match(/name="vendor" value="([0-9]+)"/)?.[1];
            const start = compose + (organizer ? '?introduce=' + vendor : '');
            for (const width of [320, 390, 768, 1440]) {
                const mobile = width < 500;
                const page = await browser.newPage({viewport:{width, height:844}, hasTouch:mobile,
                    isMobile:mobile, serviceWorkers:'block', reducedMotion:'reduce'});
                page.setDefaultTimeout(5500);
                const errors = [], writes = [];
                let previous = Boolean(output) && engine === chromium;
                let submitted = false;
                let recap = false;
                page.on('pageerror', error => errors.push(error.message));
                await page.route('**/*', async route => {
                    const request = route.request(), url = new URL(request.url());
                    if (url.origin !== origin) return route.abort();
                    if (request.method() !== 'GET') {
                        writes.push([request.method(), url.pathname]);
                        return route.abort();
                    }
                    if (url.href === mine) {
                        return route.fulfill({contentType:'text/html', body:fixture(role, submitted ? 'receipt' : 'drafts')});
                    }
                    if (url.href === start || url.href === compose) {
                        const body = organizer ? (url.href === start ? intro : fixture(role, recap ? 'recap' : 'start')) : fixture(role, 'start');
                        return route.fulfill({contentType:'text/html', body});
                    }
                    if (previous && url.pathname.includes('/marketplace-story-drafts-list-')) {
                        return route.fulfill({contentType:'text/javascript', body:''});
                    }
                    const file = resolve(assets, '.'+url.pathname);
                    if (file.startsWith(assets+sep) && statSync(file, {throwIfNoEntry:false})?.isFile()) return route.fulfill({path:file});
                    return route.abort();
                });
                const capture = async name => {
                    await page.evaluate(() => document.fonts.ready);
                    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                    if (engine === chromium && output) {
                        await page.screenshot({path:output+'-'+name+'-'+role+'-'+width+'.png', animations:'disabled'});
                    }
                };
                const field = name => page.locator('[data-studio-post] [name="'+name+'"]');
                const draftBody = organizer ? 'Meet the maker behind the blue bowls.' : 'A fresh batch of pottery just left the kiln.';
                await page.goto(start);
                if (!organizer) {
                    await page.getByText('Studio journal',{exact:true}).click();
                    await field('heading').fill('Inside the kiln');
                    await field('product').selectOption({index:1});
                    await field('market').selectOption({index:1});
                    await field('photo').setInputFiles(resolve(assets,'images/marketplace/categories/ceramics.jpg'));
                    await field('alt').fill('Blue bowls');
                }
                await field('body').fill(draftBody);
                const scope = await field('draft_scope').inputValue();
                const original = await field('request_key').inputValue();
                const savedFormat = await page.evaluate(scope => JSON.parse(sessionStorage.getItem('mm:story:'+scope))?.values?.story_format, scope);
                assert.equal(savedFormat, organizer ? 'introduction' : 'journal', JSON.stringify(errors));
                await page.evaluate(({scope, organizer}) => {
                    const recent = Date.now();
                    const put = (suffix, fields) => {
                        const draft = {key:crypto.randomUUID(), time:recent, values:{body:'Local example'}, ...fields};
                        sessionStorage.setItem('mm:story:'+suffix, JSON.stringify(draft));
                    };
                    const [member] = scope.split('-');
                    put('999999-'+scope.slice(member.length + 1), {});
                    put(member + '-shop-999999', {});
                    put(member + '-event-999999', {});
                    if (organizer) {
                        const event = scope.split('-introduce-')[0];
                        put(event+'-introduce-999999', {time:recent-172800000});
                        put(event, {values:{story_format:'recap',body:'What a good Saturday.'},time:recent-60000});
                    }
                }, {scope, organizer});

                await page.goto(mine);
                await page.getByRole('heading',{name:'My posts',exact:true}).waitFor();
                if (previous) {
                    await capture('before');
                    previous = false;
                    await page.reload();
                }
                const drafts = page.locator('[data-story-drafts]');
                await drafts.getByText(organizer ? /Maker introduction/ : /Studio journal/).waitFor();
                assert.equal(await drafts.getByRole('link',{name:/Continue draft/}).count(), organizer ? 2 : 1);
                assert.equal(await drafts.getByText(draftBody).count(), 0);
                const resume = drafts.getByRole('link',{name:organizer ? /Maker introduction/ : /Studio journal/});
                assert.ok((await resume.boundingBox()).height >= 44);
                await capture('list');
                await resume.click();
                await page.waitForURL(start);
                assert.equal(await field('request_key').inputValue(), original);
                assert.equal(await field('body').inputValue(), draftBody);
                if (organizer) {
                    assert.equal(await field('vendor').inputValue(), vendor);
                    assert.equal(await field('story_format').inputValue(), 'introduction');
                } else {
                    assert.equal(await field('heading').inputValue(), 'Inside the kiln');
                    assert.match(await field('product').inputValue(), /^marketplace:/);
                    assert.match(await page.locator('[data-market-label]').innerText(), /B4/);
                    assert.ok(await field('photo_expected').inputValue() === '1');
                }
                await capture('editor');
                if (organizer) {
                    recap = true;
                    await page.goto(mine);
                    await drafts.getByRole('link',{name:/Market recap/}).click();
                    await page.waitForURL(compose);
                    assert.equal(await field('story_format').inputValue(), 'recap');
                    assert.equal(await field('body').inputValue(), 'What a good Saturday.');
                }
                submitted = true;
                const receiptKey = fixture(role, 'receipt').match(/data-posted="([a-f0-9-]+)"/)[1];
                await page.evaluate(({scope, receiptKey}) => {
                    const key = 'mm:story:'+scope;
                    const draft = JSON.parse(sessionStorage.getItem(key));
                    sessionStorage.setItem(key, JSON.stringify({...draft, key:receiptKey}));
                }, {scope, receiptKey});
                await page.goto(mine);
                await page.getByText('Pending review',{exact:true}).waitFor();
                if (organizer) {
                    await drafts.getByRole('link',{name:/Market recap/}).waitFor();
                    assert.equal(await drafts.getByRole('link',{name:/Continue draft/}).count(),1);
                } else assert.ok(await drafts.isHidden());
                assert.deepEqual(writes, []);
                assert.deepEqual(errors, []);
                await page.close();
            }
            console.log(engine.name(), role, 'verified permitted drafts, original editor, and empty-state cleanup at four widths');
        }
    } finally {
        await browser.close();
    }
}
