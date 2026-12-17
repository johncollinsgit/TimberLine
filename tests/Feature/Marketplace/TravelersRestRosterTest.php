<?php

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Models\User;
use App\Services\Marketplace\TravelersRest;
use App\Services\Marketplace\TravelersRestRoster;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $this->owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify', 'marketplace.operator_user_ids' => [$this->owner->id]]);
    $this->identity = Identity::create(['email' => 'organizer@example.test', 'active' => true]);
    $this->tr = app(TravelersRest::class);
    $this->roster = app(TravelersRestRoster::class);
    $this->change = fn ($input) => $this->roster->save($input, $this->identity->id);
    $this->new = ['action' => 'add', 'name' => 'Blue Ridge Lanterns', 'cat' => 'Handmade', 'sub' => 'Lanterns',
        'detail' => 'Cedar lanterns', 'url' => 'https://lanterns.example.test/', 'photo' => 'https://lanterns.example.test/cedar.jpg'];
});

it('creates a claimable directory entry and corrects only eligible placeholder names without changing the URL', function () {
    ($this->change)($this->new + ['status' => 'approved', 'tenant_id' => 133, 'i' => 64, 'dates' => ['2026-04-25']]);
    $maker = Maker::sole();
    $item = $this->tr->roster()->sole();
    expect($maker->status)->toBe('unclaimed')->and($this->tr->available($maker->id)->slug)->toBe($maker->slug)
        ->and($item['i'])->toBeGreaterThan(136)->and($item['dates'])->toBe([])->and($item['unclaimed'])->toBeTrue();
    expect(fn () => ($this->change)(array_replace($this->new, ['name' => '  Blue   ridge Lanterns  '])))->toThrow(ValidationException::class);
    ($this->change)(['action' => 'edit', 'maker_id' => $maker->id, 'name' => 'Blue Ridge Lamps', 'photo' => '', 'url' => '']);
    expect($this->tr->roster()->sole())->toMatchArray(['id' => $maker->id, 'name' => 'Blue Ridge Lamps', 'slug' => $maker->slug,
        'i' => $item['i'], 'url' => '', 'photo' => $item['photo']]);
    expect(Audit::where('identity_id', $this->identity->id)->pluck('action')->all())->toBe(['tr.roster_add', 'tr.roster_edit']);

    $this->tr->request($maker->id, $this->identity, ['evidence' => 'Exclusively created by my company.']);
    foreach ([['action' => 'remove', 'confirmed' => 1], ['action' => 'edit', 'name' => 'New owner']] as $data) {
        expect(fn () => ($this->change)($data + ['maker_id' => $maker->id]))->toThrow(ValidationException::class);
    }
    expect($this->tr->available($maker->id)->name)->toBe('Blue Ridge Lamps');
});

it('lists an approved shop without changing its public profile, membership, approval or private details', function () {
    $shop = Maker::create(['name' => 'Juniper', 'slug' => 'juniper', 'status' => 'approved', 'city' => 'Greenville', 'story' => 'Original',
        'private_details' => ['phone' => 'private marker'], 'image_url' => '/images/marketplace/categories/art-prints.jpg']);
    $shop->memberships()->create(['identity_id' => $this->identity->id, 'role' => 'owner', 'active' => true]);
    $action = ['maker_id' => $shop->id];
    $add = ['action' => 'add', 'cat' => 'Handmade'] + $action;
    $this->roster->save($add, null, $this->owner->id);
    expect(Audit::sole()->actor_user_id)->toBe($this->owner->id);
    expect(fn () => ($this->change)($add))->toThrow(ValidationException::class);
    $duplicate = Maker::create(['name' => 'JUNIPER', 'slug' => 'juniper-2', 'status' => 'approved', 'city' => '', 'story' => '']);
    expect(fn () => ($this->change)(array_replace($add, ['maker_id' => $duplicate->id])))->toThrow(ValidationException::class);
    expect(fn () => ($this->change)(['action' => 'edit', 'name' => 'Another shop'] + $action))->toThrow(HttpException::class);
    ($this->change)(['action' => 'edit', 'detail' => 'A special display', 'cat' => 'Food & drink', 'url' => 'https://juniper.example.test'] + $action);
    $card = $this->tr->roster()->sole();
    expect($card)->toMatchArray(['name' => 'Juniper', 'photo' => $shop->image_url, 'detail' => 'A special display', 'cat' => 'Food & drink'])
        ->and(json_encode($card))->not->toContain('private marker', 'private_details');
    expect(fn () => ($this->change)(['action' => 'remove'] + $action))->toThrow(ValidationException::class);
    ($this->change)(['action' => 'remove', 'confirmed' => 'on'] + $action);
    expect($this->tr->roster())->toHaveCount(0)->and($shop->fresh()->story)->toBe('Original')
        ->and($shop->fresh()->status)->toBe('approved')->and($shop->memberships()->count())->toBe(1);
    expect(fn () => ($this->change)($add))->toThrow(ValidationException::class);
    ($this->change)(['action' => 'restore'] + $action);
    expect($this->tr->roster()->sole())->toBe($card);
    expect(fn () => ($this->change)(['action' => 'restore'] + $action))->toThrow(HttpException::class);
});

it('retains seed IDs, local artwork, edits and removals after a directory reimport', function () {
    $forestry = Maker::create(['name' => 'Modern Forestry', 'slug' => 'modern-forestry-nmeiji', 'city' => 'Test', 'story' => 'Original', 'status' => 'approved']);
    ($this->change)(['action' => 'add', 'maker_id' => $forestry->id, 'sub' => 'Hand-poured candles', 'cat' => 'Handmade']);
    $this->tr->seed($this->owner);
    expect($this->tr->roster()->firstWhere('id', $forestry->id))->toMatchArray(['i' => 64, 'sub' => 'Hand-poured candles']);
    $original = $this->tr->roster()->firstWhere('name', 'Hyder Farms');
    $key = ['maker_id' => $original['id']];
    ($this->change)(['action' => 'edit', 'photo' => null, 'sub' => 'Seasonal fruit', 'name' => 'Hyder Family Farms'] + $key);
    ($this->change)(['action' => 'remove', 'confirmed' => 1] + $key);
    expect(fn () => $this->tr->available($original['id']))->toThrow(HttpException::class);
    expect($this->tr->seed($this->owner))->toBe(0);
    expect($this->tr->roster())->toHaveCount(135)->and(Maker::count())->toBe(136);
    ($this->change)(['action' => 'restore'] + $key);
    expect($this->tr->roster()->firstWhere('id', $original['id']))->toBe(array_replace($original, ['sub' => 'Seasonal fruit', 'name' => 'Hyder Family Farms']));
});

it('rejects forged mutations and unsafe links without writing partial records', function () {
    foreach (['photo' => 'data:image/png;base64,a', 'url' => 'https://guest@shop.example.test', 'detail' => '<script>', 'cat' => 'Invalid'] as $field => $value) {
        expect(fn () => ($this->change)(array_replace($this->new, [$field => $value])))->toThrow(ValidationException::class);
    }
    expect(fn () => $this->roster->save($this->new))->toThrow(HttpException::class);
    expect(fn () => ($this->change)(['action' => 'edit', 'maker_id' => 999]))->toThrow(ModelNotFoundException::class);
    expect(Maker::count())->toBe(0)->and(Operation::count())->toBe(0)->and(Audit::count())->toBe(0);
});
