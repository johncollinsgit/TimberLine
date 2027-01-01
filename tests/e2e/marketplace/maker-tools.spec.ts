import { expect, test } from '@playwright/test';
import { readFileSync } from 'node:fs';

test.use({ serviceWorkers: 'block' });

const read = (file: string) => readFileSync('storage/framework/testing/marketplace-console/' + file, 'utf8');

test.beforeEach(async ({ page, baseURL }) => {
    const origin = new URL(baseURL!).origin;
    await page.route('**/*', route => {
        const request = route.request();
        const url = new URL(request.url());
        if (url.origin !== origin || request.method() !== 'GET') return route.abort();
        const name = url.pathname === '/qa/overview' ? 'maker-home-dashboard'
            : url.pathname === '/qa/events' ? 'maker-event-directory'
            : url.pathname === '/qa/draft' ? 'maker-private-draft' : null;
        if (name) {
            const body = read(name + '.html').replaceAll('https://marketsandmakers.test', origin)
                .replaceAll('https://app.theeverbranch.test', origin).replaceAll('http://localhost', origin);
            return route.fulfill({contentType: 'text/html', body});
        }
        if (url.pathname.endsWith('/activity')) {
            return route.fulfill({contentType: 'application/json', body: read('maker-activity.json')});
        }
        return route.continue();
    });
});

test('shop metrics use the active shop and provide an accessible paired report', async ({ page }) => {
    await page.goto('/qa/overview');
    await expect(page.locator('[data-metric=views] strong')).toHaveText('12');
    await page.locator('[data-metric=pickups]').click();
    await page.locator('[data-compare]').click();
    await page.getByRole('button', { name: 'Pickups and shipping together' }).click();
    await page.locator('[data-step="7"]').click();
    const chart = page.locator('[data-plot]');
    await chart.focus();
    await chart.press('ArrowRight');
    await chart.press('Enter');
    await expect(page.locator('[data-popup]')).toBeVisible();
    await expect(page.locator('[data-body]')).toContainText('Pickups');
    await expect(page.locator('[data-body]')).toContainText('Shipped');
    await page.locator('[data-close]').click();
    await expect(page.locator('[data-maker-next]')).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
});

test('draft retries a lost save without sending the application or leaving the shop', async ({ page }) => {
    let failed = false;
    const writes: string[] = [];
    await page.route('**/maker/*/my-applications/*', route => {
        if (route.request().method() !== 'POST') return route.abort();
        writes.push(new URL(route.request().url()).pathname);
        if (!failed) {
            failed = true;
            return route.abort();
        }
        return route.fulfill({json: {version:2}});
    });
    await page.goto('/qa/draft');
    await expect(page.locator('#a-name')).toHaveValue('Fieldwork test maker');
    await page.locator('#a-process').fill('Glazing by hand');
    const status = page.locator('[data-save-status]');
    expect(await status.textContent()).not.toBe('Saved privately');
    await expect(status).toContainText('Not saved');
    await expect(page.locator('#a-process')).toHaveValue('Glazing by hand');
    await page.locator('#a-process').fill('Glazing pottery by hand');
    await expect(status).toHaveText('Saved privately');
    expect(writes).toHaveLength(2);
    expect(writes[0]).toBe(writes[1]);
    await expect(page.locator('#ap-submission [name=version]')).toHaveValue('2');
    await expect(page.getByRole('button', {name:'Mark as submitted'})).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
});

