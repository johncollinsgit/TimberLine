<?php

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\PickupLocation;
use App\Models\Marketplace\Store;
use App\Models\Tenant;
use App\Services\Marketplace\ImportChecks;
use App\Services\Marketplace\MakerPromise;
use App\Services\Marketplace\ShopImportFile;
use App\Services\Marketplace\ShopImportWebsite;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    config(['marketplace.host' => 'marketsandmakers.test', 'marketplace.enabled' => true,
        'marketplace.checkout_provider' => 'everbranch', 'app.url' => 'https://app.theeverbranch.test']);
    if (getenv('MARKETPLACE_BRING_FIXTURES')) {
        $this->withVite();
        config(['marketplace.basket_design_preview' => true]);
    }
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
    $this->url = 'https://marketsandmakers.test/maker/'.$this->maker->id.'/bring';
    $this->previewLink = function (string $url, array $data) {
        $response = $this->post($url.'/website', $data)->assertSessionHasNoErrors()->assertRedirect();
        $location = $response->headers->get('Location');
        $token = Str::after($location, '?preview=');
        expect(Str::isUuid($token))->toBeTrue()->and($location)->toBe($url.'?preview='.$token);

        return [$location, $token];
    };
    $this->draft = fn () => Operation::where('kind', 'mm_bring_draft')->sole();
    $this->upload = fn () => [
        'source' => 'csv', 'permission' => 1, 'file' => UploadedFile::fake()->createWithContent('shop.csv',
            "Handle,Title,Option1 Value,Variant Price,Variant SKU,Collection,Body (HTML),Image Src,Status\n".
            "bowl,Ash bowl,Blue,12.50,AB,Kitchen,<b>Handmade</b>,https://images.example.test/ash.jpg,active\n".
            "bowl,,Green,15,AG,,,,\n".
            "plate,Ash plate,Single,22,AP,Kitchen,,https://127.0.0.1/pic.jpg,active\n".
            "vase,Private vase,Single,100,PV,Studio,,,draft\n".
            "vase,,Double,125,PD,,,,\n".
            "bowl,Ash bowl,Blue,12.50,AB,Kitchen,,,active\n"),
    ];
});

it('flags copied descriptions, missing letters and repeated photos within a single import', function () {
    $items = [];
    foreach (['Hand Wash', 'Floor Soap'] as $name) {
        foreach (['Lemon', 'Rose', 'Tea Tree', 'Lavender', 'Berry', 'Cedar', 'Mint', 'Springtime Linen'] as $i => $option) {
            $items[] = ['product' => $name, 'title' => $name, 'description' => 'Our Floor Soap cleans tile.',
                'option' => $name === 'Hand Wash' && $i === 7 ? 'Spingtime Linen' : $option,
                'photo' => 'img-'.($name === 'Hand Wash' ? min($i, 2) : $i)];
        }
    }
    $checks = new ImportChecks;
    $result = $checks->inspect($items);
    expect(array_keys($result))->toBe(['Hand Wash'])
        ->and(implode(' ', $result['Hand Wash']))->toContain('Floor Soap', 'Springtime Linen', 'Spingtime Linen', '6 options')
        ->and($checks->inspect(array_slice($items, 8)))->toBe([])
        ->and($checks->inspect([['product' => 1, 'title' => 'Hand Wash']]))->toBe([]);
});

it('takes a maker straight to private shop setup after explicit agreement', function () {
    $apply = 'https://marketsandmakers.test/sell';
    $data = ['name' => 'Woodland', 'city' => 'Asheville', 'story' => 'Woodwork', 'website' => 'woodland.myshopify.com/products?secret=test'];
    $this->get($apply)->assertOk()->assertSee('name="maker_promise"', false)->assertSee('Shop website');
    $this->post($apply, $data)->assertSessionHasErrors('maker_promise');
    $this->post($apply, [...$data, 'maker_promise' => 1, 'website' => 'https://me:password@store.test'])->assertSessionHasErrors('website');
    expect(Maker::count())->toBe(1);
    $response = $this->post($apply, [...$data, 'maker_promise' => 1]);
    $maker = Maker::where('name', 'Woodland')->sole();
    $url = route('marketplace.public.bring', $maker->id);
    $response->assertRedirect($url);
    $this->get($url)->assertOk()->assertSeeText('Shopify address')->assertSee('https://woodland.myshopify.com/products')->assertDontSee('secret=test');
    expect(app(MakerPromise::class)->signed($this->owner, $maker))->toBeTrue();
});

it('fills a private application from a collection while preserving edits and staging zero selected options', function () {
    $website = new class(app(ShopImportFile::class)) extends ShopImportWebsite
    {
        protected function read(string $url, int $milliseconds, ?string &$redirect): string
        {
            return '<html><head><script type="application/ld+json">{"@graph":[{"@type":"LocalBusiness","name":"Fir Works","description":"Hand thrown","address":{"addressLocality":"Old Town"},"logo":{"url":"/logo.jpg"},"category":"Pottery"},{"@type":"CollectionPage","name":"Winter kitchen","mainEntity":{"@type":"ItemList","itemListElement":[{"@type":"ListItem","item":{"@type":"Product","name":"Clay pitcher","offers":{"priceCurrency":"USD","price":45}}}]}},{"@type":"Product","name":"Cup","offers":{"priceCurrency":"USD","price":25}}]}</script></head></html>';
        }
    };
    app()->instance(ShopImportWebsite::class, $website);
    $apply = 'https://marketsandmakers.test/sell';
    $url = 'fir.example.test/work';
    $this->post($apply.'/website', ['website' => $url])->assertSessionHasErrors('permission');
    [$picker, $token] = ($this->previewLink)($apply, ['website' => $url, 'city' => 'Asheville', 'permission' => 1]);
    $this->get($apply)->assertDontSee('Fir Works');
    $this->get($picker)->assertOk()->assertHeader('Referrer-Policy', 'same-origin')->assertSee('Fir Works');
    $this->get($picker)->assertOk()->assertSee('data-maker-guide="profile"', false)->assertSee('Fir Works')->assertSee('Asheville')->assertDontSee('Old Town')
        ->assertSee('https://fir.example.test/logo.jpg')->assertSeeText('Hand thrown')->assertSee('Pottery')->assertSee('2 product options');
    $other = Identity::create(['email' => 'otherpreview@shop.test', 'active' => true]);
    $intake = app(\App\Services\Marketplace\ShopIntake::class);
    expect($intake->read($other, $token))->toBeNull()->and(Maker::count())->toBe(1);
    $this->post($apply, ['website' => $url, 'category' => 'Ceramics', 'shop_preview' => $token, 'name' => 'Fir Works', 'city' => 'Asheville', 'story' => 'Made here', 'maker_promise' => 1])->assertSessionHasNoErrors()->assertRedirect();
    $maker = Maker::where('name', 'Fir Works')->sole();
    $draft = ($this->draft)();
    expect($draft->result['selected'])->toBe([])->and($draft->payload['items'][0]['category'])->toBe('Winter kitchen')
        ->and($draft->payload['items'][1]['category'])->toBe('Ceramics')->and($intake->read($this->owner, $token))->toBeNull()
        ->and($maker->image_url)->toBeNull()->and(Listing::count())->toBe(0);
    $this->get(route('marketplace.public.bring', $maker->id))->assertOk()->assertSeeText('Winter kitchen')->assertSeeText('Clay pitcher')->assertSeeText('0 chosen');
});

