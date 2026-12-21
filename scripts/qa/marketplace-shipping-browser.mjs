// Render Marketplace shipping fixtures, then run this browser check.
// Every HTTP request is intercepted. Carrier responses and page transitions are fixtures.
import { chromium, webkit } from '@playwright/test';
import assert from 'node:assert/strict';
import { existsSync, mkdirSync, readFileSync, statSync, writeFileSync } from 'node:fs';
import { resolve, sep } from 'node:path';

const origin = 'https://marketsandmakers.test';
const consoleDirectory = resolve('storage/framework/testing/marketplace-console');
const deliveryDirectory = resolve('storage/framework/testing/marketplace-delivery');
const evidenceDirectory = resolve(process.env.MARKETPLACE_SHIPPING_EVIDENCE_DIR || consoleDirectory);
mkdirSync(evidenceDirectory, { recursive: true });
const results = [];
const scope = 'Rendered Laravel shipping pages with fictional SQLite fixtures and intercepted browser requests. Backend carrier responses are mocked. No external provider or production acceptance.';
const screens = [
    ...['initial', 'waiting', 'void-pending', 'voided', 'unused', 'quote', 'expired', 'recovered', 'repack', 'repacked']
        .map(name => ({ name, file: resolve(consoleDirectory, 'shipping-' + name + '.html'), path: '/maker/1/orders/1/labels', selector: '.fedex-desk' })),
    { name: 'handoff', file: resolve(consoleDirectory, 'maker-handoff.html'), path: '/maker/1/orders/1/labels', selector: '.fedex-desk' },
    { name: 'packing-slip', file: resolve(consoleDirectory, 'maker-slip.html'), path: '/maker/1/orders/1/labels/2/slip', selector: 'main' },
    ...['methods', 'origin', 'boxes', 'items', 'option', 'stock', 'review', 'bulk', 'private-plans']
        .map(name => ({ name: 'setup-' + name, file: resolve(deliveryDirectory, name + '.html'), path: '/maker/1/delivery?step=' + (['option', 'stock', 'bulk', 'private-plans'].includes(name) ? 'items' : name), selector: '.delivery' })),
];
for (const screen of screens) assert(existsSync(screen.file), 'Missing fixture ' + screen.name);

