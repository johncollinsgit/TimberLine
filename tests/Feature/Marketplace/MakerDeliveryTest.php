<?php

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\PickupLocation;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Marketplace\DirectShopifyCatalog;
use App\Services\Marketplace\EventPickupPolicy;
use App\Services\Marketplace\MakerAgreement;
use App\Services\Marketplace\MakerShippingSetup;
use App\Services\Marketplace\MarketplaceCatalog;
use App\Services\Marketplace\MarketplaceHostedShopify;
use App\Services\Marketplace\SellerLaunch;
use App\Services\Marketplace\ShopImportFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    if (! getenv('MARKETPLACE_DELIVERY_FIXTURES')) {
        $this->withoutVite();
    } else {
        $this->withVite();
    }
    Http::preventStrayRequests();
    config(['marketplace.host' => 'marketsandmakers.test', 'marketplace.enabled' => true,
        'marketplace.checkout_provider' => 'everbranch', 'app.url' => 'https://app.theeverbranch.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new Illuminate\Routing\RouteCollection;
    foreach (collect(Route::getRoutes()->getRoutes())->sortBy(fn ($route) => str_starts_with((string) $route->getName(), 'marketplace.public.') ? 0 : 1) as $route) {
        $routes->add($route);
    }
    Route::setRoutes($routes);
    Store::create(['tenant_id' => Tenant::create(['name' => 'Marketplace', 'slug' => 'market-store'])->id,
        'host' => 'marketsandmakers.test', 'name' => 'Markets', 'verified_at' => now()]);
    $this->maker = Maker::create(['name' => 'Ash Studio', 'slug' => 'ash-studio', 'status' => 'pending', 'city' => 'Easley', 'story' => 'Small batches']);
    $this->owner = Identity::create(['email' => 'maker@example.test', 'active' => true]);
    Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->owner->id, 'role' => 'owner', 'active' => true]);
    $this->withSession(['marketplace_identity' => $this->owner->id]);
    $this->url = 'https://marketsandmakers.test/maker/'.$this->maker->id.'/delivery';
    $this->saveDelivery = fn (array $data) => $this->post($this->url, ['revision' => MakerShippingSetup::revision($this->maker->fresh()), ...$data]);
    $this->setup = fn () => MakerShippingSetup::forMaker($this->maker->fresh());
    $this->methods = ['action' => 'methods', 'method' => 'both', 'processing_days' => 3, 'hours' => 72, 'version' => 1, 'alternative' => 1];
    $this->box = ['action' => 'box', 'name' => 'Small mailer', 'length' => 10, 'width' => 7, 'height' => 3.5, 'weight' => 1.25, 'capacity' => 2];
    $this->fixture = function ($step, $view) {
        if (getenv('MARKETPLACE_DELIVERY_FIXTURES')) {
            $directory = storage_path('framework/testing/marketplace-delivery');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
            file_put_contents($directory.'/'.$step.'.html', $view->getContent());
        }
    };
    $this->location = PickupLocation::create(['name' => 'Town square', 'address' => 'Main Street', 'instructions' => 'Walk up', 'shopify_location_gid' => 'gid://shopify/Location/556', 'active' => true]);
});

it('lets the maker choose or remove the time zone used for ship-date estimates', function () {
    ($this->saveDelivery)([...$this->methods, 'method' => 'shipping'])->assertRedirect($this->url.'?step=origin');
    $origin = ['name' => 'Alex Maker', 'street1' => '100 Example St', 'city' => 'Easley', 'state' => 'SC', 'zip' => '29640', 'phone' => '8645550198'];
    $form = ['action' => 'origin', 'origin' => $origin];
    ($this->fixture)('ship-estimate-origin-before', $this->get($this->url.'?step=origin')->assertOk()->assertSeeText('Prep time only'));
    ($this->saveDelivery)($form + ['shipping_timezone' => 'Not/a/zone'])->assertSessionHasErrors('shipping_timezone');
    expect(($this->setup)())->not->toHaveKey('shipping_timezone');
    ($this->saveDelivery)($form + ['shipping_timezone' => 'America/New_York'])->assertRedirect($this->url.'?step=boxes');
    expect(($this->setup)())->toMatchArray(['shipping_timezone' => 'America/New_York', 'processing_days' => 3]);
    ($this->fixture)('ship-estimate-origin-after', $this->get($this->url.'?step=origin')->assertOk()->assertSee('value="America/New_York" selected', false));
    ($this->saveDelivery)($form)->assertRedirect($this->url.'?step=boxes');
    expect(($this->setup)()['shipping_timezone'])->toBe('America/New_York');
    ($this->saveDelivery)($form + ['shipping_timezone' => ''])->assertRedirect($this->url.'?step=boxes');
    expect(($this->setup)()['shipping_timezone'])->toBeNull();
    Http::assertNothingSent();
});