it('allows a private website-only application draft with no products and expires preview access', function () {
    $website = new class(app(ShopImportFile::class)) extends ShopImportWebsite
    {
        protected function read(string $url, int $milliseconds, ?string &$redirect): string
        {
            return '<html><head><meta property="og:site_name" content="Blue Studio"><meta property="og:image" content="javascript:alert(1)"><meta name="description" content="Blue bowls"></head></html>';
        }
    };
    $source = $website->preview('blue.example.test', true);
    expect($source['items'])->toBe([])->and($source['profile'])->toMatchArray(['name' => 'Blue Studio', 'story' => 'Blue bowls', 'logo' => null]);
    $intake = app(\App\Services\Marketplace\ShopIntake::class);
    $token = $intake->preview($this->owner, $source);
    expect($intake->read($this->owner, $token))->toBe($source);
    $picker = 'https://marketsandmakers.test/sell?preview='.$token;
    $other = Identity::create(['email' => 'other@market.example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $other->id])->get($picker)
        ->assertOk()->assertSee('This preview is no longer available')->assertDontSee('Blue Studio');
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($picker)->assertSee('Blue Studio');
    $this->travel(21)->minutes();
    $this->get($picker)->assertOk()->assertSee('This preview is no longer available')->assertDontSee('Blue Studio');
    expect($intake->read($this->owner, $token))->toBeNull();
});

it('starts blank, resumes private options, rejects stale and foreign picks, and makes idempotent drafts', function () {
    $url = $this->url;
    if (getenv('MARKETPLACE_BRING_FIXTURES')) {
        $directory = storage_path('framework/testing/marketplace-bring');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
        file_put_contents($directory.'/source.html', $this->get($url)->assertOk()->getContent());
    }
    $this->get($url)->assertOk()->assertSeeText('Bring your shop')->assertSeeText('Upload a product CSV')->assertSeeText('Export your store inventory')
        ->assertSeeText('Choose market dates')->assertSee(route('marketplace.public.maker.market-plan', $this->maker->id));
    $this->get($url.'/template.csv')->assertOk()->assertSee('Title,Variant,Price');
    $this->post($url.'/preview', ($this->upload)())->assertSessionHasNoErrors()->assertRedirect($url);
    $draft = ($this->draft)();
    $items = $draft->payload['items'];
    expect($draft->result['selected'])->toBe([])->and($items)->toHaveCount(3)
        ->and($items[1])->toMatchArray(['title' => 'Ash bowl', 'option' => 'Green', 'photo' => 'https://images.example.test/ash.jpg', 'description' => 'Handmade', 'category' => 'Kitchen', 'price' => 1500])
        ->and($items[2]['photo'])->toBeNull();
    $this->get($url)->assertOk()->assertSeeText('0 chosen')->assertSeeText('Blue')->assertSeeText('Green')->assertDontSee('Private vase');
    if (isset($directory)) {
        file_put_contents($directory.'/picker.html', $this->get($url)->assertOk()->getContent());
    }
    $rev = $draft->result['revision'];
    $keys = [$items[1]['key']];
    $this->postJson($url.'/save', ['revision' => $rev, 'selected' => ['wrong']])->assertUnprocessable();
    $this->postJson($url.'/save', ['revision' => $rev, 'selected' => $keys, 'future' => true])->assertUnprocessable();
    $next = $this->postJson($url.'/save', ['revision' => $rev, 'selected' => $keys])->assertOk()->json('revision');
    $this->postJson($url.'/save', ['revision' => $rev, 'selected' => []])->assertConflict();
    $this->post($url.'/preview', [...($this->upload)(), 'revision' => $next])->assertSessionHasErrors('replace');
    $this->get($url)->assertOk()->assertSeeText('1 chosen')->assertViewHas('selected', $keys);
    $this->get($url.'?review=1')->assertOk()->assertSeeText('Green')->assertDontSeeText('Blue')->assertDontSeeText('Ash plate');
    if (isset($directory)) {
        file_put_contents($directory.'/review.html', $this->get($url.'?review=1')->assertOk()->getContent());
    }
    $this->post($url.'/confirm', ['revision' => $next])->assertSessionHasErrors('confirm');
    expect(Listing::count())->toBe(0);
    $dashboard = route('marketplace.public.maker.dashboard', $this->maker->id);
    $this->post($url.'/confirm', ['revision' => $next, 'confirm' => 1])
        ->assertRedirect($dashboard.'?tab=products')->assertSessionHas('shop_imported', $this->maker->id);
    $this->get($dashboard.'?tab=products')->assertOk()->assertSeeInOrder([
        'id="products"', 'class="ms-action" href="#new-product"',
        'class="ms-action ms-primary" href="'.route('marketplace.public.maker.guide', $this->maker->id).'"', 'Review launch',
        route('marketplace.public.maker.market-plan', $this->maker->id), 'Choose market dates',
    ], false);
    $this->get($dashboard.'?tab=products')->assertOk()
        ->assertSee('class="ms-action ms-primary" href="#new-product"', false)->assertDontSeeText('Review launch');
    $this->post($url.'/confirm', ['revision' => $next, 'confirm' => 1])->assertConflict();
    $listing = Listing::sole();
    expect($listing->status)->toBe('pending')->and($listing->variant_label)->toBe('Green')->and($listing->shipping)->toBeFalse()
        ->and($listing->images)->toBe(['https://images.example.test/ash.jpg'])->and(Listing::publiclyVisible()->count())->toBe(0);
    $this->get($dashboard.'?tab=products&detail=product-'.$listing->id)->assertOk()->assertSeeText('Add pickup or shipping');
    $details = ['listing_id' => $listing->id, 'title' => 'Hand edited', 'category' => 'Kitchen', 'description' => 'Handmade',
        'price' => '15.00', 'defer_delivery' => '1'];
    $this->post($dashboard.'/listings', $details)->assertSessionHasNoErrors()->assertSessionHas('status', 'Product draft saved.');
    expect($listing->fresh()->needsDeliverySetup())->toBeTrue();
    $this->post($dashboard.'/listings', $details + ['shipping' => '1'])->assertSessionHasNoErrors();
    $this->postJson($dashboard.'/listings', $details)->assertUnprocessable()->assertJsonValidationErrors('shipping');
    expect($listing->fresh()->shipping)->toBeTrue();
    $this->post($url.'/preview', ($this->upload)())->assertRedirect();
    $this->post($url.'/save', ['revision' => ($this->draft)()->result['revision'], 'selected' => $keys, 'next' => 'review'])->assertRedirect($url.'?review=1');
    $this->post($url.'/confirm', ['revision' => ($this->draft)()->result['revision'], 'confirm' => 1])->assertRedirect();
    expect(Listing::sole()->title)->toBe('Hand edited')->and(Operation::where('kind', 'mm_bring_draft')->count())->toBe(0);
});

it('keeps personal data, invalid inputs and other owners out of a maker’s selection', function () {
    $url = $this->url;
    $this->post($url.'/preview', [...($this->upload)(), 'permission' => 0])->assertSessionHasErrors('permission');
    $this->post($url.'/preview', ['source' => 'csv', 'permission' => 1, 'file' => UploadedFile::fake()->createWithContent('orders.csv', "Order ID,Title,Price\n419,Test,25")])->assertSessionHasErrors('file');
    $this->post($url.'/preview', ['source' => 'website', 'permission' => 1, 'website' => 'https://127.0.0.1/path'])->assertSessionHasErrors('website');
    $this->post($url.'/preview', ['source' => 'everbranch'])->assertForbidden();
    $this->post($url.'/preview', ($this->upload)())->assertRedirect();
    $draft = ($this->draft)();
    $other = Identity::create(['email' => 'other@shop.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $other->id])->get($url)->assertForbidden();
    $this->post($url.'/preview', ($this->upload)())->assertForbidden();
    $this->post($url.'/discard', ['revision' => $draft->result['revision'], 'discard' => 1])->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->owner->id])->post($url.'/discard', ['revision' => $draft->result['revision'], 'discard' => 1])->assertRedirect();
    expect($draft->fresh())->toBeNull();
});

it('only reads structured product data from the supplied shop page', function () {
    $website = new class(app(ShopImportFile::class)) extends ShopImportWebsite
    {
        protected function read(string $url, int $milliseconds, ?string &$redirect): string
        {
            return '<html><head><script src="https://cdn.shopify.com/x.js"></script><script type="application/ld+json">{"@graph":[{"@type":"Product","name":"Studio cup","description":"<b>Glazed</b>","image":["/photo.png"],"offers":[{"priceCurrency":"USD","price":"18.00","name":"Natural"},{"priceCurrency":"EUR","price":"22"}]}]}</script></head></html>';
        }
    };
    app()->instance(ShopImportWebsite::class, $website);
    [$picker] = ($this->previewLink)('https://marketsandmakers.test/sell', ['website' => 'studio.example.test/shop', 'permission' => 1]);
    $this->get($picker)->assertOk()->assertSeeText('1 product option.')->assertDontSeeText('1 product options.');
    $this->post($this->url.'/preview', ['source' => 'website', 'permission' => 1, 'website' => 'studio.example.test/shop'])->assertSessionHasNoErrors()->assertRedirect();
    $source = ($this->draft)()->payload;
    expect($source['platform'])->toBe('Shopify')->and($source['items'])->toHaveCount(1)->and($source['items'][0])
        ->toMatchArray(['title' => 'Studio cup', 'price' => 1800, 'description' => 'Glazed', 'option' => 'Natural', 'photo' => 'https://studio.example.test/photo.png']);
    $this->get($this->url)->assertOk()->assertSeeText('Studio cup')->assertDontSee('cdn.shopify.com/x.js');
});

it('takes a single website product straight from its photos and options to a private draft', function () {
    $fixture = getenv('WEBSITE_PICK_FIXTURES');
    if ($fixture) {
        $this->withVite();
        config(['marketplace.basket_design_preview' => true]);
    }
    $capture = function (string $stage, $response) use ($fixture): void {
        if ($fixture) {
            $directory = storage_path('framework/testing/marketplace-bring');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
            file_put_contents($directory.'/website-pick-'.$stage.'.html', $response->getContent());
        }
    };
    $website = new class(app(ShopImportFile::class)) extends ShopImportWebsite
    {
        public bool $reachable = false;

        protected function read(string $url, int $milliseconds, ?string &$redirect): string
        {
            return $this->reachable ? <<<'HTML'
                <html><head><script type="application/ld+json">
                {"@type":"ProductGroup","name":"Studio mug","category":"Pottery","image":"/mug.jpg","hasVariant":[
                  {"@type":"Product","name":"Studio mug","color":"Sand","offers":{"price":24,"priceCurrency":"USD"}},
                  {"@type":"Product","name":"Studio mug","color":"Forest","image":"/forest.jpg","offers":{"price":28,"priceCurrency":"USD"}}
                ]}</script></head></html>
                HTML : '';
        }
    };
    app()->instance(ShopImportWebsite::class, $website);
    $capture('source', $this->get($this->url)->assertOk());
    $fields = ['source' => 'website', 'permission' => 1, 'website' => 'studio.example.test/products/mug'];
    $this->from($this->url)->post($this->url.'/preview', $fields)->assertRedirect($this->url)->assertSessionHasErrors('website');
    $error = $this->get($this->url)->assertOk()->assertSee($fields['website']);
    $capture('failed', $error);
    $website->reachable = true;
    $this->post($this->url.'/preview', $fields)->assertRedirect($this->url)->assertSessionHasNoErrors();
    $draft = ($this->draft)();
    $picker = $this->get($this->url)->assertOk()->assertSeeText('Studio mug');
    $error->assertSeeText('Add a product by hand');
    $picker->assertSeeTextInOrder(['Choose product options', 'Studio mug', 'Sand', 'Forest'])->assertSee('data-direct-product', false)
        ->assertDontSeeText('Choose individual options');
    $capture('picker', $picker);
    expect($draft->result['selected'])->toBe([])->and(Listing::count())->toBe(0);
    $items = collect($draft->payload['items'])->keyBy('option');
    $keys = [$items['Forest']['key']];
    $revision = $this->postJson($this->url.'/save', ['revision' => $draft->result['revision'], 'selected' => $keys])
        ->assertOk()->json('revision');
    $this->get($this->url)->assertViewHas('selected', $keys);
    $website->reachable = false;
    $this->from($this->url)->post($this->url.'/preview', $fields + ['replace' => 1, 'revision' => $revision])
        ->assertSessionHasErrors('website');
    $this->get($this->url)->assertViewHas('selected', $keys);
    $this->post($this->url.'/save', ['revision' => $revision, 'selected' => $keys, 'next' => 'review'])
        ->assertRedirect($this->url.'?review=1');
    $revision = $draft->fresh()->result['revision'];
    $capture('review', $this->get($this->url.'?review=1')->assertOk()
        ->assertSeeText('Forest')->assertSeeText('$28.00')->assertDontSeeText('Sand'));
    $this->post($this->url.'/confirm', ['revision' => $revision])->assertSessionHasErrors('confirm');
    expect(Listing::count())->toBe(0);
    $products = route('marketplace.public.maker.dashboard', ['id' => $this->maker->id, 'tab' => 'products']);
    $this->post($this->url.'/confirm', ['revision' => $revision, 'confirm' => 1])->assertRedirect($products);
    $listing = Listing::sole();
    expect($listing->maker_id)->toBe($this->maker->id)->and($listing->variant_label)->toBe('Forest')
        ->and($listing->images)->toBe(['https://studio.example.test/forest.jpg'])
        ->and($listing->price_cents)->toBe(2800)->and(Listing::publiclyVisible()->count())->toBe(0);
    $capture('saved', $this->get($products)->assertOk()->assertSeeText('Studio mug'));
    Http::assertNothingSent();
});

it('imports only the reviewed size and scent from a grouped website product', function () {
    $website = new class(app(ShopImportFile::class)) extends ShopImportWebsite
    {
        protected function read(string $url, int $milliseconds, ?string &$redirect): string
        {
            return <<<'HTML'
                <html><head><script type="application/ld+json">
                {"@type":"ProductGroup","name":"Studio Candle","category":"Candles","image":"/jar.jpg","description":"Poured in small batches.","hasVariant":[
                  {"@type":"Product","name":"Studio Candle","size":"8 oz","additionalProperty":{"name":"Scent","value":"Pine"},"offers":{"price":14,"priceCurrency":"USD"}},
                  {"@type":"Product","name":"Studio Candle","size":"8 oz","additionalProperty":{"name":"Scent","value":"Cedar"},"offers":{"price":15,"priceCurrency":"USD"}},
                  {"@type":"Product","size":"12 oz","scent":"Cedar","image":"/large.jpg","offers":{"price":22,"priceCurrency":"USD"}},
                  {"@type":"Product","name":"Studio Candle","size":"8 oz","additionalProperty":{"name":"Scent","value":"Pine"},"offers":{"price":14,"priceCurrency":"USD"}},
                  {"@type":"Product","name":"Studio Candle","size":"12 oz","scent":"Pine","offers":{"price":18,"priceCurrency":"EUR"}}
                ]}</script></head></html>
                HTML;
        }
    };
    app()->instance(ShopImportWebsite::class, $website);
    $apply = 'https://marketsandmakers.test/sell';
    $address = 'candles.example.test/collection';
    [, $token] = ($this->previewLink)($apply, ['website' => $address, 'permission' => 1]);
    $this->post($apply, [
        'website' => $address, 'shop_preview' => $token,
        'name' => 'Candle shop', 'story' => 'Pouring candles.', 'city' => 'Easley', 'maker_promise' => 1,
    ])->assertSessionHasNoErrors()->assertRedirect();
    $maker = Maker::where('name', 'Candle shop')->sole();
    $url = route('marketplace.public.bring', $maker->id);
    $draft = ($this->draft)();
    $items = $draft->payload['items'];
    expect(array_column($items, 'option'))->toBe(['8 oz · Pine', '8 oz · Cedar', '12 oz · Cedar'])
        ->and(array_unique(array_column($items, 'product')))->toHaveCount(1)
        ->and($items[2]['photo'])->toBe('https://candles.example.test/large.jpg')
        ->and($draft->result['selected'])->toBeEmpty();
    $this->post($url.'/save', ['revision' => $draft->result['revision'], 'selected' => [$items[1]['key']], 'next' => 'review'])
        ->assertRedirect($url.'?review=1');
    $this->get($url.'?review=1')->assertOk()->assertSeeText('8 oz · Cedar')->assertDontSeeText('Pine')->assertDontSeeText('12 oz');
    $this->post($url.'/confirm', ['revision' => $draft->fresh()->result['revision'], 'confirm' => 1])->assertSessionHasNoErrors()->assertRedirect();
    $listing = Listing::sole();
    expect($listing->maker_id)->toBe($maker->id)->and($listing->variant_label)->toBe('8 oz · Cedar')
        ->and($listing->title)->toBe('Studio Candle')->and($listing->price_cents)->toBe(1500)
        ->and($listing->images)->toBe(['https://candles.example.test/jar.jpg'])->and($listing->category)->toBe('Candles')
        ->and($listing->description)->toBe('Poured in small batches.')->and(Listing::publiclyVisible()->count())->toBe(0);
});

it('imports a Squarespace storefront with grouped private options, USD sale prices and editable galleries', function () {
    $web = new class(app(ShopImportFile::class)) extends ShopImportWebsite
    {
        public array $requests = [];

        public array $catalog = [];

        protected function read(string $url, int $milliseconds, ?string &$redirect): string
        {
            return '<script src="https://static1.squarespace.com/site.js"></script><title>Stoneware</title>'
                .'<a href="https://unrelated.example.test/shop">No</a><a href="//other.example.test/store">No</a>'
                .'<a href="/shop">Shop</a><meta property="og:title" content="Incorrect starting price">'
                .'<meta property="product:price:currency" content="USD"><meta property="product:price:amount" content="1.00">';
        }

        protected function readCatalog(string $url, int $milliseconds): string
        {
            $this->requests[] = $url;

            return json_encode($this->catalog);
        }
    };
    app()->instance(ShopImportWebsite::class, $web);
    $cdn = 'https://images.squarespace-cdn.com/content/v1/maker/';
    $photos = array_map(fn ($i) => ['id' => 'photo-'.$i, 'assetUrl' => $cdn.$i.'.jpg'], range(1, 7));
    $clay = ['id' => 'glaze-1', 'sku' => 'shared', 'priceMoney' => ['currency' => 'USD', 'value' => '25.50'],
        'optionValues' => [['value' => 'Sand'], ['value' => '8 oz']], 'mainImageId' => 'photo-2', 'qtyInStock' => 0, 'unlimited' => true];
    $blue = ['id' => 'glaze-2', 'sku' => 'shared', 'priceMoney' => ['currency' => 'USD', 'value' => '27.00'],
        'onSale' => true, 'salePriceMoney' => ['currency' => 'USD', 'value' => '22.75'], 'attributes' => ['Color' => 'Blue'],
        'mainImage' => $photos[3], 'qtyInStock' => 0, 'unlimited' => false];
    $cup = ['id' => 'cup', 'workflowState' => 1, 'title' => 'Cup', 'fullUrl' => '/shop/p/cup', 'excerpt' => '<p>Hand thrown</p>',
        'categoryIds' => ['pots'], 'assetUrl' => $cdn.'cover.jpg',
        'items' => [...$photos, $photos[0], ['id' => 'other', 'assetUrl' => 'https://other.test/a.jpg']],
        'structuredContent' => ['_type' => 'StoreItem', 'variants' => [$clay, $blue]]];
    $plate = ['id' => 'plate', 'workflowState' => 1, 'title' => 'Plate', 'fullUrl' => '/shop/p/plate',
        'structuredContent' => ['_type' => 'StoreItem', 'variants' => [['id' => 'plate-v1', 'priceMoney' => ['value' => '18.00', 'currency' => 'USD']]]]];
    $base = ['collection' => ['enabled' => true, 'typeName' => 'products', 'fullUrl' => '/shop'],
        'nestedCategories' => ['categories' => [['id' => 'pots', 'displayName' => 'Ceramics', 'fullUrl' => '/shop/pots', 'active' => true]]]];
    $web->catalog = $base + ['items' => [$cup, $plate]];
    $input = ['source' => 'website', 'website' => 'studio.example.test/?track=ignore#top', 'permission' => 1];
    $this->post($this->url.'/preview', $input)->assertSessionHasNoErrors()->assertRedirect($this->url);
    $draft = ($this->draft)();
    $source = $draft->payload;
    [$sand, $ocean, $dish] = $source['items'];
    expect($web->requests)->toBe(['https://studio.example.test/shop?format=json'])
        ->and($source['scope'])->toBe('shop')->and($source['partial'])->toBeFalse()
        ->and($source['items'])->toHaveCount(3)->and($sand)->toMatchArray(['title' => 'Cup', 'option' => 'Sand · 8 oz',
            'category' => 'Ceramics', 'price' => 2550, 'photo' => $cdn.'2.jpg', 'description' => 'Hand thrown'])
        ->and($sand['reference'])->not->toHaveKey('quantity')
        ->and($ocean)->toMatchArray(['price' => 2275, 'photo' => $cdn.'4.jpg', 'option' => 'Blue'])
        ->and($ocean['reference']['quantity'])->toBe(0)
        ->and($ocean['key'])->not->toBe($sand['key'])->and($ocean['product'])->toBe($sand['product'])
        ->and($dish['option'])->toBe('')->and($dish['photo'])->toBeNull()->and(Listing::count())->toBe(0);
    $this->get($this->url)->assertOk()->assertSee($cdn.'cover.jpg')->assertSee($cdn.'2.jpg')->assertSee('0 in stock')
        ->assertSeeText('Blue is sold out on your website.');
    $this->post($this->url.'/save', ['revision' => $draft->result['revision'], 'selected' => [$sand['key']], 'next' => 'review'])
        ->assertRedirect($this->url.'?review=1');
    $this->get($this->url.'?review=1')->assertOk()->assertSeeText('Sand')->assertSee($cdn.'2.jpg')
        ->assertDontSeeText('Sold out on your website')->assertDontSeeText('Blue')->assertDontSee('class="import-review"', false);
    $this->post($this->url.'/save', ['revision' => $draft->fresh()->result['revision'], 'selected' => [$ocean['key']], 'next' => 'review'])
        ->assertRedirect($this->url.'?review=1');
    $this->get($this->url.'?review=1')->assertOk()->assertSeeText('Blue')->assertSee($cdn.'4.jpg')->assertSeeText('Sold out on your website')
        ->assertDontSeeText('A product photo is missing.');
    $this->get(Str::beforeLast($this->url, '/bring').'?tab=products')->assertOk()
        ->assertSee('Review 1 product')->assertSee($this->url.'?review=1')->assertDontSee('No products yet');
    $this->post($this->url.'/confirm', ['revision' => $draft->fresh()->result['revision'], 'confirm' => 1])->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'Saved privately · 1 product · 1 option');
    $copy = Listing::sole();
    expect($copy->images)->toHaveCount(8)->and($copy->images[0])->toBe($cdn.'4.jpg')
        ->and($copy->price_cents)->toBe(2275)->and($copy->variant_label)->toBe('Blue')
        ->and($copy->status)->toBe('pending')->and($copy->stock_quantity)->toBe(0)->and($copy->squarespaceVariant)->toBeNull();
    $url = Str::beforeLast($this->url, '/bring').'/listings';
    $edit = ['listing_id' => $copy->id, 'title' => 'My cup', 'description' => 'Ceramic', 'category' => 'Pots',
        'price' => '24', 'variant_label' => 'Blue', 'shipping' => 1];
    $this->post($url, $edit)->assertSessionHasNoErrors();
    $this->post($url, $edit + ['image_urls' => implode("\n", array_column($photos, 'assetUrl'))])->assertSessionHasErrors('photos', errorBag: 'listing');
    $web->catalog = $base + ['item' => $cup, 'pagination' => ['prevItem' => $plate]];
    $single = $web->preview('studio.example.test/shop/p/cup');
    expect(array_column($single['items'], 'key'))->toBe([$sand['key'], $ocean['key']]);
    $intake = app(\App\Services\Marketplace\ShopIntake::class);
    expect($intake->createDrafts($this->maker->fresh(), $single, [$sand['key'], $ocean['key']]))->toBe(1)
        ->and(Listing::count())->toBe(2)->and(Listing::where('variant_family_id', $copy->id)->count())->toBe(2)
        ->and($copy->fresh()->images)->toBe($copy->images)->and($copy->fresh()->price_cents)->toBe(2400)
        ->and(Listing::publiclyVisible()->count())->toBe(0);
    $web->catalog = $base + ['items' => [$cup, $plate]];
    expect($web->preview('studio.example.test/shop/pots')['items'])->toHaveCount(2);
    $placeholder = 'https://static1.squarespace.com/static/studio/shop/plate/1234/';
    $web->catalog['items'][1]['assetUrl'] = $placeholder;
    $web->catalog['items'][1]['items'] = $photos;
    $web->catalog['items'][1]['structuredContent']['variants'][0]['mainImage'] = ['assetUrl' => $placeholder.'?format=300w'];
    $fallback = $web->preview('studio.example.test/shop');
    expect($fallback['items'][2]['photo'])->toBe($cdn.'1.jpg')
        ->and($fallback['galleries'][$dish['product']])->toBe(array_column($photos, 'assetUrl'));
    $web->catalog['items'][0]['structuredContent']['variants'][1]['salePriceMoney']['currency'] = 'CAD';
    $web->catalog['items'][1]['workflowState'] = 0;
    $filtered = $web->preview('studio.example.test/shop');
    expect($filtered['partial'])->toBeTrue()->and(array_column($filtered['items'], 'key'))->toBe([$sand['key']]);
    expect(fn () => $web->preview('studio.example.test/shop/p/other'))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect($web->requests)->toBe(array_map(fn ($s) => 'https://studio.example.test/shop'.$s.'?format=json', ['', '/p/cup', '/pots', '', '', '/p/other']));
});

it('reads only explicit Shopify USD variants from an owner-supplied page and does not import starting prices', function () {
    $website = new class(app(ShopImportFile::class)) extends ShopImportWebsite
    {
        public string $currency = 'USD';

        protected function read(string $url, int $milliseconds, ?string &$redirect): string
        {
            return <<<HTML
                <html><head>
                <meta property="og:site_name" content="Mountain Studio">
                <script src="https://cdn.shopify.com/theme.js"></script>
                <script>Shopify.currency = {"active":"$this->currency","rate":"1.0"};</script>
                <script id="apple-pay-shop-capabilities" type="application/json">{"currencyCode":"USD"}</script>
                <script type="application/ld+json">
                {"@type":"Product","name":"Fir Candle","offers":{"priceCurrency":"USD","price":6}}
                </script></head><body>
                <article>River Candle · From $5</article>
                <script type="application/json" data-product-json>
                {"product":{"title":"Fir Candle","type":"Candles","price":600,"price_varies":true,"featured_image":"//cdn.shopify.com/fir.jpg",
                  "description":"<p>Made in small batches.</p>","variants":[
                  {"title":"Small","public_title":"4 oz","id":"131223","sku":"CANDLE-A","inventory_quantity":10,"weight":227,"price":1400,"compare_at_price":2200,"featured_image":{"src":"/small.jpg"}},
                  {"title":"Large","price":3000,"featured_image":null},
                  {"options":["Wax melt","Pine"],"price":675},
                  {"title":"Sample","price":0},
                  {"title":"Unknown","price":"19.95"},
                  {"title":"Other currency","price":1500,"currency":"GBP"}
                ]}}
                </script></body></html>
                HTML;
        }
    };
    app()->instance(ShopImportWebsite::class, $website);
    $this->post($this->url.'/preview', ['source' => 'website', 'website' => 'candles.example.test', 'permission' => 1])
        ->assertSessionHasNoErrors()->assertRedirect($this->url);
    $draft = ($this->draft)();
    $items = $draft->payload['items'];
    expect($draft->payload['profile']['name'])->toBe('Mountain Studio')
        ->and(array_column($items, 'price'))->toBe([1400, 3000, 675])
        ->and(array_column($items, 'option'))->toBe(['4 oz', 'Large', 'Wax melt · Pine'])
        ->and($items[0]['reference'])->toMatchArray(['variant_id' => '131223', 'sku' => 'CANDLE-A', 'quantity' => 10])
        ->and($items[0]['weight_oz'])->toBe(8.008)->and($items[1]['weight_oz'])->toBeNull()
        ->and($items[0]['photo'])->toBe('https://candles.example.test/small.jpg')
        ->and($items[1]['photo'])->toBe('https://cdn.shopify.com/fir.jpg')
        ->and($items[1]['description'])->toBe('Made in small batches.')
        ->and($draft->result['selected'])->toBeEmpty();
    $this->get($this->url)->assertOk()->assertSeeText('Only products we could read on this page')->assertSeeText('Fir Candle')
        ->assertDontSeeText('River Candle')->assertDontSeeText('Other currency')->assertDontSeeText('Unknown');
    $website->currency = 'CAD';
    $foreign = $website->preview('candles.example.test', true);
    expect($foreign['items'])->toBeEmpty();
});

it('leaves explicitly non-USD rows out of product exports instead of changing the currency', function () {
    $file = UploadedFile::fake()->createWithContent('listings.csv',
        "TITLE,CURRENCY_CODE,PRICE,IMAGE1\nCloud mug,USD,18,https://images.example.test/cloud.jpg\nOcean mug,CAD,22,\n");
    $preview = app(ShopImportFile::class)->preview($file);
    expect(array_column($preview['items'], 'title'))->toBe(['Cloud mug'])->and($preview['skipped'])->toBe(1);
});

it('keeps connected products private until selected and puts the right store first', function () {
    $this->maker->update(['status' => 'approved']);
    $base = 'https://marketsandmakers.test/maker/'.$this->maker->id;
    $this->get($base.'?tab=products')->assertOk()->assertSeeText('Add a product')->assertDontSee('data-mm-filters');
    $this->get($base.'?tab=orders')->assertOk()->assertSeeText('Market pickup')->assertSeeText('Receipt requests');
    foreach (['ash-studio', 'ash-holiday'] as $slug) {
        $install = Operation::create(['kind' => 'mm_direct_store_install', 'subject_id' => $this->maker->id, 'status' => 'connected', 'uuid' => Str::uuid(),
            'payload' => ['domain' => $slug.'.myshopify.com', 'installed_at' => now()->timestamp]]);
    }
    $url = $this->url.'?store='.$install->id;
    $this->get($base.'/store-catalog')->assertOk()->assertSeeText('Choose products')
        ->assertSee('/bring?store='.$install->id, false)->assertDontSeeText('Shoppers can discover your products.')
        ->assertSeeText('Off')->assertSee('/store-catalog/checkout/'.$install->id, false)->assertDontSeeText('Review Shopify billing');
    config(['evergrove_channel.paid_enabled' => true]);
    \App\Models\Marketplace\Setting::updateOrCreate(['id' => 1], ['readiness' => ['live_shopify_installations' => [$install->id]]]);
    $settings = $this->get($base.'/store-catalog')->assertOk()->assertSeeText('View checkout status')
        ->assertSeeText('Launch review')->assertSeeText('Off')->assertDontSeeText('Checkout ready');
    expect(substr_count($settings->getContent(), 'Launch review'))->toBe(1);
    config(['evergrove_channel.paid_enabled' => false]);
    expect($this->get($url)->assertOk()->getContent())->toMatch('/<details class="panel"\s+open\s*>\s*<summary>ash-holiday\.myshopify\.com<\/summary>/');
    $this->post($this->url.'/preview', ($this->upload)())->assertSessionHasNoErrors();
    $this->get($url)->assertOk()->assertSeeText('Switch to ash-holiday.myshopify.com')->assertSeeText('Ash bowl');
});

it('resumes only the signed-in owner’s Shopify picker in a fresh browser', function () {
    $this->maker->update(['status' => 'approved']);
    $install = Operation::create(['kind' => 'mm_direct_store_install', 'subject_id' => $this->maker->id,
        'uuid' => Str::uuid(), 'status' => 'connected', 'payload' => ['domain' => 'studio.myshopify.com']]);
    $login = 'https://marketsandmakers.test/account';
    $path = $this->url.'?store='.$install->id;
    $credentials = ['role' => 'maker', 'email' => $this->owner->email, 'password' => 'picker-test-password'];
    \App\Models\Marketplace\IdentityFactor::create(['identity_id' => $this->owner->id, 'version' => 1,
        'password_hash' => \Illuminate\Support\Facades\Hash::make($credentials['password'])]);
    $this->flushSession();
    $this->get($path.'&next=https://example.com')->assertRedirect($login.'?role=maker');
    $this->post($login.'/password', $credentials)->assertRedirect($path)->assertSessionMissing('mm_shopify_picker');
    $this->flushSession();
    $this->get($path)->assertRedirect();
    $this->travel(16)->minutes();
    $this->post($login.'/password', $credentials)->assertRedirect('https://marketsandmakers.test/maker/'.$this->maker->id);
    $this->flushSession();
    $this->get($path)->assertRedirect();
    Membership::where('identity_id', $this->owner->id)->update(['active' => false]);
    $this->post($login.'/password', $credentials)->assertRedirect('https://marketsandmakers.test/sell');
    $this->get($path)->assertForbidden();
});

it('opens the exact connected Shopify catalog and keeps prior choices without overwriting a saved draft', function () {
    $this->maker->update(['status' => 'approved']);
    foreach (['studio', 'satellite'] as $name) {
        $domain = $name.'.myshopify.com';
        $receipt = \App\Services\Marketplace\ChannelAgreement::accept($this->maker, $this->owner->id, $domain, [
            'agreement_store' => $domain, 'agreement_digest' => \App\Services\Marketplace\ChannelAgreement::digest(),
            'data_agreement' => '1'], [], true);
        $link = Operation::create(['kind' => 'mm_direct_store_install', 'subject_id' => $this->maker->id,
            'uuid' => Str::uuid(), 'status' => 'connected', 'payload' => [...$receipt, 'domain' => $domain,
                'owner_id' => $this->owner->id, 'maker_id' => $this->maker->id, 'installed_at' => now()->timestamp]]);
        $urls[$name] = $this->url.'?store='.$link->id;
        foreach (['47', '48'] as $variant) {
            ChannelVariant::create(['maker_id' => $this->maker->id, 'channel_installation_id' => $link->id,
                'shop_domain' => $domain, 'product_id' => '9', 'variant_id' => $variant, 'title' => $name.' cap',
                'visible' => $variant === '47', 'checked_at' => now(),
                'snapshot' => ['price_cents' => 1500, 'option' => 'Size '.$variant, 'available' => true]]);
        }
    }
    $picker = $this->get($urls['satellite'])->assertOk()->assertSeeText('satellite cap')
        ->assertDontSeeText('studio cap')->assertViewHas('selected', ['47']);
    expect(Operation::where('kind', 'mm_bring_draft')->exists())->toBeFalse();
    $original = $link->payload;
    $link->update(['payload' => [...$original, 'agreement_digest' => 'expired']]);
    $this->get($urls['satellite'])->assertOk()->assertDontSeeText('satellite cap');
    $this->postJson($this->url.'/save', ['revision' => $picker->viewData('revision'),
        'initial_store' => $link->id, 'selected' => ['48']])->assertConflict();
    $link->update(['payload' => $original]);
    $this->postJson($this->url.'/save', ['revision' => $picker->viewData('revision'),
        'initial_store' => $link->id, 'selected' => ['48']])->assertOk();
    $this->get($urls['studio'])->assertOk()->assertSeeText('Switch to studio.myshopify.com')
        ->assertSeeText('studio cap')->assertDontSeeText('satellite cap')->assertSeeText('Keep my draft')
        ->assertViewHas('selected', ['48']);
    $this->get($this->url)->assertOk()->assertSeeText('satellite cap')->assertDontSeeText('studio cap');
    expect(ChannelVariant::publiclyVisible()->where('channel_installation_id', $link->id)->sole()->variant_id)->toBe('47');

    // Older installations could disappear while leaving a private picker draft behind.
    $draft = ($this->draft)();
    $before = $draft->result;
    $link->delete();
    $fresh = $this->get($urls['studio'])->assertOk()->assertSeeText('studio cap')
        ->assertDontSeeText('satellite cap')->assertViewHas('selected', ['47']);
    expect($draft->fresh()->result)->toBe($before);
    $input = ['initial_store' => $fresh->viewData('initialStore'), 'revision' => $fresh->viewData('revision'), 'selected' => ['48']];
    $this->postJson($this->url.'/save', $input)->assertOk();
    $this->postJson($this->url.'/save', $input)->assertConflict();
    expect($draft->fresh()->payload['label'])->toBe('studio.myshopify.com')
        ->and($draft->fresh()->result['selected'])->toBe(['48']);
});

it('shows the launched Shopify publication over thirteen saved products and requires a current confirmed switch', function () {
    $this->maker->update(['status' => 'approved']);
    foreach (['previous' => 13, 'requested' => 1] as $shop => $count) {
        $domain = $shop.'.myshopify.com';
        $receipt = \App\Services\Marketplace\ChannelAgreement::accept($this->maker, $this->owner->id, $domain, [
            'agreement_store' => $domain, 'agreement_digest' => \App\Services\Marketplace\ChannelAgreement::digest(),
            'data_agreement' => '1'], [], true);
        $links[$shop] = Operation::create(['kind' => 'mm_direct_store_install', 'subject_id' => $this->maker->id,
            'uuid' => Str::uuid(), 'status' => 'connected', 'payload' => [...$receipt, 'domain' => $domain,
                'owner_id' => $this->owner->id, 'maker_id' => $this->maker->id, 'installed_at' => now()->timestamp]]);
        foreach (range(1, $count) as $i) {
            ChannelVariant::create(['maker_id' => $this->maker->id, 'channel_installation_id' => $links[$shop]->id,
                'shop_domain' => $domain, 'product_id' => (string) $i, 'variant_id' => (string) $i,
                'title' => $shop === 'previous' ? 'Preset '.$i : 'Stylish Caps', 'visible' => false, 'checked_at' => now(),
                'snapshot' => ['price_cents' => 1500, 'option' => 'One size', 'available' => true]]);
        }
    }
    $this->post($this->url.'/preview', ['source' => 'shopify', 'store' => $links['previous']->id])->assertRedirect();
    $draft = ($this->draft)();
    $before = $draft->result;
    $target = $links['requested'];
    $path = $this->url.'?store='.$target->id;
    $this->get($path)->assertOk()->assertSeeText('Stylish Caps')->assertDontSeeText('Preset ')
        ->assertSeeText('1 product')->assertSeeText('Keep my draft');
    $this->get($this->url.'?store=99999999')->assertNotFound();
    $input = ['revision' => $before['revision'], 'store' => $target->id, 'source' => 'shopify'];
    $this->postJson($this->url.'/preview', $input)->assertJsonValidationErrors('replace');
    $this->postJson($this->url.'/preview', ['revision' => (string) Str::uuid(), 'replace' => 1] + $input)->assertConflict();
    $grant = $target->payload;
    $target->update(['payload' => [...$grant, 'agreement_digest' => 'expired']]);
    $this->get($path)->assertOk()->assertDontSeeText('Stylish Caps')->assertDontSeeText('Preset ')->assertSeeText('Check again');
    $this->postJson($this->url.'/preview', ['replace' => 1] + $input)->assertConflict();
    expect($draft->fresh()->result)->toBe($before)
        ->and($draft->fresh()->payload['items'])->toHaveCount(13);
    $target->update(['payload' => $grant]);
    $this->post($this->url.'/preview', ['replace' => 1] + $input)->assertRedirect($this->url);
    $this->get($this->url)->assertOk()->assertSeeText('Stylish Caps')->assertDontSeeText('Preset ');
    expect($draft->fresh()->payload['install_id'])->toBe($target->id)
        ->and(ChannelVariant::publiclyVisible()->where('maker_id', $this->maker->id)->exists())->toBeFalse();
});

it('requires maker approval and private review before sharing or withdrawing Shopify variants', function () {
    $url = $this->url;
    $domain = 'ash-studio.myshopify.com';
    $install = Operation::create(['kind' => 'mm_direct_store_install', 'subject_id' => $this->maker->id, 'status' => 'connected', 'uuid' => Str::uuid(),
        'payload' => ['domain' => $domain, 'installed_at' => now()->timestamp]]);
    foreach (['12', '13'] as $variant) {
        ChannelVariant::create(['maker_id' => $this->maker->id, 'channel_installation_id' => $install->id, 'shop_domain' => $domain, 'variant_id' => $variant, 'product_id' => '10',
            'title' => 'Ash bowl', 'visible' => false, 'checked_at' => now(), 'snapshot' => ['option' => 'Size '.$variant, 'price_cents' => 1000, 'weight_oz' => 18, 'photo' => null]]);
    }
    $this->post($url.'/preview', ['source' => 'shopify', 'store' => $install->id])->assertSessionHasNoErrors()->assertRedirect();
    $this->post($url.'/save', ['revision' => ($this->draft)()->result['revision'], 'selected' => ['13']])->assertRedirect();
    $this->get($url)->assertOk()->assertSee('data-products')->assertDontSeeText('Ship weight');
    $this->get($url.'?review=1')->assertOk()->assertSeeText('Ship weight 18 oz')->assertSeeText('Size 13')->assertDontSeeText('Size 12')->assertDontSeeText('Share selection');
    $confirm = ['revision' => ($this->draft)()->result['revision'], 'confirm' => 1];
    $this->post($url.'/confirm', $confirm)->assertForbidden();
    $this->maker->update(['status' => 'approved']);
    expect(ChannelVariant::publiclyVisible()->count())->toBe(0);
    $this->post($url.'/confirm', $confirm)->assertRedirect()->assertSessionHasNoErrors();
    expect(ChannelVariant::publiclyVisible()->sole()->variant_id)->toBe('13')
        ->and($install->fresh()->payload['catalog_scope'])->toBe(['include' => ['13'], 'future' => false, 'exclude' => ['12']]);
    $this->post($url.'/withdraw', ['withdraw' => 1, 'source' => 'shopify', 'store' => $install->id])->assertRedirect();
    expect(ChannelVariant::publiclyVisible()->count())->toBe(0);
});

it('keeps shared Shopify options selected and preserves explicit changes when the catalog needs a refresh', function () {
    $this->maker->update(['status' => 'approved']);
    $url = $this->url;
    $domain = 'ash-studio.myshopify.com';
    $scope = ['include' => ['12', '15'], 'future' => false, 'exclude' => ['14', '16']];
    $install = Operation::create(['kind' => 'mm_direct_store_install', 'subject_id' => $this->maker->id, 'status' => 'connected', 'uuid' => Str::uuid(),
        'payload' => ['domain' => $domain, 'installed_at' => now()->timestamp, 'catalog_scope' => $scope]]);
    $rows = collect(['12' => 'Blue', '13' => 'Green', '14' => 'Red', '15' => 'Natural'])->mapWithKeys(function ($name, $variant) use ($install, $domain) {
        return [$variant => ChannelVariant::create(['maker_id' => $this->maker->id, 'channel_installation_id' => $install->id, 'shop_domain' => $domain,
            'variant_id' => (string) $variant, 'product_id' => '10', 'title' => 'Ash bowl', 'visible' => in_array($variant, [12, 15], true),
            'checked_at' => $variant === 15 ? now()->subHours(2) : now(),
            'snapshot' => ['option' => $name, 'price_cents' => 1200, 'photo' => 'https://images.example.test/ash.jpg', 'available' => true]])];
    });
    $preview = ['source' => 'shopify', 'store' => $install->id];
    $draft = $this->draft;
    $this->post($url.'/preview', $preview)->assertRedirect($url);
    expect($draft()->result['selected'])->toBe(['12'])->and($draft()->result['future'])->toBeFalse();
    expect($install->fresh()->payload['catalog_scope'])->toBe($scope);
    $picker = $this->get($url)->assertOk()->assertViewHas('selected', ['12']);
    $this->post($url.'/save', ['revision' => $draft()->result['revision'], 'selected' => ['12', '13']])->assertRedirect();
    $review = $this->get($url.'?review=1')->assertOk()->assertSeeText('1 to add · 0 to hide')->assertSeeText('Blue')->assertSeeText('Green');
    if (getenv('MARKETPLACE_BRING_FIXTURES')) {
        $dir = storage_path('framework/testing/marketplace-bring');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($dir);
        $before = preg_replace('/(name="selected\[\]" value="12")\s+checked/', '$1', $picker->getContent());
        file_put_contents($dir.'/connected-before.html', str_replace('1 chosen', '0 chosen', $before));
        file_put_contents($dir.'/connected-picker.html', $picker->getContent());
        file_put_contents($dir.'/connected-review.html', $review->getContent());
    }
    $rows[13]->update(['snapshot' => [...$rows[13]->snapshot, 'price_cents' => 1500]]);
    $revision = $draft()->result['revision'];
    $this->from($url.'?review=1')->post($url.'/confirm', ['revision' => $revision, 'confirm' => 1])
        ->assertRedirect($url.'?review=1')->assertSessionHasErrors('source');
    $stale = $this->get($url.'?review=1')->assertOk()->assertSeeText('Refresh catalog')->assertDontSeeText('Share selection');
    if (isset($dir)) {
        file_put_contents($dir.'/connected-stale.html', $stale->getContent());
    }
    expect($install->fresh()->payload['catalog_scope'])->toBe($scope);

    $this->post($url.'/preview', [...$preview, 'replace' => 1, 'revision' => $revision])->assertRedirect($url);
    expect($draft()->result['selected'])->toBe(['12', '13']);
    if (isset($dir)) {
        file_put_contents($dir.'/connected-refreshed.html', $this->get($url)->assertOk()->getContent());
    }
    $this->post($url.'/confirm', ['revision' => $revision, 'confirm' => 1])->assertConflict();
    $this->get($url.'?review=1')->assertOk()->assertSeeText('$15.00')->assertSeeText('1 to add · 0 to hide');
    $this->post($url.'/save', ['revision' => $draft()->result['revision'], 'selected' => ['13']])->assertRedirect();
    $this->get($url.'?review=1')->assertOk()->assertSeeText('1 to add · 1 to hide');
    $this->post($url.'/preview', [...$preview, 'replace' => 1, 'revision' => $draft()->result['revision']])->assertRedirect($url);
    expect($draft()->result['selected'])->toBe(['13']);
    $this->post($url.'/confirm', ['revision' => $draft()->result['revision'], 'confirm' => 1])->assertRedirect()->assertSessionHasNoErrors();
    expect($rows[12]->fresh()->visible)->toBeFalse()->and($rows[13]->fresh()->visible)->toBeTrue()
        ->and($install->fresh()->payload['catalog_scope']['include'])->toBe(['13', '15'])
        ->and($install->fresh()->payload['catalog_scope']['exclude'])->toContain('12', '14', '16');
    $install->update(['payload' => \Illuminate\Support\Arr::except($install->fresh()->payload, 'catalog_scope')]);
    $this->post($url.'/preview', $preview)->assertRedirect($url);
    expect($draft()->result['selected'])->toBe(['13']);
    $this->post($url.'/discard', ['revision' => $draft()->result['revision'], 'discard' => 1])->assertRedirect();

    // Previewing a different store with the same option ID cannot pick it from this selection.
    $second = Operation::create(['kind' => 'mm_direct_store_install', 'subject_id' => $this->maker->id, 'status' => 'connected', 'uuid' => Str::uuid(),
        'payload' => ['domain' => 'ash-holiday.myshopify.com', 'installed_at' => now()->timestamp]]);
    $rows[13]->replicate()->fill(['channel_installation_id' => $second->id, 'shop_domain' => $second->payload['domain'], 'visible' => false])->save();
    $this->post($url.'/preview', [...$preview, 'store' => $second->id])->assertRedirect($url);
    expect($draft()->result['selected'])->toBe([]);
    Http::assertNothingSent();
});

it('normalizes common product export headings', function ($csv, $expected) {
    $file = UploadedFile::fake()->createWithContent('products.csv', $csv);
    expect(app(ShopImportFile::class)->preview($file)['items'][0])->toMatchArray($expected);
})->with([
    'Wix' => ["handleId,fieldType,name,price,productOptionDescription1,surcharge\np1,Product,Cup,15,Red;Blue,\np1,Variant,,,Red,1.50", ['title' => 'Cup', 'option' => 'Red', 'price' => 1650]],
    'Squarespace' => ["Product ID,Title,Price,Option Value 1,Hosted Image URLs\nA12,Hat,20,Small,https://img.example.test/hat.webp", ['title' => 'Hat', 'option' => 'Small', 'photo' => 'https://img.example.test/hat.webp']],
    'WooCommerce' => ["Type,Name,Regular price,Categories,Images\nsimple,Tie,14,Clothes,https://img.example.test/tie.png", ['title' => 'Tie', 'price' => 1400, 'category' => 'Clothes']],
    'Square' => ["Item Name,Variation Name,Price,Category\nTee,Small,20,Clothing", ['title' => 'Tee', 'option' => 'Small', 'price' => 2000]],
]);

it('selects only requested Shopify CSV variants during setup even with duplicate and missing SKUs', function () {
    $url = 'https://marketsandmakers.test/sell';
    $csv = "Handle,Title,Option1 Value,Option2 Value,Option3 Value,Variant SKU,Variant Price,Variant Grams,Variant Inventory Qty,Variant ID,Status\n".
        "jar,Studio Candle,8 oz,Café / Fig,Cotton,0017,12.75,120,2,21,active\n".
        "jar,,8 oz,Café / Fig,Wood,0017,13.25,150,0,22,\n".
        "jar,,16 oz,Cedar,Cotton,,23,450,1,23,\n".
        "print,Print,A4,Paper,,0017,11,60,8,24,active\n".
        "draft,Draft,8 oz,Fig,Cotton,,11,60,8,25,draft\n";
    [$picker, $token] = ($this->previewLink)($url, ['permission' => 1, 'file' => UploadedFile::fake()->createWithContent('products.csv', $csv)]);
    $options = $this->get($picker)->assertOk()->assertSee('4 product options')->assertSee('Select all options')->viewData('preview')['items'];
    expect(array_unique(array_column($options, 'key')))->toHaveCount(4);
    $data = ['name' => 'Test Shop', 'city' => 'Salem', 'story' => 'Handmade', 'shop_preview' => $token, 'maker_promise' => 1];
    $this->post($url, $data + ['selected' => [str_repeat('0', 64)]])->assertSessionHasErrors('shop_preview');
    $this->post($url, $data + ['selected' => [$options[1]['key'], $options[3]['key']]])->assertSessionHasNoErrors()->assertRedirect();
    $maker = Maker::where('name', 'Test Shop')->sole();
    expect($maker->listings()->count())->toBe(2);
    $draft = $maker->listings()->where('title', 'Studio Candle')->sole();
    expect($draft->price_cents)->toBe(1325)->and($draft->variant_label)->toBe('8 oz · Café / Fig · Wood')
        ->and($draft->status)->toBe('pending')->and($maker->private_details['import_references'][$draft->id])
        ->toMatchArray(['sku' => '0017', 'quantity' => 0, 'variant_id' => '22']);
    $this->post($url, $data + ['selected' => [$options[0]['key']]])->assertSessionHasErrors('shop_preview');
});

it('groups verified Shopify options across collections without publishing private selection data', function () {
    $domain = 'ash-studio.myshopify.com';
    $pub = 'gid://shopify/Publication/19';
    $install = Operation::create(['kind' => 'mm_direct_store_install', 'subject_id' => $this->maker->id, 'status' => 'connected', 'uuid' => Str::uuid(),
        'payload' => ['domain' => $domain, 'installed_at' => now()->timestamp, 'publication_gid' => $pub]]);
    $settings = ['enabled' => true, 'installation_id' => $install->id, 'publication_gid' => $pub];
    $api = $this->mock(\App\Services\Marketplace\MarketplaceHostedShopify::class);
    $api->shouldReceive('settings')->once()->with($domain)->andReturn($settings);
    $collection = fn ($id, $title) => ['id' => 'gid://shopify/Collection/'.$id, 'title' => $title];
    $fall = $collection(1, 'Autumn picks') + ['image' => ['url' => 'https://cdn.shopify.com/fall-cover.jpg']];
    $winter = $collection(2, 'Winter gifts') + ['image' => ['url' => 'https://cdn.shopify.com.invalid/invalid.jpg']];
    $product = fn ($id, $title, $sets, $options, $after = null) => ['id' => 'gid://shopify/Product/'.$id, 'legacyResourceId' => (string) $id, 'status' => 'ACTIVE', 'publishedOnPublication' => true, 'title' => $title, 'productType' => 'Clay',
        'collections' => ['nodes' => $sets, 'pageInfo' => ['hasNextPage' => (bool) $after, 'endCursor' => $after]],
        'variants' => ['pageInfo' => ['hasNextPage' => false], 'nodes' => collect($options)->map(fn ($i) => ['legacyResourceId' => (string) $i, 'title' => 'Size '.$i, 'availableForSale' => true, 'price' => '12.00', 'sku' => 'A-'.$i, 'sellableOnlineQuantity' => 4])->all()]];
    $products = [
        $product(10, 'Handmade mug', [$fall], [101, 102], 'more'),
        $product(11, 'Platter', [$winter], [103]) + ['featuredMedia' => ['image' => ['url' => 'https://cdn.shopify.com/platter.jpg']]],
        $product(12, 'Soup bowl', [$fall], [104]),
    ];
    $api->shouldReceive('graph')->once()->with($domain, $settings, \App\Services\Marketplace\DirectShopifyCatalog::PAGE, ['pub' => $pub, 'after' => null])
        ->andReturn(['shop' => ['myshopifyDomain' => $domain, 'currencyCode' => 'USD'], 'publication' => ['id' => $pub, 'products' => ['nodes' => $products, 'pageInfo' => ['hasNextPage' => false]]]]);
    $api->shouldReceive('graph')->once()->with($domain, $settings, \App\Services\Marketplace\DirectShopifyCatalog::COLLECTIONS, ['id' => $products[0]['id'], 'after' => 'more'])
        ->andReturn(['product' => ['id' => $products[0]['id'], 'collections' => ['nodes' => [$winter], 'pageInfo' => ['hasNextPage' => false]]]]);
    app(\App\Services\Marketplace\DirectShopifyCatalog::class)->sync($install->id);
    $variant = ChannelVariant::where('variant_id', '101')->sole();
    expect($variant->privateCollectionData()['collections'])->toBe(['shopify-1' => 'Autumn picks', 'shopify-2' => 'Winter gifts'])
        ->and($variant->getRawOriginal('snapshot'))->not->toContain('Winter gifts', 'fall-cover.jpg')
        ->and($variant->toJson())->not->toContain('Autumn picks', 'Winter gifts', 'seller_reference', 'fall-cover.jpg')
        ->and($variant->sourceReference($this->maker))->toMatchArray(['sku' => 'A-101', 'quantity' => 4])
        ->and(ChannelVariant::where('visible', true)->count())->toBe(0);
    $this->post($this->url.'/preview', ['source' => 'shopify', 'store' => $install->id])->assertSessionHasNoErrors()->assertRedirect();
    $page = $this->get($this->url)->assertOk()->assertSeeTextInOrder(['Find a product or collection', 'Autumn picks', '2 products', 'Winter gifts', '2 products'])
        ->assertSeeText('Select all shown on this page')->assertSeeText('0 chosen');
    expect($page->viewData('pickerCollections')['shopify-1']['photo'])->toBe('https://cdn.shopify.com/fall-cover.jpg')
        ->and($page->viewData('pickerCollections')['shopify-2']['photo'])->toBe('https://cdn.shopify.com/platter.jpg');
    $page->assertSee('fall-cover.jpg')->assertDontSee('invalid.jpg')->assertSee('data-collection="shopify-1"', false)->assertSee('data-collection="shopify-2"', false)
        ->assertSee('All products and options in Autumn picks')->assertSee('All options of Handmade mug')
        ->assertDontSee('data-collection-check checked', false)->assertDontSee('class="bring-variants" open', false);
    $html = $page->getContent();
    expect(substr_count($html, 'name="selected[]" value='))->toBe(4)
        ->and(substr_count($html, 'type="checkbox" data-collection-check'))->toBe(2)
        ->and(substr_count($html, '<details class="bring-variants">'))->toBe(3)
        ->and(preg_match('/<input[^>]+name="selected\[\]"[^>]+checked/i', $html))->toBe(0);
    expect($page->viewData('pickerGroups')[10])->toHaveCount(2)->and(($this->draft)()->result['selected'])->toBe([]);
    $this->post($this->url.'/save', ['revision' => ($this->draft)()->result['revision'], 'selected' => ['101', '103', '104']])->assertSessionHasNoErrors()->assertRedirect();
    $this->get($this->url.'?review=1')->assertSeeText('3 of 4 options chosen')->assertDontSeeText('Size 102');
    expect(ChannelVariant::where('visible', true)->count())->toBe(0);
});

it('welcomes first-time makers and labels native checkout for the active brand', function () {
    $setup = route('marketplace.public.maker.setup', $this->maker->id);
    foreach ([false, true] as $basket) {
        config(['marketplace.basket_design_preview' => $basket]);
        $this->withSession(['marketplace_identity' => null])->get('https://marketsandmakers.test/join/maker')
            ->assertOk()->assertSeeText($basket ? 'Start with a product photo' : 'Connect your shop, then');
        $this->withSession(['marketplace_identity' => $this->owner->id])->get($setup)->assertOk()
            ->assertSee('value="marketplace"', false)
            ->assertSee('>'.($basket ? 'Maker &amp; Basket' : 'Markets &amp; Makers').'</label>', false);
    }
});

it('shows pickup setup only while this product lacks an eligible location', function () {
    $products = Str::beforeLast($this->url, '/bring').'?tab=products';
    config(['marketplace.basket_design_preview' => false]);
    $this->get($products)->assertOk()->assertDontSee('data-pickup-setup');
    config(['marketplace.basket_design_preview' => true]);
    $this->get($products)->assertOk()->assertSee('data-pickup-setup')->assertSee('data-check-pickup')
        ->assertSee(route('marketplace.public.maker.dashboard', ['id' => $this->maker->id, 'tab' => 'markets']))
        ->assertSee(route('marketplace.public.maker.delivery', $this->maker->id))
        ->assertDontSee('name="pickup_location_ids[]"', false);
    $this->get(route('marketplace.public.maker.market-plan', $this->maker->id))->assertOk();
    $this->get(route('marketplace.public.maker.delivery', $this->maker->id))->assertOk();
    PickupLocation::create(['name' => 'Saturday Market', 'address' => '100 Example Street, Easley, SC',
        'instructions' => 'Meet at the tent.', 'shopify_location_gid' => 'eb:pickup:saturday', 'active' => true]);
    $this->get($products)->assertOk()->assertDontSee('data-pickup-setup')->assertSeeText('Pickup at Saturday Market');
    if (getenv('MAKER_PHOTO_FIXTURES')) {
        $directory = storage_path('framework/testing/marketplace-bring');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
        $this->withVite();
        file_put_contents($directory.'/pickup.html', $this->get($products)->assertOk()->getContent());
    }
});

it('previews an unpublished product only for its shop and returns to the same record', function () {
    config(['marketplace.basket_design_preview' => true]);
    $base = Str::beforeLast($this->url, '/bring');
    $listing = $this->maker->listings()->create(['slug' => 'speckled-mug', 'title' => 'Speckled mug',
        'price_cents' => 2950, 'description' => 'Wheel thrown in Easley.', 'category' => 'Pottery',
        'images' => ['/images/marketplace/categories/ceramics.jpg', '/images/marketplace/welcome/maker.webp'],
        'shipping' => true, 'status' => 'pending']);
    $preview = $base.'/listings/'.$listing->id.'/preview';
    $record = $base.'?tab=products&detail=product-'.$listing->id;
    $capture = function ($page, string $stage) {
        if ($label = getenv('PRIVATE_PRODUCT_CAPTURE')) {
            $path = storage_path('framework/testing/marketplace-bring');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($path);
            file_put_contents($path.'/preview-'.$label.'-'.$stage.'.html', $page->getContent());
        }
    };
    if (getenv('PRIVATE_PRODUCT_CAPTURE')) {
        $this->withVite();
    }
    $dashboard = $this->get($record)->assertOk();
    $capture($dashboard, 'record');
    $dashboard->assertSee($preview)->assertSeeText('Preview product');
    $page = $this->get($preview)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertHeader('Referrer-Policy', 'no-referrer')->assertSeeInOrder(['Private preview', 'Speckled mug', '$29.50', 'Wheel thrown in Easley.'])
        ->assertSee($record)->assertSee('data-private-gallery')->assertSeeText('2 photos')
        ->assertDontSee('property="og:image"', false)->assertDontSee('property="og:url"', false)
        ->assertDontSee('/cart/add')->assertDontSee('Add to bag')->assertDontSee('Save item')->assertDontSee('Ask about pickup');
    expect($page->headers->get('Cache-Control'))->toContain('no-store', 'private');
    $capture($page, 'preview');
    $public = 'https://marketsandmakers.test/products/'.$listing->slug;
    $this->get($public)->assertNotFound();
    $draft = $this->maker->listings()->create(['slug' => 'cup-draft', 'title' => '', 'description' => '', 'category' => 'Pottery',
        'images' => [], 'price_cents' => 0, 'status' => 'draft']);
    $this->get($base.'/listings/'.$draft->id.'/preview')->assertOk()
        ->assertSeeText('Untitled product')->assertSeeText('Price not set')->assertSeeText('No product photos yet.')->assertDontSeeText('Add to bag');
    $other = Maker::create(['name' => 'Other Studio', 'slug' => 'other-studio', 'city' => 'Easley', 'story' => 'Studio ceramics', 'status' => 'approved']);
    $alien = $other->listings()->create(['slug' => 'other-mug', 'title' => 'Other mug', 'price_cents' => 2500,
        'description' => 'Another product', 'category' => 'Pottery', 'images' => [], 'status' => 'pending']);
    $this->get($base.'/listings/'.$alien->id.'/preview')->assertNotFound();
    $this->get('https://marketsandmakers.test/maker/'.$other->id.'/listings/'.$alien->id.'/preview')->assertForbidden();
    $this->flushSession();
    $this->get($preview)->assertForbidden();
    $this->get($public)->assertNotFound();
    expect($listing->fresh()->status)->toBe('pending');
});

it('lets an owner submit a phone photo for review without changing an import preview', function () {
    $base = Str::beforeLast($this->url, '/bring');
    $products = $base.'?tab=products';
    $capture = function ($name, $url) {
        if (getenv('MAKER_PHOTO_FIXTURES')) {
            $directory = storage_path('framework/testing/marketplace-bring');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
            $this->withVite();
            file_put_contents($directory.'/'.$name.'.html', $this->get($url)->assertOk()->getContent());
            $this->withoutVite();
        }
    };
    config(['marketplace.basket_design_preview' => true]);
    $capture('intake', $this->url);
    $capture('empty', $products);
    $this->get($products)->assertOk()->assertSee('id="new-product"', false);
    $this->post($this->url.'/preview', ($this->upload)())->assertSessionHasNoErrors();
    $snapshot = ($this->draft)()->payload;
    \Illuminate\Support\Facades\Storage::fake('public');
    $image = fn () => UploadedFile::fake()->createWithContent('cup.jpg', file_get_contents(public_path('images/marketplace/categories/ceramics.jpg')));
    $draft = ['title' => 'Ash mug', 'price' => '29.50', 'description' => 'Wheel thrown', 'category' => 'Pottery'];
    foreach ([[], ['pickup_location_ids' => [99999]]] as $delivery) {
        $this->from($products)->post($base.'/listings', $draft + $delivery + ['photos' => [$image()]])
            ->assertRedirect($products.'#new-product')->assertSessionHasErrors($delivery ? ['pickup_location_ids'] : ['shipping'], errorBag: 'listing');
        expect(\Illuminate\Support\Facades\Storage::disk('public')->allFiles())->toBeEmpty();
        $this->get($products)->assertOk()->assertSee('value="Ash mug"', false);
    }
    $this->from($products)->post($base.'/listings', $draft + ['photos' => [$image()], 'shipping' => '1'])
        ->assertSessionHasNoErrors()->assertRedirect($products);
    $listing = Listing::sole();
    expect($listing->maker_id)->toBe($this->maker->id)->and($listing->price_cents)->toBe(2950)
        ->and($listing->status)->toBe('pending')->and(($this->draft)()->payload)->toBe($snapshot);
    \Illuminate\Support\Facades\Storage::disk('public')->assertExists(Str::after($listing->images[0], '/storage/'));
    $capture('saved', $products);
    $this->get($products)->assertOk()->assertSeeText('Ash mug');
});

it('saves a private photo draft once and submits the same product after delivery is complete', function () {
    $base = Str::beforeLast($this->url, '/bring');
    $url = $base.'/listings';
    Storage::fake('local');
    Storage::fake('public');
    $photo = fn () => UploadedFile::fake()->createWithContent('cup.jpg', file_get_contents(public_path('images/marketplace/categories/ceramics.jpg')));
    // The unchanged HTML form sends both creation keys. The activated private action must win.
    $request = ['listing_action' => 'draft', 'draft_request' => (string) Str::uuid(), 'submission_id' => (string) Str::uuid(), 'title' => 'Blue cup'];
    $saved = $this->post($url, $request, ['Accept' => 'application/json'])->assertOk();
    $draft = Listing::sole();
    $edit = $base.'?tab=products&detail=product-'.$draft->id.'#edit-product-'.$draft->id;
    $saved->assertExactJson(['url' => Str::after($edit, 'https://marketsandmakers.test')]);
    expect($draft->status)->toBe('draft');
    $this->post($url, $request + ['photos' => [$photo()]], ['Accept' => 'application/json'])
        ->assertOk()->assertExactJson(['url' => Str::after($edit, 'https://marketsandmakers.test')]);
    expect(Operation::where('kind', 'mm_product_submission')->count())->toBe(0);
    $this->post($url, $request + ['photos' => [$photo()]])->assertRedirect($edit);
    expect($draft->fresh()->images)->toBeEmpty();

    $patch = ['listing_id' => $draft->id, 'draft_revision' => $draft->revision];
    $this->post($url, $patch + ['listing_action' => 'draft', 'title' => 'Blue glaze cup', 'photos' => [$photo()]])->assertRedirect($edit);
    $draft->refresh();
    expect(Listing::count())->toBe(1)->and($draft->status)->toBe('draft')->and($draft->price_cents)->toBe(0);
    $private = $draft->images[0];
    Storage::disk('local')->assertExists($private);
    expect(Storage::disk('public')->allFiles())->toBeEmpty();
    $photoUrl = $draft->editorImages()[0];
    $media = $this->get($photoUrl)->assertOk();
    expect($media->headers->hasCacheControlDirective('no-store'))->toBeTrue();
    $preview = $base.'/listings/'.$draft->id.'/preview';
    $this->get($preview)->assertOk()->assertSee('src="'.$photoUrl.'"', false)->assertDontSee($private)
        ->assertSeeText('Price not set')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    if ($label = getenv('PRODUCT_SAVE_CAPTURE')) {
        $this->withVite();
        config(['marketplace.basket_design_preview' => true]);
    }
    $draftPage = $this->get($edit)->assertOk()->assertSee($preview)->assertSee($photoUrl)->assertSeeText('Save private draft');
    $previewPage = $this->get($preview)->assertOk()->assertSee($photoUrl)->assertSeeText('Blue glaze cup')
        ->assertSeeText('Price not set')->assertDontSeeText('Add to bag');
    expect($previewPage->headers->hasCacheControlDirective('no-store'))->toBeTrue();
    if ($label) {
        $folder = storage_path('framework/testing/marketplace-bring');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($folder);
        file_put_contents($folder.'/save-'.$label.'-draft-result.html', $draftPage->getContent());
        file_put_contents($folder.'/save-'.$label.'-draft-preview.html', $previewPage->getContent());
    }
    $this->get('https://marketsandmakers.test/products/'.$draft->slug)->assertNotFound();
    $this->post($url, $patch + ['listing_action' => 'draft', 'title' => 'Stale edit'])->assertConflict();

    $other = Identity::create(['email' => 'other@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $other->id])->get($photoUrl)->assertForbidden();
    $this->get($preview)->assertForbidden();
    $this->post($url, ['listing_id' => $draft->id, 'draft_revision' => $draft->revision, 'listing_action' => 'submit'])->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->owner->id]);
    $details = ['listing_id' => $draft->id, 'draft_revision' => $draft->revision, 'listing_action' => 'submit',
        'title' => 'Blue glaze cup', 'price' => '18.00', 'description' => 'Thrown by hand', 'category' => 'Pottery'];
    $this->post($url, $details)->assertRedirect($edit)->assertSessionHasErrors(['shipping'], errorBag: 'listing');
    Storage::disk('local')->assertExists($private);
    expect(Storage::disk('public')->allFiles())->toBeEmpty();
    $this->post($url, $details + ['shipping' => 1])->assertRedirect($edit)->assertSessionHasNoErrors();
    $draft->refresh();
    expect(Listing::count())->toBe(1)->and($draft->status)->toBe('pending')->and($draft->price_cents)->toBe(1800);
    Storage::disk('public')->assertExists(Str::after($draft->images[0], '/storage/'));
    Storage::disk('local')->assertMissing($private);
    $this->get($photoUrl)->assertNotFound();
    $this->get('https://marketsandmakers.test/products/'.$draft->slug)->assertNotFound();
});

it('creates and reopens one private draft from a photo-only submission and retry', function () {
    $base = Str::beforeLast($this->url, '/bring');
    Storage::fake('local');
    Storage::fake('public');
    $photo = fn () => UploadedFile::fake()->createWithContent('cup.jpg', file_get_contents(public_path('images/marketplace/categories/ceramics.jpg')));
    $request = ['listing_action' => 'draft', 'draft_request' => (string) Str::uuid()];
    $headers = ['Accept' => 'application/json'];

    $created = $this->post($base.'/listings', $request + ['photos' => [$photo()]], $headers)->assertOk();
    $draft = Listing::sole();
    $target = $base.'?tab=products&detail=product-'.$draft->id.'#edit-product-'.$draft->id;
    $response = ['url' => Str::after($target, 'https://marketsandmakers.test')];
    $created->assertExactJson($response);
    $this->post($base.'/listings', $request + ['photos' => [$photo()]], $headers)->assertOk()->assertExactJson($response);

    expect(Listing::sole()->status)->toBe('draft')
        ->and($draft->title)->toBe('')
        ->and(Operation::where('kind', 'listing_draft')->count())->toBe(1)
        ->and(Operation::where('kind', 'mm_product_submission')->count())->toBe(0);
    expect(Storage::disk('local')->allFiles($draft->draftPhotoDirectory()))->toBe($draft->images)->toHaveCount(1);
    expect(Storage::disk('public')->allFiles())->toBeEmpty();
    $this->get($target)->assertOk()->assertSeeText('Only your shop can see this draft.');
    $this->get('https://marketsandmakers.test/products/'.$draft->slug)->assertNotFound();
});

it('opens the first product from shop setup and keeps it private until delivery is ready', function () {
    config(['marketplace.basket_design_preview' => true]);
    Storage::fake('local');
    Storage::fake('public');
    $base = Str::beforeLast($this->url, '/bring');
    $setup = $base.'/launch';
    $products = $base.'?tab=products&new=1';
    $capture = function ($page, string $name) {
        if (getenv('FIRST_MAKER_PRODUCT_FIXTURES')) {
            $directory = storage_path('framework/testing/marketplace-bring');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
            file_put_contents($directory.'/first-product-'.$name.'.html', $page->getContent());
        }
    };
    if (getenv('FIRST_MAKER_PRODUCT_FIXTURES')) {
        $this->withVite();
    }
    $capture($this->get($setup)->assertOk()->assertSeeText('Start with a product')->assertSee($products.'#new-product'), 'setup');
    $this->get($base)->assertOk()->assertSee($products.'#new-product');
    $entry = $this->get($products)->assertOk()->assertSee('name="defer_delivery"', false);
    expect($entry->getContent())->toMatch('/<details id="new-product" class="panel"\s+open\b/');
    $capture($entry, 'entry');

    $data = ['title' => 'First ash mug', 'price' => '29.50', 'description' => 'Wheel thrown', 'category' => 'Pottery',
        'defer_delivery' => '1', 'submission_id' => (string) Str::uuid()];
    $photo = fn () => UploadedFile::fake()->createWithContent('cup.jpg', file_get_contents(public_path('images/marketplace/categories/ceramics.jpg')));
    $save = fn () => $this->withHeader('Accept', 'application/json')->post($base.'/listings', $data + ['photos' => [$photo()]]);
    $url = $save()->assertOk()->json('url');
    $save()->assertOk()->assertJsonPath('url', $url);
    $listing = Listing::sole();
    expect($listing->needsDeliverySetup())->toBeTrue()->and($listing->stock_quantity)->toBe(0);
    expect($listing->status)->toBe('draft');
    expect(Storage::disk('local')->allFiles())->toBe($listing->images)->toHaveCount(1);
    expect(Storage::disk('public')->allFiles())->toBeEmpty();
    $this->flushHeaders();
    $capture($this->get('https://marketsandmakers.test'.$url)->assertOk()
        ->assertSeeText('Private draft')->assertSeeText('Add pickup or shipping')
        ->assertSee('href="#listing-delivery-'.$listing->id.'"', false), 'saved');
    $this->get($setup)->assertOk()->assertDontSeeText('Start with a product');

    $this->maker->update(['status' => 'approved']);
    $operator = \App\Models\User::factory()->create();
    expect(fn () => app(\App\Services\Marketplace\MarketplaceCatalog::class)->approve($listing->fresh(), $operator))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class, 'The maker must submit this draft for review first.');
    $this->get('https://marketsandmakers.test/products/'.$listing->slug)->assertNotFound();
    unset($data['submission_id']);
    $data += ['draft_revision' => $listing->revision, 'listing_id' => $listing->id];
    $this->post($base.'/listings', $data + ['shipping' => '1'])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect($listing->fresh()->shipping)->toBeTrue()->and($listing->fresh()->needsDeliverySetup())->toBeFalse();
    expect(Listing::sole()->status)->toBe('pending');
    expect(Storage::disk('public')->allFiles())->toHaveCount(1);
    $this->post($base.'/listings', $data)->assertConflict();
    expect($listing->fresh()->shipping)->toBeTrue();
    $this->get('https://marketsandmakers.test'.$url)->assertOk()->assertDontSee('data-listing-delivery-link', false);
    $this->withSession(['marketplace_identity' => Identity::create(['email' => 'unrelated@example.test', 'active' => true])->id])
        ->post($base.'/listings', $data)->assertForbidden();
});

