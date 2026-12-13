// Run TravelersRestDemoTest with MARKETPLACE_CONSOLE_FIXTURES=1 before this script.
// All requests are intercepted locally, including the lock action.
import { chromium, webkit } from '@playwright/test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

const directory = 'storage/framework/testing/marketplace-console/';
const desk = readFileSync(directory + 'trfm.html');
const gate = readFileSync(directory + 'trfm-gate.html');
const origin = 'https://marketsandmakers.test';

async function exercise(page, touchDrag) {
    const get = name => page.locator('[data-tm="' + name + '"]');
    const click = name => get(name).click();
    const section = async name => {
        await page.locator('[data-section="' + name + '"]').click();
        await page.locator('[data-view="' + name + '"]').waitFor();
    };
    const booth = id => page.locator('[data-tm="pins"] [data-booth="' + id + '"]');
    const button = (parent, name) => parent.getByRole('button', {name, exact: true});
    const position = id => page.evaluate(key => window.trfmMap.getBooths().find(b => b.id === key), id);
    const errors = [];
    page.setDefaultTimeout(4000);
    page.on('pageerror', e => errors.push(e.message));
    await page.route('**/*', route => {
        const req = route.request();
        const url = new URL(req.url());
        if (url.origin !== origin) return route.abort();
        if (url.pathname === '/trfm' && req.method() === 'GET') {
            return route.fulfill({contentType: 'text/html', body: desk});
        }
        if (url.pathname === '/trfm/lock' && req.method() === 'POST') {
            return route.fulfill({contentType: 'text/html', body: gate});
        }
        if (/^\/(?:fonts|images)\/[\w\/-]+\.(?:woff2|webp|jpg|png)$/.test(url.pathname)) {
            return route.fulfill({path: resolve('public', '.' + url.pathname)});
        }
        return route.abort();
    });

    await page.goto(origin + '/trfm');
    await section('map');
    await get('stage').waitFor();
    assert.equal(await get('pins').locator('button').count(), 42);
    assert.equal((await position('32')).vendor, 'Modern Forestry');
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1), false);
    await click('plus');
    await click('fit');
    await get('stage').scrollIntoViewIfNeeded();
    const box = await get('stage').boundingBox();
    const pin = await booth('32').boundingBox();
    const start = {x: pin.x + pin.width / 2, y: pin.y + pin.height / 2};
    const end = {x: box.x + box.width * .86, y: box.y + box.height * .25};
    if (touchDrag) {
        const client = await page.context().newCDPSession(page);
        await client.send('Input.dispatchTouchEvent', {type: 'touchStart', touchPoints: [start]});
        await client.send('Input.dispatchTouchEvent', {type: 'touchMove', touchPoints: [end]});
        await client.send('Input.dispatchTouchEvent', {type: 'touchEnd', touchPoints: []});
    } else {
        await page.mouse.move(start.x, start.y);
        await page.mouse.down();
        await page.mouse.move(end.x, end.y, {steps: 9});
        await page.mouse.up();
    }
    const moved = await position('32');
    assert.ok(Math.abs(moved.x - 86) < 1 && Math.abs(moved.y - 25) < 1);
    await booth('32').press('ArrowRight');
    assert.equal((await position('32')).x, moved.x + 1);
    await click('move');
    await booth('13').click();
    assert.equal((await position('13')).x, moved.x + 1);
    await click('undo');

    await click('edit');
    await get('id').fill('31');
    await click('save');
    assert.ok(await get('editor').isVisible());
    await get('id').fill('k7');
    await click('save');
    assert.equal((await position('K7')).vendor, 'Modern Forestry');
    await click('edit');
    await get('vendor').selectOption('Bridge City Coffee');
    assert.match(await get('change').innerText(), /Swap/);
    await click('save');
    assert.equal((await position('31')).vendor, 'Modern Forestry');
    await click('undo');
    await click('delete');
    await click('accept');
    assert.equal(await position('K7'), undefined);
    await click('undo');
    await click('redo');
    await click('undo');
    await section('vendors');
    const maker = page.locator('#roster .row').filter({hasText: 'Modern Forestry'});
    await button(maker, 'Check in').click();
    await page.reload();
    assert.ok(await button(maker, 'Checked in ✓').isVisible());
    await button(maker, 'Modern Forestry · Booth K7').click();
    await get('stage').waitFor();
    assert.equal(await booth('K7').getAttribute('aria-pressed'), 'true');
    await click('reset');
    await click('accept');

    await section('review');
    const applicant = page.locator('#applications article').first();
    const name = await applicant.locator('h2').innerText();
    await button(applicant, 'Accept').click();
    await button(applicant, 'Assign booth').click();
    await button(page.locator('#record'), 'Assign booth').click();
    assert.equal((await position('13')).vendor, name);
    await button(page.locator('#record'), 'View on map').click();
    await get('stage').waitFor();
    assert.equal(await booth('13').getAttribute('aria-pressed'), 'true');
    await page.reload();
    assert.equal((await position('13')).vendor, name);

    for (const base of ['grid', 'blank', 'park']) {
        await click('wizard');
        await page.locator('input[name="tm-base"][value="' + base + '"]').check();
        await click('next');
        if (base === 'grid') {
            await get('cols').fill('3');
            await get('rows').fill('2');
            await get('prefix').fill('H');
        }
        await click('next');
        assert.ok(await get('page3').isVisible());
        await click('next');
        assert.equal(await get('pins').locator('button').count(), {grid: 6, blank: 0, park: 42}[base]);
        if (base === 'grid') assert.ok(await position('H6'));
        if (base === 'blank') {
            await click('add');
            await click('save');
            assert.ok(await position('1'));
        }
    }

    await page.evaluate(() => { window.print = () => {}; });
    await click('print');
    await page.emulateMedia({media: 'print'});
    assert.equal(await page.locator('.tm-print-grid div').count(), 42);
    assert.ok(await page.locator('.tm-sheet .tm-stage').isVisible());
    await page.evaluate(() => window.dispatchEvent(new Event('afterprint')));
    await page.emulateMedia({media: 'screen'});
    assert.equal(await page.locator('.tm-sheet').count(), 0);

    page.once('dialog', dialog => dialog.accept());
    await page.locator('#reset').click();
    await section('vendors');
    assert.ok(await button(maker, 'Check in').isVisible());
    assert.equal((await position('13')).vendor, '');
    await section('review');
    assert.ok(await button(applicant, 'Accept').isVisible());
    await button(page, 'Lock').click();
    await page.getByLabel('Workspace password').waitFor();
    assert.equal(await page.evaluate(() => Object.keys(sessionStorage).some(key => key.startsWith('trfm-'))), false);
    assert.deepEqual(errors, []);
}

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [375, 1280]) {
            const mobile = width === 375;
            const page = await browser.newPage({viewport: {width, height: mobile ? 812 : 980}, isMobile: mobile, hasTouch: mobile});
            await exercise(page, mobile && engine === chromium);
            await page.close();
            console.log('TRFM map', engine.name(), width, 'passed');
        }
    } finally {
        await browser.close();
    }
}