it('imports only selected Shopify CSV weights as suggestions, confirms delivery per size, and keeps separate stock', function () {
    $url = route('marketplace.public.bring', $this->maker->id);
    $file = UploadedFile::fake()->createWithContent('shirt.csv',
        "Handle,Title,Option1 Value,Variant Price,Variant SKU,Variant Grams,Variant Weight Unit,Length (in),Width (in),Height (in),Product ID,Variant ID,Variant Inventory Qty\n".
        "tee,Soft tee,S,20,SHS,170,lb,9,6,1.5,000123,0451,98\ntee,,L,22,SHL,250,kg,10,6,2,,0452,0\ntee,,XL,24,SHX,300,oz,10,7,2.25,,0453,1\n");
    $this->post($url.'/preview', ['source' => 'csv', 'permission' => 1, 'file' => $file])->assertSessionHasNoErrors()->assertRedirect();
    $draft = Operation::where('kind', 'mm_bring_draft')->sole();
    $items = $draft->payload['items'];
    expect(array_column($items, 'weight_oz'))->toBe([5.997, 8.819, 10.583]);
    $this->post($url.'/save', ['revision' => $draft->result['revision'], 'selected' => array_slice(array_column($items, 'key'), 0, 2)])->assertSessionHasNoErrors();
    $this->post($url.'/confirm', ['revision' => $draft->fresh()->result['revision'], 'confirm' => 1])->assertSessionHasNoErrors()->assertRedirect();
    $listing = Listing::where('variant_label', 'S')->sole();
    $refs = $this->maker->fresh()->private_details['import_references'];
    expect($refs)->toHaveCount(2)->and($refs[$listing->id])->toBe(['product_id' => '000123', 'variant_id' => '0451', 'sku' => 'SHS', 'quantity' => 98])
        ->and($refs[Listing::where('variant_label', 'L')->sole()->id])->toMatchArray(['product_id' => '000123', 'variant_id' => '0452', 'quantity' => 0])
        ->and($this->maker->fresh()->toJson())->not->toContain('SHS', '0451', 'import_references')
        ->and($listing->stock_quantity)->toBe(0);
    expect(Listing::count())->toBe(2)->and(MakerShippingSetup::suggestions($this->maker->fresh(), $listing))->toMatchArray(['weight' => 5.997, 'length' => 9, 'width' => 6, 'height' => 1.5])
        ->and(($this->setup)()['items'])->toBe([]);
    $this->get($this->url)->assertOk();
    ($this->fixture)('methods', $this->get($this->url)->assertOk()->assertSeeText('Market pickup'));
    $revision = MakerShippingSetup::revision($this->maker->fresh());
    ($this->saveDelivery)($this->methods)->assertSessionHasNoErrors()->assertRedirect($this->url.'?step=origin');
    ($this->saveDelivery)(['revision' => $revision, ...$this->methods])->assertSessionHasErrors('revision');
    expect(EventPickupPolicy::forMaker($this->maker->fresh()))->toBe(['version' => 2, 'hours' => 72, 'alternative' => true, 'shipping' => false]);
    $this->get($this->url)->assertOk();
    ($this->fixture)('origin', $this->get($this->url.'?step=origin')->assertOk()->assertSeeText('Ship from'));
    $origin = ['name' => 'Alex Maker', 'street1' => '100 Example St', 'city' => 'Easley', 'state' => 'sc', 'zip' => '29640', 'phone' => '+1 (864) 555-0198'];
    ($this->saveDelivery)(['action' => 'origin', 'origin' => $origin, 'use_return' => 1])->assertSessionHasErrors('return.name');
    ($this->saveDelivery)(['action' => 'origin', 'origin' => $origin, 'use_return' => 1, 'return' => [...$origin, 'city' => 'Travelers Rest', 'zip' => '29690']])->assertSessionHasNoErrors()->assertRedirect();
    expect(($this->setup)()['origin'])->toMatchArray(['country' => 'US', 'phone' => '8645550198', 'state' => 'SC'])
        ->and(($this->setup)()['return']['zip'])->toBe('29690');
    ($this->saveDelivery)([...$this->box, 'capacity' => 0])->assertSessionHasErrors('capacity');
    ($this->saveDelivery)($this->box)->assertSessionHasNoErrors();
    ($this->fixture)('boxes', $this->get($this->url.'?step=boxes')->assertOk()->assertSeeText('Small mailer'));
    $boxId = array_key_first(($this->setup)()['packages']);
    ($this->fixture)('items', $this->get($this->url.'?step=items')->assertOk()->assertSeeText('Soft tee'));
    $edit = $this->url.'?step=items&listing='.$listing->id;
    ($this->fixture)('option', $this->get($edit)->assertOk()->assertSee('value="5.997"', false)->assertSeeText('Town square')->assertSeeText('Source quantity · 98')->assertSeeText('SKU · SHS'));
    $option = ['action' => 'variant', 'listing' => $listing->id, 'listing_revision' => $listing->revision, 'ship' => 1, 'pickup_ids' => [$this->location->id],
        'weight' => 6.1, 'length' => 9, 'width' => 6, 'height' => 1.5, 'package' => $boxId, 'fragile' => 1];
    ($this->saveDelivery)([...$option, 'length' => 11])->assertSessionHasErrors('package');
    ($this->saveDelivery)([...$option, 'weight' => 0])->assertSessionHasErrors('weight');
    ($this->saveDelivery)($option)->assertSessionHasNoErrors()->assertRedirect($edit);
    expect(($this->setup)()['items'][$listing->id])->toMatchArray(['weight' => 6.1, 'package' => $boxId, 'separate' => true, 'fragile' => true])
        ->and(($this->setup)()['processing_days'])->toBe(3)->and($listing->fresh()->shipping)->toBeTrue()
        ->and(Listing::where('variant_label', 'L')->sole()->shipping)->toBeFalse();
    ($this->saveDelivery)($option)->assertConflict();
    ($this->saveDelivery)(['action' => 'remove', 'package' => $boxId])->assertSessionHasErrors('package');
    ($this->saveDelivery)([...$this->box, 'package' => $boxId, 'width' => 1])->assertSessionHasErrors('package');
    $stock = ['action' => 'stock', 'listing' => $listing->id, 'listing_revision' => $listing->fresh()->revision,
        'location' => 'eb:shipping:'.$this->maker->id, 'quantity' => 8, 'uuid' => (string) Str::uuid()];
    ($this->saveDelivery)($stock)->assertSessionHasErrors('dedicated');
    ($this->saveDelivery)([...$stock, 'dedicated' => 1])->assertSessionHasNoErrors();
    ($this->saveDelivery)([...$stock, 'dedicated' => 1])->assertSessionHasNoErrors();
    ($this->saveDelivery)([...$stock, 'dedicated' => 1, 'uuid' => (string) Str::uuid(), 'quantity' => -2])->assertSessionHasNoErrors();
    ($this->saveDelivery)([...$stock, 'dedicated' => 1, 'uuid' => (string) Str::uuid(), 'location' => 'eb:pickup:'.$this->location->id, 'quantity' => 3])->assertSessionHasNoErrors();
    expect($listing->fresh()->stock_quantity)->toBe(9);
    $this->get($this->url.'?step=items&listing='.Listing::where('variant_label', 'L')->sole()->id)->assertOk()->assertSeeText('Use dimensions and box from S')->assertSee('value="8.819"', false);
    ($this->fixture)('stock', $this->get($edit)->assertOk()->assertSeeText('6 available')->assertSeeText('3 available'));
    ($this->saveDelivery)([...$option, 'listing_revision' => $listing->fresh()->revision, 'ship' => 0])->assertSessionHasErrors('pickup_ids');
    $this->get($this->url)->assertOk();
    ($this->fixture)('review', $this->get($this->url.'?step=review')->assertOk()->assertSeeText('Returns to Travelers Rest')->assertSeeText('6.1 oz'));
    $this->post('https://marketsandmakers.test/maker/'.$this->maker->id.'/listings/'.$listing->id.'/pause')->assertRedirect();
    expect($listing->fresh()->status)->toBe('paused')->and(Listing::where('variant_label', 'L')->sole()->status)->toBe('pending');
    Http::assertNothingSent();
});

