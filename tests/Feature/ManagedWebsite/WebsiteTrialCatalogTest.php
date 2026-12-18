<?php

use App\Models\TenantSite;
use App\Models\User;
use App\Models\WebsiteCollection;
use App\Models\WebsiteProduct;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->withoutVite();
    Http::preventStrayRequests();
    Storage::fake('local');
    config()->set(['self_service.trial_enabled' => true, 'managed_website.editor_enabled' => true,
        'managed_website.publishing_enabled' => true, 'managed_website.public_render_enabled' => true]);
    $actor = User::factory()->create(['is_active' => true, 'email_verified_at' => now(), 'role' => 'self_service_pending',
        'requested_via' => 'self_service_registration', 'onboarding_guide_answers' => ['business_template' => 'apparel']]);
    $this->actingAs($actor)->post(route('workspace.first-login.store'), ['us_business' => '1', 'workspace_name' => 'Fictional linen shop', 'template_key' => 'apparel', 'start_path' => 'self'])->assertRedirect();
    $this->tenant = $actor->tenants()->sole();
    $this->actingAs($actor->fresh())->withSession(['tenant_id' => $this->tenant->id]);
    $this->url = fn (string $path) => 'https://app.theeverbranch.com/website/'.$path.'?tenant='.$this->tenant->slug;
});

afterEach(function (): void {
    Http::assertNothingSent();
});

test('private catalog accepts genuine photos without a browser MIME type and rejects renamed or truncated files', function (string $format, string $image): void {
    $url = $this->url;
    $this->get($url('products/create'))->assertOk()->assertSeeText('https://'.$this->tenant->slug.'.theeverbranch.com/products/');
    $bytes = base64_decode($image, true);
    $file = tmpfile();
    $upload = new UploadedFile(stream_get_meta_data($file)['uri'], 'shirt.'.$format, null, UPLOAD_ERR_OK, true);
    foreach (['not an image', substr($bytes, 0, 16)] as $invalid) {
        rewind($file);
        ftruncate($file, 0);
        fwrite($file, $invalid);
        fflush($file);
        $this->postJson($url('products'), ['title' => 'Linen shirt', 'images' => [$upload]])
            ->assertUnprocessable()->assertJsonValidationErrors('images.0');
    }
    expect(TenantSite::forTenant($this->tenant)->count())->toBe(0);
    rewind($file);
    fwrite($file, $bytes);
    fflush($file);
    $this->post($url('products'), ['title' => 'Linen shirt', 'images' => [$upload]])->assertSessionHasNoErrors()->assertRedirect();
    $site = TenantSite::forTenant($this->tenant)->sole();
    $media = $site->media()->sole();
    expect($media->mime_type)->toBe('image/'.$format)
        ->and(Storage::disk('local')->get($media->storage_path))->toBe($bytes)
        ->and($site->public_enabled)->toBeFalse();
    $this->postJson($url('media'), ['image' => $upload])->assertCreated();
    expect($site->media()->count())->toBe(2);
    fclose($file);
})->with([
    // Four-pixel fixtures work even on hosts without an AVIF encoder.
    ['webp', 'UklGRiQAAABXRUJQVlA4IBgAAAAwAQCdASoEAAQAAUAmJaQAA3AA/v02aAA='],
    ['avif', 'AAAAIGZ0eXBhdmlmAAAAAGF2aWZtaWYxbWlhZk1BMUIAAADrbWV0YQAAAAAAAAAhaGRscgAAAAAAAAAAcGljdAAAAAAAAAAAAAAAAAAAAAAOcGl0bQAAAAAAAQAAAB5pbG9jAAAAAEQAAAEAAQAAAAEAAAETAAAAIQAAAChpaW5mAAAAAAABAAAAGmluZmUCAAAAAAEAAGF2MDFDb2xvcgAAAABqaXBycAAAAEtpcGNvAAAAFGlzcGUAAAAAAAAABAAAAAQAAAAQcGl4aQAAAAADCAgIAAAADGF2MUOBAAwAAAAAE2NvbHJuY2x4AAEADQABgAAAABdpcG1hAAAAAAAAAAEAAQQBAoMEAAAAKW1kYXQSAAoIGAR9ogIaAwgyExeHh4YhhJJJPkAAAJA+bMNYw1Y='],
]);

