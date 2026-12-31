<?php

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$fixtureDirectory = basename(dirname(config('database.connections.sqlite.database')));
if (! app()->environment('testing') || config('database.default') !== 'sqlite' || ! str_starts_with($fixtureDirectory, 'codex-money-flow-')) {
    throw new RuntimeException('Disposable money-flow browser database only.');
}
$owner = App\Models\User::factory()->create(['name' => 'Fictional Flow Owner', 'email' => 'flow@fixture.invalid', 'email_verified_at' => now(), 'is_active' => true, 'password' => Illuminate\Support\Facades\Hash::make('Fictional-flow-only-2028!')]);
[$space] = app(App\Services\Trajectory\PilotService::class)->prepare($owner, null, true);
// Reload the database timezone default, just as the subsequent HTTP request does.
// A newly created model otherwise uses UTC and authors future evidence after UTC midnight.
$space->refresh();
$today = now($space->timezone)->startOfDay();
$cash = App\Models\Trajectory\Account::create(['space_id' => $space->id, 'source_key' => 'fictional:flow-cash', 'name' => 'Fictional checking', 'kind' => 'cash', 'balance_cents' => 500000, 'observed_at' => now(), 'history_start' => now()->subMonths(6)]);
$card = App\Models\Trajectory\Account::create(['space_id' => $space->id, 'source_key' => 'fictional:flow-card', 'name' => 'Fictional card', 'kind' => 'credit', 'balance_cents' => 100000, 'observed_at' => $today->toDateString()]);
$posted = $today->copy()->subDay();
// Keep the walkthrough transactions visible in the dashboard's current-month ledger.
if (! $posted->isSameMonth($today)) {
    $posted = $today;
}
$post = function ($account, $key, $merchant, $amount, $flow, $category, $reviewed = true) use ($posted) {
    app(App\Services\Trajectory\LedgerService::class)->ingest($account, [['id' => $key, 'date' => $posted->toDateString(), 'merchant' => $merchant, 'amount_cents' => $amount]]);
    $tx = App\Models\Trajectory\Transaction::where('source_key', $account->source_key.':'.$key)->firstOrFail();
    $tx->update(['flow' => $flow, 'category' => $category, 'reviewed' => $reviewed]);

    return $tx;
};
$post($cash, 'income', 'Fictional employer', 200000, 'income', 'income');
$post($cash, 'draw', 'Fictional lender', 50000, 'loan_draw', 'income');
$tenant = App\Models\Tenant::create(['slug' => 'fictional-flow-company', 'name' => 'Fictional Candle Studio']);
App\Models\TenantAccessProfile::create(['tenant_id' => $tenant->id, 'plan_key' => 'base', 'operating_mode' => 'direct']);
$owner->tenants()->attach($tenant->id, ['role' => 'owner', 'membership_active' => true]);
[$business] = app(App\Services\Trajectory\PilotService::class)->prepare($owner, $tenant, true, 'business');
$business->update(['name' => 'Fictional Candle Studio']);
app()->forgetInstance(App\Services\Tenancy\TenantModuleAccessResolver::class);
Illuminate\Support\Facades\DB::table('trajectory_links')->insert(['household_id' => $space->id, 'business_id' => $business->id, 'created_by' => $owner->id, 'created_at' => now(), 'updated_at' => now()]);
foreach ([['category', 'company_receipts', 'other_support'], ['merchant', 'Fictional net payroll', 'net_payroll'], ['merchant', 'Fictional owner draw', 'owner_draw']] as [$type, $value, $role]) {
    App\Models\Trajectory\Record::create(['space_id' => $space->id, 'kind' => 'company_support_source', 'name' => 'Fictional receipt mapping', 'active' => true, 'data' => ['business_space_id' => $business->id, 'source_type' => $type, 'source_value' => $value, 'support_kind' => $role, 'confirmed' => true]]);
}
$familyIds = [];
foreach ([['company-pay', 'Fictional net payroll', 11001, 'income', 'company_receipts'], ['company-draw', 'Fictional owner draw', 22002, 'owner_distribution', 'company_receipts'], ['company-other', 'Fictional other support', 3003, 'owner_distribution', 'company_receipts'], ['metals', 'Fictional metal sale', 35000, 'asset_sale', 'gold_and_silver'], ['odd-jobs', 'Fictional tech work', 4500, 'income', 'odd_jobs']] as [$key, $merchant, $amount, $flow, $category]) {
    $familyIds[$key] = $post($cash, $key, $merchant, $amount, $flow, $category)->id;
}
$otherCash = App\Models\Trajectory\Account::create(['space_id' => $space->id, 'source_key' => 'fictional:other-bank', 'name' => 'Fictional second bank', 'kind' => 'cash', 'balance_cents' => 1000]);
$companyCash = App\Models\Trajectory\Account::create(['space_id' => $business->id, 'source_key' => 'fictional:company-bank', 'name' => 'Fictional company bank', 'kind' => 'cash', 'balance_cents' => 1000]);
$post($companyCash, 'company-only', 'Fictional company-only vendor', -100, 'expense', 'supplies');
$post($cash, 'medical', 'Fictional medical shares', 40000, 'medical_share', 'health');
$post($cash, 'unknown', 'Fictional unknown deposit', 3000, 'unclassified_deposit', 'uncategorized', false);
$post($card, 'purchase', 'Fictional card purchase', -20000, 'expense', 'groceries');
$repayment = $post($cash, 'repayment', 'Fictional card repayment', -10000, 'card_payment', 'uncategorized');
$post($card, 'repayment', 'Fictional bank repayment', 10000, 'card_payment', 'uncategorized');
$rent = $post($cash, 'rent', 'Fictional landlord', -90000, 'expense', 'housing');
$payrollIds = [];
foreach (['owner_payroll' => -12001, 'studio_payroll' => -23002, 'event_payroll' => -34003, 'payroll' => -4555] as $category => $amount) {
    $payrollIds[] = $post($cash, $category, 'Fictional '.$category.' withdrawal', $amount, 'expense', $category)->id;
}
$zero = $post($cash, 'shared-cost', 'Fictional shared cost', -77000, 'expense', 'shopping');
App\Models\Trajectory\Allocation::where('transaction_id', $zero->id)->update(['amount_cents' => 0]);
$partial = $post($cash, 'partial-cost', 'Fictional partial cost', -10000, 'expense', 'transport');
App\Models\Trajectory\Allocation::where('transaction_id', $partial->id)->update(['amount_cents' => -2500]);
$transfer = $post($cash, 'internal-transfer', 'Fictional internal transfer', -12345, 'transfer', 'uncategorized');
App\Models\Trajectory\Allocation::where('transaction_id', $transfer->id)->update(['amount_cents' => 0]);
$taxIds = [];
foreach (['known' => [-10000, [9000, 200, 700, 100]], 'unknown' => [-22222, null]] as $key => [$amount, $parts]) {
    $tax = $post($cash, 'tax-'.$key, 'Fictional '.$key.' sales-tax cash', $amount, 'expense', 'uncategorized', false);
    $input = ['transaction_id' => $tax->id, 'paid_on' => $posted->toDateString(), 'amount_cents' => $amount,
        'agency' => 'Fictional revenue agency', 'tax_type' => 'sales_tax', 'movement' => 'payment', 'source' => 'Fictional browser tax receipt', 'reviewed' => true,
        'expected_bank_source_fingerprint' => app(App\Services\Trajectory\SalesTaxService::class)->bankFingerprint($space->id, $cash->id, $tax->id, $posted->toDateString(), $amount, $tax->merchant)];
    if ($parts !== null) {
        $input = [...$input, ...array_combine(['tax_principal_cents', 'interest_cents', 'penalty_cents', 'other_fees_cents'], $parts)];
    }
    app(App\Services\Trajectory\RecordService::class)->save($owner, $space, 'tax_remittance', 'Fictional '.$key.' tax evidence', $input);
    app(App\Services\Trajectory\LedgerService::class)->classify($owner, $space, $tax, ['version' => $tax->version, 'flow' => 'sales_tax_remittance', 'category' => 'taxes', 'face_punched' => false, 'bullshit_spending' => false]);
    $taxIds[$key] = $tax->id;
}
$cashInflowIds = App\Models\Trajectory\Transaction::where('account_id', $cash->id)->where('amount_cents', '>', 0)->where('flow', '!=', 'transfer')->pluck('id')->all();
$detailCard = App\Models\Trajectory\Account::create(['space_id' => $space->id, 'source_key' => 'fictional:detail-card', 'name' => 'Fictional detail card', 'kind' => 'credit', 'currency' => 'USD', 'balance_cents' => 131902, 'observed_at' => $today->toDateString()]);
$detailIds = [];
foreach ([['purchase', -10001, 'expense', 'shopping'], ['metals', -25000, 'asset_transfer', 'gold_and_silver'], ['metals-credit', 5000, 'asset_transfer', 'gold_and_silver'], ['interest', -345, 'expense', 'interest'], ['fee', -200, 'expense', 'fees'], ['repayment', 15000, 'card_payment', 'uncategorized'], ['returned-repayment', -2000, 'card_payment', 'uncategorized'], ['unknown', -777, 'expense', 'shopping'], ['other-asset', -1234, 'asset_transfer', 'uncategorized'], ['client-equipment', -12345, 'expense', 'shopping']] as [$key, $amount, $flow, $category]) {
    $detailIds[$key] = $post($detailCard, $key, 'Fictional detail '.$key, $amount, $flow, $category, $key !== 'unknown')->id;
}
App\Models\Trajectory\Allocation::where('transaction_id', $detailIds['client-equipment'])->update(['amount_cents' => 0]);
App\Models\Trajectory\Allocation::create(['transaction_id' => $detailIds['client-equipment'], 'space_id' => $business->id, 'amount_cents' => -12345]);
$post($detailCard, 'pending', 'Fictional pending card purchase', -99999, 'expense', 'shopping', false)->update(['pending' => true]);
$olderUnallocated = $post($detailCard, 'older-unallocated', 'Fictional older unallocated card purchase', -7500, 'expense', 'shopping');
$olderUnallocated->update(['posted_on' => $today->copy()->subYear()->startOfYear()->addDays(19)->toDateString()]);
App\Models\Trajectory\Allocation::where('transaction_id', $olderUnallocated->id)->delete();
$detailIds['older-unallocated'] = $olderUnallocated->id;
App\Models\Trajectory\Record::create(['space_id' => $space->id, 'kind' => 'debt_balance_observation', 'name' => 'Fictional reconstructed opening', 'active' => true, 'data' => ['account_id' => $detailCard->id, 'balance_cents' => 100000, 'observed_on' => $today->copy()->startOfYear()->toDateString(), 'source' => 'Fictional statement reconstruction; not a direct opening-date screenshot.', 'reviewed' => true]]);
// Keep current-year statements distinct from the prior December close on January 1 and 2.
$yearStart = $today->copy()->startOfYear();
foreach ([[$detailCard, $today->copy()->subDay()->max($yearStart), 1234], [$card, $today->copy()->subDays(2)->max($yearStart), 5678], [$detailCard, $yearStart->copy()->subDay(), 0]] as [$annualAccount, $cutoff, $amount]) {
    app(App\Services\Trajectory\RecordService::class)->save($owner, $space, 'lender_interest_ytd', 'Fictional cumulative lender statement', ['account_id' => $annualAccount->id, 'reported_year' => $cutoff->year, 'reported_through' => $cutoff->toDateString(), 'interest_charged_cents' => $amount, 'currency' => 'USD', 'observed_on' => $today->toDateString(), 'source_id' => 'fictional-annual:'.$annualAccount->id.':'.$cutoff->year, 'source' => 'Fictional statement, calendar-year interest table, page3.', 'source_sha256' => str_repeat('a', 64), 'reviewed' => true]);
}
echo json_encode(['posted_on' => $posted->toDateString(), 'today' => $today->toDateString(), 'cash_inflow_ids' => $cashInflowIds, 'space_id' => $space->id, 'company_id' => $business->id, 'family_ids' => $familyIds, 'cash_id' => $cash->id, 'other_cash_id' => $otherCash->id, 'zero_id' => $zero->id, 'partial_id' => $partial->id, 'transfer_id' => $transfer->id,
    'detail_card_id' => $detailCard->id, 'detail_card_ids' => $detailIds, 'tax_ids' => $taxIds, 'cash_outflow_ids' => [$repayment->id, $rent->id, $zero->id, $partial->id, ...$payrollIds, ...array_values($taxIds)]], JSON_THROW_ON_ERROR);
