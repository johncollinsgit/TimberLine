<?php

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Operation;
use App\Models\User;
use App\Services\Marketplace\MarketplaceHostedShopify;
use App\Services\Marketplace\PilotPolicy;
use App\Services\Marketplace\ShopifyCommissionReport;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->withoutVite();
    $this->operator = User::factory()->create(['is_active' => true, 'email_verified_at' => now()]);
    config(['marketplace.enabled' => true, 'marketplace.checkout_provider' => 'shopify',
        'marketplace.operator_user_ids' => [$this->operator->id], 'marketplace.host' => 'marketsandmakers.test',
        'app.url' => 'https://app.theeverbranch.test', 'evergrove_channel.paid_enabled' => false]);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $this->url = 'https://app.theeverbranch.test/marketplace/operations/channel-commissions';
    $this->create = function (string $number, int $maker = 1, ?int $fee = 1000, string $status = 'receivable') {
        return Operation::create(['uuid' => (string) Str::uuid(), 'kind' => MarketplaceHostedShopify::FEE, 'subject_id' => $maker, 'status' => $status,
            'payload' => ['terms' => 'shopify-hosted-v2-1000-750'], 'result' => ['number' => $number, 'test' => $status === 'test',
                'commission_bps' => 1000, 'unit_fee' => 0, 'original_merchandise_cents' => 10000, 'merchandise_cents' => ($fee ?? 0) * 10, 'fee_cents' => $fee]]);
    };
    $this->notice = fn ($receipt, int $submitted, string $status = 'submitted') => Operation::create(['uuid' => (string) Str::uuid(),
        'kind' => 'mm_direct_commission', 'subject_id' => $receipt->id, 'status' => $status, 'payload' => [], 'result' => ['submitted_cents' => $submitted]]);
});

afterEach(function () {
    Http::assertNothingSent();
});

it('keeps the accepted fee through an invoice, Partner payout, partial credit and full reversal with payments disabled', function (int $feeCents, int $remaining) {
    $receipt = ($this->create)('#CUP');
    $receipt->update(['result' => ['commission_bps' => $feeCents, 'fee_cents' => $feeCents] + $receipt->result]);
    $dollars = fn (int $amount) => number_format($amount / 100, 2);
    $total = $dollars($feeCents);
    $bill = ($this->notice)($receipt, $feeCents);
    $this->actingAs($this->operator);
    $view = fn () => $this->get($this->url.'?state=proof')->assertOk();
    $post = fn ($stage, $amount, $reference, $fingerprint) => $this->post($this->url.'/'.$receipt->id,
        compact('stage', 'amount', 'reference', 'fingerprint') + ['verified' => '1']);
    $proof = fn () => $view()->viewData('receipts')->first()['fingerprint'];
    $first = $view()->assertSee('#CUP')->assertSee('Check a $100 sale and refund')->assertSee('Match invoice')
        ->assertSee('Agreed fee $'.$total)->assertSee('Everbranch Retail · 7.5%')->assertSee('$7.50 on $100');
    expect($first->viewData('totals'))->toMatchArray(['due' => $feeCents, 'invoice_gap' => $feeCents, 'payout_gap' => 0]);
    $id = $proof();
    $post('collected', $total, 'payout-01', $id)->assertUnprocessable();
    $post('billed', $total, 'invoice-01', $id)->assertRedirect();
    $post('billed', $total, 'invoice-01', $id)->assertRedirect();
    $post('collected', $total, 'payout-01', $id)->assertConflict();
    expect($view()->assertSee('Match Partner payout')->viewData('totals')['payout_gap'])->toBe($feeCents);
    $post('collected', $total, 'payout-01', $proof())->assertRedirect();
    PilotPolicy::publish(['standard_bps' => 1200, 'retail_bps' => 800], 1, $this->operator);
    $view()->assertSee('Standard · 12%')->assertSee('Agreed fee $'.$total)->assertSee('Matched');
    foreach ([[$remaining, $dollars($feeCents - $remaining)], [0, $dollars($remaining)]] as [$fee, $credit]) {
        $receipt->update(['status' => $fee ? 'receivable' : 'reversed',
            'result' => [...$receipt->result, 'fee_cents' => $fee, 'merchandise_cents' => $fee ? 6000 : 0]]);
        $view()->assertSee('Check credits')->assertSee('Usage $'.$credit)->assertSee('Partner payout $'.$credit);
        $bill->update(['result' => ['submitted_cents' => $fee, 'reversed_cents' => $feeCents - $fee]]);
        $post('billed', '-'.$credit, 'credit-'.$fee, $proof())->assertRedirect();
        $post('collected', '-'.$credit, 'bank-credit-'.$fee, $proof())->assertRedirect();
    }
    expect($view()->viewData('totals'))->toMatchArray(['expected' => 0, 'due' => 0, 'submitted' => 0, 'billed' => 0, 'collected' => 0,
        'reversed' => $feeCents, 'billed_credits' => $feeCents, 'collected_credits' => $feeCents, 'over' => 0, 'action' => 0]);
    expect(Audit::whereIn('action', ['channel.billed', 'channel.collected'])->count())->toBe(6);
    expect(config('evergrove_channel.paid_enabled'))->toBeFalse();
})->with(['standard' => [1000, 600], 'retail' => [750, 450]]);