async function check(engine, browser, width) {
    const context = await browser.newContext({
        viewport: { width, height: width === 320 ? 640 : 844 }, serviceWorkers: 'block',
        offline: engine === 'chromium', isMobile: width < 600, hasTouch: width < 600,
    });
    await context.routeWebSocket('**/*', socket => socket.close());
    const page = await context.newPage();
    page.setDefaultTimeout(5000);
    let screen;
    const errors = [], posts = [], external = [];
    page.on('pageerror', error => errors.push(error.message));
    await context.route('**/*', async route => {
        const request = route.request(), url = new URL(request.url());
        if (url.origin !== origin) {
            external.push(url.hostname);
            return route.abort();
        }
        if (request.method() === 'POST') {
            const fields = Object.fromEntries(new URLSearchParams(request.postData()));
            delete fields._token;
            posts.push({ path: url.pathname, fields });
            return route.fulfill({ status: 204 });
        }
        if (request.method() !== 'GET') return route.abort();
        if (url.pathname === '/maker/1/orders/1/labels/0/print') {
            return route.fulfill({ contentType: 'application/pdf', body: '%PDF-1.4\n% synthetic test document\n' });
        }
        if (url.pathname.startsWith('/maker/1/')) {
            return route.fulfill({ contentType: 'text/html; charset=utf-8', path: screen.file });
        }
        const file = resolve('public/.' + url.pathname);
        if (!file.startsWith(resolve('public') + sep) || !statSync(file, { throwIfNoEntry: false })?.isFile()) {
            if (url.pathname.startsWith('/build/')) errors.push('Missing asset ' + url.pathname);
            return route.abort();
        }
        return route.fulfill({ path: file });
    });

    async function submit(click, expected) {
        const before = posts.length;
        const request = page.waitForRequest(r => r.method() === 'POST' && r.url().startsWith(origin + '/maker/1/'));
        await click();
        await request;
        await page.waitForLoadState();
        assert.equal(posts.length, before + 1);
        for (const [name, value] of Object.entries(expected)) assert.equal(posts.at(-1).fields[name], value);
        if (expected.action === 'buy') assert.match(posts.at(-1).fields.parcel, /^[\da-f-]{36}$/);
    }
    const row = { engine, width, screens: [], posts: [], page_errors: [], external_requests_blocked: 0 };
    async function inspect(name, panel) {
        const layout = await panel.evaluate(element => ({
            overflow: document.documentElement.scrollWidth > innerWidth + 1,
            page_height: document.documentElement.scrollHeight,
            small: [...element.querySelectorAll('button,.button,summary,.text-link,.box-link,.steps a,input:not([type=hidden],[type=checkbox],[type=radio]),select,label:has(>input[type=checkbox]),label:has(>input[type=radio])')].filter(el =>
                el.getClientRects().length && el.offsetHeight > 0 && el.offsetHeight < 44)
                .map(el => ({ text: (el.innerText || el.getAttribute('aria-label') || '').trim().slice(0, 70), height: el.offsetHeight })),
        }));
        row.screens.push({ name, ...layout });
        if ((engine === 'chromium' && [320, 390, 1280].includes(width)) || (engine === 'webkit' && width === 390)) {
            await page.screenshot({ path: resolve(evidenceDirectory, 'shipping-' + engine + '-' + width + '-' + name + '.png') });
        }
    }
    try {
        for (screen of screens) {
            await page.goto(origin + screen.path);
            await page.evaluate(() => document.fonts.ready);
            const panel = page.locator(screen.selector).first();
            await panel.waitFor({ state: 'visible' });
            await inspect(screen.name, panel);
            if (screen.name === 'initial') {
                await submit(() => page.getByRole('button', { name: /Create test label/ }).first().click(), { action: 'buy', index: '0', accepted: '625' });
            } else if (screen.name === 'waiting') {
                assert.equal(await page.getByRole('button', { name: /Create test label/ }).count(), 0);
                await submit(() => page.getByRole('button', { name: 'Refresh status', exact: true }).first().click(), { action: 'refresh', index: '0' });
            } else if (screen.name === 'void-pending' || screen.name === 'voided') {
                assert.equal(await page.getByRole('button', { name: /Create test label/ }).count(), 0);
            } else if (screen.name === 'unused') {
                await submit(() => page.getByRole('button', { name: 'Get replacement price', exact: true }).first().click(), { action: 'replace', index: '0' });
                assert(!('accepted' in posts.at(-1).fields));
            } else if (screen.name === 'quote') {
                await submit(() => page.getByRole('button', { name: /Create test label.*7\.10/ }).click(), { action: 'buy', index: '0', accepted: '710' });
                assert.match(posts.at(-1).fields.quote, /^[\da-f-]{36}$/);
            } else if (screen.name === 'expired') {
                assert.equal(await page.getByRole('button', { name: /Create test label.*7\.10/ }).count(), 0);
                await submit(() => page.getByRole('button', { name: 'Get replacement price', exact: true }).first().click(), { action: 'replace', index: '0' });
                assert.match(posts.at(-1).fields.quote, /^[\da-f-]{36}$/);
            } else if (screen.name === 'recovered') {
                assert.equal(await page.getByRole('link', { name: 'Open printable PDF', exact: true }).first().getAttribute('href'), origin + '/maker/1/orders/1/labels/0/print');
                assert.equal(await page.getByRole('link', { name: /Soap/ }).count(), 0);
                await page.locator('summary').filter({ hasText: /^Void label$/ }).first().click();
                const form = page.locator('form').filter({ has: page.locator('button[value="void"]') }).first();
                await form.locator('input[name="confirm"]').check();
                await inspect('recovered-void', panel);
                await submit(() => form.locator('button[value="void"]').click(), { action: 'void', confirm: '1', index: '0' });
            } else if (screen.name === 'repack') {
                await submit(() => page.getByRole('button', { name: 'Repack and check FedEx rates', exact: true }).click(), { action: 'repack' });
                assert.match(posts.at(-1).fields.version, /^[\da-f]{64}$/);
                assert(!('destination' in posts.at(-1).fields));
            } else if (screen.name === 'repacked') {
                assert.match(await panel.innerText(), /10 oz/);
                assert.equal(await panel.locator('input[name="accepted"][value="710"]').count(), 1);
            } else if (screen.name === 'handoff') {
                const handoff = page.locator('form').filter({ has: page.locator('button[value="ship"]') });
                await handoff.locator('input[name="confirm"]').check();
                await submit(() => handoff.locator('button[value="ship"]').click(), { action: 'ship', confirm: '1' });
            } else if (screen.name === 'packing-slip') {
                assert.match(await page.locator('body').innerText(), /Cedarwood candle/);
                assert(!/Soap|buyer@example.test|\$\d/.test(await page.locator('body').innerText()));
            } else if (screen.name === 'setup-methods') {
                await page.locator('input[name="method"][value="both"]').check();
                await page.locator('input[name="processing_days"]').fill('3');
                await submit(() => page.getByRole('button', { name: 'Save and continue', exact: true }).click(), { action: 'methods', method: 'both', processing_days: '3' });
            } else if (screen.name === 'setup-origin') {
                for (const [key, value] of Object.entries({ name: 'Alex Maker', street1: '100 Example St', city: 'Easley', state: 'SC', zip: '29640', phone: '8645550198' })) {
                    await page.locator('input[name="origin[' + key + ']"]').fill(value);
                }
                const separateReturn = page.locator('input[name="use_return"]');
                if (await separateReturn.isChecked()) await separateReturn.uncheck();
                await submit(() => page.getByRole('button', { name: 'Save addresses', exact: true }).click(), { action: 'origin', 'origin[name]': 'Alex Maker', 'origin[zip]': '29640' });
            } else if (screen.name === 'setup-boxes') {
                await page.locator('summary').filter({ hasText: /^Add a box$/ }).click();
                const form = page.locator('#box');
                for (const [key, value] of Object.entries({ name: 'Gift box', length: '12', width: '8', height: '6', weight: '2', capacity: '1' })) {
                    await form.locator('input[name="' + key + '"]').fill(value);
                }
                await inspect('setup-boxes-expanded', panel);
                await submit(() => page.getByRole('button', { name: 'Save box', exact: true }).click(), { action: 'box', name: 'Gift box', length: '12', weight: '2', capacity: '1' });
            }
        }
        assert.deepEqual(errors, []);
    } finally {
        row.posts = posts;
        row.page_errors = errors;
        row.external_requests_blocked = external.length;
        results.push(row);
        await context.close();
    }
}

let passed = false;
try {
    for (const engine of [chromium, webkit]) {
        const browser = await engine.launch();
        try {
            for (const width of engine === chromium ? [320, 390, 1280] : [320, 390]) {
                await check(engine.name(), browser, width);
                console.log(engine.name(), width, 'completed shipping controls and recovery checks');
            }
        } finally {
            await browser.close();
        }
    }
    const issues = results.flatMap(row => row.screens.filter(screen => screen.overflow || screen.small.length).map(screen => ({ engine: row.engine, width: row.width, ...screen })));
    assert.deepEqual(issues, [], 'Shipping controls must fit and use at least 44px touch targets.');
    passed = true;
} finally {
    writeFileSync(resolve(evidenceDirectory, 'shipping-browser-results.json'), JSON.stringify({ checked_utc: new Date().toISOString(), scope,
        screenshots: 'Viewport captures. Overflow checks cover the full document.', passed,
        configurations: results.length, screen_checks: results.reduce((n, row) => n + row.screens.length, 0),
        form_submissions: results.reduce((n, row) => n + row.posts.length, 0), results }, null, 2) + '\n');
}
