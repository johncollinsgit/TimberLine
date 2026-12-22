// Build Vite and run PurchaseHistoryTest with MAKER_HISTORY_FIXTURES=1 first.
// The HTTP suite exercises persistence. The browsers submit only to intercepted fixture routes.
import { chromium, webkit } from '@playwright/test';
import { readFileSync, statSync } from 'node:fs';
import { resolve, sep } from 'node:path';
import assert from 'node:assert/strict';

const origin = 'https://marketsandmakers.test';
const home = '/account/purchases';
const root = resolve('public');
const snapshots = resolve('storage/framework/testing/basket-review');

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [320, 390, 768, 1440]) {
            const touch = width < 1024;
            const page = await browser.newPage({ viewport: { width, height: 844 }, hasTouch: touch, serviceWorkers: 'block' });
            const errors = [], forms = [];
            page.setDefaultTimeout(5000);
            page.on('pageerror', error => errors.push(error.message));
            await page.route('**/*', route => {
                const request = route.request(), url = new URL(request.url());
                if (url.origin !== origin) return route.abort();
                const show = name => route.fulfill({ contentType: 'text/html', body: readFileSync(resolve(snapshots, 'history-' + name + '.html')) });
                if (request.method() === 'POST' && request.isNavigationRequest()) {
                    forms.push([url.pathname, new URLSearchParams(request.postData())]);
                    return show('shops');
                }
                if (url.pathname === home) return show(url.searchParams.has('maker') ? 'claim' : url.searchParams.has('find') ? 'search' : 'shops');
                if (url.pathname === '/makers/ash-studio' && url.search === '?section=products') return show('profile');
                if (url.pathname.startsWith('/account/shop-orders/')) return show('receipt');
                const file = resolve(root, '.' + url.pathname);
                if (file.startsWith(root + sep) && statSync(file, { throwIfNoEntry: false })?.isFile()) return route.fulfill({ path: file });
                return route.abort();
            });
            const press = locator => touch ? locator.tap() : locator.click();
            const fit = async () => {
                await page.evaluate(() => document.fonts.ready);
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), page.url() + ' overflow at ' + width);
                assert.deepEqual(await page.locator('.maker-history .button').evaluateAll(nodes =>
                    nodes.filter(node => node.getBoundingClientRect().height < 44).map(node => node.innerText)), []);
            };
            await page.goto(origin + home);
            await fit();
            const receipt = page.getByRole('link', { name: 'Receipt', exact: true });
            assert.equal(await receipt.count(), 1);
            await press(receipt);
            await page.getByText('Order #1042').waitFor();
            assert.match(await page.locator('article').first().innerText(), /Speckled cup.*Sage.*Qty 2[\s\S]+Stoneware saucer.*Ivory/);
            await fit();
            await page.goto(origin + home);
            await press(page.getByRole('link', { name: 'Shop again at Ash Studio' }));
            await page.locator('#maker-goods a[href$="/products/clay-mug"]').waitFor();
            assert.equal(page.url(), origin + '/makers/ash-studio?section=products#maker-goods');
            await page.goto(origin + home);
            await page.getByRole('searchbox', { name: 'Maker name' }).fill('Ash');
            await press(page.locator('.mh-lookup button'));
            await page.waitForURL(origin + home + '?find=Ash');
            await fit();
            await press(page.locator('.mh-match'));
            const maker = await page.locator('input[name=maker]').inputValue();
            assert.equal(new URL(page.url()).searchParams.get('maker'), maker);
            await fit();
            await page.locator('select[name=source]').selectOption('wix');
            await page.locator('input[name=reference]').fill('AB-421');
            await page.locator('input[name=purchased]').fill('2025-12-10');
            await page.locator('input[name=product]').fill('Copper kettle');
            const consent = page.locator('.mh-consent input');
            assert.equal(await consent.isChecked(), false);
            await press(page.locator('.mh-claim button'));
            assert.equal(forms.length, 0);
            await press(consent);
            await press(page.locator('.mh-claim button'));
            await page.getByText('Waiting for maker confirmation').waitFor();
            assert.equal(forms[0][0], home);
            const submitted = forms[0][1];
            submitted.delete('_token');
            assert.deepEqual(Object.fromEntries(submitted), { maker, source: 'wix', reference: 'AB-421', purchased: '2025-12-10', product: 'Copper kettle', consent: '1' });
            await press(page.getByRole('button', { name: 'Cancel request' }));
            await page.waitForURL(url => url.pathname.startsWith(home + '/'));
            assert.equal(forms.length, 2);
            assert.equal(forms[1][1].get('_method'), 'DELETE');
            assert.deepEqual(errors, []);
            await page.close();
            console.log(engine.name(), width, 'purchase history passed');
        }
    } finally {
        await browser.close();
    }
}