test('product first creates one private site on valid save with photo and retains both after expiry', function (): void {
    $clock = $this->tenant->accessProfile->metadata['self_service_trial'];
    $this->get(($this->url)('products/create'))->assertOk()->assertSeeText('Add product')->assertDontSeeText('Export');
    $this->postJson(($this->url)('products'), ['title' => ''])->assertUnprocessable();
    $this->postJson(($this->url)('products'), ['title' => 'Untitled', 'handle' => '/bad'])->assertUnprocessable();
    expect(TenantSite::query()->forTenant($this->tenant)->count())->toBe(0);
    $this->post(($this->url)('products'), ['title' => 'Linen shirt', 'images' => [UploadedFile::fake()->image('linen.png', 32, 32)]])
        ->assertSessionHasNoErrors()->assertRedirect();
    $site = TenantSite::query()->forTenant($this->tenant)->sole();
    $product = WebsiteProduct::query()->forTenant($this->tenant)->sole();
    expect($site->public_enabled)->toBeFalse()->and($site->published_site_version_id)->toBeNull()
        ->and($site->pages()->count())->toBe(3)->and($product->status)->toBe('draft')
        ->and($product->variants()->sole()->price_cents)->toBe(0)->and($site->media()->count())->toBe(1);
    $this->get(($this->url)('products'))->assertOk()->assertSeeText('Linen shirt')->assertDontSeeText('Export');
    $this->get(($this->url)('products/'.$product->id.'/edit'))->assertOk();
    $this->get(($this->url)('products/inventory'))->assertStatus(423);
    $this->postJson(($this->url)('products/inventory'), ['variant_id' => $product->variants->sole()->id])->assertStatus(423);
    $this->postJson(($this->url)('collections'), ['title' => 'Summer', 'product_ids' => [$product->id]])->assertRedirect();
    $this->get(($this->url)('collections'))->assertOk()->assertSeeText('Summer');
    $this->get(($this->url)('preview/shop'))->assertOk()->assertSeeText('Linen shirt')->assertSeeText('Summer');
    $this->postJson(($this->url)('products'), ['title' => 'Public', 'status' => 'active'])->assertStatus(423);
    $this->postJson(($this->url)('collections'), ['title' => 'Public', 'status' => 'active'])->assertStatus(423);
    foreach (['publish', 'products/import', 'products/bulk'] as $route) {
        $this->postJson(($this->url)($route))->assertStatus(423);
    }
    $this->travelTo(\Carbon\CarbonImmutable::parse($clock['ends_at']));
    $this->get(($this->url)('preview/products/'.$product->id))->assertOk()->assertSeeText('Linen shirt');
    $this->get('https://app.theeverbranch.com'.$product->media[0])->assertOk();
    $this->get(($this->url)('products'))->assertOk()->assertDontSeeText('Add product');
    $this->postJson(($this->url)('products'), ['title' => 'Too late'])->assertStatus(423);
    $this->putJson(($this->url)('products/'.$product->id), ['title' => 'Too late'])->assertStatus(423);
    expect($this->tenant->accessProfile->fresh()->metadata['self_service_trial'])->toBe($clock)
        ->and($product->fresh()->title)->toBe('Linen shirt')->and($site->fresh()->public_enabled)->toBeFalse();
});

test('private catalog limits count all drafts and share the website photo allowance', function (): void {
    $this->postJson(($this->url)('products'), ['title' => 'First shirt'])->assertRedirect();
    $site = TenantSite::query()->forTenant($this->tenant)->sole();
    $site->media()->create(['tenant_id' => $this->tenant->id, 'file_name' => 'existing.png', 'storage_disk' => 'local',
        'storage_path' => 'existing.png', 'mime_type' => 'image/png', 'file_size' => 50 * 1024 * 1024,
        'checksum' => str_repeat('a', 64), 'kind' => 'image', 'source' => 'upload']);
    $this->postJson(($this->url)('products'), ['title' => 'Over limit', 'images' => [UploadedFile::fake()->image('linen.png', 32, 32)]])
        ->assertUnprocessable()->assertJsonValidationErrors('image');
    expect(Storage::disk('local')->allFiles())->toBeEmpty();
    $product = WebsiteProduct::query()->forTenant($this->tenant)->sole();
    for ($i = 2; $i <= 25; $i++) {
        $product->replicate()->fill(['handle' => 'item-'.$i])->save();
    }
    $this->postJson(($this->url)('products'), ['title' => 'Overflow'])->assertUnprocessable()->assertJsonValidationErrors('title');
    for ($i = 1; $i <= 5; $i++) {
        $this->postJson(($this->url)('collections'), ['title' => 'Range '.$i])->assertRedirect();
    }
    $this->postJson(($this->url)('collections'), ['title' => 'Overflow'])->assertUnprocessable()->assertJsonValidationErrors('title');
    expect(WebsiteCollection::query()->forTenant($this->tenant)->count())->toBe(5)
        ->and(WebsiteProduct::query()->forTenant($this->tenant)->count())->toBe(25);
});