it('reopens the first saved product after a retry without duplicating its photos', function () {
    config(['marketplace.basket_design_preview' => true]);
    $base = Str::beforeLast($this->url, '/bring');
    $products = $base.'?tab=products';
    $capture = function ($page, string $step) {
        if ($label = getenv('PRODUCT_SAVE_CAPTURE')) {
            $folder = storage_path('framework/testing/marketplace-bring');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($folder);
            file_put_contents($folder.'/save-'.$label.'-'.$step.'.html', $page->getContent());
        }
    };
    if (getenv('PRODUCT_SAVE_CAPTURE')) {
        $this->withVite();
    }
    $capture($this->get($products)->assertOk(), 'form');
    \Illuminate\Support\Facades\Storage::fake('public');
    $photo = fn () => UploadedFile::fake()->createWithContent('cup.jpg', file_get_contents(public_path('images/marketplace/categories/ceramics.jpg')));
    $draft = ['submission_id' => (string) Str::uuid(), 'title' => 'Ash mug', 'price' => '29.50', 'description' => 'Wheel thrown',
        'category' => 'Pottery', 'shipping' => '1'];
    $this->from($products)->post($base.'/listings', [...$draft, 'shipping' => '0', 'photos' => [$photo()]])->assertSessionHasErrorsIn('listing', 'shipping');
    expect(Listing::count())->toBe(0);
    $invalid = $this->get($products)->assertOk();
    $capture($invalid, 'invalid');
    $ui = ['Accept' => 'application/json'];
    $this->post($base.'/listings', [...$draft, 'shipping' => '0', 'photos' => [$photo()]], $ui)
        ->assertUnprocessable()->assertJsonValidationErrors('shipping');
    $contents = UploadedFile::fake()->createWithContent('not-a-photo.webp', 'Invalid photo contents');
    $notPhoto = new UploadedFile($contents->getPathname(), 'not-a-photo.webp', 'image/webp', UPLOAD_ERR_OK, true);
    $this->post($base.'/listings', $draft + ['photos' => [$notPhoto]], $ui)
        ->assertUnprocessable()->assertJsonValidationErrors('photos.0');
    expect(\Illuminate\Support\Facades\Storage::disk('public')->allFiles())->toBeEmpty();
    expect(Listing::count())->toBe(0);
    $saved = $this->from($products)->post($base.'/listings', $draft + ['photos' => [$photo()]], $ui);
    $listing = Listing::sole();
    $target = $products.'&detail=product-'.$listing->id.'#product-'.$listing->id;
    $saved->assertOk()->assertExactJson(['url' => Str::after($target, 'https://marketsandmakers.test')]);
    expect($saved->headers->get('Cache-Control'))->toContain('private', 'no-store');
    $invalid->assertSee('value="'.$draft['submission_id'].'"', false);
    $this->post($base.'/listings', $draft + ['photos' => [$photo()], 'variant_label' => null, 'lead_time' => null, 'image_urls' => null])
        ->assertStatus(303)->assertRedirect($target);
    $this->post($base.'/listings', $draft + ['photos' => [$photo()]], $ui)
        ->assertOk()->assertExactJson(['url' => Str::after($target, 'https://marketsandmakers.test')]);
    $result = $this->get($target)->assertOk()->assertSeeText('Ash mug')->assertSee('In review · Hidden from the shop', false);
    $capture($result, 'result');
    $this->post($base.'/listings', [...$draft, 'title' => 'Changed after saving', 'photos' => [$photo()]])
        ->assertSessionHasErrorsIn('listing', 'submission_id');
    $this->post($base.'/listings', [...$draft, 'title' => 'Changed after saving', 'photos' => [$photo()]], $ui)
        ->assertUnprocessable()->assertJsonValidationErrors('submission_id');
    expect(Listing::count())->toBe(1)->and(Listing::sole()->title)->toBe('Ash mug')
        ->and(Operation::where('kind', 'mm_product_submission')->count())->toBe(1)
        ->and(\Illuminate\Support\Facades\Storage::disk('public')->allFiles())->toHaveCount(1);
    $this->flushSession();
    $this->get('https://marketsandmakers.test/products/'.$listing->slug)->assertNotFound();
});

