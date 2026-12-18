import test from 'node:test';
import assert from 'node:assert/strict';
import {execFileSync, spawn} from 'node:child_process';
import {existsSync, mkdtempSync, readFileSync, rmSync, writeFileSync} from 'node:fs';
import {once} from 'node:events';
import {request as send} from 'node:http';
import {createServer} from 'node:net';
import {tmpdir} from 'node:os';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
import {chromium, webkit, expect} from '@playwright/test';

const root = fileURLToPath(new URL('../../', import.meta.url));
const php = process.env.PHP_BINARY || 'php';
const build = path.resolve(root, process.env.EVERBRANCH_MERCHANT_TEST_BUILD || 'public/build');
const hosts = ['theeverbranch.test', 'app.theeverbranch.test'];

// Preserve browser cookies and first-party host transitions, but forward each
// fictional HTTPS request to the test-only PHP kernel over loopback.
async function serve(route, port, context) {
    const req = route.request(), url = new URL(req.url());
    if (!hosts.includes(url.hostname) || url.protocol !== 'https:') return route.abort();
    if (req.method() === 'GET' && /\.(js|css|woff2?|png|webp|svg|jpe?g|ico|avif)$/i.test(url.pathname)) {
        const built = url.pathname.startsWith('/build/');
        const base = built ? build : path.join(root, 'public');
        const file = path.resolve(base, url.pathname.slice(built ? 7 : 1));
        if (file.startsWith(base + path.sep) && existsSync(file)) return route.fulfill({path: file});
    }
    const headers = {...await req.allHeaders(), host: url.hostname, connection: 'close', 'accept-encoding': 'identity'};
    const body = req.postDataBuffer();
    // WebKit doesn't expose the Cookie header on intercepted requests. Use
    // only cookies the browser itself accepted for this exact HTTPS URL.
    if (!headers.cookie) {
        const cookies = await context.cookies(url.href);
        if (cookies.length) headers.cookie = cookies.map(({name, value}) => name + '=' + value).join('; ');
    }
    if (body) headers['content-length'] = String(body.length);
    const result = await new Promise((resolve, reject) => {
        const upstream = send({hostname: '127.0.0.1', port, agent: false, method: req.method(), path: url.pathname + url.search, headers}, response => {
            const chunks = [];
            response.on('data', chunk => chunks.push(chunk));
            response.on('end', () => {
                const responseHeaders = Object.fromEntries(Object.entries(response.headers)
                    .filter(([key]) => !['connection', 'content-length', 'transfer-encoding'].includes(key))
                    .map(([key, value]) => [key, Array.isArray(value) ? value.join('\n') : value]));
                resolve({body: Buffer.concat(chunks), status: response.statusCode, headers: responseHeaders});
            });
        });
        upstream.on('error', reject);
        upstream.setTimeout(15000, () => upstream.destroy(new Error('Fixture request timeout')));
        upstream.end(body || undefined);
    });
    // Playwright only routes the first hop of an HTTP redirect. Start a fresh
    // browser navigation to the exact server-selected destination on each hop.
    if ([301, 302, 303].includes(result.status) && result.headers.location) {
        const next = new URL(result.headers.location, url);
        assert.ok(hosts.includes(next.hostname) && next.protocol === 'https:', 'Unexpected destination outside the fixture');
        delete result.headers.location;
        result.status = 200;
        result.headers['content-type'] = 'text/html';
        result.body = '<meta http-equiv="refresh" content="0;url=' + next.href.replaceAll('&', '&amp;').replaceAll('"', '&quot;') + '">';
    }
    return route.fulfill(result);
}

