<?php

use App\Models\Tenant;
use App\Models\User;
use App\Services\Navigation\WorkspaceSwitcherPreferences;

beforeEach(function (): void {
    $this->operator = User::factory()->create(['role' => 'admin', 'is_active' => true]);
    $this->operator->forceFill(['ui_preferences' => ['compact_tables' => true]])->save();
    $this->other = User::factory()->create(['role' => 'admin', 'is_active' => true]);
    $this->preferences = app(WorkspaceSwitcherPreferences::class);
    config()->set('tenancy.landlord.operator_emails', [$this->operator->email]);
    $this->workspaces = collect(range(1, 11))->map(function (int $i): Tenant {
        $tenant = Tenant::query()->create(['name' => "Company $i", 'slug' => "company-$i"]);
        $this->operator->tenants()->attach($tenant, ['role' => 'admin', 'membership_active' => true]);

        return $tenant;
    });
});

it('pins only authorized memberships for this operator and returns to the filtered directory', function (): void {
    $tenant = $this->workspaces->first();
    $url = route('landlord.tenants.pin', $tenant);
    $directory = route('landlord.tenants.index', ['q' => 'Company', 'page' => 2]);
    $this->from($directory)->actingAs($this->operator)->put($url)->assertRedirect($directory);
    $this->put($url)->assertRedirect($directory);
    expect($this->preferences->pinnedIds($this->operator->fresh()))->toBe([$tenant->id])
        ->and($this->operator->fresh()->ui_preferences['compact_tables'])->toBeTrue()
        ->and($this->preferences->pinnedIds($this->other->fresh()))->toBe([]);

    $this->other->tenants()->attach($tenant, ['role' => 'owner', 'membership_active' => true]);
    $this->actingAs($this->other)->put($url)->assertForbidden();
    $this->actingAs($this->operator)->delete($url)->assertRedirect($directory);
    $this->delete($url)->assertRedirect($directory);
    expect($this->preferences->pinnedIds($this->operator->fresh()))->toBe([]);

    $this->operator->tenants()->updateExistingPivot($tenant->id, ['membership_active' => false]);
    $this->put($url)->assertForbidden();
    $this->operator->tenants()->detach($tenant);
    $this->put($url)->assertForbidden();
    expect($this->preferences->pinnedIds($this->operator->fresh()))->toBe([]);
});

it('keeps five pins and frees slots when workspace access is removed', function (): void {
    $this->actingAs($this->operator);
    foreach ($this->workspaces->take(5) as $tenant) {
        $this->put(route('landlord.tenants.pin', $tenant))->assertRedirect();
    }
    $pins = $this->workspaces->take(5)->pluck('id')->all();
    $sixth = $this->workspaces[5];
    $this->put(route('landlord.tenants.pin', $sixth))->assertSessionHasErrors('pin');
    expect($this->preferences->pinnedIds($this->operator->fresh()))->toBe($pins);

    $this->operator->tenants()->detach($pins[0]);
    $this->put(route('landlord.tenants.pin', $sixth))->assertSessionHasNoErrors();
    expect($this->preferences->pinnedIds($this->operator->fresh()))->toBe([...array_slice($pins, 1), $sixth->id]);
});

it('records recent active workspaces in visit order, skips repeat writes and excludes pins', function (): void {
    $staleUser = $this->operator->fresh();
    foreach ($this->workspaces as $tenant) {
        $this->preferences->recordVisit($this->operator, $tenant);
    }
    $latest = $this->workspaces->last();
    $timestamp = $this->operator->fresh()->updated_at;
    $this->travel(1)->minutes();
    $this->preferences->recordVisit($this->operator, $latest);
    expect($this->operator->fresh()->updated_at->equalTo($timestamp))->toBeTrue();

    foreach ($this->workspaces->slice(-5) as $tenant) {
        $this->preferences->setPinned($staleUser, $tenant, true);
    }
    $ordered = $this->workspaces->reverse()->pluck('id')->all();
    expect($this->preferences->recentIds($this->operator->fresh()))->toBe(array_slice($ordered, 5, 5));

    $oldest = $this->workspaces->first();
    $this->preferences->recordVisit($this->operator, $oldest);
    expect($this->preferences->recentIds($this->operator))->toBe([$oldest->id, ...array_slice($ordered, 5, 4)])
        ->and($this->preferences->pinnedIds($this->operator))->toHaveCount(5);

    $this->preferences->recordVisit($this->other, $oldest);
    $this->operator->tenants()->updateExistingPivot($latest->id, ['membership_active' => false]);
    $this->preferences->recordVisit($this->operator, $latest);
    expect($this->preferences->recentIds($this->other->fresh()))->toBe([])
        ->and(data_get($this->operator->fresh()->ui_preferences, 'workspace_switcher.recent.0'))->toBe($oldest->id);
});

it('records successful operator console documents opened directly and ignores prefetch and ordinary members', function (): void {
    $this->withoutVite();
    $first = $this->workspaces[0];
    $second = $this->workspaces[1];
    $firstUrl = route('workspace-settings.personal', ['tenant' => $first->slug]);
    $secondUrl = route('workspace-settings.personal', ['tenant' => $second->slug]);

    $this->actingAs($this->operator)->get($firstUrl)->assertOk();
    $this->get($secondUrl, ['Sec-Purpose' => 'prefetch'])->assertOk();
    expect($this->preferences->recentIds($this->operator->fresh()))->toBe([$first->id]);
    $this->get($secondUrl)->assertOk();
    expect($this->preferences->recentIds($this->operator->fresh()))->toBe([$second->id, $first->id]);

    $this->other->tenants()->attach($first, ['role' => 'owner', 'membership_active' => true]);
    $this->actingAs($this->other)->get($firstUrl)->assertOk();
    expect($this->preferences->recentIds($this->other->fresh()))->toBe([]);
});