it('combines the signed shop return and maker signup only with both approvals for the correct store', function () {
    $host = 'https://marketsandmakers.test';
    config(['evergrove_channel.client_secret' => 'setup-fixture']);
    $member = Identity::create(['email' => 'combined@example.test', 'active' => true]);
    $domain = 'birch.myshopify.com';
    $handle = Str::random(56);
    cache()->put('mm-shopify-handoff:'.hash('sha256', $handle), [
        'domain' => $domain, 'staff' => 'shop-owner', 'prior' => [null, null],
    ], now()->addMinutes(30));
    $this->withSession(['marketplace_identity' => $member->id])->get($host.'/shopify/connect/'.$handle)->assertRedirect($host.'/sell');
    $this->get($host.'/sell')->assertSee('Apply and link Shopify')->assertSee('birch.myshopify.com');
    $input = ['name' => 'Birch Workshop', 'city' => 'Easley', 'story' => 'Ceramics', 'submit_link' => '1',
        'maker_promise' => '1', 'connect_shopify' => '1', 'agreement_store' => $domain,
        'agreement_digest' => \App\Services\Marketplace\ChannelAgreement::digest()];
    $this->post($host.'/sell', $input)->assertSessionHasErrors('data_agreement');
    $input['data_agreement'] = 1;
    $this->post($host.'/sell', ['agreement_store' => 'other.myshopify.com'] + $input)->assertSessionHasErrors('data_agreement');
    $this->post($host.'/sell', ['maker_promise' => 0] + $input)->assertSessionHasErrors('maker_promise');
    expect(Maker::where('name', 'Birch Workshop')->exists())->toBeFalse();
    $this->post($host.'/sell', $input)->assertSessionHasNoErrors()
        ->assertRedirect('https://admin.shopify.com/store/birch/apps/'.config('evergrove_channel.client_id'));
    $maker = Maker::where('name', 'Birch Workshop')->sole();
    $connection = Operation::where('kind', 'mm_direct_store_install')->sole();
    expect($maker->status)->toBe('pending')->and($connection->subject_id)->toBe($maker->id)
        ->and($connection->status)->toBe('prepared')->and($connection->payload['owner_id'])->toBe($member->id);
});

