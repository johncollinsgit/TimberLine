import assert from 'node:assert/strict';
import {execFile, spawn} from 'node:child_process';
import {mkdtemp, mkdir, rm, writeFile} from 'node:fs/promises';
import {createServer} from 'node:net';
import {tmpdir} from 'node:os';
import {join, resolve} from 'node:path';
import {promisify} from 'node:util';
import {chromium, webkit} from 'playwright';

const exec = promisify(execFile);
const temporary = await mkdtemp(join(tmpdir(), 'workspace-layout-'));
const database = join(temporary, 'workspace-layout-test.sqlite');
await writeFile(database, '');
const portProbe = createServer();
await new Promise(done => portProbe.listen(0, '127.0.0.1', done));
const port = portProbe.address().port;
await new Promise(done => portProbe.close(done));
const origin = 'http://127.0.0.1:' + port;
const evidence = resolve(process.env.LAYOUT_EVIDENCE || 'test-results/workspace-layout');
await mkdir(evidence, {recursive:true});
const env = {...process.env, APP_ENV:'testing', APP_DEBUG:'false', APP_URL:origin,
    APP_KEY:'base64:MTIzNDU2Nzg5MDEyMzQ1Njc4OTAxMjM0NTY3ODkwMTI=',
    DB_CONNECTION:'sqlite', DB_DATABASE:database, DB_URL:'', DATABASE_URL:'',
    APP_CONFIG_CACHE:join(temporary,'config.php'), CACHE_STORE:'array', SESSION_DRIVER:'database',
    SESSION_SECURE_COOKIE:'false', SESSION_DOMAIN:'', MAIL_MAILER:'array', QUEUE_CONNECTION:'sync',
    TENANCY_LANDLORD_HOSTS:'localhost', TENANCY_LANDLORD_PRIMARY_HOST:'localhost',
    TENANT_PAYMENT_SETUP_ENABLED:'true', TENANT_PAYMENT_SETUP_TENANTS:'maple-layout-fixture',
    TENANCY_LANDLORD_OPERATOR_EMAILS:'operator@layout.invalid',
    BCRYPT_ROUNDS:'4', LOG_CHANNEL:'null'};

async function signIn(context, email, baseUrl = origin) {
    const login = await context.request.get(baseUrl+'/login');
    const csrf = (await login.text()).match(/<meta name="csrf-token" content="([^"]+)"/)?.[1];
    assert.ok(csrf);
    const signedIn = await context.request.post(baseUrl+'/login',{form:{email, password:'password', _token:csrf}, headers:{Accept:'application/json'}});
    assert.ok(signedIn.ok(), 'Local owner can sign in');
}

async function checkChannelRange(page, engine) {
    await page.goto(origin+'/dashboard?tenant=maple-layout-fixture&range=30d');
    const skip = page.getByRole('button', {name: 'Skip for now', exact: true});
    if (await skip.isVisible()) await skip.click();
    const panel = page.getByRole('region', {name: 'Channel performance'});
    const details = page.locator('.eb-dashboard-sales-details:not([open]) > summary');
    if (await details.isVisible()) await details.click();
    await panel.waitFor();
    const range = panel.getByRole('combobox', {name: 'Time window'});
    await range.selectOption('30d');
    for (const width of [320, 641, 1024, 1440]) {
        await page.setViewportSize({width, height: 900});
        for (const collapsed of (width < 1024 ? [false] : [false, true])) {
            const rail = page.locator('#app-sidebar');
            if (width >= 1024 && await rail.evaluate(el => el.hasAttribute('data-flux-sidebar-collapsed-desktop')) !== collapsed) {
                await page.locator('#mf-sidebar-collapse-toggle').click();
            }
            const bounds = await range.evaluate(select => {
                const rect = select.getBoundingClientRect();
                const cell = select.closest('.eb-channel-pulse__context').getBoundingClientRect();
                const metric = select.closest('.eb-channel-pulse').querySelector('.eb-channel-pulse__metric').getBoundingClientRect();
                const style = getComputedStyle(select);
                const text = document.createElement('canvas').getContext('2d');
                text.font = [style.fontWeight, style.fontSize, style.fontFamily].join(' ');
                const available = rect.width - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight)
                    - parseFloat(style.borderLeftWidth) - parseFloat(style.borderRightWidth);
                return {
                    inside: rect.left >= cell.left - 1 && rect.right <= cell.right + 1,
                    clearOfMetric: rect.bottom <= metric.top + 1 || rect.right <= metric.left + 1,
                    fitsTextAndArrow: text.measureText(select.selectedOptions[0].text).width <= available + 1,
                };
            });
            assert.deepEqual(bounds, {inside: true, clearOfMetric: true, fitsTextAndArrow: true},
                engine+' channel range at '+width+'px with '+(collapsed ? 'collapsed' : 'expanded')+' rail');
        }
    }
    await page.locator('#mf-sidebar-collapse-toggle').click();
    await page.locator('#app-sidebar:not([data-flux-sidebar-collapsed-desktop])').waitFor();
}

