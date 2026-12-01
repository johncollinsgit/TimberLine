<?php

use App\Models\Tenant;
use App\Models\TenantAccessProfile;
use App\Models\Trajectory\Account;
use App\Models\Trajectory\Transaction;
use App\Models\User;
use App\Services\Trajectory\LedgerService;
use App\Services\Trajectory\PilotService;

it('uses reviewed business bank receipts and outflows for the same months last year', function (): void {
    config(['trajectory.enabled' => true]);
    $this->travelTo(now()->setDate(2026, 12, 5));
    $owner = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    $tenant = Tenant::create(['slug' => 'fictional-forecast-history', 'name' => 'Fictional Workshop']);
    TenantAccessProfile::create(['tenant_id' => $tenant->id, 'plan_key' => 'base', 'operating_mode' => 'direct']);
    $owner->tenants()->attach($tenant->id, ['role' => 'owner', 'membership_active' => true]);
    $space = app(PilotService::class)->prepare($owner, $tenant, true, 'business')[0];
    $cash = Account::create(['space_id' => $space->id, 'source_key' => 'fictional:checking', 'name' => 'Workshop Checking',
        'kind' => 'cash', 'currency' => 'USD', 'history_start' => '2026-02-01', 'observed_at' => now()]);
    foreach ([
        ['sale', 10000, 'income', 'income', true], ['reversal', -555, 'income', 'income', true],
        ['product', -3450, 'expense', 'materials', true], ['return', 450, 'refund', 'materials', true],
        ['sweep', 23400, 'transfer', 'transfer', true], ['loan', 50000, 'loan_draw', 'debt', true],
        ['minimum', -4500, 'debt_payment', 'debt', true], ['unknown', 1300, 'unclassified_deposit', 'uncategorized', false],
    ] as [$id, $amount, $flow, $category, $reviewed]) {
        app(LedgerService::class)->ingest($cash, [['id' => $id, 'date' => '2026-03-10', 'merchant' => 'Fixture '.$id, 'amount_cents' => $amount]]);
        Transaction::where('source_key', $cash->source_key.':'.$id)->update(compact('flow', 'category', 'reviewed'));
    }
    $path = '/trajectory/spaces/'.$space->id.'/cash-forecast-history?start=2027-01';
    $rows = $this->actingAs($owner)->getJson($path)->assertOk()->assertJsonPath('currency', 'USD')->json('months');
    expect($rows)->toHaveCount(12)
        ->and($rows[0]['month'])->toBe('2026-01')->and($rows[0]['receipts_cents'])->toBeNull()
        ->and($rows[1]['receipts_cents'])->toBe(0)
        ->and($rows[2]['receipts_cents'])->toBe(9445)->and($rows[2]['partial'])->toBeTrue()
        ->and($rows[2]['spending_by_account_cents'][$cash->id])->toBe(3000)
        ->and($rows[2]['spending_by_account_category_cents'][$cash->id])->toBe(['materials' => 3000])
        ->and($rows[2]['costs_by_category_cents'])->toBe(['materials' => 3000]);
    $this->actingAs(User::factory()->create(['is_active' => true, 'email_verified_at' => now()]))->getJson($path)->assertForbidden();
});