async function journey(engine, width, port, dir) {
    const browser = await engine.launch({headless: true});
    const context = await browser.newContext({viewport: {width, height: 844}, isMobile: width < 600, hasTouch: width < 600, serviceWorkers: 'block', reducedMotion: 'reduce'});
    const page = await context.newPage();
    const errors = [];
    await context.route('**/*', async route => {
        try {
            await serve(route, port, context);
        } catch (error) {
            if (!page.isClosed()) {
                errors.push(error.code || error.name);
                await route.abort().catch(() => {});
            }
        }
    });
    page.on('pageerror', error => errors.push(error.name));
    page.on('response', response => {
        if (response.request().isNavigationRequest() && response.status() >= 400) errors.push(response.status());
    });
    const fits = async stage => {
        await page.evaluate(() => document.fonts.ready);
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
        assert.ok(overflow <= 1, stage + ' overflows by ' + overflow + 'px');
    };
    page.setDefaultTimeout(10000);
    // The loopback PHP process serves signed navigations and framework assets serially.
    page.setDefaultNavigationTimeout(30000);
    const input = name => page.locator('form [name="' + name + '"]');
    const submit = text => page.getByRole('button', {name: text, exact: true}).click();
    const title = 'Fictional stoneware ' + width;
    try {
        await page.goto('https://theeverbranch.test/');
        await fits('home');
        if (width < 600) {
            await page.getByRole('link', {name: 'Start an online store', exact: true}).first().click();
        } else {
            await page.getByRole('link', {name: 'Pricing', exact: true}).first().click();
            await fits('pricing');
            await page.getByRole('article', {name: 'Everbranch Store'}).getByRole('link', {name: 'Start an online store'}).click();
        }
        await input('name').waitFor();
        await expect(page.getByText('Everbranch Store', {exact: false}).first()).toBeVisible();
        await expect(page.getByRole('button', {name: 'Create account'})).toBeInViewport({ratio: 1});
        if (width < 600) {
            await page.setViewportSize({width: 320, height: 640});
            await fits('short signup');
            await expect(page.getByRole('button', {name: 'Create account'})).toBeInViewport({ratio: 1});
            await page.setViewportSize({width, height: 844});
        }
        await input('name').fill('Fictional Merchant');
        await input('email').fill('merchant-' + width + '@example.test');
        await input('password').fill('Fictional-Merchant-26!');
        await input('password_confirmation').fill('Fictional-Merchant-26!');
        await input('terms').check();
        await fits('signup');
        await submit('Create account');
        await page.waitForURL('**/platform/signup/check-email');
        await fits('verify');
        const confirmation = readFileSync(path.join(dir, 'notification.url'), 'utf8');
        assert.equal(new URL(confirmation).hostname, hosts[1]);
        await page.goto(confirmation);
        await fits('confirmed');
        const next = page.getByRole('link', {name: 'Continue setup', exact: true});
        await expect(next).toBeInViewport({ratio: 1});
        // A label can be present for assistive technology while visually
        // disappearing into the button when shared auth link styles win.
        const contrast = await next.evaluate(button => {
            const luminance = color => {
                const [r, g, b] = color.match(/\d+/g).map(n => Number(n) / 255)
                    .map(v => v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4);
                return 0.2126 * r + 0.7152 * g + 0.0722 * b;
            };
            const style = getComputedStyle(button);
            const text = luminance(style.color), fill = luminance(style.backgroundColor);
            return (Math.max(text, fill) + 0.05) / (Math.min(text, fill) + 0.05);
        });
        assert.ok(contrast >= 4.5, 'Continue setup should have readable contrast');
        await next.click();
        await page.waitForURL('**/workspace/create');
        await input('workspace_name').fill('Fictional pottery ' + width);
        await input('us_business').check();
        await fits('business');
        await expect(page.getByRole('button', {name: 'Start trial'})).toBeInViewport({ratio: 1});
        await submit('Start trial');
        await input('title').fill(title);
        if (width < 600) {
            // Reproduce reduced editing space and rotation while the description retains focus.
            await page.setViewportSize({width, height: 300});
            await input('description').tap();
            for (const name of ['title', 'description', 'variants[0][price]']) {
                await expect(input(name)).toHaveCSS('font-size', '16px');
            }
            for (const size of [{width, height: 300}, {width: 720, height: 335}]) {
                await page.setViewportSize(size);
                await fits('short product editor');
                await input('description').evaluate(field => field.scrollIntoView({block: 'center', behavior: 'instant'}));
                await expect(input('description')).toBeFocused();
                await expect.poll(() => input('description').evaluate(field => {
                    const bounds = field.getBoundingClientRect();
                    return document.elementFromPoint(bounds.left + 12, bounds.bottom - 6) === field;
                })).toBeTruthy();
            }
            await page.setViewportSize({width, height: 844});
        }
        await input('description').fill('Small batch fired clay.');
        await input('variants[0][price]').fill('27.50');
        await expect(input('title')).toHaveValue(title);
        await fits('add product');
        await submit('Save private draft');
        await page.getByRole('link', {name: 'Preview store', exact: true}).waitFor();
        await fits('saved product');
        const menu = page.getByRole('button', {name: 'Store menu', exact: true});
        const sections = page.locator('#store-management-links');
        if (width <= 800) {
            await expect(sections).toBeHidden();
            await menu.tap();
            await expect(menu).toHaveAttribute('aria-expanded', 'true');
        } else {
            await expect(menu).toBeHidden();
        }
        await expect(sections).toBeVisible();
        await expect(sections.locator('[aria-current="page"]')).toHaveText('Products');
        await expect(sections.getByRole('link', {name: 'Collections'})).toBeVisible();
        await expect(sections.getByRole('link', {name: 'Orders'})).toHaveCount(0);
        const heights = await sections.locator('a').evaluateAll(items => items.map(a => a.getBoundingClientRect().height));
        assert.ok(heights.every(height => height >= 44), 'Store links should have comfortable tap targets');
        await fits('store menu');
        if (width <= 800) {
            await page.keyboard.press('Escape');
            await expect(sections).toBeHidden();
            await expect(menu).toBeFocused();
        }
        await page.reload({waitUntil: 'domcontentloaded'});
        await expect(input('title')).toHaveValue(title);
        await expect(input('variants[0][price]')).toHaveValue('27.50');
        await expect(input('description')).toHaveValue('Small batch fired clay.');
        await input('title').fill(title + ' mug');
        await submit('Save private draft');
        await page.getByRole('link', {name: 'Preview store', exact: true}).click();
        await expect(page.getByText(title + ' mug', {exact: true}).first()).toBeVisible();
        await fits('store preview');
        if (width < 600) {
            await page.setViewportSize({width: 320, height: 640});
            await fits('compact store preview');
            await expect(page.getByText(title + ' mug', {exact: true}).first()).toBeInViewport({ratio: 1});
            await page.setViewportSize({width, height: 844});
        }
        await page.goBack();
        await page.reload({waitUntil: 'domcontentloaded'});
        await expect(input('title')).toHaveValue(title + ' mug');
        await expect(input('description')).toHaveValue('Small batch fired clay.');
        await expect(input('variants[0][price]')).toHaveValue('27.50');
        await page.getByRole('link', {name: 'Preview product', exact: true}).click();
        await expect(page.getByText(title + ' mug', {exact: true}).first()).toBeVisible();
        await fits('product preview');
        await expect(page.getByLabel('Option', {exact: true})).toHaveCount(0);
        await expect(page.locator('[data-variant-price]')).toHaveText('$27.50');
        await expect(page.locator('.retail-shopping-note')).toHaveCount(0);
        assert.deepEqual(errors, []);
    } catch (error) {
        console.log('Stage', width, new URL(page.url()).pathname.split('/').slice(0, 3).join('/'), 'errors', errors);
        console.log('Invalid fields', await page.locator('input:invalid, select:invalid, textarea:invalid').evaluateAll(inputs => inputs.map(input => input.name)));
        console.log('Alerts', await page.getByRole('alert').allTextContents());
        throw error;
    } finally {
        await context.unrouteAll({behavior: 'ignoreErrors'});
        await browser.close();
    }
}

