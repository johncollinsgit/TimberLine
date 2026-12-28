import { test, expect, Page } from '@playwright/test';
import fs from 'node:fs';

// The management suite serves static HTML via page.route. It has neither an
// install endpoint nor the public invitation cache used by the live app.
test.use({ serviceWorkers: 'block' });

const tabs = ['overview','makers','listings','orders','customers','discounts','markets','pickups','rates','statements','payments','connections','activity'];
async function fixture(page: Page, role = 'preview', tab = 'overview', simulatedSave = false) {
    const errors: string[] = [], writes: string[] = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('response', response => { if (response.url().startsWith('http://127.0.0.1') && response.status() >= 400) errors.push('HTTP '+response.status()+': '+response.url()); });
    await page.route('**/*', async route => {
        const request=route.request(), url=new URL(request.url());
        if (request.method() !== 'GET') { writes.push(url.pathname); if(simulatedSave && request.method()==='POST' && /^\/maker\/\d+\/details$/.test(url.pathname)) return route.continue({headers:{...request.headers(),'x-marketplace-fixture-redirect':'1'}}); return route.abort(); }
        if (url.hostname !== '127.0.0.1') return route.abort();
        if (url.pathname === '/organizer/app/manifest') {
            return route.fulfill({contentType:'application/manifest+json',path:'storage/framework/testing/marketplace-console/organizer.webmanifest'});
        }
        let name: string|null = null;
        if (url.pathname === '/marketplace/preview') name='preview-'+(url.searchParams.get('tab') || 'overview');
        if (url.pathname === '/marketplace/operations') name='operator-'+(url.searchParams.get('tab') || 'overview');
        if (url.pathname.startsWith('/marketplace/operations/makers/')) name='operator-maker';
        if (/^\/maker\/\d+$/.test(url.pathname)) name=url.searchParams.has('page') ? 'maker-orders-page-'+url.searchParams.get('page') : url.searchParams.has('tab') ? 'maker-'+url.searchParams.get('tab') : 'maker';
        if (/^\/maker\/\d+\/stats$/.test(url.pathname)) name='maker-stats-'+(url.searchParams.get('days') || '30');
        if (/^\/maker\/\d+\/payouts\/statements\/[\da-f-]+$/.test(url.pathname)) name='maker-finance-statement';
        if (/^\/maker\/orders\/\d+\/shops\/\d+\/contact$/.test(url.pathname) && url.searchParams.has('inline')) {
            const file = 'storage/framework/testing/marketplace-console/maker-demo-thread-'+url.pathname.split('/')[3]+'.html';
            if (fs.existsSync(file)) return route.fulfill({contentType:'text/html',body:fs.readFileSync(file,'utf8')});
            return route.abort();
        }
        if (url.pathname === '/advertising' && url.searchParams.get('maker')==='1') name='maker-advertising';
        if (url.pathname === '/qa/shopper') name='shopper';
        if (!name) return route.continue();
        const html=fs.readFileSync('storage/framework/testing/marketplace-console/'+name+'.html','utf8')
            .replaceAll('https://app.theeverbranch.test',url.origin)
            .replaceAll('https://marketsandmakers.test',url.origin)
            .replaceAll('http://localhost',url.origin);
        return route.fulfill({contentType:'text/html',body:html});
    });
    const path=role==='maker' ? '/maker/1' : role==='shopper' ? '/qa/shopper' : '/marketplace/'+(role==='preview'?'preview':'operations')+'?tab='+tab;
    await page.goto(path);
    if (role !== 'shopper') await expect(page.locator('body')).toHaveAttribute('data-mm-ready','true');
    return {errors,writes};
}
async function openNav(page: Page) { if (await page.getByRole('button',{name:'Navigation',exact:true}).isVisible()) await page.getByRole('button',{name:'Navigation',exact:true}).click(); }
async function noOverflow(page: Page) {
    // Resolve the locator after pending same-page navigation instead of evaluating
    // against the outgoing document's execution context.
    await expect.poll(() => page.locator('html').evaluate(el=>el.scrollWidth<=innerWidth+1)).toBe(true);
}