it('returns from Shopify to create the first maker before consent and shop confirmation', function () {
    $host = 'https://marketsandmakers.test';
    config(['evergrove_channel.client_secret' => 'setup-fixture']);
    $member = Identity::create(['email' => 'new-shop@example.test', 'active' => true]);
    $domain = 'birch.myshopify.com';
    $handle = Str::random(56);
    $link = $host.'/shopify/connect/'.$handle;
    $this->withSession(['marketplace_identity' => $member->id])->post($host.'/sell/shopify')
        ->assertRedirect('https://admin.shopify.com/oauth/install?client_id='.config('evergrove_channel.client_id'));
    cache()->put('mm-shopify-handoff:'.hash('sha256', $handle), [
        'domain' => $domain, 'staff' => 'shop-owner', 'prior' => [null, null],
    ], now()->addMinutes(30));
    $this->get($link)->assertRedirect($host.'/sell');
    $this->get($host.'/sell')->assertOk()->assertSee('data-maker-guide="profile"', false)->assertSee($domain);
    $this->post($host.'/sell', ['name' => 'Birch Workshop', 'city' => 'Easley', 'story' => 'Ceramics',
        'maker_promise' => '1', 'connect_shopify' => '1'])->assertSessionHasNoErrors()->assertRedirect($link);
    $maker = Maker::where('name', 'Birch Workshop')->sole();
    $this->get($link)->assertOk()->assertSee('Link Birch Workshop in Shopify');
    $this->post($link, ['maker_id' => $maker->id, 'accept' => 1, 'agreement_store' => $domain,
        'agreement_digest' => \App\Services\Marketplace\ChannelAgreement::digest(), 'data_agreement' => 1])
        ->assertRedirect('https://admin.shopify.com/store/birch/apps/'.config('evergrove_channel.client_id'));
    expect(Operation::where('kind', 'mm_direct_store_install')->sole()->status)->toBe('prepared');
    $this->get($link)->assertGone();
});