it('does not route Shopify through native checkout and copies exactly one chosen option only with consent', function () {
    $this->maker->update(['status' => 'approved']);
    $domain = 'shirt-shop.myshopify.com';
    $install = Operation::create(['kind' => 'mm_direct_store_install', 'subject_id' => $this->maker->id, 'status' => 'connected', 'uuid' => Str::uuid(),
        'payload' => ['domain' => $domain, 'installed_at' => now()->timestamp]]);
    $row = ChannelVariant::create(['maker_id' => $this->maker->id, 'channel_installation_id' => $install->id, 'shop_domain' => $domain, 'variant_id' => '12', 'product_id' => '10',
        'title' => 'Organic tee', 'visible' => true, 'checked_at' => now(), 'snapshot' => ['option' => 'Size S', 'price_cents' => 2200, 'weight_oz' => 6.25, 'stock' => 200, 'photo' => null]]);
    ($this->saveDelivery)([...$this->methods, 'method' => 'shipping'])->assertSessionHasNoErrors();
    ($this->saveDelivery)($this->box)->assertSessionHasNoErrors();
    $this->get($this->url.'?step=items')->assertOk()->assertSeeText('Connected to Shopify');
    $copy = ['action' => 'copy', 'variant' => $row->id];
    ($this->saveDelivery)($copy)->assertSessionHasErrors('independent');
    expect(Listing::count())->toBe(0);
    ($this->saveDelivery)([...$copy, 'independent' => 1])->assertSessionHasNoErrors();
    ($this->saveDelivery)([...$copy, 'independent' => 1])->assertSessionHasNoErrors();
    $listing = Listing::sole();
    expect($this->maker->fresh()->private_details['import_references'][$listing->id])->toMatchArray(['product_id' => '10', 'variant_id' => '12', 'quantity' => 200])
        ->and($row->fresh()->toJson())->not->toContain('stock', 'seller_reference');
    // JSON object key order is not retained by MySQL. Keep exact keys, values and types.
    $publicSnapshot = ChannelVariant::publiclyVisible()->sole()->snapshot;
    $sourceSnapshot = $row->snapshot;
    ksort($publicSnapshot);
    ksort($sourceSnapshot);
    expect($listing->status)->toBe('pending')->and($listing->stock_quantity)->toBe(0)->and($listing->shipping)->toBeFalse()
        ->and($listing->variant_label)->toBe('Size S')->and($publicSnapshot)->toBe($sourceSnapshot);
    $this->get($this->url.'?step=items&listing='.$listing->id)->assertOk()->assertSee('value="6.25"', false);
    $row->update(['visible' => false]);
    ($this->saveDelivery)([...$copy, 'independent' => 1])->assertNotFound();
    Http::assertNothingSent();
});

