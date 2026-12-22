// Build Vite and run BasketEventApplicationTest with BASKET_PREVIEW_FIXTURES=1.
// Browser submissions stay in the fixture router. Pest exercises storage and delivery.
import {chromium, webkit} from '@playwright/test';
import assert from 'node:assert/strict';
import {existsSync, readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';

const root = resolve('public') + sep;
const fixture = name => readFileSync('storage/framework/testing/basket-review/' + name + '.html', 'utf8');
const base = 'https://marketsandmakers.test';
const entry = fixture('event-apply');
const form = fixture('application-form');
const review = fixture('application-review');
const popup = fixture('application-popup');
const notices = fixture('organizer-application-notices');
const focused = fixture('organizer-application-focused');
const output = process.env.APPLICATION_FOCUS_OUTPUT;

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        const page = await browser.newPage({reducedMotion: 'reduce', serviceWorkers: 'block'});
        let payload;
        page.setDefaultTimeout(6000);
        await page.route('**/*', async route => {
            const request = route.request();
            const url = new URL(request.url());
            if (url.origin === base && request.isNavigationRequest()) {
                let body;
                if (url.pathname === '/event-apply') body = entry;
                if (url.pathname === '/application-popup') body = popup;
                if (url.pathname === '/account/notifications') body = notices;
                if (/^\/organizer\/markets\/\d+\/applications$/.test(url.pathname) && url.searchParams.has('application')) body = focused;
                if (/^\/markets\/\d+\/apply$/.test(url.pathname) && url.searchParams.has('maker')) body = form;
                if (request.method() === 'POST' && /^\/markets\/\d+\/apply\/\d+$/.test(url.pathname)) {
                    payload = new URLSearchParams(request.postData());
                    body = review;
                }
                if (body) return route.fulfill({contentType: 'text/html; charset=UTF-8', body});
            }
            const file = resolve('public', '.' + url.pathname);
            if (request.method() === 'GET' && file.startsWith(root) && existsSync(file) && statSync(file).isFile()) {
                return route.fulfill({path: file, headers: {'Access-Control-Allow-Origin': '*'}});
            }
            return route.abort();
        });
        const measure = async selector => {
            const issues = await page.locator(selector).evaluate(async node => {
                await document.fonts.ready;
                const warnings = document.documentElement.scrollWidth > innerWidth + 1 ? ['page overflow'] : [];
                for (const item of node.querySelectorAll('a, button, input, label, summary, textarea, select, strong')) {
                    if (!item.getClientRects().length) continue;
                    const bounds = item.getBoundingClientRect();
                    if (bounds.left < -1 || bounds.right > innerWidth + 1 ||
                        (item.matches('a, button, label.check') && bounds.height < 40)) warnings.push(item.outerHTML.slice(0, 60));
                }
                return warnings;
            });
            assert.deepEqual(issues, [], engine.name() + ': ' + selector + ' ' + issues);
        };

        for (const width of [320, 390, 768, 1440]) {
            await page.setViewportSize({width, height: 844});
            await page.goto(base + '/event-apply');
            await measure('.mb-event-apply');
            await page.getByRole('link', {name: 'Apply as a maker', exact: true}).click();
            await measure('.mb-apply');
            await page.selectOption('select[name=category]', 'Paper');
            await page.fill('[name=answer]', 'A tabletop press');
            for (const key of ['alert_email', 'alert_text', 'agree']) {
                assert.equal(await page.isChecked('[name=' + key + ']'), false);
                await page.check('[name=' + key + ']');
            }
            payload = null;
            await page.getByRole('button', {name: 'Send application'}).click();
            await page.getByRole('button', {name: 'Save alerts'}).waitFor();
            assert.equal(payload?.get('action'), 'submit');
            for (const key of ['alert_email', 'alert_text', 'agree']) assert.equal(payload?.get(key), '1');
            await measure('.mb-apply');
            await page.goto(base + '/application-popup');
            await measure('.mb-apply');
            await page.goto(base + '/account/notifications');
            const card = page.locator('.mm-notifications li').filter({hasText: 'Linwood Studio applied'});
            const open = card.getByRole('link', {name: 'Review application'});
            await measure('.mm-notifications');
            assert.ok(await open.evaluate(button => button.getBoundingClientRect().height >= 44));
            const capture = output && engine === chromium && [390, 1440].includes(width);
            if (capture) await page.screenshot({path: output + '-inbox-' + width + '.png', animations:'disabled'});
            const target = new URL(await open.getAttribute('href'));
            const maker = target.searchParams.get('application');
            assert.equal(target.hash, '#application-' + maker);
            await open.click();
            const selected = page.locator(target.hash);
            assert.equal(await selected.getAttribute('open'), '');
            assert.match(await selected.locator('summary').first().innerText(), /Linwood Studio/);
            assert.equal(await page.locator('.review-entry[open]').count(), 1);
            assert.ok(await selected.getByRole('button', {name: 'Offer a space'}).isVisible());
            await measure('#review');
            const search = page.getByRole('searchbox', {name: 'Find a shop'});
            await search.fill('does not match');
            assert.ok(await page.getByText('No applications match those filters.').isVisible());
            await search.clear();
            assert.ok(await selected.getByRole('button', {name: 'Offer a space'}).isVisible());
            if (capture) await page.screenshot({path: output + '-selected-' + width + '.png', animations:'disabled'});
            console.log(engine.name(), width, 'application, inbox link and focused organizer review passed');
        }
    } finally {
        await browser.close();
    }
}
