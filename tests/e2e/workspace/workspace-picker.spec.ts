import { expect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';

test('typing finds an unpinned workspace and its console link accepts a tap or click', async ({ page, hasTouch }) => {
    const manifest = JSON.parse(readFileSync('public/build/manifest.json', 'utf8'));
    const picker = execFileSync('php', ['-r', String.raw`
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $shortcuts = collect([['key' => 'tenant-1', 'label' => 'Maple Joinery', 'group' => 'Pinned', 'href' => '/maple', 'manage' => '/maple/admin']]);
        foreach (['mobile', 'sidebar'] as $placement) {
            echo view('components.workspace-picker', ['directory' => '/directory', 'shortcuts' => $shortcuts, 'placement' => $placement])->render();
        }
    `], { encoding: 'utf8' });
    const company = { name: 'Carolina Barrel Co.', slug: 'carolina-barrel-co', console: '/qa/console', manage: '/qa/manage' };
    await page.route('**/qa/workspace-picker', route => route.fulfill({
        contentType: 'text/html',
        body: `<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1">
            <link rel="stylesheet" href="/build/${manifest['resources/css/app.css'].file}">${picker}
            <script type="module" src="/build/${manifest['resources/js/app.js'].file}"></script>`,
    }));
    await page.route('**/ui/workspace-search?*', route => {
        const query = new URL(route.request().url()).searchParams.get('q') ?? '';
        return route.fulfill({ json: { matches: company.slug.startsWith(query) ? [company] : [] } });
    });
    await page.route('**/qa/console', route => route.fulfill({ contentType: 'text/html', body: '<h1>Carolina console</h1>' }));
    await page.goto('/qa/workspace-picker');

    const search = page.locator('workspace-picker:visible');
    const field = search.getByRole('searchbox', { name: 'Search workspaces' });
    if (hasTouch) await field.tap();
    else await field.click();
    await expect(search.getByText('Maple Joinery')).toBeVisible();
    await expect(search.getByText(company.name)).toHaveCount(0);
    await field.pressSequentially('caro');
    await expect(search.getByText(company.name)).toBeVisible();
    await expect(search.getByRole('link', { name: 'Manage ' + company.name })).toBeVisible();
    const open = search.getByRole('link', { name: 'Open console for ' + company.name });
    if (hasTouch) await open.tap();
    else await open.click();
    await expect(page.getByRole('heading', { name: 'Carolina console' })).toBeVisible();
});