it('keeps manual setup available without sending new makers to a paused Shopify connection', function () {
    config(['evergrove_channel.client_secret' => null]);
    $sell = 'https://marketsandmakers.test/sell';
    $first = Identity::create(['email' => 'one@workshop.test', 'active' => true]);
    $second = Identity::create(['email' => 'two@workshop.test', 'active' => true]);
    $response = $this->withSession(['marketplace_identity' => $first->id])->get($sell)->assertOk()
        ->assertSee('Enter details by hand')->assertSee('Fill from my website')
        ->assertSee('class="guide-sync" disabled', false)->assertSee('Shopify inventory sync')->assertSee('Coming soon')
        ->assertDontSee('data-connect-shopify')
        ->assertDontSee('Connect Shopify')->assertDontSee('Continue to Shopify');
    expect(preg_match('/data-profile-draft="([a-f0-9]{64})"/', $response->getContent(), $matches))->toBe(1);
    $this->get($sell)->assertSee($matches[1]);
    $this->withSession(['marketplace_identity' => $second->id])->get($sell)->assertDontSee($matches[1]);
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($sell)->assertDontSee('data-profile-draft');
});

it('lets Shopify select the store for signup and later setup', function () {
    $host = 'https://marketsandmakers.test';
    config(['evergrove_channel.client_secret' => 'setup-fixture']);
    $this->get($host.'/sell')->assertOk()->assertSee('Connect Shopify')->assertDontSee('class="guide-sync"', false)->assertDontSee('name="store"', false);
    $signup = $this->post($host.'/sell', ['name' => 'Birch Workshop', 'city' => 'Easley', 'story' => 'Ceramics',
        'maker_promise' => '1', 'connect_shopify' => '1'])->assertSessionHasNoErrors();
    $maker = Maker::where('name', 'Birch Workshop')->sole();
    $setup = $host.'/maker/'.$maker->id.'/shopify/setup';
    $signup->assertRedirect($setup);
    $this->get($setup)->assertOk()->assertSee('Continue to Shopify')->assertSee($maker->name)
        ->assertDontSee('name="store"', false);
    $install = 'https://admin.shopify.com/oauth/install?client_id='.config('evergrove_channel.client_id');
    foreach ([$setup, $host.'/sell/shopify'] as $url) {
        $this->post($url)->assertRedirect($install);
        $this->post($url, ['store' => 'other.myshopify.com', 'client_id' => 'other', 'next' => 'https://another.test'])
            ->assertRedirect($install);
    }
    expect(Operation::where('kind', 'mm_direct_store_install')->exists())->toBeFalse();
    config(['evergrove_channel.client_secret' => null]);
    $this->get($setup)->assertOk()->assertSee('Shopify setup is paused')->assertDontSee('Continue to Shopify')
        ->assertDontSee('finish your application');
    $this->post($setup)->assertSessionHasErrors('store');
    $this->post($host.'/sell/shopify')->assertSessionHasErrors('store');
    $this->flushSession()->get($setup)->assertForbidden();
});