for (const width of [390,1024,1440]) {
    test('preview navigation and useful rows at '+width+'px',async({page},info)=>{
        await page.setViewportSize({width,height:1000});
        const {errors,writes}=await fixture(page);
        await expect(page.getByText('Private preview · Example data',{exact:true})).toBeVisible();
        await page.screenshot({path:'storage/framework/testing/marketplace-console/preview-'+width+'-'+info.project.name+'.png',fullPage:true});
        await page.getByRole('link',{name:'Review example product'}).click();
        await expect(page.locator('[data-mm-detail="product-mug"]')).toHaveAttribute('open','');
        await expect(page.getByText('Example data · Read only',{exact:true}).last()).toBeVisible();
        await noOverflow(page);
        for(const tab of tabs){
            await openNav(page);
            await page.locator('.mm-nav-group a[href$="tab='+tab+'"]').click();
            await expect(page.locator('body')).toHaveAttribute('data-mm-ready','true');
            await expect(page.locator('.mm-nav-group a[aria-current=page]')).toHaveAttribute('href',new RegExp('tab='+tab+'$'));
            await expect(page.getByText('Private preview · Example data',{exact:true})).toBeVisible();
            await expect(page.locator('form')).toHaveCount(0); await noOverflow(page);
        }
        expect(errors).toEqual([]);expect(writes).toEqual([]);
    });
}

test('search filters details and Back/Forward preserve coherent preview state',async({page})=>{
    const {errors,writes}=await fixture(page,'preview','listings');
    const search=page.getByRole('searchbox');
    await search.fill('Willow');await expect(page.locator('[data-mm-row]:visible')).toHaveCount(2);
    await page.getByLabel('Status',{exact:true}).selectOption('Published');
    await page.locator('[data-mm-detail="product-board"] summary').click();
    await expect(page).toHaveURL(/detail=product-board/);
    await page.locator('[data-mm-detail="product-board"]').getByRole('link',{name:'View order',exact:false}).click();
    await expect(page.locator('[data-mm-detail="order-102"]')).toHaveAttribute('open','');
    await page.goBack();
    await expect(search).toHaveValue('Willow');await expect(page.getByLabel('Status',{exact:true})).toHaveValue('Published');
    await expect(page.locator('[data-mm-detail="product-board"]')).toHaveAttribute('open','');
    await page.goForward();await expect(page.locator('[data-mm-detail="order-102"]')).toHaveAttribute('open','');
    await page.getByRole('searchbox').fill('no such example');await expect(page.getByText('No matching items.',{exact:false})).toBeVisible();
    await page.getByRole('button',{name:'Clear',exact:true}).click();await expect(page.locator('[data-mm-row]:visible')).toHaveCount(3);
    expect(errors).toEqual([]);expect(writes).toEqual([]);
});

test('phone drawer traps keyboard focus closes with Escape and restores its opener',async({page})=>{
    await page.setViewportSize({width:390,height:850});await fixture(page);
    const menu=page.getByRole('button',{name:'Navigation',exact:true});await menu.focus();await menu.press('Enter');
    await expect(page.getByRole('dialog',{name:'Markets & Makers navigation'})).toBeVisible();
    const close=page.getByRole('button',{name:'Close navigation ×'});await expect(close).toBeFocused();
    await page.locator('.mm-sidebar-bottom a').last().focus();await page.keyboard.press('Tab');await expect(page.locator('.mm-brand')).toBeFocused();
    await page.keyboard.press('Escape');await expect(menu).toBeFocused();await expect(menu).toHaveAttribute('aria-expanded','false');
    await menu.click();await close.click();await expect(menu).toBeFocused();await noOverflow(page);
});

for (const width of [390,1024,1440]) {
    test('real operator and maker presentation keeps actual commands in focused details at '+width+'px',async({page},info)=>{
        await page.setViewportSize({width,height:1000});
        const {errors,writes}=await fixture(page,'operator','listings');
        await page.getByRole('searchbox').fill('Test market mug');await expect(page.locator('[data-mm-row]:visible')).toHaveCount(1);
        await page.locator('.mm-record>summary').click();
        await expect(page.getByRole('button',{name:'Approve listing',exact:true})).toBeVisible();
        await expect(page.locator('input[name=uuid]').first()).toHaveAttribute('value',/[a-f0-9-]{36}/);
        await noOverflow(page);await page.screenshot({path:'storage/framework/testing/marketplace-console/operator-'+width+'-'+info.project.name+'.png',fullPage:true});
        await page.goto('/maker/1');await expect(page.locator('body')).toHaveAttribute('data-mm-ready','true');
        await expect(page.getByRole('link', {name:'Post an update'})).toBeVisible();
        await expect(page.getByRole('link', {name:'View as visitor'})).toHaveAttribute('href', /visitor=1$/);
        await expect(page.getByRole('navigation', {name:'Maker workspace'}).getByRole('link')).toHaveCount(5);
        await expect(page.locator('#agreements, #products')).toHaveCount(0);
        await noOverflow(page);
        await page.getByRole('link', {name:'Your products', exact:true}).click();
        await page.locator('#products .mm-record>summary').click();await expect(page.getByText('Manage allocated stock',{exact:true})).toBeVisible();
        await page.goto('/maker/1#orders');await expect(page.locator('#orders')).toBeVisible();await expect(page.locator('#products')).toBeHidden();
        await page.locator('#orders .mm-record>summary').click();await expect(page.getByText('Please wait before fulfillment.',{exact:false})).toBeVisible();
        await expect(page.getByRole('button',{name:'Confirm shipped'})).toHaveCount(0);
        await page.goto('/maker/1#business-details');
        await expect(page.locator('#business-details')).toBeVisible();
        await expect(page.getByLabel('Legal business name')).toBeVisible();
        await expect(page.getByLabel('Legal business name')).toHaveValue('Private Supplier LLC');
        await noOverflow(page);await page.screenshot({path:'storage/framework/testing/marketplace-console/maker-'+width+'-'+info.project.name+'.png',fullPage:true});
        expect(errors).toEqual([]);expect(writes).toEqual([]);
    });
}

