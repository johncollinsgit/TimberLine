// BASKET_ATTENDANCE_BROWSER=1 php vendor/bin/pest tests/Feature/Marketplace/OrganizerShopperRsvpsTest.php
// Use SQLite :memory: and a local Vite build. Laravel handles every navigation and form submit in the test process.
import {chromium, webkit} from '@playwright/test';
import assert from 'node:assert/strict';
import {statSync} from 'node:fs';
import {createInterface} from 'node:readline';
import {resolve, sep} from 'node:path';

const [event, organizer, post] = process.argv.slice(2);
assert.equal(new URL(event).host, 'marketsandmakers.test');
const replies = createInterface({input:process.stdin})[Symbol.asyncIterator]();
const assets = resolve('public');
const captures = resolve('storage/framework/testing/basket-review');

async function check(engine) {
    const browser = await engine.launch({headless:true});
    try {
        const page = await browser.newPage({hasTouch:true, reducedMotion:'reduce', serviceWorkers:'block'});
        page.setDefaultTimeout(7000);
        let guest = 'visitor';
        await page.route('**/*', async route => {
            const request = route.request();
            const url = new URL(request.url());
            if (url.host !== 'marketsandmakers.test') return route.abort();
            if (request.isNavigationRequest() && [event, organizer, post].includes(request.url())) {
                process.stdout.write(JSON.stringify({url:request.url(), method:request.method(), body:request.postData(), guest}) + '\n');
                const reply = await replies.next();
                if (reply.done) return route.abort();
                const response = JSON.parse(reply.value);
                return route.fulfill({contentType:'text/html', body:response.html});
            }
            const file = resolve(assets, '.' + decodeURIComponent(url.pathname));
            if (file.startsWith(assets + sep) && statSync(file, {throwIfNoEntry:false})?.isFile()) {
                return route.fulfill({path:file});
            }
            return route.abort();
        });
        const trigger = page.locator('.market-going [popovertarget]').first();
        const popover = page.locator('.mb-attend-panel:popover-open');
        const name = popover.locator('input[type=checkbox][name=share_name]');
        const reminder = popover.locator('input[type=checkbox][name=email_reminder]');
        const guests = page.locator('#shopper-rsvps');
        const capture = async (label, width) => {
            if (engine === chromium) {
                await page.evaluate(() => document.fonts.ready);
                await page.screenshot({path:resolve(captures, 'attendance-' + label + '-' + width + '.png')});
            }
        };
        const open = async going => {
            await page.goto(event);
            assert.equal(await trigger.getAttribute('aria-pressed'), String(going));
            await trigger.tap();
            await popover.waitFor();
            const close = popover.getByRole('button', {name:'Close'});
            const box = await close.boundingBox();
            assert.ok(box.width >= 44 && box.width <= 48 && box.height >= 44, 'Close is a compact touch target');
            assert.ok((await close.locator('svg').boundingBox()).width >= 20);
            assert.ok(await popover.evaluate(el => el.scrollWidth <= el.clientWidth + 1 &&
                el.getBoundingClientRect().bottom <= innerHeight && el.getBoundingClientRect().left >= 0));
        };
        const submit = async (button = popover.locator('.mb-attend-primary')) => {
            await Promise.all([page.waitForEvent('framenavigated', frame => frame === page.mainFrame() && frame.url() === post), button.tap()]);
            await trigger.waitFor();
        };
        for (const width of [320, 390, 1440]) {
            await page.setViewportSize({width, height:width < 400 ? 844 : 960});
            guest = 'visitor';
            await open(false);
            assert.ok(!await name.isChecked() && !await reminder.isChecked());
            await capture('attend', width);
            await popover.getByRole('button', {name:'Close'}).tap();
            assert.ok(!await popover.isVisible());
            await trigger.tap();
            await name.check();
            await reminder.check();
            await submit();
            await page.goto(organizer);
            assert.match(await guests.innerText(), /2 shoppers going/);
            await guests.locator('summary').tap();
            assert.deepEqual(await guests.locator('li').allTextContents(), ['Harbor Finch']);
            assert.match(await guests.innerText(), /1 private name/);
            assert.equal(await guests.locator('summary .when-open').isVisible(), true);
            await capture('organizer', width);
            await open(true);
            assert.ok(await name.isChecked() && await reminder.isChecked());
            await capture('going', width);
            await name.uncheck();
            await reminder.uncheck();
            await submit();
            await page.goto(organizer);
            assert.match(await guests.innerText(), /Names private/);
            await open(true);
            assert.ok(!await name.isChecked() && !await reminder.isChecked());
            await submit(popover.locator('form:has(input[name=going][value="0"]) button'));
            assert.equal(await trigger.getAttribute('aria-pressed'), 'false');
            guest = 'paid';
            await open(true);
            assert.ok(await popover.locator('.mb-paid-plan').isVisible());
            assert.equal(await reminder.count(), 0);
            assert.equal(await popover.locator('input[name=going][value="0"]').count(), 0);
            assert.ok(!await name.isChecked());
            await capture('paid', width);
            await name.check();
            await submit();
            await page.goto(organizer);
            assert.match(await guests.innerText(), /1 shopper going/);
            await guests.locator('summary').tap();
            assert.deepEqual(await guests.locator('li').allTextContents(), ['Maple Reed']);
            await open(true);
            await name.uncheck();
            await submit();
            await page.goto(organizer);
            assert.match(await guests.innerText(), /1 shopper going\s+Names private/);
        }
    } finally {
        await browser.close();
    }
}

try {
    for (const engine of [chromium, webkit]) await check(engine);
} finally {
    process.stdin.destroy();
}