const routes = [
    ['workflows', '/workflows', '.eb-workflow-home'],
    ['runs', '/workflows/history', '.ws-workflow-sheet'],
    ['connections', '/workflows/connections', '.ws-workflow-sheet'],
    ['workspace', '/workspace/settings', '.ws-layout'],
    ['account', '/settings/password', '.ws-account-layout'],
    ['studio', '/workflows/new', '[data-workflow-studio-root]'],
];
let server, browser;
try {
    await exec('php',['artisan','migrate','--force','--no-interaction'],{env,maxBuffer:3e6});
    await exec('php',['tests/e2e/fixtures/workspace-layout.php'],{env});
    server = spawn('php',['artisan','serve','--host=127.0.0.1','--port='+port,'--no-reload'],{env,stdio:'ignore'});
    for (let i=0; i<100; i++) {
        try { if ((await fetch(origin+'/up')).ok) break; } catch {}
        await new Promise(done=>setTimeout(done,100));
    }
    for (const [engine, launcher] of [['chromium',chromium],['webkit',webkit]]) {
        browser = await launcher.launch();
        const context = await browser.newContext({reducedMotion:'reduce'});
        await context.route('**/*', route =>
            new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        await signIn(context,'owner@layout.invalid');
        const page = await context.newPage();
        page.setDefaultTimeout(9000);
        await checkChannelRange(page, engine);
        for (const [width,height] of [[390,844],[820,1000],[1720,1050]]) {
            await page.setViewportSize({width,height});
            for (const [name,path,selector] of routes) {
                const response = await page.goto(origin+path+'?tenant=maple-layout-fixture');
                assert.equal(response.status(),200,engine+' '+width+' '+name);
                await page.locator(selector).first().waitFor({state:'visible'});
                const geometry = await page.evaluate(() => {
                    const main = document.querySelector('#app-main').getBoundingClientRect();
                    const shell = document.querySelector('#app-main > .mf-shell-content').getBoundingClientRect();
                    return {width:document.documentElement.scrollWidth, left:shell.left-main.left, right:main.right-shell.right,
                        inner:main.width, shell:shell.width};
                });
                assert.ok(geometry.width <= width+1, name+' page overflow '+JSON.stringify(geometry));
                assert.ok(Math.abs(geometry.left-geometry.right)<=2, name+' centered '+JSON.stringify(geometry));
                if (name==='studio' && width>1000) assert.ok(geometry.shell > 1216, 'Full-width workflow editor');
                if (name==='account') {
                    const nav=page.locator('.ws-account-nav a').first();
                    assert.ok((await nav.boundingBox()).height>=44,'44px settings navigation');
                    await nav.focus();
                    assert.ok(await nav.evaluate(a=>getComputedStyle(a).outlineStyle!=='none'),'Visible keyboard focus');
                    assert.equal(await nav.evaluate(a=>parseFloat(getComputedStyle(a).transitionDuration)),0,'Reduced motion');
                }
                if (name==='workspace') {
                    const search=page.getByRole('searchbox');
                    await search.fill('password');
                    await page.getByRole('button',{name:'Search',exact:true}).click();
                    await page.getByRole('status').filter({hasText:'result'}).first().waitFor();
                }
                if (engine==='chromium') await page.screenshot({path:join(evidence,name+'-'+width+'.png')});
                console.log(engine,width,name,Math.round(geometry.shell));
            }
        }
        // Check a legacy explicit preference as well as a dark device. Navigation
        // must keep the workspace light without changing the saved browser mode.
        await page.evaluate(() => localStorage.setItem('flux.appearance', 'dark'));
        await page.emulateMedia({colorScheme:'dark'});
        await page.goto(origin+'/settings/password?tenant=maple-layout-fixture');
        const profileLink=page.locator('.ws-account-nav a[wire\\:navigate]').filter({hasText:'Profile'});
        await Promise.all([page.waitForURL('**/settings/profile'), profileLink.click()]);
        await page.locator('.ws-account-panel').waitFor();
        const theme=await page.evaluate(() => ({
            mode:localStorage.getItem('flux.appearance'),
            dark:document.documentElement.classList.contains('dark'),
            page:getComputedStyle(document.querySelector('#app-main')).backgroundColor,
            rail:getComputedStyle(document.querySelector('#app-sidebar')).backgroundColor,
            top:getComputedStyle(document.querySelector('.mf-global-bar')).backgroundColor,
            navHeight:document.querySelector('#app-sidebar [data-flux-sidebar-item], #app-sidebar .mf-admin-group-summary').getBoundingClientRect().height,
        }));
        assert.deepEqual([theme.mode,theme.dark,theme.page,theme.rail,theme.top],
            ['dark',false,'rgb(255, 254, 250)','rgb(18, 61, 50)','rgb(255, 254, 250)'],engine+' live navigation retains the default Studio palette');
        assert.ok(theme.navHeight>=44,engine+' rail target size');
        const payments = await page.goto(origin+'/payments?tenant=maple-layout-fixture');
        assert.equal(payments.status(), 200);
        await page.locator('body[data-mf-theme="everbranch"] [data-payment-setup]').waitFor();
        assert.equal(await page.locator('#app-main').evaluate(el=>getComputedStyle(el).backgroundColor), 'rgb(255, 254, 250)');
        // Saving a design changes this user's navigation, leaving Flux appearance and other users alone.
        await page.goto(origin+'/workflows?tenant=maple-layout-fixture');
        for (const choice of ['evergreen', 'field-guide', 'workbench', 'studio']) {
            await page.getByRole('button', {name:'Choose theme'}).click();
            const panel = page.locator('#eb-theme-panel');
            const documentedPreferencePath = await page.locator('workspace-theme-picker').getAttribute('data-endpoint');
            const save = page.waitForResponse(r => r.request().method() === 'POST' && r.url() === new URL(documentedPreferencePath, origin).href);
            await panel.locator('label').filter({has:page.locator('input[value="'+choice+'"]')}).click();
            assert.equal((await save).status(),200);
            await panel.getByText('Saved for your account.').waitFor();
            await page.keyboard.press('Escape');
            await page.reload();
            assert.equal(await page.locator('html').getAttribute('data-eb-design'),choice);
            assert.equal(await page.evaluate(()=>localStorage.getItem('flux.appearance')), 'dark');
            if (choice === 'field-guide') {
                await page.getByRole('button',{name:'All tools',exact:true}).click();
                await page.locator('#app-sidebar').waitFor({state:'visible'});
                await page.keyboard.press('Escape');
                await page.locator('#app-sidebar').waitFor({state:'hidden'});
            }
        }
        await page.emulateMedia({reducedMotion:'no-preference'});
        await page.goto(origin+'/workflows?tenant=maple-layout-fixture');
        const transitionTarget = page.locator('.eb-workflow-home__tabs a').first();
        assert.ok(await transitionTarget.evaluate(a=>parseFloat(getComputedStyle(a).transitionDuration)>0), 'Standard motion is available');
        const wide = await browser.newContext({viewport:{width:1720,height:1050}});
        await wide.route('**/*',route=>new URL(route.request().url()).origin===origin ? route.continue() : route.abort());
        await signIn(wide,'wide@layout.invalid');
        const widePage = await wide.newPage();
        await widePage.goto(origin+'/workflows?tenant=maple-layout-fixture');
        const wideShell = widePage.locator('body.mf-wide #app-main > .mf-shell-content');
        assert.ok((await wideShell.boundingBox()).width > 1216,'Wide workspace preference is preserved');
        await wide.close();
        const operator = await browser.newContext({colorScheme:'dark', reducedMotion:'reduce'});
        const adminOrigin = origin.replace('127.0.0.1', 'localhost');
        await operator.route('**/*', route => new URL(route.request().url()).origin === adminOrigin ? route.continue() : route.abort());
        await signIn(operator, 'operator@layout.invalid', adminOrigin);
        await operator.addInitScript(() => localStorage.setItem('flux.appearance', 'dark'));
        const admin = await operator.newPage();
        for (const width of [390, 1440]) {
            await admin.setViewportSize({width, height:900});
            for (const path of ['/landlord', '/landlord/tenants']) {
                assert.equal((await admin.goto(adminOrigin+path)).status(), 200);
                await admin.locator('body[data-eb-landlord] #app-main').waitFor();
                const colors = await admin.evaluate(() => ['#app-main','#app-sidebar','.mf-global-bar']
                    .map(selector => getComputedStyle(document.querySelector(selector)).backgroundColor));
                assert.deepEqual(colors, ['rgb(255, 254, 250)','rgb(18, 61, 50)','rgb(255, 254, 250)'], engine+' '+path+' '+width);
                assert.ok(await admin.evaluate(() => document.documentElement.scrollWidth <= innerWidth+1), path+' fits '+width);
                if (path === '/landlord') {
                    assert.equal(await admin.locator('.eb-landlord-card').first().evaluate(el => getComputedStyle(el).backgroundColor), 'rgb(255, 255, 255)');
                    assert.equal(await admin.locator('#app-main select').first().evaluate(el => getComputedStyle(el).appearance), 'none');
                    const more = admin.locator('summary[aria-label="More landlord actions"]');
                    await more.click();
                    await admin.getByRole('navigation', {name:'More landlord actions'}).getByText('Service inquiries').click({trial:true});
                    await more.click();
                    if (engine==='chromium') await admin.screenshot({path:join(evidence,'admin-'+width+'.png')});
                }
            }
        }
        await operator.close();
        await browser.close(); browser=undefined;
    }
} finally {
    if (browser) await browser.close();
    server?.kill();
    await rm(temporary,{recursive:true,force:true});
}