test('shopper retains the public shell and never receives management CSS or navigation',async({page})=>{
    const {errors,writes}=await fixture(page,'shopper');
    await expect(page.locator('.site-header')).toBeVisible();await expect(page.locator('.mm-sidebar')).toHaveCount(0);
    expect(await page.locator('script[src*="marketplace-management"]').count()).toBe(0);
    expect(errors).toEqual([]);expect(writes).toEqual([]);
});

test('maker opens their sales trend, changes periods and reaches advertising', async ({page}) => {
    const {errors, writes} = await fixture(page, 'maker');
    await expect(page.getByRole('link', {name:'Shop setup'})).toHaveAttribute('href', /\/maker\/1\/launch$/);
    await page.getByRole('link', {name:'View maker stats'}).click();
    await expect(page.getByRole('heading', {name:'Maker stats', exact:true})).toBeVisible();
    await page.getByRole('navigation', {name:'Reporting period'}).getByRole('link', {name:'7 days'}).click();
    await expect(page).toHaveURL(/\/maker\/1\/stats\?days=7$/);
    await expect(page.getByRole('link', {name:'7 days'})).toHaveAttribute('aria-current', 'page');
    await page.getByText('Sales by day', {exact:true}).click();
    await expect(page.locator('.stats-values tbody tr')).toHaveCount(7);
    await expect(page.getByText('Click-through rate (CTR)', {exact:true})).toBeVisible();
    const manage = page.getByRole('link', {name:'Manage advertising'});
    await expect(manage).toHaveAttribute('href', /\/advertising\?maker=1$/);
    await noOverflow(page);
    await manage.click();
    const form = page.locator('#placement-request');
    await expect(form.getByRole('button',{name:'Send free inquiry'})).toBeVisible();
    await expect(page.locator('.ad-pick input')).toHaveCount(6);
    await form.locator('[name="title"]').fill('Spring ceramics');
    await form.locator('[name="brief"]').fill('Hand-painted bowls');
    await form.locator('[name="desired_start"]').fill('2027-02-01');
    for (const width of [320,390,1280]) {
        await page.setViewportSize({width,height:844});
        for (const place of ['maker_feed','home','shop','market','mondays','region']) {
            const card=page.locator('.ad-pick').filter({has:page.locator('input[value="'+place+'"]')});
            await card.click();
            await expect(form.locator('.quote-'+place)).toBeVisible();
            await expect(form.locator('.ad-pricing strong:visible')).toHaveCount(1);
            expect(await form.evaluate(element=>{
                const f=element as HTMLFormElement;
                const data=new FormData(f);
                return [f.checkValidity(),data.get('placement'),data.get('use_listed_price'),data.get('budget')];
            })).toEqual([true,place,'1','']);
        }
        await noOverflow(page);
    }
    expect(errors).toEqual([]);
    expect(writes).toEqual([]);
});

