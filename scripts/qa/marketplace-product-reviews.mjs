// Render ProductReviewsTest with BASKET_PREVIEW_FIXTURES=1. Route every request locally.
// Pest exercises the actual writes and transitions. This checks the resulting pages and form payloads.
import {chromium, webkit} from '@playwright/test';
import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';
import {resolve, sep} from 'node:path';

const assets = resolve('public');
const fixture = name => readFileSync('storage/framework/testing/basket-review/review-' + name + '.html', 'utf8');
const receipt = fixture('receipt');
const form = fixture('form');
const reviewUrl = new URL(receipt.match(/href="([^"]+\/lines\/\d+\/review)"/)[1]);
const orderUrl = new URL(reviewUrl.href.split('/lines/')[0]);
const productUrl = new URL('/products/cup', orderUrl);
const login = fixture('signed-out-after');

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        const page = await browser.newPage({hasTouch:true, reducedMotion:'reduce', serviceWorkers:'block'});
        const errors = [];
        const submissions = [];
        const reports = [];
        const attempts = [];
        const signIns = [];
        let expireReview = false;
        let supportSession = 'ready';
        let state = 'form';
        page.setDefaultTimeout(5000);
        page.on('pageerror', error => errors.push(error.message));
        await page.route('**/*', async route => {
            const request = route.request();
            const url = new URL(request.url());
            if (request.method() === 'POST' && url.href === orderUrl.origin + '/help') {
                const data = await new Response(request.postDataBuffer(), {
                    headers:{'content-type':request.headers()['content-type']},
                }).formData();
                reports.push(data);
                if (reports.length === 1) return route.abort();
                if (reports.length === 2) {
                    supportSession = 'expired';
                    return route.fulfill({status:419, json:{}});
                }
                return route.fulfill({status:200, json:{reference:'MM-810'}});
            }
            if (request.resourceType() === 'fetch' && url.href === reviewUrl.href) {
                if (supportSession === 'expired') {
                    if (engine === webkit) return route.fulfill({status:403, json:{}});
                    return route.fulfill({status:302, headers:{Location:'/account?role=customer'}});
                }
                let page = form.replace(
                    /(<form class="stack"[^>]+data-private-order-help[^>]*>\s*<input type="hidden" name="_token" value=")[^"]+/, '$1qa-fresh-token');
                if (supportSession === 'mismatch') page = page.replace(/data-private-order-help="[^"]+"/, 'data-private-order-help="another-member"');
                return route.fulfill({status:supportSession === 'different' ? 404 : 200, contentType:'text/html', body:page});
            }
            if (request.isNavigationRequest() && url.origin === orderUrl.origin) {
                if (url.pathname === '/review-baseline') {
                    return route.fulfill({status:403, contentType:'text/html', body:fixture('signed-out-before')});
                }
                if (request.method() === 'POST' && url.pathname === '/account/password') {
                    signIns.push(new URLSearchParams(request.postData()));
                    return route.fulfill({contentType:'text/html', body:form});
                }
                if (request.method() === 'POST' && url.pathname === reviewUrl.pathname && expireReview) {
                    expireReview = false;
                    attempts.push(request);
                    return route.fulfill({contentType:'text/html', body:login});
                }
                if (request.method() === 'POST') {
                    submissions.push([url.pathname, new URLSearchParams(request.postData())]);
                    if (url.pathname === reviewUrl.pathname) {
                        state = submissions.at(-1)[1].has('revision') ? 'correction-pending' : 'pending';
                    }
                }
                if (state === 'correction-status' && url.pathname === reviewUrl.pathname && url.searchParams.has('edit')) {
                    return route.fulfill({contentType:'text/html', body:fixture('correction-edit')});
                }
                const body = url.pathname === productUrl.pathname ? fixture(state === 'other' ? 'other' : 'focused') :
                    url.pathname === orderUrl.pathname ? receipt : state === 'form' ? form : fixture(state);
                return route.fulfill({contentType:'text/html', body});
            }
            if (request.method() !== 'GET') return route.abort();
            if (['xhr','fetch'].includes(request.resourceType())) return route.fulfill({json:{}});
            const file = resolve(assets, '.' + decodeURIComponent(url.pathname));
            if (file.startsWith(assets + sep) && statSync(file, {throwIfNoEntry:false})?.isFile()) {
                return route.fulfill({path:file, headers:{'Access-Control-Allow-Origin':'*'}});
            }
            return route.abort();
        });
        const fits = async () => {
            await page.evaluate(() => document.fonts.ready);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
        };
        for (const width of [320, 390, 768, 1440]) {
            reports.length = 0;
            submissions.length = 0;
            attempts.length = 0;
            signIns.length = 0;
            supportSession = 'ready';
            const capture = async stage => {
                if (engine === chromium && process.env.REVIEW_OUTPUT) {
                    await page.waitForTimeout(250); // Let the browser's transient tap highlight fade.
                    await page.screenshot({path:process.env.REVIEW_OUTPUT + '-' + stage + '-' + width + '.png', fullPage:true});
                }
            };
            state = 'form';
            await page.setViewportSize({width, height:844});
            if (process.env.REVIEW_OUTPUT && statSync('storage/framework/testing/basket-review/review-signed-out-before.html', {throwIfNoEntry:false})) {
                assert.equal((await page.goto(orderUrl.origin+'/review-baseline')).status(), 403);
                await capture('signed-out-before');
            }
            await page.goto(orderUrl.href);
            await fits();
            const actions = page.locator('.review-pair');
            const review = actions.getByRole('link', {name:/Review item/});
            const returns = actions.locator('summary');
            const [left, right] = await Promise.all([review.boundingBox(), returns.boundingBox()]);
            assert.ok(Math.abs(left.y - right.y) <= 1 && Math.abs(left.width - right.width) <= 1);
            assert.ok(left.height >= 44 && right.height >= 44 && left.x + left.width < right.x);
            assert.equal(await returns.evaluate(item => getComputedStyle(item, '::after').borderBottomWidth), '2px');
            await returns.tap();
            await actions.getByRole('textbox').fill('Private return details');
            await fits();
            await returns.tap();
            await review.tap();
            await page.locator('.write-review').waitFor();
            await fits();
            assert.equal(await page.getByRole('radio').count(), 5);
            assert.ok(await page.getByRole('radio').evaluateAll(radios => radios.every(item =>
                !item.checked && item.offsetWidth >= 44 && item.offsetHeight >= 44)));
            await page.getByRole('radio', {name:'5 stars'}).tap();
            await page.getByRole('radio', {name:'1 star', exact:true}).tap();
            assert.equal(await page.locator('.review-stars input:checked').inputValue(), '1');
            await page.locator('#review-body').fill('The handle was too small for me.');
            const panel = page.locator('.order-problem');
            const message = panel.locator('textarea');
            await capture('ready');
            await panel.locator('summary').tap();
            await message.fill('The handle broke in transit. Please help.');
            await fits();
            await capture('open');
            await panel.getByRole('button', {name:'Send to support'}).tap();
            await panel.getByText(/confirm delivery/).waitFor();
            assert.equal(await message.inputValue(), 'The handle broke in transit. Please help.');
            await panel.getByRole('button', {name:'Try again'}).tap();
            await panel.getByRole('status').waitFor();
            await capture('support-expired');
            const resume = panel.getByRole('link', {name:'Sign in',exact:true});
            await resume.waitFor();
            assert.equal(await resume.getAttribute('href'), reviewUrl.href);
            assert.equal(await resume.getAttribute('target'), '_blank');
            const tryAgain = panel.getByRole('button', {name:'Try again'});
            const [signInBox, retryBox] = await Promise.all([resume.boundingBox(), tryAgain.boundingBox()]);
            assert.ok(signInBox.height >= 44 && retryBox.height >= 44 && signInBox.y === retryBox.y && signInBox.x < retryBox.x);
            await tryAgain.tap();
            await panel.getByText('Sign in, then return to this tab and try again.',{exact:false}).waitFor();
            assert.equal(reports.length, 2);
            supportSession = 'different';
            await tryAgain.tap();
            await panel.getByText('This order isn’t available to the signed-in account.',{exact:false}).waitFor();
            assert.equal(reports.length, 2);
            supportSession = 'mismatch';
            await tryAgain.tap();
            await panel.getByText('Sign in, then return to this tab and try again.',{exact:false}).waitFor();
            assert.equal(reports.length, 2);
            assert.equal(await message.inputValue(), 'The handle broke in transit. Please help.');
            assert.equal(await page.evaluate(() => JSON.stringify(sessionStorage).includes('The handle broke in transit')), false);
            supportSession = 'ready';
            await tryAgain.tap();
            await panel.getByText(/Reference MM-810/).waitFor();
            assert.ok(await message.isHidden());
            assert.equal(await message.inputValue(), '');
            assert.equal(reports.length, 3);
            assert.deepEqual([...reports[0]], [...reports[1]]);
            assert.equal(reports[2].get('_token'), 'qa-fresh-token');
            reports[2].set('_token', reports[0].get('_token'));
            assert.deepEqual([...reports[2]], [...reports[0]]);
            assert.deepEqual([...reports[2].keys()].sort(), ['_token','message','order_id','order_line_id','request_id','topic']);
            assert.equal(reports[2].get('order_line_id'), reviewUrl.pathname.split('/').at(-2));
            assert.equal(reports[2].get('message'), 'The handle broke in transit. Please help.');
            assert.equal(await page.locator('#review-body').inputValue(), 'The handle was too small for me.');
            assert.equal(await page.getByRole('checkbox').isChecked(), false);
            await fits();
            await capture('sent');
            const submit = page.getByRole('button', {name:'Submit public review'});
            await submit.tap();
            assert.equal(submissions.length, 0);
            expireReview = true;
            await page.locator('.review-consent input').check();
            await submit.tap();
            await page.getByText('Sign in to return to your review.').waitFor();
            await fits();
            await capture('signed-out-after');
            const password = page.locator('form[action$="/account/password"]');
            await password.getByLabel('Email address').fill('fixture-reviewer@example.test');
            await password.getByLabel('Password', {exact:true}).fill('fixture-only');
            await password.getByRole('button', {name:'Sign in', exact:true}).tap();
            await page.getByText('Draft restored. Confirm before posting.').waitFor();
            assert.equal(attempts.length,1);
            assert.equal(signIns.length,1);
            assert.match(signIns[0].get('return_to'), /^review-\d+-\d+$/);
            assert.equal(signIns[0].has('body'),false);
            assert.equal(signIns[0].has('public_review'),false);
            assert.equal(await page.locator('#review-body').inputValue(),'The handle was too small for me.');
            assert.equal(await page.locator('.review-stars input:checked').inputValue(),'1');
            assert.equal(await page.locator('.review-consent input').isChecked(),false);
            await capture('restored');
            await submit.tap();
            assert.equal(submissions.length,0);
            await page.getByRole('checkbox').tap();
            await submit.tap();
            await page.getByText('Awaiting moderation').waitFor();
            await page.waitForFunction(() => !sessionStorage.getItem('marketplace-product-review'));
            await fits();
            const [[path, fields]] = submissions;
            assert.equal(path, reviewUrl.pathname);
            assert.deepEqual([...fields.keys()].sort(), ['_token','body','public_review','rating']);
            assert.equal(fields.get('rating'), '1');
            assert.equal(fields.get('body'), 'The handle was too small for me.');
            state = 'published';
            await page.goto(reviewUrl.href);
            await page.getByText('Review stamp earned', {exact:false}).waitFor();
            await page.locator('.review-sheet summary').tap();
            assert.ok(await page.getByRole('button', {name:'Remove permanently'}).isVisible());
            await page.getByRole('link', {name:'View order'}).tap();
            await page.locator('.order-problem summary').tap();
            assert.equal(await message.inputValue(), '');
            await message.fill('Private receipt problem');
            await panel.getByRole('button', {name:'Send to support'}).tap();
            await panel.getByText(/Reference MM-810/).waitFor();
            assert.equal(reports.length, 4);
            const receiptReport = reports.at(-1);
            assert.equal(receiptReport.has('order_line_id'), false);
            assert.equal(receiptReport.get('order_id'), reports[1].get('order_id'));
            assert.notEqual(receiptReport.get('request_id'), reports[1].get('request_id'));
            assert.ok(await message.isHidden());
            await page.goto(reviewUrl.href);
            const view = page.getByRole('link', {name:'View my public review'});
            const target = new URL(await view.getAttribute('href'));
            assert.equal(target.hash, '#product-review-' + target.searchParams.get('review'));
            await view.tap();
            await page.waitForURL(target.href);
            await page.locator('dialog.mm-gallery').waitFor({state:'attached'});
            const own = page.locator('.review-entry:target');
            await own.getByText('The handle was too small for me.').waitFor();
            assert.equal(await own.getByText('Report review').count(),0);
            await page.getByRole('link',{name:'Newer reviews'}).waitFor();
            const manage = own.getByRole('link',{name:'Manage my review'});
            assert.ok((await manage.boundingBox()).height>=44);
            assert.ok((await manage.getAttribute('href')).endsWith('/account/reviews/'+target.searchParams.get('review')));
            await manage.tap();
            await page.getByText('Review stamp earned', {exact:false}).waitFor();
            await fits();
            state = 'refunded';
            await page.goto(reviewUrl.href);
            await page.getByText(/No stamp for a fully refunded item/).waitFor();
            assert.equal(await page.locator('.review-stamp').count(),0);
            await fits();
            state = 'other';
            await page.goto(productUrl.href+'#product-reviews');
            await page.locator('dialog.mm-gallery').waitFor({state:'attached'});
            assert.equal(await page.getByText('Manage my review').count(),0);
            assert.equal(await page.getByText(/fully refunded/).count(),0);
            await page.locator('.review-entry summary').tap();
            await page.locator('.review-entry select').selectOption('privacy');
            await fits();
            await Promise.all([
                page.waitForResponse(response => response.request().method() === 'POST' && response.url().endsWith('/report')),
                page.getByRole('button', {name:'Send report'}).tap(),
            ]);
            await page.waitForURL(/\/product-reviews\/\d+\/report$/);
            await page.locator('dialog.mm-gallery').waitFor({state:'attached'});
            assert.equal(submissions.length, 2);
            assert.match(submissions[1][0], /^\/product-reviews\/\d+\/report$/);
            assert.equal(submissions[1][1].get('reason'), 'privacy');
            if (process.env.REVIEW_CORRECTION_BASELINE) {
                state = 'correction-before';
                await page.goto(reviewUrl.href);
                await page.getByText('Personal information', {exact:true}).waitFor();
                assert.equal(await page.getByRole('link', {name:'Edit and resubmit'}).count(), 0);
                await capture('correction-before');
            }
            state = 'correction-status';
            await page.goto(reviewUrl.href);
            const correct = page.getByRole('link', {name:'Edit and resubmit'});
            assert.ok((await correct.boundingBox()).height >= 44);
            await fits();
            await capture('correction-status');
            await correct.tap();
            const submitCorrection = page.getByRole('button', {name:'Resubmit review'});
            const correctionConsent = page.getByRole('checkbox', {name:'Publish without my name after moderation.'});
            const body = page.locator('#review-body');
            await submitCorrection.waitFor();
            assert.equal(await correctionConsent.isChecked(), false);
            assert.equal(await page.getByRole('radio', {name:'1 star', exact:true}).isChecked(), true);
            await body.fill('I found the handle too small for everyday use.');
            await correctionConsent.check();
            await page.getByRole('link', {name:'Back to review'}).tap();
            await correct.tap();
            await page.getByText('Draft restored. Confirm before posting.').waitFor();
            assert.equal(await body.inputValue(), 'I found the handle too small for everyday use.');
            assert.equal(await correctionConsent.isChecked(), false);
            await fits();
            await capture('correction-edit');
            await submitCorrection.tap();
            assert.equal(submissions.length, 2);
            await correctionConsent.check();
            await submitCorrection.tap();
            await page.getByText('Awaiting moderation').waitFor();
            assert.equal(submissions.length, 3);
            assert.equal(submissions[2][1].get('rating'), '1');
            assert.equal(submissions[2][1].get('body'), 'I found the handle too small for everyday use.');
            assert.match(submissions[2][1].get('revision'), /^[1-9]\d*$/);
            assert.equal(await page.evaluate(() => sessionStorage.getItem('marketplace-product-review')), null);
        }
        assert.deepEqual(errors, []);
        console.log(engine.name() + ' verified private support, sign-in recovery and review correction with fresh consent at four widths');
    } finally {
        await browser.close();
    }
}
