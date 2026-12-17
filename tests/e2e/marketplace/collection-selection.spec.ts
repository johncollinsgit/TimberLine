import { expect, test } from '@playwright/test';
import { readFileSync } from 'node:fs';

test('private preview selects only matching products even in a collapsed collection', async ({ page }) => {
    // Keep the actual picker script and model only the fields that come from the private catalog.
    const picker = readFileSync('resources/views/marketplace/partials/bring-picker.blade.php', 'utf8');
    const cards = ['Cedar', 'Pine'].map(name => `
        <article class="bring-card" data-categories='["scents"]'>
            <input type="checkbox" data-group>${name}
            <details class="bring-variants"><summary><span data-option-count></span></summary>
                <label class="bring-option"><input type="checkbox" name="selected[]" value="${name}-1"></label>
                <label class="bring-option"><input type="checkbox" name="selected[]" value="${name}-2"></label>
            </details>
        </article>`).join('');
    await page.route('**/*', route => route.fulfill({ json: { revision: 'local' } }));
    await page.setContent(`
        <div class="bring"><div class="bring-picker-head"><button data-search-toggle aria-expanded="false">Search</button></div>
        <form id="bring-picker">
            <div data-filters><div class="bring-filter"><input id="bring-search"><select id="bring-show"></select></div></div>
            <label><input type="checkbox" id="bring-all"></label><span id="bring-matches"></span>
            <div data-collection="scents"><input type="checkbox" data-collection-check>
                <details><summary><strong>Scents</strong><span data-products></span><span data-chosen></span></summary>
                <div class="bring-grid"></div></details>
            </div>
            <div data-source>${cards}</div>
            <div class="bring-rail"><span id="bring-count"></span><span id="bring-status"></span>
                <button type="button" id="bring-undo">Undo</button><button value="review">Review</button>
            </div>
        </form></div>${picker}`);
    await page.getByRole('button', { name: 'Search' }).click();
    await page.locator('#bring-search').fill('Cedar');
    await expect(page.locator('[data-products]')).toHaveText('1 match');
    await page.locator('[data-collection-check]').check();
    await expect(page.locator('#bring-count')).toHaveText('2 chosen');
    await expect(page.locator('[data-source] input[value^="Pine"]:checked')).toHaveCount(0);
    await page.locator('#bring-search').clear();
    await expect(page.locator('[data-collection-check]')).toHaveJSProperty('indeterminate', true);
    await page.locator('#bring-undo').click();
    await expect(page.locator('#bring-count')).toHaveText('0 chosen');
});

test('Shopify collection review excludes products hidden by search', async ({ page }) => {
    const products = ['Cedar', 'Pine'].map((title, id) => ({
        id: String(id), title, variants: [{ id: String(id), title: 'Small', price: '10.00', available: true }],
    }));
    await page.route('**/*', route => route.fulfill({
        headers: { 'Access-Control-Allow-Origin': '*' },
        json: { products, review: 'test', next: null, oversize: [] },
    }));
    await page.setContent(`
        <div data-static-chooser></div><section data-catalog-collections data-source="https://store.test/shop" data-limit="20" hidden>
            <button data-search-toggle></button><button data-size></button><input data-find-group><div data-zero></div>
            <section data-group-id="1">
                <input type="checkbox" data-entire aria-label="Select Scents collection">
                <button data-expand><strong>Scents</strong><small data-total>2 products</small></button>
                <div data-inside hidden></div><p data-feedback></p>
            </section>
            <form><button type="button" data-undo></button><button type="button" data-clear></button>
                <span data-picked></span><button type="button" data-check>Review</button>
                <dialog><h2></h2><ul></ul><input type="checkbox" name="confirm_collection"><button type="button" data-close></button>
                <button type="submit"></button></dialog>
            </form>
        </section>`);
    await page.addScriptTag({ path: 'resources/js/marketplace-collections.js' });
    await page.locator('[data-expand]').click();
    await page.locator('input[type=search]').fill('Cedar');
    await page.locator('[data-entire]').check();
    await expect(page.locator('[data-picked]')).toHaveText('1 chosen');
    await page.locator('[data-check]').click();
    await expect(page.locator('dialog')).toContainText('Cedar');
    await expect(page.locator('dialog')).not.toContainText('Pine');
});