test('the calendar keeps the sidebar in place and the fallback cards hidden while scripts load', async ({page}) => {
    await page.setViewportSize({width: 1280, height: 800});
    let resume!: () => void;
    const hold = new Promise<void>(resolve => { resume = resolve; });
    await page.route('**/marketplace-event-directory-*.js', async route => {
        await hold;
        await route.continue();
    });
    const sidebar = page.locator('.ed-sidebar');
    const card = page.locator('.ed-list .ed-card').first();
    let width = 0;
    try {
        await page.goto('/qa/events', {waitUntil: 'commit'});
        await expect(card).toBeAttached();
        await expect(sidebar).toHaveCSS('display', 'flex');
        await expect(card).toBeHidden();
        width = await sidebar.evaluate(node => node.clientWidth);
        expect(width).toBeLessThan(300);
    } finally {
        resume();
    }
    await expect(page.locator('.ed-calendar')).toBeVisible();
    expect(await sidebar.evaluate(node => node.clientWidth)).toBe(width);
});

test('directory keeps a full weekend together, shares detail views and totals saved dates', async ({page}) => {
    const issues: string[] = [];
    page.on('pageerror', e => issues.push(e.message));
    const writes: string[] = [];
    await page.route('**/maker/*/event-directory/*', route => {
        const request = route.request();
        if (request.method() !== 'POST') return route.abort();
        writes.push(request.postDataBuffer()?.toString() || '');
        return route.fulfill({json: {saved:true}});
    });
    await page.goto('/qa/events');
    const directory = page.locator('[data-directory]');
    const dialog = directory.locator('dialog');
    const matches = directory.locator('.ed-row:visible');
    await directory.locator('[data-month]').selectOption('2027-09');
    await directory.locator('[data-day="2027-09-03"]').click();
    await expect(matches).toHaveCount(10);
    await expect(matches.filter({hasText:'Tentative'})).toHaveCount(3);
    await expect(matches.filter({hasText:'Estimated'})).toHaveCount(1);
    await expect(matches.filter({hasText:'North Asheville Tailgate Market'})).toHaveCount(1);
    await expect(matches.first()).toContainText('Sep 3–6');
    await directory.locator('.ed-peek').filter({hasText:'Art on the Greene'}).click();
    await expect(dialog).toBeVisible();
    await expect(dialog).toContainText('Note from John');
    await expect(dialog.locator('[data-estimated]')).toHaveAttribute('data-estimated', /^\$[\d,]+–\$[\d,]+$/);
    await expect(dialog).not.toContainText('12 weekends');
    await expect(dialog.locator('[data-estimate]')).toHaveText('$522 est.');
    await expect(dialog.locator('.ed-apply')).toHaveAttribute('href',/guide=art-greene&day=2027-09-04/);
    await dialog.locator('.ed-favorite button').click();
    await expect(directory.locator('[data-count]')).toHaveText('1');
    await dialog.locator('[data-next]').click();
    await expect(dialog.locator('h3')).toContainText('Maggie Valley');
    await dialog.locator('.ed-favorite button').click();
    await expect(directory.locator('[data-count]')).toHaveText('2');
    await dialog.locator('[data-close]').click();
    await expect(directory.locator('[data-day="2027-09-03"]')).toHaveAttribute('aria-pressed','true');
    await directory.locator('.ed-year summary').click();
    await expect(directory.locator('[data-itinerary] em')).toHaveCount(2);
    await directory.locator('[data-itinerary] input').first().check();
    await expect(directory.locator('[data-year-total]')).toContainText('$522');
    await directory.locator('.ed-year summary').click();
    await directory.locator('[data-view=map]').click();
    await expect(directory.locator('[data-provider=osm]')).toBeVisible();
    await directory.locator('[data-town]').selectOption('Banner Elk, NC');
    await expect(matches).toHaveCount(2);
    await matches.locator('.ed-peek').filter({hasText:'Art on the Greene'}).click();
    await expect(dialog.locator('h3')).toHaveText('Art on the Greene');
    await expect(dialog.locator('.ed-costs a')).toHaveAttribute('href', /^https:\/\/www.google.com\/maps\/dir\//);
    await page.keyboard.press('Escape');
    await directory.locator('[data-clear-area]').click();
    await directory.locator('[data-view=calendar]').click();
    await expect(directory.locator('[data-day="2027-09-03"]')).toHaveAttribute('aria-pressed','true');
    await directory.locator('[data-view=name]').click();

    await directory.locator('[data-query]').fill('holly jolly');
    await expect(matches).toHaveCount(1);
    await matches.locator('.ed-peek').click();
    await expect(dialog.locator('.ed-take strong')).toBeVisible();
    await expect(dialog.locator('[data-advice] h4')).toHaveText('Makers say…');
    await expect(dialog.locator('[data-community] li')).toHaveCount(2);
    await expect(dialog.locator('.ed-apply')).toBeHidden();
    await expect(dialog.locator('.ed-sales').first()).not.toContainText('Modern Forestry');
    await page.keyboard.press('Escape');
    expect(writes).toHaveLength(2);
    expect(writes[0]).toContain('2027-09-04');
    expect(issues).toEqual([]);
});

test('TR estimates are distinct from confirmed dates, and pending shows stay off the day grid', async ({page}) => {
    await page.goto('/qa/events');
    const root = page.locator('[data-directory]');
    await root.locator('[data-month]').selectOption('2027-05');
    await expect(root.locator('[data-estimated-legend]')).toBeVisible();
    const tr = root.locator('.ed-track[data-show=tr-saturdays]').first();
    await expect(tr).toHaveCSS('border-top-style', 'dashed');
    await expect(tr).toHaveAccessibleName(/Travelers Rest Farmers Market.*May 1, 2027.*Estimated/);
    await tr.click();
    const card = root.locator('dialog[open]');
    await expect(card.locator('[data-calendar-note]')).toContainText('Saturdays');
    await expect(card.locator('.ed-apply')).toBeHidden();
    await expect(card.locator('[data-attend]')).toBeHidden();
    await card.locator('[data-close]').click();
    await root.locator('[data-filters]').click();
    await root.locator('[name=details][value=confirmed]').check();
    await expect(tr).toHaveCount(0);
    await root.locator('[name=details][value=confirmed]').uncheck();
    await root.locator('[data-done]').click();
    await root.locator('[data-month]').selectOption('2027-10');
    await expect(root.locator('.ed-track[data-show=greer-arts]')).toHaveCount(0);
    await root.locator('[data-pending-toggle]').click();
    const greer = root.locator('#ed-waiting button').filter({hasText:'Greer Arts'});
    await expect(greer.locator('img')).toHaveCSS('position','static');
    await greer.click();
    await expect(card.locator('[data-tentative]')).toHaveText('Date pending');
    await expect(card.locator('.ed-apply')).toBeHidden();
    await card.locator('[data-close]').click();
    await expect(root.locator('.ed-wizard')).toHaveAttribute('href', /my-applications$/);
});

test('directory pins use the landing marker and shared venues keep their photos, address and date', async ({page}) => {
    await page.setViewportSize({width:390,height:844});
    await page.goto('/qa/events');
    const directory = page.locator('[data-directory]');
    await directory.locator('[data-view=map]').click();
    await directory.locator('[data-town]').selectOption('Greenville, SC');
    const center = directory.locator('.directory-point[title*="Exposition Drive"]');
    await expect(center.locator('.landPin svg')).toBeVisible();
    await expect(center.locator('.landPin svg path')).toHaveCSS('fill', 'rgb(32, 73, 57)');
    await expect(directory.locator('.market-cluster')).toHaveCount(0);
    await center.click();
    const sheet = directory.locator('.ed-location-sheet');
    await expect(sheet.locator('.ed-map-popup button')).toHaveCount(3);
    await expect(sheet.locator('.ed-map-popup img')).toHaveCount(3);
    expect(await sheet.evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBeTruthy();
    await sheet.getByRole('button', {name:/Boutiques/}).click();
    await expect(directory.locator('dialog [data-venue]')).toContainText('1 Exposition Drive');
    await page.keyboard.press('Escape');
    const locations = await directory.locator('[data-key="indie-craft"],[data-key="gca-fall"]').evaluateAll(nodes =>
        nodes.map(n => n.getAttribute('data-point')));
    expect(new Set(locations).size).toBe(2);
    await expect(directory.locator('[data-key=seneca-fall]')).toHaveAttribute('data-point','null');
});

test('directory filters, rating zero, fee and phone layout work at narrow widths', async ({page}) => {
    await page.route('**/maker/*/event-directory/*/rating', route =>
        route.fulfill({json:{rating:{mine:0,average:0,count:1,gross:null,band:null}}}));
    await page.goto('/qa/events');
    const directory = page.locator('[data-directory]');
    await directory.locator('[data-view=name]').click();
    await directory.locator('[data-query]').fill('saluda arts');
    await directory.locator('[data-filters]').click();
    await directory.locator('[data-origin]').fill('Greenville, SC');
    await directory.locator('[name=duration][value="1"]').check();
    await directory.locator('[name=distance][value="25"]').check();
    await expect(directory.locator('[data-done]')).toHaveText('Show 0 events');
    await directory.locator('[name=distance][value="50"]').check();
    await directory.locator('[name=budget][value="2"]').check();
    await expect(directory.locator('[data-done]')).toHaveText('Show 1 event');
    for (const width of [320,390,768,1024,1440]) {
        await page.setViewportSize({width,height:844});
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
    }
    await page.setViewportSize({width:320,height:760});
    await directory.locator('[data-done]').click();
    await directory.locator('.ed-row:visible .ed-peek').click();
    const dialog = directory.locator('dialog');
    await dialog.locator('.ed-rating summary').click();
    await dialog.locator('[name=rating][value="0"]').check();
    await dialog.locator('[name=attended]').check();
    expect(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBeTruthy();
    await dialog.locator('[value=save]').click();
    await expect(dialog.locator('[data-rating-score]')).toContainText('0.0 / 5');
    await dialog.locator('[data-close]').click();
    await directory.locator('[data-filters]').click();
    await directory.locator('[name=stars][value=none]').check();
    await expect(directory.locator('[data-done]')).toHaveText('Show 0 events');
    await directory.locator('[name=stars][value=low]').check();
    await expect(directory.locator('[data-done]')).toHaveText('Show 1 event');
});

test('a setup day opens the show and private plans stay distinct from favorites', async ({page}) => {
    await page.setViewportSize({width:1330,height:880});
    const writes: string[] = [];
    await page.route('**/maker/*/event-directory/*', route => {
        writes.push(route.request().postDataBuffer()?.toString() || '');
        return route.fulfill({json:{saved:true}});
    });
    await page.goto('/qa/events');
    const root = page.locator('[data-directory]');
    await root.locator('[data-month]').selectOption('2027-09');
    await root.locator('.ed-setup[data-show=marietta-art]').click();
    const dialog = root.locator('dialog');
    await expect(dialog.locator('[data-setup-info]')).toContainText('Fri, Sep 3');
    await dialog.locator('[data-attend]').click();
    await expect(dialog.locator('[data-attend]')).toHaveAttribute('aria-pressed','true');
    await page.keyboard.press('Escape');
    await root.locator('.ed-track[data-show=art-greene]').first().click();
    await dialog.locator('.ed-favorite button').click();
    await expect(dialog.locator('[data-plan-status]')).toContainText('Overlaps');
    await page.keyboard.press('Escape');
    await root.locator('[data-mine]').click();
    await expect(root.locator('.is-going.ed-setup')).toHaveCount(1);
    await expect(root.locator('.is-considering.ed-track')).toHaveCount(1);
    await expect(root.locator('[data-going-count]')).toHaveText('1');
    await expect(root.locator('[data-count]')).toHaveText('1');
    await root.locator('.ed-year summary').click();
    await expect(root.locator('[data-year-total]')).toContainText('1 date included');
    expect(writes[0]).toContain('going');
    expect(writes[1]).not.toContain('going');
});
