<?php

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use App\Models\User;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-12-14 02:30:00', 'UTC'));
    config(['marketplace.enabled' => true, 'marketplace.host' => 'count.test', 'marketplace.checkout_provider' => 'shopify', 'app.url' => 'https://app.count.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    $routes = new RouteCollection;
    foreach ([true, false] as $public) {
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'marketplace.public.') === $public) {
                $routes->add($route);
            }
        }
    }
    Route::setRoutes($routes);
    $this->withoutVite();
    Http::preventStrayRequests();
    $this->host = Identity::create(['email' => 'host-private@example.test', 'active' => true]);
    $this->seller = Identity::create(['email' => 'maker-private@example.test', 'active' => true]);
    $this->maker = Maker::create(['name' => 'Locally grown', 'slug' => 'local', 'status' => 'approved', 'story' => 'Greens', 'city' => 'Easley']);
    $this->second = Maker::create(['name' => 'Woodland', 'slug' => 'wood', 'status' => 'approved', 'story' => 'Fruit', 'city' => 'Easley']);
    $this->member = Membership::create(['maker_id' => $this->maker->id, 'identity_id' => $this->seller->id, 'role' => 'owner', 'active' => true]);
    $this->market = Market::create(['slug' => 'weekend', 'name' => 'December market', 'address' => 'Market street', 'kind' => 'market', 'timezone' => 'America/New_York',
        'starts_at' => '2026-12-12 15:00:00', 'ends_at' => '2026-12-14 21:00:00', 'status' => 'published', 'created_by' => User::factory()->create()->id]);
    $this->claim = MarketOrganizer::create(['identity_id' => $this->host->id, 'market_id' => $this->market->id, 'requested_name' => 'Winter', 'status' => 'approved']);
    $this->market->makers()->attach($this->maker->id, ['status' => 'approved']);
    $this->desk = 'https://count.test/organizer/markets/'.$this->market->id.'/closeout';
    $this->booth = 'https://count.test/maker/'.$this->maker->id.'/closeout';
    $this->start = ['day' => '2026-12-12', 'source' => 'report', 'opening' => '100.05', 'counted' => '132.02', 'version' => '0', 'complete' => 1];
    $this->entry = $this->start + ['cash_sales' => '42.00', 'cash_refunds' => '2.04', 'added' => '2.01', 'removed' => '5',
        'card_sales' => '100', 'card_refunds' => '4.22', 'ebt_sales' => '7.30', 'ebt_refunds' => '1.02',
        'snap_opening' => '15', 'snap_issued' => '10', 'snap_returned' => '3', 'match_issued' => '5',
        'terminal_sales' => '10', 'terminal_refunds' => '4',
        'vendors' => [['maker_id' => $this->maker->id, 'opening' => '6', 'snap' => '9.50', 'match' => '2', 'cash' => '3', 'other' => '5']]];
});

it('keeps a mixed drawer, separate central tokens, refunds, paid and unpaid reimbursements and private reports', function () {
    $this->withSession(['marketplace_identity' => $this->host->id])->get($this->desk)->assertOk()->assertSee('Central SNAP')->assertSee('2026-12-13');
    $this->post($this->desk, $this->entry)->assertSessionHasNoErrors()->assertRedirect();
    $op = Operation::where('kind', 'mm_closeout_organizer')->sole();
    expect($op->result)->toMatchArray([
        'expected' => 13402, 'variance' => -200, 'card_net' => 9578, 'cash_net' => 3996, 'ebt_net' => 628,
        'direct_net' => 14202, 'terminal_variance' => -100, 'snap_outstanding' => 1250, 'match_outstanding' => 300,
        'paid' => 800, 'due' => 950,
    ]);
    expect(DB::table('marketplace_operations')->where('id', $op->id)->value('result'))->not->toContain('snap_issued');
    expect($op->payload)->not->toHaveKey('email');
    $this->get($this->desk.'?day=2026-12-12')->assertOk()->assertSee('$2.00 short')->assertSee('Locally grown')->assertSee('Download saved CSV');
    $this->get($this->desk)->assertOk()->assertSee('Carried due')->assertSee('$9.50');
    $csv = $this->get($this->desk.'/report.csv?day=2026-12-12')->assertOk()->assertDownload();
    expect($csv->streamedContent())->toContain('vendor_due,9.50', 'terminal_variance,-1.00', 'card_net,95.78')->not->toContain('@example.test');
    $this->get($this->desk.'/report.csv')->assertNotFound();
    Http::assertNothingSent();
});

