<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\BoothInvoice;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\VendorAccount;
use App\Services\Marketplace\BoothFees;
use App\Services\Marketplace\BoothFeeSandbox;
use App\Services\Marketplace\BoothInvoices;
use App\Services\Marketplace\MarketApplications;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketPlan;
use App\Services\Pos\PosStore;
use App\Services\Pos\SquareClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BoothPaymentController extends Controller
{
    public function __construct(private MarketplaceAccess $access, private BoothInvoices $invoices) {}

    private function member(Request $request)
    {
        $actor = $this->access->identity($request);
        abort_unless($actor, 403);

        return $actor;
    }

    public function index(Request $request, int $marketId, MarketPlan $plans)
    {
        $identity = $this->member($request);
        $market = app(MarketApplications::class)->managed($marketId, $identity);
        $binding = $this->invoices->binding($marketId);
        $available = $this->invoices->enabled();
        $quote = $plans->quote($marketId, $identity->id);
        $records = BoothInvoice::where('market_id', $marketId)->latest('id')->paginate(30);
        $closeout = Operation::where(['kind' => 'booth_fee_closeout', 'subject_id' => $marketId, 'status' => 'estimated'])->first();
        $credits = array_filter($quote['rows'], fn ($row) => $row['vendor_credit'] > 0);
        $names = $credits ? VendorAccount::where('market_id', $marketId)->whereIn('id', array_keys($credits))->pluck('name', 'id') : [];
        $sandbox = BoothFeeSandbox::enabled() && $binding && $binding->payload['identity_id'] === $identity->id
            && $quote['enrolled'] && ($quote['terms'] ?? null) === 'pilot-2' && $quote['cap'] && $quote['bps'];
        $testVendors = $sandbox && $market->ends_at->isFuture()
            ? VendorAccount::where('market_id', $marketId)->whereIn('status', VendorAccount::ACTIVE)
                ->whereNotNull('accepted_at')->where('paid_cents', 0)->where('fee_cents', '>', 0)
                ->whereNotIn('id', BoothInvoice::whereNotNull('open_vendor')->select('open_vendor'))->get() : [];
        $testCredits = $sandbox ? Operation::where(['kind' => 'booth_sandbox_credit', 'subject_id' => $marketId])
            ->whereIn('status', ['queued', 'review', 'pending', 'refunded'])->get() : [];

        return response()->view('marketplace.booth-payments', compact('market', 'binding', 'available', 'quote', 'records',
            'identity', 'closeout', 'credits', 'names', 'sandbox', 'testVendors', 'testCredits'))->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, int $marketId, MarketPlan $plans)
    {
        $identity = $this->member($request);
        $action = $request->validate(['action' => 'required|in:connect,enroll,issue,verify,cancel,retry,sandbox-pay,sandbox-refund'])['action'];
        if ($action === 'enroll') {
            $data = $request->validate(['agree' => 'accepted', 'maximum' => 'required|integer|min:0|max:10000000',
                'fingerprint' => 'required|string|size:64', 'payer' => ['required', Rule::in(array_keys(BoothFees::PAYERS))]]);
            $plans->enroll($marketId, $identity, $request->integer('maximum'), $data['fingerprint'], $data['payer']);

            return back()->with('status', 'Enrolled for this event. No charge has been made.');
        }
        if (in_array($action, ['sandbox-pay', 'sandbox-refund'], true)) {
            abort_unless(BoothFeeSandbox::enabled(), 403);
            $request->validate(['test' => 'accepted']);
            $sandbox = app(BoothFeeSandbox::class);
            if ($action === 'sandbox-pay') {
                $request->validate(['vendor_id' => 'required|integer|min:1', 'revision' => 'required|integer|min:1']);
                $sandbox->pay($marketId, $identity, $request->integer('vendor_id'), $request->integer('revision'));
            } else {
                $request->validate(['credit_id' => 'required|integer|min:1']);
                $sandbox->refund($marketId, $identity, $request->integer('credit_id'));
            }

            return back()->with('status', 'Sandbox transaction verified. No real money moved.');
        }
        abort_unless($this->invoices->enabled(), 403);
        if ($action === 'connect') {
            app(MarketApplications::class)->managed($marketId, $identity);
            abort_if($this->invoices->binding($marketId), 409);
            $token = Str::random(64);
            Operation::create(['kind' => 'booth_binding', 'subject_id' => $marketId, 'uuid' => (string) Str::uuid(), 'status' => 'pending',
                'payload' => ['identity_id' => $identity->id, 'token_hash' => hash('sha256', $token)]]);

            return redirect()->away(rtrim(config('app.url'), '/').'/marketplace/organizer-connect/'.$token);
        }
        if ($action === 'issue') {
            $request->validate(['vendor_id' => 'required|integer|min:1', 'revision' => 'required|integer|min:1', 'deposit' => 'nullable|decimal:0,2|min:0|max:1000000', 'consent' => 'accepted']);
            [$whole,$fraction] = array_pad(explode('.', (string) $request->input('deposit', 0), 2), 2, '');
            $deposit = (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
            $this->invoices->issue($marketId, $request->integer('vendor_id'), $identity, $request->integer('revision'), $deposit);

            return back()->with('status', 'The invoice is ready in the vendor’s private invitation.');
        }
        app(MarketApplications::class)->managed($marketId, $identity);
        $row = BoothInvoice::where('market_id', $marketId)->findOrFail($request->integer('invoice_id'));
        abort_unless($row->details['identity_id'] === $identity->id, 403);
        if ($action === 'retry') {
            $this->invoices->retry($row);
        } else {
            if ($action === 'cancel') {
                $request->validate(['cancel_invoice' => 'accepted']);
            }
            $this->invoices->sync($row, $action === 'cancel');
        }

        return back()->with('status', 'Square status checked.');
    }

    private function ticket(string $token): Operation
    {
        $ticket = Operation::where('kind', 'booth_binding')->where('status', 'pending')->where('created_at', '>', now()->subMinutes(15))
            ->latest('id')->limit(200)->get()->first(fn ($op) => hash_equals($op->payload['token_hash'], hash('sha256', $token)));
        abort_unless($ticket && $this->invoices->enabled(), 404);

        return $ticket;
    }

    public function connect(Request $request, string $token, PosStore $store)
    {
        $link = $this->ticket($token);
        $identity = \App\Models\Marketplace\Identity::where('active', true)->findOrFail($link->payload['identity_id']);
        abort_unless($request->user()->is_active && $request->user()->email_verified_at &&
            strcasecmp(trim($request->user()->email), trim($identity->email)) === 0, 403, 'Use your verified organizer email for Everbranch.');
        $market = app(MarketApplications::class)->managed($link->subject_id, $identity);
        $tenants = $request->user()->tenants()->wherePivot('membership_active', true)->wherePivotIn('role', ['owner', 'tenant_owner', 'admin'])->get();
        $locations = [];
        foreach ($tenants as $tenant) {
            $locations[$tenant->id] = $store->rows('connections', $tenant->id)->whereNotNull('verified_at')->where('active', true)
                ->where('environment', config('pos_live.square_environment'))->get(['id', 'merchant_id', 'provider_location_id']);
        }
        if (! $request->isMethod('post')) {
            return response()->view('marketplace.booth-connect', compact('tenants', 'market', 'locations', 'token'))->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
        }
        $data = $request->validate(['tenant_id' => 'required|integer', 'connection_id' => 'required|string', 'consent' => 'accepted']);
        $tenant = $this->access->assertWorkspaceManager($request->user(), (int) $data['tenant_id']);
        $location = ($locations[$tenant->id] ?? collect())->firstWhere('id', $data['connection_id']);
        abort_unless($location, 403);
        $square = app(SquareClient::class);
        $connection = $square->connection($tenant->id, $location->id);
        $square->verify($connection, false);
        $scopes = $square->post($connection, '/oauth2/token/status', [])['scopes'] ?? [];
        abort_if(array_diff(['CUSTOMERS_READ', 'CUSTOMERS_WRITE', 'INVOICES_READ', 'INVOICES_WRITE', 'ORDERS_READ', 'ORDERS_WRITE', 'PAYMENTS_READ'], $scopes), 409, 'Reconnect Square with booth invoice permissions first.');
        DB::transaction(function () use ($link, $market, $tenant, $connection, $request, $store) {
            $ticket = Operation::where('kind', 'booth_binding')->where('status', 'pending')->where('created_at', '>', now()->subMinutes(15))->lockForUpdate()->findOrFail($link->id);
            $identity = \App\Models\Marketplace\Identity::where('active', true)->findOrFail($ticket->payload['identity_id']);
            abort_unless(strcasecmp(trim($request->user()->email), trim($identity->email)) === 0, 403, 'Use your verified organizer email for Everbranch.');
            app(MarketApplications::class)->managed($market->id, $identity, true);
            abort_if($this->invoices->binding($market->id), 409);
            $ticket->update(['status' => 'active', 'actor_user_id' => $request->user()->id, 'payload' => [
                'tenant_id' => $tenant->id, 'identity_id' => $identity->id, 'connection_id' => $connection->id,
                'runtime' => $store->runtime(), 'merchant' => $connection->merchant_id, 'location' => $connection->provider_location_id,
            ]]);
        });

        return redirect()->away('https://'.config('marketplace.host').'/organizer/markets/'.$market->id.'/payments');
    }

    public function webhook(Request $request)
    {
        $key = config('marketplace.booth_signature_key');
        abort_unless($this->invoices->enabled() && filled($key), 404);
        $url = 'https://'.config('marketplace.host').'/webhooks/booth-invoices';
        abort_unless(hash_equals(base64_encode(hash_hmac('sha256', $url.$request->getContent(), $key, true)), (string) $request->header('x-square-hmacsha256-signature')), 403);
        $id = $request->input('data.object.invoice.id');
        if (is_string($id) && ($row = BoothInvoice::where('provider_invoice', $id)->first()) && $request->input('merchant_id') === $row->details['merchant']) {
            $this->invoices->sync($row);
        }

        return response()->noContent();
    }
}
