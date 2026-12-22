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
const accountUrl = new URL('/account', orderUrl);
const historyUrl = new URL('/account/reviews', orderUrl);
const alertsUrl = new URL('/account/notifications', orderUrl);
const signInView = 'Sign in to return to your review.';

for (const engine of [chromium, webkit]) {
    const browser = await engine.launch();
    try {
        const page = await browser.newPage({hasTouch:true, reducedMotion:'reduce', serviceWorkers:'block'});
        const errors = [];
        const submissions = [];
        const reports = [];
        const draftSaves = [];
        let state = 'form';
        let savedDraft = false;
        let readAlert = false;
        let reviewLink;
        let authPosts = 0;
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
                return route.fulfill({status:reports.length === 2 ? 200 : 201, json:{reference:'MM-810'}});
            }
            if (request.isNavigationRequest() && url.origin === orderUrl.origin) {
                if (reviewLink) {
                    const {path, login, screen} = reviewLink;
                    const navigate = target => route.fulfill({
                        contentType:'text/html', body:'<script>location.replace('+JSON.stringify(target)+')</script>',
                    });
                    if (url.href === path + '?before=1') {
                        return route.fulfill({status:403,contentType:'text/html',body:fixture('signed-out')});
                    }
                    if (url.href === path && authPosts === 0) return navigate(login);
                    if (url.href === login) {
                        return route.fulfill({contentType:'text/html',body:fixture('login-'+screen)});
                    }
                    if (url.pathname === '/account/password' && request.method() === 'POST') {
                        const fields = new URLSearchParams(request.postData());
                        assert.equal(fields.get('return_to'), new URL(login).searchParams.get('return_to'));
                        assert.equal(fields.has('body'), false);
                        assert.equal(fields.has('public_review'), false);
                        authPosts++;
                        return navigate(reviewUrl.href);
                    }
                    if (url.href === reviewUrl.href && authPosts === 1) {
                        return route.fulfill({contentType:'text/html',body:fixture('resumed-'+screen)});
                    }
                }
                if (url.pathname === reviewUrl.pathname + '/draft' && request.method() === 'POST') {
                    draftSaves.push(new URLSearchParams(request.postData()));
                    savedDraft = true;
                    return route.fulfill({contentType:'text/html', body:'<script>location.replace('+JSON.stringify(reviewUrl.href)+')</script>'});
                }
                if (url.pathname.startsWith(alertsUrl.pathname + '/') && url.pathname.endsWith('/review') && request.method() === 'POST') {
                    readAlert = true;
                    return route.fulfill({contentType:'text/html', body:'<script>location.replace('+JSON.stringify(reviewUrl.href)+'+"?from=alert")</script>'});
                }
                if (url.pathname === alertsUrl.pathname) {
                    return route.fulfill({contentType:'text/html', body:fixture(readAlert ? 'journey-inbox-read' : 'journey-inbox')});
                }
                if (url.pathname === reviewUrl.pathname && url.searchParams.get('from') === 'alert' && readAlert) {
                    return route.fulfill({contentType:'text/html', body:fixture('journey-review')});
                }
                if (request.method() === 'POST') {
                    submissions.push([url.pathname, new URLSearchParams(request.postData())]);
                    if (url.pathname === reviewUrl.pathname) {
                        state = submissions.at(-1)[1].has('revision') ? 'correction-pending' : 'pending';
                        savedDraft = false;
                    }
                }
                if (state === 'correction-status' && url.pathname === reviewUrl.pathname && url.searchParams.has('edit')) {
                    return route.fulfill({contentType:'text/html', body:fixture('correction-edit')});
                }
                let body;
                if (url.pathname === historyUrl.pathname) {
                    const history = {'correction-status':'correction-history', 'correction-pending':'correction-history-pending'};
                    body = fixture(history[state] ?? 'history-' + state);
                } else if (url.pathname === accountUrl.pathname) {
                    body = fixture('passport');
                } else if (url.pathname === productUrl.pathname) {
                    body = fixture(state === 'other' ? 'other' : 'focused');
                } else if (savedDraft && url.pathname === orderUrl.pathname) {
                    body = fixture('journey-draft-receipt');
                } else if (savedDraft && url.pathname === reviewUrl.pathname) {
                    body = fixture('journey-draft');
                } else {
                    body = url.pathname === orderUrl.pathname ? receipt : state === 'form' ? form : fixture(state);
                }
                return route.fulfill({contentType:'text/html', body});
            }
            if (request.method() !== 'GET') return route.abort();
            const file = resolve(assets, '.' + decodeURIComponent(url.pathname));
            if (file.startsWith(assets + sep) && statSync(file, {throwIfNoEntry:false})?.isFile()) {
                return route.fulfill({path:file, headers:{'Access-Control-Allow-Origin':'*'}});
            }
            if (['xhr','fetch'].includes(request.resourceType())) return route.fulfill({json:{}});
            return route.abort();
        });
        const fits = async () => {
            await page.evaluate(() => document.fonts.ready);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
        };
        for (const width of [320, 390, 768, 1440]) {
            reports.length = 0;
            submissions.length = 0;
            draftSaves.length = 0;
            savedDraft = false;
            readAlert = false;
            const capture = async stage => {
                if (engine === chromium && process.env.REVIEW_OUTPUT) {
                    await page.waitForTimeout(250); // Let the browser's transient tap highlight fade.
                    await page.screenshot({path:process.env.REVIEW_OUTPUT + '-' + stage + '-' + width + '.png', fullPage:true});
                }
            };
            state = 'form';
            await page.setViewportSize({width, height:844});
            for (const screen of ['compose','published']) {
                authPosts = 0;
                const published = /href="([^"]+\/account\/reviews\/\d+)"/.exec(fixture('focused'))[1];
                const reference = screen === 'published'
                    ? 'myreview-'+new URL(published).pathname.split('/').at(-1)
                    : 'review-'+orderUrl.pathname.split('/').at(-1)+'-'+reviewUrl.pathname.split('/').at(-2);
                reviewLink = {
                    path:screen === 'published' ? published : reviewUrl.href, screen,
                    login:orderUrl.origin+'/account?role=customer&return_to='+reference,
                };
                if (screen === 'compose' && process.env.REVIEW_OUTPUT) {
                    await page.goto(reviewLink.path+'?before=1');
                    await capture('signed-out-before');
                }
                await page.goto(reviewLink.path);
                await page.getByText(signInView,{exact:true}).waitFor();
                await fits();
                assert.equal(await page.getByText('Speckled stoneware cup').count(),0);
                await capture('sign-in-'+screen);
                const signIn = page.locator('form[action$="/account/password"]');
                await signIn.locator('[name=email]').fill('buyer@example.test');
                await signIn.locator('[name=password]').fill('review-local-example');
                await signIn.getByRole('button',{name:'Sign in',exact:true}).tap();
                await page.waitForURL(reviewUrl.href);
                await page.getByText(screen === 'published' ? 'Review stamp earned' : 'Submit public review',{exact:false}).waitFor();
                await fits();
                assert.equal(authPosts,1);
                assert.equal(submissions.length,0);
                assert.equal(await page.locator('input[name=public_review]:checked').count(),0);
                await capture('returned-'+screen);
                reviewLink = null;
            }
            await page.goto(orderUrl.href);
            await fits();
            const actions = page.locator('.review-pair');
            const review = actions.getByRole('link', {name:/Review item/});
            const returns = actions.locator('summary');
            const [left, right] = await Promise.all([review.boundingBox(), returns.boundingBox()]);
            assert.ok(Math.abs(left.y - right.y) <= 1 && Math.abs(left.width - right.width) <= 1);
            assert.ok(left.height >= 44 && right.height >= 44 && left.x + left.width < right.x);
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
            await panel.getByText(/Reference MM-810/).waitFor();
            assert.ok(await message.isHidden());
            assert.equal(await message.inputValue(), '');
            assert.equal(reports.length, 2);
            assert.deepEqual([...reports[0]], [...reports[1]]);
            assert.deepEqual([...reports[1].keys()].sort(), ['_token','message','order_id','order_line_id','request_id','topic']);
            assert.equal(reports[1].get('order_line_id'), reviewUrl.pathname.split('/').at(-2));
            assert.equal(reports[1].get('message'), 'The handle broke in transit. Please help.');
            assert.equal(await page.locator('#review-body').inputValue(), 'The handle was too small for me.');
            assert.equal(await page.getByRole('checkbox').isChecked(), false);
            await fits();
            await capture('sent');
            const submit = page.getByRole('button', {name:'Submit public review'});
            await submit.tap();
            assert.equal(submissions.length, 0);
            await page.getByRole('button',{name:'Save draft', exact:true}).tap();
            await page.getByText('Private draft',{exact:true}).waitFor();
            assert.equal(draftSaves.length,1);
            assert.equal(draftSaves[0].get('draft_action'),'save');
            assert.equal(draftSaves[0].has('public_review'),false);
            await page.getByRole('link',{name:'View order', exact:true}).tap();
            await page.getByRole('link',{name:'Continue review'}).tap();
            await page.getByText('Private draft',{exact:true}).waitFor();
            assert.equal(await page.getByRole('checkbox').isChecked(),false);
            assert.equal(await page.getByRole('radio',{name:'1 star',exact:true}).isChecked(),true);
            assert.equal(await page.locator('#review-body').inputValue(),'The handle was too small for me.');
            await fits();
            await capture('draft-restored');
            await page.getByRole('checkbox').tap();
            await submit.tap();
            await page.getByText('Awaiting moderation').waitFor();
            await fits();
            const [[path, fields]] = submissions;
            assert.equal(path, reviewUrl.pathname);
            assert.deepEqual([...fields.keys()].sort(), ['_token','body','draft_version','public_review','rating']);
            assert.equal(fields.get('rating'), '1');
            assert.equal(fields.get('body'), 'The handle was too small for me.');
            state = 'published';
            await page.goto(alertsUrl.href);
            const notice = page.locator('li[id^="review-notice-"]');
            assert.equal(await notice.getByRole('img',{name:'Unread'}).count(),1);
            await notice.getByRole('button',{name:'View review'}).tap();
            await page.getByText('Review stamp earned',{exact:false}).waitFor();
            await fits();
            await capture('from-alert');
            await page.getByRole('link',{name:'Back to alerts'}).tap();
            await notice.getByRole('button',{name:'View review'}).waitFor();
            assert.equal(await notice.getByRole('img',{name:'Unread'}).count(),0);
            await page.goto(reviewUrl.href);
            await page.getByText('Review stamp earned', {exact:false}).waitFor();
            await page.getByRole('link', {name:'My reviews', exact:true}).tap();
            await page.waitForURL(historyUrl.href);
            await page.getByText('Stamp earned', {exact:true}).waitFor();
            await fits();
            await capture('history-published');
            await page.getByRole('link', {name:/View review.*Speckled stoneware cup/}).tap();
            await page.locator('.review-sheet summary').tap();
            assert.ok(await page.getByRole('button', {name:'Remove permanently'}).isVisible());
            await page.getByRole('link', {name:'View order'}).tap();
            await page.locator('.order-problem summary').tap();
            assert.equal(await message.inputValue(), '');
            await message.fill('Private receipt problem');
            await panel.getByRole('button', {name:'Send to support'}).tap();
            await panel.getByText(/Reference MM-810/).waitFor();
            assert.equal(reports.length, 3);
            assert.equal(reports[2].has('order_line_id'), false);
            assert.equal(reports[2].get('order_id'), reports[1].get('order_id'));
            assert.notEqual(reports[2].get('request_id'), reports[1].get('request_id'));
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
            await page.getByRole('link', {name:'My reviews', exact:true}).tap();
            await page.getByText('Stamp removed after full refund').waitFor();
            await fits();
            await capture('history-refunded');
            state = 'other';
            await page.goto(productUrl.href+'#product-reviews');
            await page.locator('dialog.mm-gallery').waitFor({state:'attached'});
            assert.equal(await page.getByText('Manage my review').count(),0);
            assert.equal(await page.getByText(/fully refunded/).count(),0);
            await page.locator('.review-entry summary').tap();
            await page.locator('.review-entry select').selectOption('privacy');
            await fits();
            await Promise.all([
                page.waitForURL(url => url.pathname.endsWith('/report'), {waitUntil:'load'}),
                page.getByRole('button', {name:'Send report'}).tap(),
            ]);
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
            await correct.waitFor();
            assert.ok((await correct.boundingBox()).height >= 44);
            await fits();
            await capture('correction-status');
            await page.goto(accountUrl.href);
            await page.locator('#review-stamps').getByRole('link', {name:'My reviews'}).tap();
            await page.waitForURL(historyUrl.href);
            const correctFromHistory = page.getByRole('link', {name:/Edit and resubmit.*Speckled stoneware cup/});
            assert.ok((await correctFromHistory.boundingBox()).height >= 44);
            await fits();
            await capture('history-needs-edit');
            await correctFromHistory.tap();
            const submitCorrection = page.getByRole('button', {name:'Resubmit review'});
            await submitCorrection.waitFor();
            const consent = page.getByRole('checkbox', {name:'Publish without my name after moderation.'});
            assert.equal(await consent.isChecked(), false);
            assert.equal(await page.getByRole('radio', {name:'1 star', exact:true}).isChecked(), true);
            await page.getByRole('link', {name:'Cancel edits'}).tap();
            await correct.tap();
            await page.locator('#review-body').fill('I found the handle too small for everyday use.');
            await fits();
            await capture('correction-edit');
            await submitCorrection.tap();
            assert.equal(submissions.length, 2);
            await consent.check();
            await submitCorrection.tap();
            await page.getByText('Awaiting moderation').waitFor();
            assert.equal(submissions.length, 3);
            assert.equal(submissions[2][1].get('rating'), '1');
            assert.equal(submissions[2][1].get('body'), 'I found the handle too small for everyday use.');
            assert.match(submissions[2][1].get('revision'), /^[1-9]\d*$/);
            await page.getByRole('link', {name:'My reviews', exact:true}).tap();
            await page.getByText('Awaiting moderation').waitFor();
            assert.equal(await page.getByRole('link', {name:/Edit and resubmit/}).count(), 0);
            await fits();
        }
        assert.deepEqual(errors, []);
        console.log(engine.name() + ' verified review sign-in, receipt, private help, consent, moderation and Passport history at four widths');
    } finally {
        await browser.close();
    }
}