it('supports pickup alone, keeps ship fields private and refuses staff or foreign options', function () {
    ($this->saveDelivery)([...$this->methods, 'method' => 'pickup'])->assertSessionHasNoErrors()->assertRedirect($this->url.'?step=items');
    $this->get($this->url.'?step=origin')->assertNotFound();
    $this->get($this->url.'?step=items')->assertOk()->assertDontSeeText('Addresses');
    $foreign = Maker::create(['name' => 'Other', 'slug' => 'other', 'city' => 'Easley', 'story' => 'Local']);
    $listing = $foreign->listings()->create(['title' => 'Other option', 'slug' => 'other', 'category' => 'Tee', 'description' => 'Detail', 'price_cents' => 1200, 'images' => [], 'shipping' => false]);
    $this->get($this->url.'?step=items&listing='.$listing->id)->assertNotFound();
    $option = ['action' => 'variant', 'listing' => $listing->id, 'listing_revision' => 1, 'pickup_ids' => [$this->location->id]];
    ($this->saveDelivery)($option)->assertNotFound();
    $listing->update(['maker_id' => $this->maker->id]);
    ($this->saveDelivery)($option)->assertSessionHasNoErrors();
    expect($listing->fresh()->pickup_location_ids)->toBe([$this->location->id])->and(($this->setup)()['items'])->toBe([]);
    Membership::where('identity_id', $this->owner->id)->update(['role' => 'staff']);
    $this->get($this->url)->assertForbidden();
    ($this->saveDelivery)($this->methods)->assertForbidden();
});
it('takes a maker from a private product to market applications and back to the same pickup settings', function () {
    $this->maker->update(['status' => 'approved']);
    $market = Market::create(['name' => 'Saturday Pottery Market', 'slug' => 'saturday-pottery', 'status' => 'published',
        'kind' => 'market', 'created_by' => User::factory()->create()->id, 'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHours(4),
        'address' => 'Main Street', 'timezone' => 'America/New_York', 'pickup_location_id' => $this->location->id]);
    $market->makers()->attach($this->maker->id, ['status' => 'applied']);
    ($this->saveDelivery)([...$this->methods, 'method' => 'pickup'])->assertSessionHasNoErrors();
    $listing = $this->maker->listings()->create(['title' => 'Oat mug', 'slug' => 'oat-mug', 'category' => 'Pottery',
        'description' => 'Wheel thrown', 'price_cents' => 1200, 'images' => [], 'shipping' => false, 'status' => 'pending']);
    $delivery = $this->url.'?step=items&listing='.$listing->id;
    $finder = route('marketplace.public.maker.dashboard', ['id' => $this->maker->id, 'tab' => 'markets', 'pickup_for' => $listing->id], false);

    ($this->fixture)('pickup-unconfirmed', $this->get($delivery)->assertOk());
    $this->get($delivery)->assertOk()->assertSee($finder)->assertSeeText('Find a market')
        ->assertDontSee('name="pickup_ids[]"', false);
    ($this->fixture)('pickup-finder', $this->get('https://marketsandmakers.test'.$finder)->assertOk()
        ->assertSeeText('Saturday Pottery Market')->assertSeeText('Back to delivery')
        ->assertSee(route('marketplace.public.maker.delivery', ['id' => $this->maker->id, 'step' => 'items', 'listing' => $listing->id], false)));
    expect($listing->fresh()->pickup_location_ids ?? [])->toBe([]);

    $market->makers()->updateExistingPivot($this->maker->id, ['status' => 'approved']);
    ($this->fixture)('pickup-confirmed', $this->get($delivery)->assertOk()->assertSeeText('Town square')->assertDontSeeText('Find a market'));
    ($this->saveDelivery)(['action' => 'variant', 'listing' => $listing->id, 'listing_revision' => $listing->fresh()->revision,
        'pickup_ids' => [$this->location->id]])->assertSessionHasNoErrors()->assertRedirect($delivery);
    expect($listing->fresh()->pickup_location_ids)->toBe([$this->location->id])
        ->and($listing->fresh()->status)->toBe('pending');

    $foreign = Maker::create(['name' => 'Other', 'slug' => 'other', 'city' => 'Easley', 'story' => 'Local']);
    $other = $foreign->listings()->create(['title' => 'Private cup', 'slug' => 'private-cup', 'category' => 'Pottery',
        'description' => 'Private', 'price_cents' => 1200, 'images' => [], 'shipping' => false, 'status' => 'pending']);
    $this->get('https://marketsandmakers.test'.str_replace('pickup_for='.$listing->id, 'pickup_for='.$other->id, $finder))
        ->assertOk()->assertDontSeeText('Back to delivery')->assertDontSeeText('Private cup');
    Membership::where('identity_id', $this->owner->id)->update(['role' => 'staff']);
    $this->get('https://marketsandmakers.test'.$finder)->assertForbidden()->assertDontSeeText('Back to delivery');
});

