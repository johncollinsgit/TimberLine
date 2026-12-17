<?php

use App\Models\MarketingProfile;
use App\Models\Tenant;

test('anonymous visitors can browse only public safe modules without tenant data', function (): void {
    $tenant = Tenant::query()->create([
        'name' => 'Secret Customer Workspace',
        'slug' => 'secret-customer-workspace',
    ]);
    MarketingProfile::query()->create([
        'tenant_id' => $tenant->id,
        'first_name' => 'Sensitive',
        'last_name' => 'Customer',
        'email' => 'sensitive.customer@example.test',
    ]);

    $this->get(route('platform.modules.explore'))
        ->assertOk()
        ->assertSeeText('Branch Explorer')
        ->assertSeeText('Workflow Automations')
        ->assertSeeText('Start an online store')
        ->assertSee('/platform/start?intent=store', false)
        ->assertSee('gallery/workflow_automations.webp', false)
        ->assertDontSeeText('Secret Customer Workspace')
        ->assertDontSeeText('Sensitive Customer')
        ->assertDontSee('sensitive.customer@example.test')
        ->assertDontSeeText('Squarespace commerce connector placeholder');
});

test('public module detail explains price dependencies data and next steps', function (): void {
    $this->get(route('platform.modules.show', ['module' => 'workflow_automations']))
        ->assertOk()
        ->assertSeeText('Workflow Automations')
        ->assertSeeText('Setup and data')
        ->assertSeeText('Discuss with Everbranch Signature')
        ->assertSeeText('Google Calendar')
        ->assertSeeText('Data it uses')
        ->assertSeeText('Workflow run history')
        ->assertSeeText('What happens after you add it')
        ->assertSeeText('Work with a developer');
});

test('Website details describe building a store without quoting legacy pilot charges', function (): void {
    $this->get('/explore/modules/managed_website')->assertOk()
        ->assertSeeText('Choose a design, add your products or services and preview your site.')
        ->assertDontSeeText('Request Website Branch')
        ->assertDontSeeText('$99/month + $499 setup pilot');
});

test('Store explains which uploads are included and where separate access applies', function (string $path): void {
    $this->get($path)->assertOk()
        ->assertSeeText('Product and website photos are included.')
        ->assertSeeText('Field Service jobs and the Documents library require separate access.');
})->with(['/platform/plans', '/explore/modules/field_service', '/explore/modules/documents']);

test('internal and placeholder modules cannot be opened through the public explorer', function (string $module): void {
    $this->get(route('platform.modules.show', ['module' => $module]))
        ->assertNotFound();
})->with(['squarespace', 'square']);

test('public catalog response includes product exploration metadata without tenant identifiers', function (): void {
    $response = $this->getJson(route('platform.catalog.feed'))
        ->assertOk()
        ->assertJsonMissingPath('tenant_id');

    $module = collect($response->json('modules'))->firstWhere('key', 'workflow_automations');

    expect($module)->toBeArray()
        ->and($module)->toHaveKeys([
            'category',
            'setup_effort',
            'required_integrations',
            'dependencies',
            'is_standalone',
            'data_used',
            'industry_relevance',
            'primary_actions',
            'purchase',
        ]);
});

test('every public Branch has a distinct illustrated outcome and a contextual destination', function (): void {
    $modules = $this->getJson(route('platform.catalog.feed'))->assertOk()->json('modules');
    $keys = array_column($modules, 'key');
    $gallery = $this->get(route('platform.modules.explore'))->assertOk();
    expect(count($keys))->toBeGreaterThanOrEqual(23);
    foreach ($keys as $key) {
        $gallery->assertSee('gallery/'.$key.'.webp', false);
        $detail = $this->get(route('platform.modules.show', ['module' => $key]))->assertOk();
        $detail->assertSeeText(config('branch_examples.'.$key))->assertDontSeeText('← All branches');
        if (in_array($key, config('module_catalog.offers.store.included_module_keys'), true)) {
            $detail->assertSee('intent=store&amp;branch='.$key, false);
        } elseif (in_array($key, config('product_surfaces.assisted_launches.solo.module_keys'), true)) {
            $detail->assertSee('module='.$key.'&amp;offer=solo', false)->assertSeeText('Set up Solo Trades');
        } else {
            $detail->assertSee('module='.$key.'&amp;offer=signature', false);
        }
    }
    $hashes = [];
    foreach (array_keys(config('branch_examples')) as $key) {
        $image = public_path('images/branch-covers/gallery/'.$key.'.webp');
        expect(is_file($image))->toBeTrue();
        $hashes[] = hash_file('sha256', $image);
    }
    expect(array_unique($hashes))->toHaveCount(count($hashes));
});