it('refreshes private stock without showing a stale pick after loss of access', function () {
    $domain = 'ash-studio.myshopify.com';
    $owner = $this->owner->id;
    $receipt = \App\Services\Marketplace\ChannelAgreement::accept($this->maker, $owner, $domain, [
        'agreement_store' => $domain, 'agreement_digest' => \App\Services\Marketplace\ChannelAgreement::digest(),
        'data_agreement' => '1'], [], true);
    $link = Operation::create(['kind' => 'mm_direct_store_install', 'subject_id' => $this->maker->id,
        'uuid' => Str::uuid(), 'status' => 'preview', 'payload' => [...$receipt, 'domain' => $domain,
            'private_preview' => true, 'maker_id' => $this->maker->id, 'owner_id' => $owner, 'installed_at' => now()->timestamp]]);
    $variant = ChannelVariant::create(['maker_id' => $this->maker->id, 'channel_installation_id' => $link->id,
        'shop_domain' => $domain, 'product_id' => '100', 'variant_id' => '101', 'title' => 'Ash mug', 'visible' => false,
        'checked_at' => now(), 'snapshot' => ['price_cents' => 1200, 'option' => 'Green', 'available' => true,
            'seller_reference' => ChannelVariant::sealedReference(['sellableOnlineQuantity' => 4])]]);
    $picker = $this->get($this->url.'?store='.$link->id)->assertOk()->assertSee('4 online')->assertSee('Ash mug');
    expect(Operation::where('kind', 'mm_bring_draft')->exists())->toBeFalse();
    $initial = ['initial_store' => $link->id, 'selected' => ['101']];
    $this->postJson($this->url.'/save', $initial + ['revision' => (string) Str::uuid()])->assertConflict();
    $initial['revision'] = $picker->viewData('revision');
    $this->postJson($this->url.'/save', $initial)->assertOk();
    $this->postJson($this->url.'/save', $initial)->assertConflict();
    $draft = ($this->draft)();
    expect($draft->result['selected'])->toBe(['101']);
    $this->get($this->url)->assertOk()->assertSee('4 online')->assertSee('Save privately')->assertDontSee('Share selection');
    $variant->update(['snapshot' => [...$variant->snapshot, 'available' => false,
        'seller_reference' => ChannelVariant::sealedReference(['sellableOnlineQuantity' => 0])]]);
    $this->get($this->url)->assertOk()->assertSee('Sold out')->assertDontSee('4 online');
    $payload = ['revision' => $draft->result['revision'], 'selected' => ['101']];
    $this->post($this->url.'/save', $payload + ['future' => 1])->assertForbidden();
    $this->post($this->url.'/save', $payload)->assertRedirect();
    $revision = $draft->fresh()->result['revision'];
    $this->post($this->url.'/confirm', ['revision' => $revision, 'confirm' => 1])->assertForbidden();
    $other = Identity::create(['email' => 'also-owner@example.test', 'active' => true]);
    $this->maker->memberships()->create(['identity_id' => $other->id, 'role' => 'owner', 'active' => true]);
    $this->withSession(['marketplace_identity' => $other->id])->get($this->url)->assertOk()->assertDontSee('Ash mug')->assertDontSee($domain);
    $this->post($this->url.'/save', ['revision' => $revision, 'selected' => ['101']])->assertNotFound();
    $link->update(['status' => 'revoked']);
    $this->withSession(['marketplace_identity' => $owner])->get($this->url)->assertOk()->assertDontSee('Ash mug')->assertDontSee($domain);
    expect($variant->fresh()->visible)->toBeFalse();
});

