<?php

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Operation;
use App\Models\User;
use App\Services\Marketplace\MarketBanners;
use App\Services\Marketplace\MarketBranding;
use App\Services\Marketplace\TravelersRest;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->staff = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify', 'marketplace.host' => 'marketsandmakers.test',
        'app.url' => 'https://app.theeverbranch.test', 'marketplace.operator_user_ids' => [$this->staff->id]]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($r) => ! str_starts_with((string) $r->getName(), 'marketplace.public.')) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    $this->site = 'https://marketsandmakers.test';
    $this->ops = 'https://app.theeverbranch.test/marketplace/operations';
    $this->owner = Identity::create(['email' => 'mira@example.test', 'active' => true]);
    $this->market = Market::create(['name' => 'Riverside Market', 'slug' => 'riverside-market', 'status' => 'published',
        'address' => 'Main Street', 'timezone' => 'America/New_York', 'starts_at' => now()->addDay(),
        'ends_at' => now()->addDays(2), 'created_by' => $this->staff->id]);
    $this->assignment = MarketOrganizer::create(['market_id' => $this->market->id, 'identity_id' => $this->owner->id,
        'requested_name' => $this->market->name, 'status' => 'approved']);
    $this->edit = $this->site.'/organizer/markets/'.$this->market->id.'/design';
    $this->sessionOwner = ['marketplace_identity' => $this->owner->id];
    $this->brand = app(MarketBranding::class);
    $this->key = 'market:'.$this->market->id;
    $this->photo = fn ($name) => ['alt' => $name, 'x' => 50, 'y' => 61, 'file' => UploadedFile::fake()->image('market.png', 820, 368)];
    $this->upload = fn () => ['banner_count' => 1, 'banners' => [($this->photo)('Tomato stand')]];
});

it('re-encodes photos on save and supports reorder, crop, removal and reset', function () {
    $this->withSession($this->sessionOwner)->post($this->edit, ['banner_count' => 2,
        'banners' => [($this->photo)('Blue sky'), ($this->photo)('Market stalls')]])->assertSessionHasNoErrors()->assertRedirect();
    $data = $this->brand->get($this->key);
    [$one, $two] = $data['banners'];
    $image = $this->get($one['src'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    expect(getimagesizefromstring($image->getContent())[2])->toBe(IMAGETYPE_JPEG)
        ->and($image->headers->get('Cache-Control'))->toContain('no-store', 'private')
        ->and($one['alt'])->toBe('Blue sky')->and($one['y'])->toBe(61);
    $this->post($this->edit, ['color' => '#123112'])->assertSessionHasNoErrors();
    expect($this->brand->get($this->key)['banners'])->toBe($data['banners']);
    unset($one['src'], $two['src']);
    $two['x'] = 74;
    $this->post($this->edit, ['banner_count' => 2, 'banners' => [$two, $one]])->assertSessionHasNoErrors();
    expect($this->brand->get($this->key)['banners'][0])->toMatchArray($two);
    $this->post($this->edit, ['banner_count' => 1, 'banners' => [$one]])->assertSessionHasNoErrors();
    $this->get($data['banners'][1]['src'])->assertNotFound();
    $this->post($this->edit, ['reset' => 1])->assertSessionHasNoErrors();
    $this->get($data['banners'][0]['src'])->assertNotFound();
    expect($this->brand->get($this->key)['banners'])->toBe([])
        ->and(Operation::where('kind', MarketBanners::KIND)->count())->toBe(0);
});

it('restricts draft photo delivery to the approved organizer and owner preview on the correct host', function () {
    $this->market->update(['status' => 'draft']);
    $this->post($this->edit, ($this->upload)())->assertForbidden();
    $this->withSession($this->sessionOwner)->post($this->edit, ($this->upload)())->assertSessionHasNoErrors();
    $photo = $this->brand->get($this->key)['banners'][0];
    $this->get($photo['src'])->assertOk();
    $this->assignment->update(['status' => 'revoked']);
    $this->get($photo['src'])->assertNotFound();
    $this->post($this->edit, ['banner_count' => 0])->assertNotFound();
    $this->actingAs($this->staff)->get($this->ops.'/market-banners/'.$photo['id'])->assertOk();
    $this->get($photo['src'])->assertNotFound();
    $this->market->update(['status' => 'published']);
    $this->get($photo['src'])->assertOk();
    $this->market->update(['status' => 'cancelled']);
    $this->get($photo['src'])->assertNotFound();
});

it('rejects partial submissions, stale edits, malformed images and photos from another scope atomically', function () {
    $this->withSession($this->sessionOwner)->post($this->edit, ($this->upload)())->assertSessionHasNoErrors();
    $original = $this->brand->get($this->key);
    $row = $original['banners'][0];
    unset($row['src']);
    $this->post($this->edit, ['banner_count' => 1])->assertSessionHasErrors('banners');
    $this->post($this->edit, ['banner_count' => 2, 'banners' => [$row, $row]])->assertSessionHasErrors('banners');
    $this->post($this->edit, ['banner_count' => 6])->assertSessionHasErrors('banner_count');
    $this->post($this->edit, ['banner_count' => 0, 'revision' => null])->assertSessionHasErrors('revision');
    $this->post($this->edit, ['banner_count' => 1, 'banners' => [['y' => 101] + $row]])->assertSessionHasErrors('banners.0.y');
    $fake = UploadedFile::fake()->createWithContent('fake.png', '<svg></svg>');
    $this->post($this->edit, ['banner_count' => 1, 'banners' => [['file' => $fake, 'x' => 50, 'y' => 50]]])->assertSessionHasErrors('banners');
    $tooLarge = UploadedFile::fake()->image('large.png')->size(5121);
    $this->post($this->edit, ['banner_count' => 1, 'banners' => [['file' => $tooLarge, 'x' => 50, 'y' => 50]]])->assertSessionHasErrors('banners.0.file');
    $url = $this->ops.'/venues/'.TravelersRest::VENUE.'/design';
    $this->actingAs($this->staff)->post($url, ['banner_count' => 2, 'banners' => [($this->photo)('Discard'), $row]])->assertSessionHasErrors('banners');
    expect(Operation::where('kind', MarketBanners::KIND)->count())->toBe(1)
        ->and($this->brand->get($this->key)['revision'])->toBe($original['revision']);
    $this->post($url, ($this->upload)())->assertSessionHasNoErrors();
    $tr = $this->brand->get('venue:'.TravelersRest::VENUE)['banners'][0];
    $this->get($this->site.'/market-banners/'.$tr['id'])->assertOk();
    $this->post($url, ['banner_count' => 0])->assertSessionHasNoErrors();
    $this->get($this->site.'/market-banners/'.$tr['id'])->assertNotFound();
    $this->get($original['banners'][0]['src'])->assertOk();
});