it('carries balances once, preserves corrections and rejects stale edits or silently lost unpaid vendors', function () {
    $this->withSession(['marketplace_identity' => $this->host->id])->post($this->desk, $this->entry)->assertSessionHasNoErrors();
    $first = Operation::where('kind', 'mm_closeout_organizer')->sole();
    $this->post($this->desk, $this->entry)->assertStatus(409);
    $this->post($this->desk, [...$this->entry, 'version' => $first->id, 'counted' => '135.00'])->assertSessionHasNoErrors();
    expect($first->fresh()->status)->toBe('revised');
    $next = Operation::where('status', 'closed')->where('kind', 'mm_closeout_organizer')->sole();
    expect($next->result['variance'])->toBe(98);
    $day = [...$this->start, 'version' => $next->id, 'day' => '2026-12-13'];
    $this->post($this->desk, $day)->assertSessionHasErrors('vendors');
    $day['vendors'] = [['maker_id' => $this->maker->id, 'other' => '9.50', 'snap' => '1']];
    $this->post($this->desk, $day + ['snap_opening' => 1])->assertSessionHasErrors('snap_opening');
    $this->post($this->desk, $day)->assertSessionHasNoErrors()->assertRedirect();
    $latest = Operation::where('kind', 'mm_closeout_organizer')->latest('id')->first();
    expect($latest->result)->toMatchArray(['due' => 100, 'snap_opening' => 1250, 'match_opening' => 300, 'snap_outstanding' => 1150]);
    $this->post($this->desk, [...$this->entry, 'version' => $latest->id])->assertStatus(409);
    $this->get($this->desk.'?day=2026-12-12')->assertSee('This day is locked')->assertSee('$0.98 over');
    expect(Audit::where('action', 'market.closeout_revised')->count())->toBe(1);
});

it('keeps maker events, independent counts and organizer ledgers separate and stops revoked access', function () {
    $this->get($this->desk)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->seller->id])->get($this->desk)->assertForbidden();
    $this->get($this->desk.'/report.csv')->assertForbidden();
    $this->post($this->desk, $this->entry)->assertForbidden();
    $this->get($this->booth)->assertOk()->assertDontSee('Central SNAP')->assertSee('Independent sales');
    $this->post($this->booth, $this->entry + ['market' => $this->market->id])->assertSessionHasNoErrors()->assertRedirect();
    $op = Operation::where('kind', 'mm_closeout_maker_'.$this->market->id)->sole();
    expect($op->result)->toMatchArray(['expected' => 14002, 'due' => 950])->not->toHaveKey('snap_issued');
    $this->get($this->booth.'?day=2026-12-12')->assertDontSee('Download saved CSV');
    $this->get($this->booth.'/report.csv?day=2026-12-12')->assertNotFound();
    $this->get($this->booth.'/report.csv?day=2026-12-12&market='.$this->market->id)->assertDownload();
    $this->get($this->booth.'?market=99999')->assertForbidden();
    $this->member->update(['active' => false]);
    $this->get($this->booth.'/report.csv?day=2026-12-12&market='.$this->market->id)->assertForbidden();
    $this->withSession(['marketplace_identity' => $this->host->id])->get($this->booth)->assertForbidden();
    $this->claim->update(['status' => 'revoked']);
    $this->post($this->desk, $this->entry)->assertForbidden();
});

it('rejects malformed money, impossible token balances, overpayment, unknown vendors, missing counts and future local dates', function () {
    $this->withSession(['marketplace_identity' => $this->host->id]);
    foreach (['-0.01', '1.234', '1e4', '99999999.98', '1,000', null] as $bad) {
        $this->post($this->desk, [...$this->start, 'opening' => $bad])->assertSessionHasErrors('opening');
    }
    $this->post($this->desk, [...$this->start, 'day' => '2026-12-14'])->assertSessionHasErrors('day');
    $this->post($this->desk, [...$this->entry, 'snap_returned' => '16'])->assertSessionHasErrors('snap_issued');
    $this->post($this->desk, [...$this->entry, 'match_returned' => '4'])->assertSessionHasErrors('match_issued');
    $this->post($this->desk, [...$this->start, 'terminal_sales' => '5'])->assertSessionHasErrors('terminal_refunds');
    $this->post($this->desk, [...$this->start, 'vendors' => [['maker_id' => $this->maker->id, 'cash' => '1']]])->assertSessionHasErrors('vendors');
    $this->post($this->desk, [...$this->start, 'vendors' => [['maker_id' => $this->second->id, 'snap' => '1']]])->assertSessionHasErrors('vendors');
    $this->post($this->desk, [...$this->start, 'complete' => 0])->assertSessionHasErrors('complete');
    expect(Operation::where('kind', 'mm_closeout_organizer')->count())->toBe(0);
});