it('resolves a shop address before fetching products and keeps collection scope on the canonical host', function () {
    $website = new class(app(ShopImportFile::class)) extends ShopImportWebsite
    {
        public array $pages = [];

        public array $feeds = [];

        protected function read(string $url, int $milliseconds, ?string &$redirect): string
        {
            $this->pages[] = $url;
            expect($milliseconds)->toBeGreaterThan(0)->toBeLessThanOrEqual(6000);
            $redirect = match ($url) {
                'https://soap.example.test' => 'https://www.soap.example.test/?token=private#details',
                'https://www.soap.example.test/collections/gifts' => 'https://soap.example.test/collections/gifts',
                'https://soap.example.test/collections/gifts' => 'https://soap.example.test/collections/gifts/',
                default => null,
            };

            return $redirect ? '' : '<html><head><meta property="og:site_name" content="Fir &amp;amp; Pine"><script>Shopify.currency = {"active":"USD"}</script></head></html>';
        }

        protected function readCatalog(string $url, int $milliseconds): string
        {
            $this->feeds[] = $url;

            return '{"products":[{"id":5,"title":"Fir soap","variants":[{"id":4,"title":"Pine","price":"8.00","featured_image":{"src":"/pine.jpg"}}]}]}';
        }
    };
    app()->instance(ShopImportWebsite::class, $website);
    $apply = 'https://marketsandmakers.test/sell';
    [$picker, $token] = ($this->previewLink)($apply, ['website' => 'soap.example.test', 'permission' => 1]);
    $shop = $this->get($picker)->assertOk()->assertSeeText('Fir soap')->viewData('preview');
    expect($shop['url'])->toBe('https://www.soap.example.test/')->and($shop['scope'])->toBe('shop')
        ->and($shop['profile']['name'])->toBe('Fir & Pine')
        ->and($shop['items'][0]['photo'])->toBe('https://www.soap.example.test/pine.jpg');
    $this->post($apply, ['website' => $shop['url'], 'shop_preview' => $token, 'name' => 'Fir Soap', 'city' => 'Easley',
        'story' => 'Local soap', 'maker_promise' => 1, 'selected' => [$shop['items'][0]['key']]])->assertSessionHasNoErrors();
    $listing = Listing::sole();
    expect($listing->title)->toBe('Fir soap')->and($listing->variant_label)->toBe('Pine')
        ->and($listing->price_cents)->toBe(800)->and(Listing::publiclyVisible()->count())->toBe(0);

    $collection = $website->preview('www.soap.example.test/collections/gifts');
    expect($collection['scope'])->toBe('collection')->and($website->pages)->toBe([
        'https://soap.example.test', 'https://www.soap.example.test/',
        'https://www.soap.example.test/collections/gifts', 'https://soap.example.test/collections/gifts',
        'https://soap.example.test/collections/gifts/',
    ])->and($website->feeds)->toBe([
        'https://www.soap.example.test/products.json?limit=60&page=1',
        'https://soap.example.test/collections/gifts/products.json?limit=60&page=1',
    ]);
});

it('refuses unsafe, repeated or out-of-scope storefront redirects before requesting them', function () {
    $website = new class(app(ShopImportFile::class)) extends ShopImportWebsite
    {
        public array $pages = [];

        public array $targets = [];

        protected function read(string $url, int $milliseconds, ?string &$redirect): string
        {
            $this->pages[] = $url;
            $redirect = array_shift($this->targets);

            return '';
        }
    };
    $start = 'https://soap.example.test/products/pine';
    foreach ([
        'http://www.soap.example.test/products/pine', 'https://different.test/products/pine',
        'https://www.soap.example.test.other.test/products/pine', 'https://img.soap.example.test/products/pine',
        'https://www.soap.example.test:8080/products/pine', 'https://user@www.soap.example.test/products/pine',
        'https://127.0.0.1/products/pine', 'https://soap.example.test/', 'https://www.soap.example.test/collections/all',
        $start.'?loop=1',
    ] as $target) {
        $website->pages = [];
        $website->targets = [$target];
        expect(fn () => $website->preview($start))->toThrow(Illuminate\Validation\ValidationException::class)
            ->and($website->pages)->toBe([$start]);
    }
    $www = 'https://www.soap.example.test/products/pine';
    $website->pages = [];
    $website->targets = [$www, $start];
    expect(fn () => $website->preview($start))->toThrow(Illuminate\Validation\ValidationException::class)
        ->and($website->pages)->toBe([$start, $www]);
    $website->pages = [];
    $website->targets = [$www, $www.'/', $start.'/'];
    expect(fn () => $website->preview($start))->toThrow(Illuminate\Validation\ValidationException::class)
        ->and($website->pages)->toBe([$start, $www, $www.'/']);
});

it('previews the supplied public Shopify catalog instead of just the homepage feature', function () {
    $website = new class(app(ShopImportFile::class)) extends ShopImportWebsite
    {
        public array $reads = [];

        public string $currency = 'USD';

        public bool $closed = false;

        protected function read(string $url, int $milliseconds, ?string &$redirect): string
        {
            if (str_contains($url, '/pages/')) {
                return '<html><head><meta property="og:site_name" content="Pine Works"><script>Shopify.currency = {"active":"USD"}</script></head></html>';
            }

            return '<html><head><meta property="og:site_name" content="Pine Works"><script>Shopify.currency = {"active":"'.$this->currency.'"}</script>
            <script type="application/json" data-product-json>{"title":"Christmas Garland","variants":[{"price":2300}]}</script></head></html>';
        }

        protected function readCatalog(string $url, int $milliseconds): string
        {
            $this->reads[] = $url;
            if ($this->closed) {
                return '';
            }
            $products = [];
            $collection = str_contains($url, 'collections/');
            $second = str_ends_with($url, 'page=2');
            foreach (range(1, $collection || $second ? 1 : 60) as $n) {
                $id = $second ? 61 : $n;
                $products[] = ['id' => $id, 'title' => $collection ? 'Tea set' : 'Pot '.$id, 'body_html' => '<p>Thrown by hand.</p>',
                    'variants' => [
                        ['title' => 'Small', 'id' => $id.'1', 'price' => '21.99', 'inventory_quantity' => 400, 'featured_image' => ['src' => '/small.jpg']],
                        ['title' => 'Large', 'id' => $id.'2', 'price' => '32.00', 'sku' => 'shared'],
                    ]];
            }

            return json_encode(compact('products'));
        }
    };
    app()->instance(ShopImportWebsite::class, $website);
    $apply = 'https://marketsandmakers.test/sell';
    [$picker, $token] = ($this->previewLink)($apply, ['website' => 'pine.example.test/?token=do-not-send#x', 'permission' => 1]);
    $preview = $this->get($picker)->assertOk()->assertSee('data-filter-products')->assertSeeText('Pot 61')
        ->assertDontSee('Christmas Garland')->viewData('preview');
    expect($website->reads)->toBe(['https://pine.example.test/products.json?limit=60&page=1', 'https://pine.example.test/products.json?limit=60&page=2'])
        ->and($preview['scope'])->toBe('shop')->and($preview['partial'])->toBeFalse()
        ->and($preview['items'])->toHaveCount(122)->and($preview['items'][0])->toMatchArray([
            'description' => 'Thrown by hand.', 'price' => 2199, 'photo' => 'https://pine.example.test/small.jpg',
        ])->and($preview['items'][0]['reference'])->not->toHaveKey('quantity');
    $this->post($apply, ['website' => 'pine.example.test/', 'name' => 'Pine Works', 'city' => 'Greenville', 'story' => 'Thrown by hand.',
        'shop_preview' => $token, 'selected' => [$preview['items'][121]['key']], 'maker_promise' => 1])->assertSessionHasNoErrors();
    $listing = Listing::sole();
    expect($listing->title)->toBe('Pot 61')->and($listing->variant_label)->toBe('Large')
        ->and($listing->price_cents)->toBe(3200)->and(Listing::publiclyVisible()->count())->toBe(0);

    $collection = $website->preview('https://pine.example.test/collections/gifts/?x=y');
    expect($collection['items'])->toHaveCount(2)->and($collection['items'][0]['title'])->toBe('Tea set')
        ->and($website->reads[2])->toBe('https://pine.example.test/collections/gifts/products.json?limit=60&page=1');
    $website->reads = [];
    $sheet = $website->preview('pine.example.test/pages/wholesale-line-sheet', true);
    expect($sheet['scope'])->toBe('shop')->and($sheet['items'])->toHaveCount(122)
        ->and($website->reads[0])->toBe('https://pine.example.test/products.json?limit=60&page=1');
    $website->reads = [];
    expect($website->preview('pine.example.test/pages/about', true)['items'])->toBe([]);
    expect($website->preview('pine.example.test/products/garland')['items'])->toHaveCount(1);
    $website->preview('pine.example.test/collections/gifts/products/garland');
    $website->preview('pine.example.test/collections/../../elsewhere');
    expect($website->reads)->toBe([]);
    $website->currency = 'CAD';
    expect($website->preview('pine.example.test', true)['items'])->toBe([])->and($website->reads)->toBe([]);
    $website->currency = 'USD';
    $website->closed = true;
    $fallback = $website->preview('pine.example.test');
    expect($fallback['partial'])->toBeTrue()->and($fallback['scope'])->toBe('page')
        ->and($fallback['items'][0]['title'])->toBe('Christmas Garland');
});

it('shows an owner a private draft shop and keeps its products out of other accounts and public pages', function () {
    config(['marketplace.basket_design_preview' => true, 'marketplace.profile' => 'markets']);
    $base = 'https://marketsandmakers.test/maker/'.$this->maker->id;
    $this->maker->listings()->create(['title' => 'Private cup', 'description' => 'Small handmade cup', 'slug' => 'private-cup', 'status' => 'pending',
        'category' => 'Pottery', 'price_cents' => 1200, 'shipping' => false, 'images' => []]);
    $this->get($base)->assertOk()->assertSee('data-first-arrival')->assertSee('Business profile')
        ->assertSee('Private shop preview')->assertSee('Preview shop')->assertSee('Personal profile')->assertSee('Replay welcome');
    $this->get($base.'?tab=orders')->assertOk()->assertDontSee('data-first-arrival');
    foreach (['Small' => 1200, 'Large' => 2300] as $variant => $price) {
        $listing = $this->maker->listings()->create([
            'title' => 'Handmade vase', 'variant_label' => $variant, 'description' => 'Garden vase',
            'slug' => 'brought-'.strtolower($variant), 'status' => 'pending',
            'category' => 'Pottery', 'price_cents' => $price, 'shipping' => false, 'images' => [],
        ]);
    }
    $this->get($base.'/shop-preview')->assertOk()->assertSeeText('From $12.00')->assertSeeText('Handmade vase')
        ->assertViewHas('listings', fn ($items) => $items->total() === 2);
    $this->get($base.'/listings/'.$listing->id.'/preview?from=shop')->assertOk()
        ->assertSeeText('Back to shop')->assertSeeText('Large')->assertSeeText('Small')->assertDontSeeText('Add to bag');
    $this->get($base.'/shop-preview')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSeeText('Private preview')->assertSeeText('Private cup')->assertSeeText('$12.00')->assertDontSee('Add to bag');
    $this->get('https://marketsandmakers.test/makers/ash-studio')->assertNotFound();
    $other = Identity::create(['email' => 'other-owner@example.test', 'active' => true]);
    $this->withSession(['marketplace_identity' => $other->id])->get($base.'/shop-preview')->assertForbidden();
    $this->maker->update(['status' => 'approved']);
    $this->withSession(['marketplace_identity' => $this->owner->id])->get($base.'/shop-preview')->assertRedirect('https://marketsandmakers.test/makers/ash-studio?visitor=1');
});
