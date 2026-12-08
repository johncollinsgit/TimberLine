<?php

use App\Models\Marketplace\Maker;
use App\Services\Marketplace\EditorialShopCatalog;

test('the editorial shop attaches exact maker storefront links and prices only to approved public makers', function (): void {
    $catalog = app(EditorialShopCatalog::class);
    expect($catalog->items())->toBeEmpty();

    $slug = 'modern-forestry-nmeiji';
    $maker = Maker::create(['slug' => $slug, 'name' => 'Modern Forestry', 'city' => 'Powdersville', 'story' => 'Local test fixture', 'status' => 'approved']);
    $row = $catalog->items()->firstWhere('slug', 'christmas-garland');
    expect($row['maker_name'])->toBe('Modern Forestry')->and($row['maker_slug'])->toBe($slug)
        ->and($row['category_slug'])->toBe('candles')->and($row['variant_label'])->toBe('16oz Cotton Wick')
        ->and($row['price_cents'])->toBe(3000)->and($row['price_is_from'])->toBeFalse()
        ->and($row['purchase_mode'])->toBe('checkout')->and($row['purchase_location'])->toBe('marketplace')->and($row['checkout_url'])->toBeNull()
        ->and($row['product_url'])->toContain('theforestrystudio.com/products/christmas-garland?variant=')
        ->and($catalog->items()->contains('maker_slug', 'carolina-barrel-co-hrcgig'))->toBeFalse();
    $maker->update(['status' => 'pending']);
    expect($catalog->items())->toBeEmpty();

    Maker::create(['slug' => 'carolina-barrel-co-hrcgig', 'name' => 'Carolina Barrel Co.', 'city' => 'Greenville', 'story' => 'Local test fixture', 'status' => 'approved']);
    $barrel = $catalog->items()->sole();
    expect($barrel['purchase_mode'])->toBe('quote')->and($barrel['price_cents'])->toBe(219900)
        ->and($barrel['price_is_from'])->toBeTrue()->and($barrel['category_slug'])->toBe('woodwork')
        ->and($barrel['affiliate'])->toBeTrue()
        ->and($barrel['product_url'])->toBe('https://carolinabarrelcompany.com/products/lift-barrel?ref=markets-and-makers#build-quote');

    $foreign = config('marketplace_editorial_shop.products.2');
    $foreign['product_url'] = 'https://unrelated.example.test/products/lift-barrel';
    config(['marketplace_editorial_shop.products' => [$foreign]]);
    expect($catalog->items())->toBeEmpty();
});
