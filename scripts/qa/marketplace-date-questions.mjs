// Export the isolated MarketApplicationsTest pages with DATE_QUESTION_FIXTURES=1.
import {chromium, webkit} from '@playwright/test';
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';

const assets = resolve('public') + sep;
const fixture = name => readFileSync(`storage/framework/testing/basket-review/date-questions-${name}.html`, 'utf8');
const pages = Object.fromEntries(['editor', 'saved', 'maker', 'submitted'].map(name => [name, fixture(name)]));
const settings = new URL(pages.editor.match(/action="([^"]+\/applications\/settings)"/)[1]);
const editor = settings.href.replace(/\/settings$/, '');
const submit = new URL(pages.maker.match(/action="([^"]+\/apply\/\d+\?popup=1)"/)[1]);
const maker = submit.href.replace(/\/(\d+)\?popup=1$/, '?maker=$1&popup=1');

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        for (const width of [320, 390, 768, 1440]) {
            const page = await browser.newPage({viewport:{width, height:820}, hasTouch:width < 768,
                reducedMotion:'reduce', serviceWorkers:'block'});
            page.setDefaultTimeout(6000);
            const errors = [];
            let saved, answers;
            let baseline = false;
            page.on('pageerror', error => errors.push(error.message));
            await page.route('**/*', async route => {
                const request = route.request();
                const url = new URL(request.url());
                if (request.isNavigationRequest() && url.origin === settings.origin) {
                    if (request.method() === 'POST' && url.href === settings.href) {
                        saved = new URLSearchParams(request.postData());
                        return route.fulfill({contentType:'text/html; charset=UTF-8', body:pages.saved});
                    }
                    if (request.method() === 'POST' && url.href === submit.href) {
                        answers = new URLSearchParams(request.postData());
                        return route.fulfill({contentType:'text/html; charset=UTF-8', body:pages.submitted});
                    }
                    if (url.href === editor) {
                        const body = baseline ? fixture('baseline') : pages[saved ? 'saved' : 'editor'];
                        return route.fulfill({contentType:'text/html; charset=UTF-8', body});
                    }
                    if (url.href === maker) {
                        return route.fulfill({contentType:'text/html; charset=UTF-8', body:pages[answers ? 'submitted' : 'maker']});
                    }
                }
                if (request.method() !== 'GET') return route.abort();
                const file = resolve('public', '.' + decodeURIComponent(url.pathname));
                if (file.startsWith(assets) && statSync(file, {throwIfNoEntry:false})?.isFile()) {
                    return route.fulfill({path:file, headers:{'Access-Control-Allow-Origin':'*'}});
                }
                return route.abort();
            });
            const capture = async stage => {
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                if (engine === chromium && process.env.DATE_QUESTION_OUTPUT && [390, 1440].includes(width)) {
                    await page.evaluate(() => document.fonts.ready);
                    await page.screenshot({path:`${process.env.DATE_QUESTION_OUTPUT}-${stage}-${width}.png`, animations:'disabled'});
                }
            };
            if (process.env.DATE_QUESTION_BASELINE) {
                baseline = true;
                await page.goto(editor);
                await page.locator('#settings > summary').click();
                await page.locator('.call-builder').evaluate(node => node.scrollIntoView({block:'start'}));
                await capture('before');
                baseline = false;
            }
            await page.goto(editor);
            await page.getByRole('link', {name:'Application settings'}).click();
            const preview = page.getByRole('button', {name:'Preview questions'});
            const save = page.getByRole('button', {name:'Save this date'});
            await page.getByRole('radio', {name:'Apply on another site'}).check();
            assert.equal(await preview.isVisible(), false);
            await page.getByRole('radio', {name:'Apply here'}).check();
            assert.equal(await page.locator('.call-group[open]').count(), 0);
            await page.locator('.call-builder').evaluate(node => node.scrollIntoView({block:'center'}));
            const bounds = await save.boundingBox();
            assert.ok(bounds.height >= 44 && bounds.y >= 0 && bounds.y + bounds.height <= 820);
            await capture('editor');

            const technique = page.locator('#ask-process');
            await page.locator('.call-group').filter({has:technique}).locator('summary').click();
            await technique.selectOption('required');
            const suggestions = page.locator('.call-presets');
            await suggestions.locator('summary').click();
            await suggestions.getByRole('button', {name:'Craft market'}).click();
            await suggestions.getByRole('button', {name:'Undo suggestions'}).click();
            assert.equal(await technique.inputValue(), 'required');
            assert.equal(await page.locator('#ask-biography').inputValue(), 'optional');
            await page.getByRole('button', {name:'Add another question'}).click();
            await page.locator('input[name="extra_questions[0]"]').fill('How wide is your display?');
            await preview.click();
            const dialog = page.getByRole('dialog', {name:'Questions for makers'});
            assert.deepEqual(await dialog.locator('li').allTextContents(), [
                'Short artist or business biographyOptional', 'Materials and techniquesRequired',
                'How wide is your display?Required', 'How do you print?Required',
            ]);
            assert.equal(saved, undefined);
            const box = await dialog.boundingBox();
            assert.ok(box.y >= 12 && box.y + box.height <= 809, `${engine.name()} ${width}: ${JSON.stringify(box)}`);
            if (width >= 768) assert.ok(Math.abs(box.y + box.height / 2 - 410) < 2);
            await capture('preview');
            await dialog.getByRole('button', {name:'Close'}).click();
            assert.equal(await dialog.count(), 0);
            await save.click();
            await page.locator('input[name=revision][value="2"]').waitFor({state:'attached'});
            assert.equal(saved.get('requirements[process]'), 'required');
            assert.equal(saved.get('requirements[biography]'), 'optional');
            assert.equal(saved.get('extra_questions[0]'), 'How wide is your display?');

            await page.goto(maker);
            await page.locator('select[name=category]').selectOption('Paper');
            const shopDetails = page.locator('.shop-details');
            await shopDetails.locator('summary').click();
            assert.equal(await shopDetails.locator('[name=statement]').isVisible(), true);
            await shopDetails.locator('summary').click();
            await page.locator('[name="answers[process]"]').fill('Hand-pulled prints');
            await page.locator('[name="extra_answers[0]"]').fill('Four feet');
            await page.locator('[name=answer]').fill('Wood blocks');
            assert.equal(await page.locator('[name=statement]').inputValue(), 'Fibres');
            await page.locator('[name=agree]').check();
            await page.locator('[name="answers[process]"]').evaluate(node => node.scrollIntoView({block:'center'}));
            await capture('maker');
            await page.getByRole('button', {name:'Send application'}).click();
            await page.getByText('Application sent').waitFor();
            assert.equal(answers.get('call_revision'), '2');
            assert.equal(answers.get('statement'), 'Fibres');
            assert.equal(answers.get('answers[process]'), 'Hand-pulled prints');
            assert.equal(answers.get('extra_answers[0]'), 'Four feet');
            assert.deepEqual(errors, []);
            await page.close();
        }
        console.log(`${engine.name()} verified organizer preview, save and maker popup at four widths`);
    } finally {
        await browser.close();
    }
}