test('a first-time Store merchant signs up, confirms, edits and previews a private product', async () => {
    const probe = createServer();
    probe.listen(0, '127.0.0.1');
    await once(probe, 'listening');
    const port = probe.address().port;
    await new Promise(resolve => probe.close(resolve));
    const dir = mkdtempSync(path.join(tmpdir(), 'eb-trial-'));
    const env = {
        ...process.env, APP_ENV: 'testing', APP_KEY: 'base64:MTIzNDU2Nzg5MDEyMzQ1Njc4OTAxMjM0NTY3ODkwMTI=', APP_DEBUG: 'false',
        APP_URL: 'https://theeverbranch.test', APP_CONFIG_CACHE: path.join(dir, 'config.php'), TENANCY_CANONICAL_BASE_DOMAIN: hosts[0],
        TENANCY_CANONICAL_PUBLIC_HOST: hosts[0], TENANCY_CANONICAL_LANDLORD_HOST: hosts[1], TENANCY_CANONICAL_SCHEME: 'https',
        SESSION_DOMAIN: '.theeverbranch.test', SESSION_SHARE_CANONICAL_SUBDOMAINS: 'true', SESSION_SECURE_COOKIE: 'true', SESSION_DRIVER: 'database',
        STORE_FIXTURE_DIR: dir, DB_CONNECTION: 'sqlite', DB_DATABASE: path.join(dir, 'merchant.sqlite'), DB_URL: '', DATABASE_URL: '',
        CACHE_STORE: 'array', MAIL_MAILER: 'array', LOG_CHANNEL: 'null', QUEUE_CONNECTION: 'sync', BCRYPT_ROUNDS: '4',
        MANAGED_WEBSITE_EDITOR_ENABLED: 'true', MANAGED_WEBSITE_PUBLISHING_ENABLED: 'false', MANAGED_WEBSITE_COMMERCE_ENABLED: 'false',
        EVERBRANCH_SELF_SERVICE_REGISTRATION_ENABLED: 'true', EVERBRANCH_SELF_SERVICE_TRIAL_ENABLED: 'true',
    };
    let server;
    try {
        writeFileSync(env.DB_DATABASE, '');
        execFileSync(php, ['tests/e2e/fixtures/store-merchant-router.php', 'prepare'], {env, cwd: root, stdio: 'pipe'});
        server = spawn(php, ['-S', '127.0.0.1:' + port, '-t', 'public', 'tests/e2e/fixtures/store-merchant-router.php'], {cwd: root, env, stdio: 'ignore'});
        await once(server, 'spawn');
        await journey(webkit, 390, port, dir);
        await journey(chromium, 1280, port, dir);
        execFileSync(php, ['tests/e2e/fixtures/store-merchant-router.php', 'verify'], {env, cwd: root, stdio: 'pipe'});
    } finally {
        if (server && server.exitCode === null && server.signalCode === null) {
            const closed = once(server, 'close');
            server.kill();
            await closed;
        }
        rmSync(dir, {recursive: true, force: true, maxRetries: 5});
        assert.equal(existsSync(dir), false);
    }
});