it('only imports known positive weights in supported units for physical products', function () {
    $measurement = fn ($unit, $value, $physical = true) => MakerShippingSetup::shopifyWeight(['inventoryItem' => ['requiresShipping' => $physical, 'measurement' => ['weight' => compact('unit', 'value')]]]);
    expect($measurement('GRAMS', 100))->toBe(3.528)->and($measurement('KILOGRAMS', 1))->toBe(35.274)
        ->and($measurement('POUNDS', 1.25))->toBe(20.0)->and($measurement('OUNCES', 8.125))->toBe(8.125)
        ->and($measurement('OUNCES', 10, false))->toBeNull()->and($measurement('UNKNOWN', 1))->toBeNull()->and($measurement('GRAMS', 0))->toBeNull();
    $file = UploadedFile::fake()->createWithContent('shirt.csv', "Title,Variant,Price,Weight,Weight unit\nTee,XXL,20,1,lb\nTee,S,20,5,\n");
    $items = app(ShopImportFile::class)->preview($file)['items'];
    expect($items[0]['weight_oz'])->toEqual(16)->and($items[1]['weight_oz'])->toBeNull();
});

it('retains catalog access when an older sales-channel token cannot read optional inventory', function () {
    $domain = 'shirt-shop.myshopify.com';
    Http::fakeSequence('https://'.$domain.'/*')
        ->push(['errors' => [['extensions' => ['code' => 'ACCESS_DENIED']]]])
        ->push(['data' => ['productVariant' => ['legacyResourceId' => '9', 'price' => '20.00']]]);
    $data = app(MarketplaceHostedShopify::class)->graph($domain, ['admin_token' => 'fixture'], DirectShopifyCatalog::ONE, ['id' => 'gid://shopify/ProductVariant/9']);
    expect($data['productVariant']['price'])->toBe('20.00')->and(MakerShippingSetup::shopifyWeight($data['productVariant']))->toBeNull();
    Http::assertSentCount(2);
    Http::assertSent(fn ($request) => ! str_contains($request['query'], 'inventoryItem') && ! str_contains($request['query'], 'sellableOnlineQuantity') && ! str_contains($request['query'], ' sku ') && str_contains($request['query'], 'DirectChannelVariant'));
});