test('maker payout setup and statements stay readable on phones and desktop', async ({ page }, info) => {
    const { errors, writes } = await fixture(page, 'maker');
    await expect(page.getByRole('link', { name: 'Finances', exact: true })).toHaveAttribute('href', /tab=earnings$/);
    const expectControl = async (name: string) => {
        const link = page.locator('.mf-finances').getByRole('link', { name, exact: true });
        await expect(link).toBeVisible();
        await expect(link).toHaveCSS('text-decoration-line', 'none');
        await expect(link).toHaveCSS('border-top-style', 'solid');
        expect((await link.boundingBox())?.height).toBeGreaterThanOrEqual(44);
    };
    for (const width of [320, 390, 1280]) {
        await page.setViewportSize({ width, height: 844 });
        await page.goto('/maker/1?tab=finance-setup');
        const start = page.getByRole('button', { name: 'Set up payouts' });
        await expect(start).toBeInViewport();
        expect((await start.boundingBox())?.height).toBeGreaterThanOrEqual(44);
        await expect(page.getByText('Sandbox', { exact: false })).toBeVisible();
        const transfer = page.locator('.mf-next');
        await expect(transfer.getByText('Next transfer', { exact: true })).toBeInViewport();
        await expect(transfer.getByText('After setup', { exact: true })).toBeVisible();
        for (const label of ['Maker agreement', 'Shop setup', 'Learn about rewards', 'See orders', 'Get help']) await expectControl(label);
        const guide = page.locator('.mf-explainer summary');
        await expect(guide).toHaveText('How payouts work');
        const controls = page.locator('.mf-guide > a, .mf-guide > details > summary');
        const expectSeparateControls = async () => {
            await expect(controls).toHaveCount(3);
            const rects = await controls.evaluateAll(links => links.map(link => link.getBoundingClientRect().toJSON()));
            for (const [i, rect] of rects.entries()) {
                expect(rect.left).toBeGreaterThanOrEqual(0);
                expect(rect.right).toBeLessThanOrEqual(width);
                expect(rect.height).toBeGreaterThanOrEqual(44);
                for (const other of rects.slice(i + 1)) {
                    expect(rect.right <= other.left || other.right <= rect.left
                        || rect.bottom <= other.top || other.bottom <= rect.top).toBe(true);
                }
            }
        };
        await expectSeparateControls();
        expect((await guide.boundingBox())?.height).toBeGreaterThanOrEqual(44);
        await guide.click();
        await expect(page.getByText(/third US banking day/)).toBeVisible();
        await expectSeparateControls();
        await noOverflow(page);
        await guide.click();
        const sale = page.locator('summary').filter({ hasText: 'Test market mug' });
        await sale.click();
        await expect(page.getByText('Agreed seller fees')).toBeVisible();
        await expect(page.getByText('−$15.00')).toBeVisible();
        await expect(page.getByText('Sent to Stripe', { exact: true })).toBeVisible();
        await expect(page.locator('.mf-line a').first()).toHaveAttribute('href', /tab=orders&detail=line-\d+/);
        await expectControl('View order');
        await noOverflow(page);
        await sale.click();
        await page.getByText('On the way').click();
        await expect(page.getByText('Product earnings')).toBeVisible();
        await page.getByText('Product earnings').scrollIntoViewIfNeeded();
        await expect(page.getByText('Product earnings')).toBeInViewport();
        await page.getByText('On the way').click();
        await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
        await noOverflow(page);
        await page.screenshot({ path: 'storage/framework/testing/marketplace-console/finances-' + width + '-' + info.project.name + '.png' });
        await page.getByText('On the way').click();
        await expectControl('View payout');
        await expectControl('Download CSV');
        await page.getByRole('link', { name: 'View payout', exact: true }).click();
        await expect(page.getByText('Sent to Stripe. Bank deposit pending.')).toBeVisible();
        const download = page.getByRole('link', { name: 'Download CSV' });
        await expect(download).toHaveAttribute('href', /\/payouts\/statements\/[\da-f-]+\.csv$/);
        for (const label of ['All payouts', 'Download CSV', 'View order']) await expectControl(label);
        await expect(page.getByText('Agreed seller fees')).toBeVisible();
        await noOverflow(page);
        await page.screenshot({ path: 'storage/framework/testing/marketplace-console/statement-' + width + '-' + info.project.name + '.png' });
    }
    expect(errors).toEqual([]);
    expect(writes).toEqual([]);
});

test('all real operator sections and maker hash destinations remain usable',async({page})=>{
    await page.setViewportSize({width:1440,height:1000});const {errors,writes}=await fixture(page,'operator');
    for(const tab of tabs){
        await page.locator('.mm-nav-group a[href$="tab='+tab+'"]').click();
        await expect(page.locator('body')).toHaveAttribute('data-mm-ready','true');
        await expect(page.locator('.mm-topbar')).toContainText('Operator');await noOverflow(page);
    }
    await page.goto('/marketplace/operations?tab=payments');
    await page.getByText('Store shipping, promotions, policies & launch controls',{exact:true}).click();
    await expect(page.getByRole('button',{name:'Save store settings',exact:true})).toBeVisible();
    await expect(page.locator('input[name=checkout_enabled]')).toHaveCount(0);
    await expect(page.locator('.mm-sidebar a[href$="/marketplace/operations/launch"]')).toBeVisible();
    await page.goto('/maker/1');await expect(page.locator('body')).toHaveAttribute('data-mm-ready','true');
    for(const id of ['products','orders','earnings','markets','agreements','business-details','storefronts','connection']){
        const nav = page.getByRole('navigation', {name:'Maker workspace'});
        const direct = ['orders','markets'].includes(id);
        if (!direct) await nav.getByRole('link', {name:'More'}).click();
        await (direct ? nav : page.locator('.mh-more')).locator('a[href$="tab='+id+'"]').click();
        await expect(page.locator('#'+id)).toBeVisible();
        await expect(nav.locator('[aria-current=page]')).toHaveAttribute('href', new RegExp('tab='+(direct ? id : 'more')+'$'));
        await noOverflow(page);
    }
    await page.goBack();await expect(page.locator('.mh-more')).toBeVisible();
    await page.goForward();await expect(page.locator('#connection')).toBeVisible();
    await page.goto('/maker/1#products');
    const addProduct=page.getByRole('link',{name:'Add a product',exact:true});
    const productForm=page.locator('#new-product');
    const productSummary=productForm.locator(':scope > summary');
    await expect(addProduct).toHaveAttribute('href','#new-product');
    await addProduct.click();
    await expect(productForm).toHaveAttribute('open','');
    await expect(productSummary).toHaveAccessibleName('Add a product');
    await expect(productForm.locator('input[name=title]')).toBeVisible();
    expect(errors).toEqual([]);expect(writes).toEqual([]);
});

