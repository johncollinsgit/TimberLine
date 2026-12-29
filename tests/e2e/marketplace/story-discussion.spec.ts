import {expect, test} from '@playwright/test';
import {readFileSync} from 'node:fs';

test.use({serviceWorkers: 'block', reducedMotion: 'reduce'});

for (const type of ['community', 'video']) {
    test(type + ' lets a member reply in place, retry once and return to the same card', async ({page}) => {
        const film = type === 'video';
        const submissions: string[] = [];
        let discussion: URL | undefined;
        let removed = false;
        await page.route('**/*', route => {
            const request = route.request();
            const url = new URL(request.url());
            if (url.hostname !== '127.0.0.1') return route.abort();
            if (request.method() === 'POST') {
                if (!url.pathname.endsWith('/comments')) return route.abort();
                submissions.push(request.postData() || '');
                if (submissions.length === 1) return route.abort();
                return route.fulfill({json: {status: film ? 'published' : 'Posted', next_key: 'next-key', url: url.origin + '/community/entries/8'}});
            }
            const sheet = request.headers()['x-story-discussion'] === '1';
            if (sheet) {
                discussion = url;
                if (removed) return route.fulfill({status: 404});
            } else if (url.pathname !== '/stories') return route.continue();
            const name = sheet ? (film ? 'video-panel' : 'panel') : 'member';
            const html = readFileSync('storage/framework/testing/marketplace-console/community-' + name + '.html', 'utf8')
                .replaceAll('https://marketsandmakers.test', url.origin).replaceAll('http://localhost', url.origin);
            return route.fulfill({contentType: 'text/html', body: html});
        });
        await page.goto('/stories');
        const trigger = page.locator('[data-story-preview^="' + type + '-"] a').first();
        const dialog = page.locator('dialog[data-story-discussion]');
        await expect(trigger).toHaveCSS('display', 'flex');
        await trigger.evaluate(link => link.scrollIntoView({block: 'center', behavior: 'instant'}));
        const top = (await trigger.boundingBox())!.y;
        await trigger.click();
        const body = dialog.locator('textarea');
        await expect(body).toBeFocused();
        await expect(page).toHaveURL(/\/stories$/);
        expect(await dialog.locator('[data-discussion-body]').evaluate(node => node.scrollWidth - node.clientWidth)).toBeLessThanOrEqual(1);
        const id = await trigger.getAttribute('data-discuss-id');
        expect(discussion?.searchParams.get(film ? 'answer' : 'respond')).toBe(id);
        if (film) expect(discussion?.searchParams.get('story_revision')).toBe('2');
        const target = dialog.locator('[data-reply-target]');
        await expect(target).toHaveValue(id!);
        await dialog.getByRole('button', {name:'Cancel'}).click();
        await expect(target).toHaveValue('');
        await dialog.locator('[data-discuss-id]').first().click();
        await body.fill('Is the green version coming too?');
        if (film) await dialog.locator('[name=promise]').check();
        const send = dialog.locator('button[type=submit]');
        await send.click();
        await expect(dialog.getByRole('alert')).toContainText('Couldn’t confirm');
        await expect(body).toHaveValue('Is the green version coming too?');
        await send.click();
        await expect(dialog.getByRole('link', {name:'View reply'})).toBeVisible();
        const keys = submissions.map(data => data.match(/name="request_key"\s+([\w-]+)/)?.[1]);
        expect(keys[0]).toBeTruthy();
        expect(keys).toEqual([keys[0], keys[0]]);
        await dialog.getByRole('button', {name:'Write another'}).click();
        await expect(body).toHaveValue('');
        await expect(dialog.locator('[name=request_key]')).toHaveValue('next-key');
        await dialog.getByRole('button', {name:'Close comments'}).click();
        await expect(trigger).toBeFocused();
        await expect.poll(async () => Math.abs((await trigger.boundingBox())!.y - top)).toBeLessThan(3);
        removed = true;
        await trigger.click();
        await expect(dialog.getByRole('status')).toContainText('no longer available');
        await expect(body).toHaveCount(0);
    });
}