it('applies a box atomically to measured variants preserving each weight, flags and stock', function () {
    ($this->saveDelivery)([...$this->methods, 'method' => 'shipping'])->assertSessionHasNoErrors();
    ($this->saveDelivery)($this->box)->assertSessionHasNoErrors();
    ($this->saveDelivery)([...$this->box, 'name' => 'Mini mailer', 'length' => 7])->assertSessionHasNoErrors();
    ($this->saveDelivery)([...$this->box, 'name' => 'Large mailer', 'length' => 11])->assertSessionHasNoErrors();
    [$original,$small,$large] = array_keys(($this->setup)()['packages']);
    $targets = [];
    foreach (['Small' => 6, 'Large' => 9, 'Medium' => 7] as $label => $length) {
        $item = $this->maker->listings()->create(['title' => 'Soft tee', 'slug' => strtolower($label), 'variant_label' => $label, 'category' => 'Tee', 'description' => 'Cotton', 'images' => [], 'price_cents' => 1000, 'shipping' => true])->fresh();
        $targets[$item->id] = $item->revision;
        ($this->saveDelivery)(['action' => 'variant', 'listing' => $item->id, 'listing_revision' => $item->revision, 'ship' => 1, 'length' => $length, 'width' => 5, 'height' => 1.5, 'weight' => $length + 0.2, 'package' => $original, 'fragile' => $label === 'Large'])->assertSessionHasNoErrors();
    }
    $last = $item->id;
    unset($targets[$last]);
    ($this->fixture)('bulk', $this->get($this->url.'?step=items')->assertOk()->assertSeeText('Apply box to selection'));
    $before = ($this->setup)()['items'];
    $action = ['action' => 'pack', 'targets' => $targets, 'package' => $large];
    ($this->saveDelivery)([...$action, 'targets' => $targets + [99999 => 1]])->assertSessionHasErrors('targets');
    ($this->saveDelivery)([...$action, 'targets' => array_map(fn ($value) => $value + 1, $targets)])->assertSessionHasErrors('targets');
    ($this->saveDelivery)([...$action, 'package' => $small])->assertSessionHasErrors('package');
    expect(($this->setup)()['items'])->toBe($before);
    ($this->saveDelivery)($action)->assertSessionHasNoErrors();
    foreach (array_keys($targets) as $id) {
        $before[$id]['package'] = $large;
    }
    expect(($this->setup)()['items'])->toBe($before)->and((string) Listing::sum('stock_quantity'))->toBe('0');
});

it('assigns pickup to a draft without setting preparation time for the shop', function () {
    $this->maker->update(['status' => 'approved', 'private_details' => ['delivery' => ['pickup' => true]]]);
    $listing = $this->maker->listings()->create(['title' => 'Wick trimmer', 'slug' => 'trimmer', 'category' => 'Tools',
        'description' => 'Steel', 'price_cents' => 1200, 'images' => [], 'shipping' => false, 'status' => 'pending']);
    $other = $this->maker->listings()->create(['title' => 'Snuffer', 'slug' => 'snuffer', 'category' => 'Tools',
        'description' => 'Brass', 'price_cents' => 800, 'images' => [], 'shipping' => false, 'status' => 'approved',
        'lead_time' => 'Prepared on Fridays']);
    $option = ['action' => 'variant', 'listing' => $listing->id, 'pickup_ids' => [$this->location->id]];
    ($this->saveDelivery)([...$option, 'listing_revision' => 1, 'processing_days' => ''])->assertSessionHasNoErrors()->assertRedirect();
    $listing->refresh();
    expect($listing->pickup_location_ids)->toBe([$this->location->id])->and($listing->status)->toBe('pending')
        ->and($this->maker->fresh()->private_details['delivery'])->not->toHaveKey('processing_days')
        ->and(MakerShippingSetup::prepDays($listing))->toBeNull()
        ->and(MakerShippingSetup::prepEstimate($other->fresh()))->toBe('Prepared on Fridays');

    $this->get($this->url.'?step=review')->assertOk()->assertSeeText('Prep time not set')->assertDontSeeText('2 business days');
    $this->get($this->url.'?step=items&listing='.$listing->id)->assertOk()->assertDontSee('Shop · 2');
    foreach ([['0', 0], ['5', 5], ['', null]] as [$input, $expected]) {
        ($this->saveDelivery)([...$option, 'listing_revision' => $listing->revision, 'processing_days' => $input])->assertSessionHasNoErrors();
        expect(MakerShippingSetup::prepDays($listing->fresh()))->toBe($expected)
            ->and(MakerShippingSetup::prepDays($other->fresh()))->toBeNull();
    }
    $this->flushSession();
    $product = 'https://marketsandmakers.test/products/'.$other->slug;
    $this->get($product)->assertOk()->assertSeeText('Prepared on Fridays')->assertDontSeeText('2 business days');
    $other->update(['lead_time' => null]);
    $this->get($product)->assertOk()->assertDontSeeText('Maker’s estimate');
});