// This intercept verifies browser return behavior only, never a real save.
test('maker form redirects retain the selected section without changing the command path',async({page})=>{
    const {errors,writes}=await fixture(page,'maker','overview',true);
    await page.goto('/maker/1#business-details');
    await page.getByRole('button',{name:'Save business details',exact:true}).click();
    await expect(page).toHaveURL(/\/maker\/1\?tab=business-details#business-details$/);
    await expect(page.locator('#business-details')).toBeVisible();
    expect(writes).toEqual(['/maker/1/details']);expect(errors).toEqual([]);
});

test('maker market and fulfillment forms submit the selected action to their declared endpoint', async ({page, baseURL}) => {
    const origin = new URL(baseURL!).origin;
    await page.route(origin + '/build/assets/*', route =>
        route.fulfill({path: 'public' + new URL(route.request().url()).pathname}));
    await page.route(/\/maker\/1\?tab=(markets|orders)$/, route => {
        const tab = new URL(route.request().url()).searchParams.get('tab');
        const html = fs.readFileSync('storage/framework/testing/marketplace-console/maker-commands-'+tab+'.html', 'utf8')
            .replaceAll('https://marketsandmakers.test', origin);
        return route.fulfill({contentType:'text/html', body:html});
    });
    await page.route('**/*', route => route.request().method() === 'POST' ? route.fulfill({status: 204}) : route.fallback());
    await page.goto('/maker/1?tab=markets');
    const hosted = page.locator('#markets').getByRole('link', {name:'Apply as a maker'});
    await expect(hosted).toHaveCount(1);
    await expect(hosted).toHaveAttribute('href', /\/markets\/\d+\/apply\?maker=\d+/);
    await expect(page.locator('#markets [name="action"][value="apply"]')).toHaveCount(0);
    for (const [label, action, pane] of [
        ['Accept invitation', 'accept', 'markets'], ['Decline invitation', 'decline', 'markets'],
        ['Withdraw participation', 'withdraw', 'markets'],
        ['Confirm shipped', 'shipped', 'orders'], ['Mark ready for pickup', 'ready', 'orders'], ['Confirm collected', 'collected', 'orders'],
    ]) {
        await page.goto('/maker/1?tab=' + pane);
        await expect(page.locator('body')).toHaveAttribute('data-mm-ready', 'true');
        const form = page.locator('#' + pane + ' form').filter({has: page.locator('[name="action"][value="' + action + '"]')}).first();
        if (pane === 'orders') {
            await form.locator('xpath=ancestor::details[1]/summary').click();
            if (action === 'shipped') await form.getByLabel('Tracking number').fill('QA-TRACK');
            if (action === 'collected') await form.getByLabel('Customer’s pickup code').fill('123456');
        }
        const destination = new URL((await form.getAttribute('action'))!, page.url());
        const command = page.waitForRequest(request => request.method() === 'POST');
        await form.getByRole('button', {name: label, exact: true}).click();
        const request = await command;
        expect(new URL(request.url()).pathname).toBe(destination.pathname);
        expect(new URLSearchParams(request.postData()!).get('action')).toBe(action);
        expect(new URL((await form.getAttribute('action'))!).hash).toBe('#' + pane);
    }
});

for(const width of [390,1024,1440]){
    test('focused maker profile keeps useful section links in one row at '+width+'px',async({page},info)=>{
        await page.setViewportSize({width,height:1000});const {errors,writes}=await fixture(page,'operator');
        await page.goto('/marketplace/operations/makers/1');await expect(page.locator('body')).toHaveAttribute('data-mm-ready','true');
        const nav=page.getByRole('navigation',{name:'Maker profile sections'});
        await expect(nav.getByRole('link')).toHaveCount(6);
        const tops=await nav.getByRole('link').evaluateAll(links=>links.map(el=>Math.round(el.getBoundingClientRect().top)));
        expect(new Set(tops).size).toBe(1);
        await nav.getByRole('link',{name:'Connections',exact:true}).click();await expect(page).toHaveURL(/#connections$/);
        await expect(page.getByRole('heading',{name:'Shared storefronts and sources.'})).toBeVisible();
        await page.goto('/marketplace/operations/makers/1');await noOverflow(page);
        await page.screenshot({path:'storage/framework/testing/marketplace-console/maker-profile-'+width+'-'+info.project.name+'.png',fullPage:true});
        expect(errors).toEqual([]);expect(writes).toEqual([]);
    });
}


test('maker fulfillment Next and Previous retain the orders pane for more than twenty lines',async({page},info)=>{
    const {errors,writes}=await fixture(page,'maker');
    await page.goto('/maker/1?page=1#orders');await expect(page.locator('#orders .mm-record')).toHaveCount(20);
    await expect(page.locator('#orders a[rel=next]:visible')).toHaveCount(1);await noOverflow(page);
    await page.locator('#orders a[rel=next]').last().click();await expect(page).toHaveURL(/page=2#orders$/);
    await expect(page.locator('#orders')).toBeVisible();await expect(page.locator('#products')).toBeHidden();
    await expect(page.locator('#orders .mm-record')).toHaveCount(1);await noOverflow(page);
    await page.screenshot({path:'storage/framework/testing/marketplace-console/maker-orders-pagination-'+info.project.name+'.png',fullPage:true});
    await page.locator('#orders a[rel=prev]').last().click();await expect(page).toHaveURL(/page=1#orders$/);
    await expect(page.locator('#orders')).toBeVisible();await expect(page.locator('#orders .mm-record')).toHaveCount(20);
    expect(errors).toEqual([]);expect(writes).toEqual([]);
});

test('interactive maker search status and selected row survive the profile round trip',async({page})=>{
    const {errors,writes}=await fixture(page,'operator','makers');
    await page.getByRole('searchbox').fill('Fieldwork');await page.getByLabel('Status',{exact:true}).selectOption('approved');
    await page.locator('[data-mm-detail="maker-1"]>summary').click();await expect(page).toHaveURL(/detail=maker-1/);
    await page.locator('[data-mm-profile-link]').click();
    await expect(page).toHaveURL(/\/marketplace\/operations\/makers\/1\?/);
    expect(new URL(page.url()).searchParams.get('q')).toBe('Fieldwork');
    expect(new URL(page.url()).searchParams.get('status')).toBe('approved');
    expect(new URL(page.url()).searchParams.get('detail')).toBe('maker-1');
    await page.locator('[data-mm-directory-back]').click();
    await expect(page.getByRole('searchbox')).toHaveValue('Fieldwork');
    await expect(page.getByLabel('Status',{exact:true})).toHaveValue('approved');
    await expect(page.locator('[data-mm-detail="maker-1"]')).toHaveAttribute('open','');
    await expect(page.locator('[data-mm-row]:visible')).toHaveCount(1);
    expect(errors).toEqual([]);expect(writes).toEqual([]);
});

test('maker directories keep private queries local, sort visible products and respect fulfillment holds', async ({page}, info) => {
    const {errors, writes} = await fixture(page, 'maker');
    const openList = async (tab: string) => {
        await page.goto('/maker/1?tab=demo-' + tab);
        await expect(page.locator('.ms-nav [aria-current]')).toHaveText(new RegExp(tab.replace('-', ' '), 'i'));
        await expect(page.locator('body')).toHaveAttribute('data-mm-ready', 'true');
        await noOverflow(page);
    };
    await openList('products');
    await page.getByRole('button', {name: 'Shopify 4'}).click();
    const rows = page.locator('[data-mm-row]:visible');
    await expect(rows).toHaveCount(4);
    await page.getByLabel('Sort products').selectOption('count-asc');
    await expect(rows.first().locator('summary')).toContainText('3 units');
    await expect(rows.last().locator('summary')).toContainText('See variants');
    await page.getByLabel('Sort products').selectOption('amount-desc');
    await expect(rows.first()).toContainText('Mountain laurel');
    await page.reload();
    await expect(rows).toHaveCount(4);
    await expect(rows.first()).toContainText('Mountain laurel');
    await rows.first().locator(':scope > summary').click();
    await expect(rows.first().locator('.ms-option')).toHaveCount(2);
    await noOverflow(page);
    await expect(page.getByRole('dialog')).toHaveAccessibleName('Mountain laurel candle');
    await page.keyboard.press('ArrowRight');
    await expect(page.getByRole('dialog')).toHaveAccessibleName('Hammered brass hoops');
    await page.getByRole('button', {name:'Previous record'}).click();
    await expect(page.getByRole('dialog')).toHaveAccessibleName('Mountain laurel candle');
    await page.keyboard.press('Escape');
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await openList('customers');
    await page.getByRole('button', {name: 'Returning 2'}).click();
    await expect(rows).toHaveCount(2);
    await page.getByRole('searchbox').fill('alex@example.test');
    await expect(rows).toHaveCount(1);
    await rows.first().locator(':scope > summary').click();
    await expect(rows.first().locator('.ms-option')).toHaveCount(2);
    expect(page.url()).not.toContain('alex');
    await page.getByRole('button',{name:'Close details'}).click();
    await page.getByRole('button', {name:'Clear',exact:true}).click();
    await expect(rows).toHaveCount(4);
    await noOverflow(page);
    await openList('orders');
    await page.getByRole('button', {name: 'On hold 1'}).click();
    await expect(rows).toHaveCount(1);
    await rows.first().locator(':scope > summary').click();
    await expect(rows).not.toContainText('riley@example.test');
    await expect(rows.locator('form')).toHaveCount(0);
    await noOverflow(page);
    await page.screenshot({path:'storage/framework/testing/marketplace-console/hold-' + info.project.name + '.png'});
    await openList('pickups');
    await expect(rows).toHaveCount(4);
    await page.getByRole('button', {name:'Ready 1'}).click();
    await expect(rows).toHaveCount(1);
    await rows.first().locator(':scope > summary').click();
    const contact = rows.getByRole('link',{name:'Contact & order messages'});
    await expect(contact).toBeVisible();
    if (await contact.getAttribute('aria-expanded') !== 'true') await contact.click();
    await expect(rows).toContainText('Can I stop by around 11?');
    await expect(rows.getByRole('button',{name:'Send in app'})).toBeVisible();
    const quick = rows.getByLabel('Draft a pickup reply');
    const reply = rows.getByLabel('Message to customer');
    const sent: string[] = [];
    page.on('request', request => { if (request.method() === 'POST') sent.push(request.url()); });
    await expect(quick).toBeVisible();
    for (const [label, words] of [['Change pickup time','different time'],['Market canceled','market was canceled'],['Missed pickup','missed you'],['Item unavailable','your approval']]) {
        await quick.selectOption({ label });
        await expect(reply).toHaveValue(new RegExp(words));
    }
    await reply.fill('I can set aside a matching vase.');
    await expect(quick).toBeDisabled();
    await reply.fill('');
    await expect(quick).toBeEnabled();
    await expect(quick).toHaveValue('');
    expect(sent).toEqual([]);
    await expect(rows.locator('[data-chat-panel="notes"] [data-pickup-draft]')).toHaveCount(0);
    await rows.locator('.od-name-check>summary').click();
    await expect(rows.getByRole('button',{name:'Confirm pickup by name'})).toBeVisible();
    await noOverflow(page);
    await openList('booth-fees');
    await expect(page.locator('.ms-balances')).toContainText('$50.00');
    await page.getByRole('button', {name:'Invitations 1'}).click();
    await expect(rows).toHaveCount(1);
    await rows.first().locator(':scope > summary').click();
    await expect(rows).toContainText('Saturday on Main');
    await noOverflow(page);
    expect(errors).toEqual([]);
    expect(writes).toEqual([]);
});

test('an unfinished external application link only blocks saving in external mode', async ({page}) => {
    await page.route('**/*', route => route.abort());
    await page.setContent(fs.readFileSync('storage/framework/testing/marketplace-console/maker-demo-applications.html', 'utf8'));
    const form = page.locator('#call-settings');
    const external = form.locator('[name=mode][value=external]');
    const link = form.locator('[name=url]');
    await external.check();
    await link.fill('example.org');
    await expect(link).toHaveJSProperty('willValidate', true);
    await expect(form.locator('input:invalid')).toHaveCount(1);
    for (const mode of ['hosted', 'invite', 'listing']) {
        await form.locator('[name=mode][value=' + mode + ']').check();
        await expect(link).toBeHidden();
        await expect(link).toBeDisabled();
        expect(await form.evaluate((node: HTMLFormElement) => node.checkValidity() && !new FormData(node).has('url'))).toBe(true);
    }
    await external.check();
    await expect(link).toBeEnabled();
    await expect(link).toHaveValue('example.org');
});

test('shoppers read each maker’s own conversation, and organizers open dated vendor actions', async ({page}) => {
    const {errors,writes} = await fixture(page,'maker');
    await page.route('**/account/orders/*/shops/*/contact?inline=1', async route => {
        const url = new URL(route.request().url());
        const parts = url.pathname.split('/');
        const file = 'storage/framework/testing/marketplace-console/maker-demo-buyer-'+parts[3]+'-'+parts[5]+'.html';
        return route.fulfill({ contentType:'text/html',body:fs.readFileSync(file,'utf8') });
    });
    await page.goto('/maker/1?tab=demo-shopper');
    const popup = page.locator('dialog[open]');
    const rows = page.locator('details[data-mm-detail]');
    await rows.first().locator(':scope>summary').click();
    await expect(popup.locator('[data-order-chat]')).toHaveCount(2);
    const own = popup.locator('.od-contact').filter({hasText:'Fieldwork Studio'});
    if ((await own.locator('[data-order-chat]').getAttribute('aria-expanded'))!=='true') await own.locator('[data-order-chat]').click();
    await expect(own).toContainText('Sam will pick up');
    await expect(popup).not.toContainText('Confirmed the pickup time by email.');
    await expect(popup.locator('[data-chat-tab="notes"]')).toHaveCount(0);
    await own.locator('[data-chat-tab="contact"]').click();
    await expect(own).toContainText('Sam Lee');
    await expect(popup.locator('.od-contact').filter({hasText:'Paper & Ink'})).not.toContainText('Sam Lee');
    await expect(own.locator('[name="authorize_name"]')).not.toBeChecked();
    await page.keyboard.press('Escape');
    await page.goto('/maker/1?tab=demo-vendors');
    await expect(page.locator('[data-desk="reminders"]')).toHaveAttribute('href',/markets\/2\/vendors\?reminders=1#reminders/);
    await rows.first().locator(':scope>summary').click();
    await expect(popup).toContainText('Save fee & forms');
    await expect(popup).toContainText('Record payment');
    await expect(popup).toContainText('Send reminder');
    await expect(popup.getByRole('link',{name:'Message vendor'})).toHaveAttribute('href',/markets\/2\/messages\?channel=shop_/);
    await popup.getByRole('button',{name:'Next record'}).click();
    await expect(popup).toHaveAccessibleName('Juniper Brass');
    await noOverflow(page);
    await page.keyboard.press('Escape');
    await page.goto('/maker/1?tab=demo-payments');
    await rows.first().locator(':scope>summary').click();
    await expect(popup).toContainText('received of');
    await noOverflow(page);
    expect(errors).toEqual([]);
    expect(writes).toEqual([]);
});

test('a maker can preview rewards without enrolling or changing payouts', async ({page}) => {
    const {errors, writes} = await fixture(page, 'maker');
    for (const width of [320, 390, 1280]) {
        await page.setViewportSize({width, height:844});
        await page.goto('/maker/1?tab=finance-setup');
        await page.getByRole('link', {name:'Learn about rewards'}).click();
        const guide = page.getByRole('dialog', {name:'Shop rewards'});
        await expect(guide).toBeVisible();
        await expect(guide.getByText('Preview only · Rewards are off')).toBeVisible();
        await expect(guide.locator('[data-sale]')).toBeHidden();
        await guide.getByText('Try the rewards calculator').click();
        await expect(guide.locator('[data-paid]')).toHaveText('$19.00');
        await expect(guide.locator('[data-payout]')).toHaveText('$16.28');
        await expect(guide.locator('[data-month-field]')).toBeHidden();
        await guide.getByRole('radio', {name:'Store credit'}).check();
        await expect(guide.locator('[data-payout]')).toHaveText('$9.59');
        const rates = guide.locator('[data-rate]');
        await expect(rates).toHaveCount(4);
        await guide.getByRole('radio', {name:'Off',exact:true}).check();
        await expect(guide.locator('[data-payout]')).toHaveText('$10.19');
        await guide.getByRole('radio', {name:'5%'}).check();
        await guide.locator('[data-limit]').check();
        await guide.locator('[data-near]').check();
        await expect(guide.locator('[data-earned]')).toHaveText('$0.25');
        await expect(guide.locator('[data-payout]')).toHaveText('$9.94');
        await guide.locator('[data-cap]').fill('-1');
        await expect(guide.locator('[data-issue]')).toBeVisible();
        await expect(guide.locator('[data-payout]')).toBeHidden();
        await guide.getByRole('radio', {name:'% off next order'}).check();
        await expect(guide.locator('[data-payout]')).toHaveText('$16.28');
        await noOverflow(page);
        await guide.getByRole('button', {name:'Close'}).click();
        await expect(guide).toBeHidden();
    }
    expect(writes).toEqual([]);
    expect(errors).toEqual([]);
});