it('shows independent shortages and overpayments across pages while excluding tests and review holds', function () {
    $missing = ($this->create)('#MISSING');
    $extra = ($this->create)('#EXCESS', 1, 0, 'reversed');
    ($this->notice)($extra, 0);
    foreach (['billed', 'collected'] as $stage) {
        Operation::create(['uuid' => (string) Str::uuid(), 'kind' => 'mm_fee_evidence', 'subject_id' => $extra->id, 'status' => $stage,
            'payload' => ['delta' => 1000, 'reference' => 'statement-'.$stage]]);
    }
    ($this->create)('#CHECK', 1, null, 'review');
    ($this->create)('#FAKE', 1, 1000, 'test');
    ($this->create)('#OTHER', 2);
    foreach (range(1, 31) as $number) {
        ($this->notice)(($this->create)('#PARTIAL-'.$number), 600);
    }
    $this->actingAs(User::factory()->create())->get($this->url)->assertForbidden();
    $all = $this->actingAs($this->operator)->get($this->url.'?maker=1')->assertOk()->assertDontSee('#MISSING')->assertDontSee('#OTHER');
    expect($all->viewData('totals'))->toMatchArray(['expected' => 32000, 'due' => 32000, 'over' => 1000, 'review' => 1,
        'test' => 1, 'action' => 34, 'usage_gap' => 13400, 'invoice_gap' => 18600, 'payout_gap' => 0]);
    $this->get($this->url.'?maker=1&state=missing')->assertOk()->assertSee('#MISSING')->assertSee('Billing record missing')->assertDontSee('#OTHER');
    $this->get($this->url.'?maker=1&state=credit')->assertOk()->assertSee('#EXCESS')->assertDontSee('#PARTIAL-');
    $this->get($this->url.'?maker=1&state=test')->assertOk()->assertSee('#FAKE')->assertDontSee('Record evidence');
    $this->get($this->url.'?maker=1&state=review')->assertOk()->assertSee('#CHECK')->assertDontSee('Record evidence');
    expect(app(ShopifyCommissionReport::class)->page(['state' => 'invoice'])['receipts']->total())->toBe(31);
});

it('keeps held corrections and ambiguous meter records visible and blocks positive evidence', function () {
    $receipt = ($this->create)('#HELD');
    $bill = ($this->notice)($receipt, 1200, 'review');
    $bill->update(['result' => ['submitted_cents' => 1200, 'held_correction' => ['attributes' => ['value' => -200]]]]);
    $page = $this->actingAs($this->operator)->get($this->url.'?state=correction')->assertOk()->assertSee('Refund needs review')->assertSee('Held correction');
    $this->post($this->url.'/'.$receipt->id, ['stage' => 'billed', 'amount' => '10.00', 'reference' => 'invoice-22', 'verified' => '1',
        'fingerprint' => $page->viewData('receipts')->first()['fingerprint']])->assertConflict();
    ($this->notice)($receipt, 1000);
    $this->get($this->url)->assertOk()->assertSee('Duplicate billing records')->assertDontSee('Record evidence');
    expect(Operation::where('kind', 'mm_fee_evidence')->count())->toBe(0);
});

it('keeps a paused charge distinct from a refund in the operator report', function () {
    $receipt = ($this->create)('#PENDING');
    $bill = ($this->notice)($receipt, 0, 'review');
    $bill->update(['result' => ['held_usage' => ['attributes' => ['value' => 1000]]]]);
    $this->actingAs($this->operator)->get($this->url)->assertOk()->assertSee('Usage needs review')
        ->assertSee('Held usage')->assertDontSee('Refund needs review')->assertDontSee('Held correction');
});