it('keeps box edits independent of the shop preparation setting', function (?int $days) {
    $this->maker->update(['private_details' => ['delivery' => ['shipping' => true]]]);
    if ($days !== null) {
        ($this->saveDelivery)([...$this->methods, 'method' => 'shipping', 'processing_days' => $days])->assertSessionHasNoErrors();
    }
    ($this->saveDelivery)([...$this->box, 'processing_days' => 9])->assertSessionHasNoErrors();
    $delivery = $this->maker->fresh()->private_details['delivery'];
    expect($delivery['packages'])->toHaveCount(1)
        ->and(array_key_exists('processing_days', $delivery))->toBe($days !== null)
        ->and($delivery['processing_days'] ?? null)->toBe($days);
})->with([null, 0, 2, 4]);

it('overrides prep per pickup-only variant, including same day and resetting to the shop default', function () {
    $listing = $this->maker->listings()->create(['title' => 'Tee', 'variant_label' => 'M', 'slug' => 'tee-m', 'category' => 'Tee',
        'description' => 'Detail', 'price_cents' => 1200, 'images' => [], 'shipping' => false, 'pickup_location_ids' => [$this->location->id]]);
    expect(MakerShippingSetup::prepDays($listing))->toBeNull();
    ($this->saveDelivery)([...$this->methods, 'method' => 'pickup'])->assertSessionHasNoErrors();
    $option = ['action' => 'variant', 'listing' => $listing->id, 'listing_revision' => 1, 'pickup_ids' => [$this->location->id]];
    $this->get($this->url.'?step=items&listing='.$listing->id)->assertOk()->assertSee('Shop · 3');
    foreach ([-1, 91, '2.4'] as $invalid) {
        ($this->saveDelivery)([...$option, 'processing_days' => $invalid])->assertSessionHasErrors('processing_days');
    }
    foreach ([['5', 5], ['0', 0], ['', 3]] as [$value, $expected]) {
        ($this->saveDelivery)([...$option, 'processing_days' => $value])->assertSessionHasNoErrors();
        expect(MakerShippingSetup::prepDays($listing->fresh()))->toBe($expected)
            ->and(($this->setup)()['items'])->toBeEmpty();
    }
    expect(($this->setup)()['processing_days_by_listing'])->toBeEmpty();
});

it('plans shipping and pickup across checked drafts without publishing, promising stock or accepting another maker’s item', function () {
    ($this->saveDelivery)($this->methods)->assertSessionHasNoErrors();
    ($this->saveDelivery)($this->box)->assertSessionHasNoErrors();
    $items = collect(['Holiday pine', 'River birch', 'Forest trio'])->map(fn ($title) => $this->maker->listings()->create([
        'title' => $title, 'variant_label' => '8 oz', 'slug' => Str::slug($title), 'category' => 'Candles',
        'description' => 'Test candle', 'images' => [], 'price_cents' => 2400, 'shipping' => true, 'status' => 'pending',
    ]));
    [$one, $two, $three] = $items->all();
    $plan = ['action' => 'plan', 'plan' => 'pickup', 'choices' => [$one->id => 1, $two->id => 1]];
    ($this->saveDelivery)(['choices' => [98765 => 1]] + $plan)->assertUnprocessable();
    ($this->saveDelivery)(['choices' => [$one->id => 2]] + $plan)->assertSessionHasErrors('choices');
    expect(($this->setup)())->not->toHaveKey('plans');
    ($this->saveDelivery)($plan)->assertRedirect($this->url.'?step=items');
    ($this->saveDelivery)(['plan' => 'shipping', 'choices' => [$three->id => 1]] + $plan)->assertSessionHasNoErrors();
    $this->get($this->url)->assertOk()->assertSeeText('Review product plans');
    $view = $this->get($this->url.'?step=items')->assertOk()->assertSeeText('Planned 3')
        ->assertSeeText('Planned · Ship')->assertSeeText('Planned · Pickup')->assertSeeText('Select all shown on this page');
    ($this->fixture)('private-plans', $view);
    $this->get($this->url.'?step=items&listing='.$one->id)->assertOk()->assertSeeText('Private plan · Pickup')
        ->assertDontSee('name="ship" value="1" checked', false);
    expect(Listing::where('status', 'pending')->count())->toBe(3)->and($one->fresh()->shipping)->toBeTrue()
        ->and((string) Listing::sum('stock_quantity'))->toBe('0')->and($one->fresh()->pickup_location_ids)->toBeNull();
    ($this->saveDelivery)(['action' => 'variant', 'listing' => $one->id, 'listing_revision' => 1, 'pickup_ids' => [$this->location->id]])->assertSessionHasNoErrors();
    expect($one->fresh()->shipping)->toBeFalse()->and($one->fresh()->pickup_location_ids)->toBe([$this->location->id])
        ->and(($this->setup)()['plans'])->toHaveCount(2);
    ($this->saveDelivery)(['choices' => [$two->id => 1], 'plan' => 'clear'] + $plan)->assertSessionHasNoErrors();
    expect(($this->setup)()['plans'])->toHaveCount(1);
});

it('saves pickup and shipping for a family without renaming options or sharing their stock', function () {
    ($this->saveDelivery)($this->methods)->assertSessionHasNoErrors();
    ($this->saveDelivery)($this->box)->assertSessionHasNoErrors();
    $base = ['title' => 'Cup', 'category' => 'Pottery', 'description' => 'Stoneware', 'images' => ['/images/cup.jpg'],
        'status' => 'pending', 'price_cents' => 2500, 'shipping' => false];
    $blue = $this->maker->listings()->create(['slug' => 'blue', 'variant_label' => 'Blue'] + $base);
    $blue->update(['variant_family_id' => $blue->id]);
    $sand = $this->maker->listings()->create(['slug' => 'sand', 'variant_label' => 'Sand', 'variant_family_id' => $blue->id] + $base);
    ($this->saveDelivery)(['action' => 'variant', 'listing' => $sand->id, 'listing_revision' => $sand->fresh()->revision,
        'pickup_ids' => [$this->location->id]])->assertSessionHasNoErrors();
    ($this->saveDelivery)(['action' => 'stock', 'listing' => $sand->id, 'listing_revision' => $sand->fresh()->revision,
        'location' => 'eb:pickup:'.$this->location->id, 'quantity' => 3, 'uuid' => (string) Str::uuid(), 'dedicated' => 1])
        ->assertSessionHasNoErrors();
    ($this->saveDelivery)(['action' => 'variant', 'listing' => $blue->id, 'listing_revision' => $blue->fresh()->revision, 'ship' => 1,
        'weight' => 6, 'length' => 3, 'width' => 3, 'height' => 3, 'package' => array_key_first(($this->setup)()['packages'])])
        ->assertSessionHasNoErrors();

    foreach ([null, ' ', '  bLue '] as $invalid) {
        expect(fn () => app(MarketplaceCatalog::class)->save($this->maker, ['variant_label' => $invalid, 'shipping' => true], $sand))
            ->toThrow(Illuminate\Validation\ValidationException::class, 'Give each variant a different name');
    }
    expect($sand->refresh()->variant_label)->toBe('Sand')->and($sand->pickup_location_ids)->toBe([$this->location->id])
        ->and($sand->shipping)->toBeFalse()->and($sand->stock_quantity)->toBe(3)->and($sand->status)->toBe('pending')
        ->and($blue->refresh()->variant_label)->toBe('Blue')->and($blue->shipping)->toBeTrue()
        ->and($blue->pickup_location_ids)->toBe([])->and($blue->stock_quantity)->toBe(0)
        ->and(Listing::publiclyVisible()->count())->toBe(0);

    $this->maker->refresh()->update(['status' => 'approved']);
    $this->location->update(['tax_address' => ['line1' => '1 Main St', 'city' => 'Easley', 'state' => 'SC', 'postal_code' => '29640', 'country' => 'US']]);
    $launch = app(SellerLaunch::class);
    $launch->save($this->maker, $launch->revision([]), $this->owner->id, 'choose', fn () => ['path' => 'marketplace']);
    $setup = 'https://marketsandmakers.test/maker/'.$this->maker->id.'/launch';
    $this->get($setup)->assertOk()->assertSeeText('Review maker agreement')->assertDontSeeText('Test pickup')->assertDontSeeText('Test FedEx shipping');
    $agreement = app(MakerAgreement::class);
    $offer = $agreement->review($this->maker, $this->owner)['agreements']->first();
    $agreement->accept($this->maker, $this->owner, $offer['rate']->id, $offer['digest']);
    $this->get($setup)->assertOk()->assertSeeText('Product approval pending')->assertDontSeeText('Test pickup');
    app(MarketplaceCatalog::class)->approve($sand, User::factory()->create());
    $this->get($setup)->assertOk()->assertSeeText('Test pickup');
    expect($launch->rehearsal($this->maker, 'pickup', null)['summary'])->toContain('Cup', 'Town square')
        ->and($blue->fresh()->status)->toBe('pending')
        ->and(Listing::publiclyVisible()->inStock()->sole()->id)->toBe($sand->id);
    Http::assertNothingSent();
});
