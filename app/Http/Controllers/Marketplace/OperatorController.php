<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Checkout;
use App\Models\Marketplace\Connection;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\PickupLocation;
use App\Models\Marketplace\RateAgreement;
use App\Models\Marketplace\Setting;
use App\Models\Marketplace\Statement;
use App\Models\Marketplace\WebhookEvent;
use App\Services\Marketplace\MakerPlus;
use App\Services\Marketplace\MakerPlusOrganizerInvites;
use App\Services\Marketplace\MarketCloseout;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceAccounting;
use App\Services\Marketplace\MarketplaceCardWindow;
use App\Services\Marketplace\MarketplaceCashControl;
use App\Services\Marketplace\MarketplaceCatalog;
use App\Services\Marketplace\MarketplaceCheckout;
use App\Services\Marketplace\MarketplaceFulfillment;
use App\Services\Marketplace\MarketplaceOrders;
use App\Services\Marketplace\MarketplacePilotReview;
use App\Services\Marketplace\MarketplaceRates;
use App\Services\Marketplace\MarketplaceShopify;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class OperatorController extends Controller
{
    public function stripeSandbox(Request $request, \App\Services\Marketplace\MarketplaceStripeSandbox $sandbox)
    {
        $data = $request->validate(['uuid' => ['required', 'uuid']]);

        return redirect()->away($sandbox->start($request->user(), $data['uuid']));
    }

    public function index(Request $request, MarketplaceAccess $access, MarketplaceCheckout $checkout, MarketplaceRates $rates)
    {
        $tab = $request->query('tab', 'overview');
        abort_unless(in_array($tab, ['overview', 'makers', 'listings', 'orders', 'rates', 'payments', 'statements', 'activity', 'customers', 'discounts', 'markets', 'pickups', 'connections'], true), 404);
        $rates->global();
        $settings = $access->settings();
        $report = app(\App\Services\Marketplace\MarketplaceReporting::class)->overview($request);
        $merchantStore = $access->store();
        $merchantTenant = $merchantStore?->tenant;
        $accounting = $tab === 'payments' && $this->accountingEnabled($merchantTenant?->slug)
            ? app(MarketplaceAccounting::class)->report() : null;
        $reviewOrders = $accounting && ! $accounting['ok']
            ? collect($accounting['rows'])->where('review', true) : collect();
        $reviewDay = $reviewOrders->isNotEmpty()
            ? Order::find($reviewOrders->first()['order_id'], ['created_at'])?->created_at
                ?->timezone(config('marketplace.timezone', 'America/New_York'))->toDateString()
            : null;
        $context = $merchantTenant ? app(\App\Services\Tenancy\TenantBlueprintProfileService::class)->companyContext($merchantTenant) : [];
        // Read existing branding only. presentationFor() may initialize a profile;
        // opening this console must not initialize or change business branding.
        $brandName = $merchantTenant
            ? ($merchantTenant->brandProfile?->display_name ?: app(\App\Services\Tenancy\TenantBrandProfileService::class)->defaultAttributes($merchantTenant)['display_name'])
            : 'Dedicated merchant';

        $groups = app(\App\Services\Marketplace\MarketClaimSeries::class);
        $requests = $tab === 'markets' ? MarketOrganizer::whereIn('status', ['requested', 'approved'])->whereNotIn('id', $groups->children())
            ->with('identity:id,email', 'market:id,name,slug,starts_at,ends_at,address,timezone,status,superseded_by_market_id', 'market.source')->orderByRaw("case when status = 'requested' then 0 else 1 end")
            ->latest('id')->paginate(15, ['*'], 'organizers')->withQueryString()->fragment('organizer-access') : null;
        // Only load the lightweight date list for a page with an unlisted request.
        $needsDates = $requests?->getCollection()->contains(fn ($claim) => $claim->status === 'requested' && ! $claim->market_id)
            && $access->canConfirmOrganizer($request->user());
        $makerReview = $tab === 'makers' && $request->boolean('review');
        $pendingMakers = Maker::where('status', 'pending');
        $makers = $makerReview
            ? (clone $pendingMakers)->oldest('id')->paginate(20, ['*'], 'maker_page')->withQueryString()
            : Maker::query()->where('status', '!=', 'unclaimed')->latest('id')->limit(100)->get();
        if ($makerReview && $makers->currentPage() > $makers->lastPage()) {
            return redirect($makers->url($makers->lastPage()));
        }

        return response()->view('marketplace.operator', [
            ...$report,
            'unresolved' => $tab === 'orders' ? $this->unresolvedCards($request) : null,
            'plusRequests' => $tab === 'makers' ? app(MakerPlus::class)->invitations()
                ->orderBy('requested_at')->orderBy('shop.id')->paginate(15, ['*'], 'plus_requests')
                ->withQueryString()->fragment('plus-requests') : null,
            'plusOrganizerRequests' => $tab === 'makers' ? app(MakerPlusOrganizerInvites::class)->requests()
                ->paginate(15, ['*'], 'plus_organizers')->withQueryString()->fragment('plus-organizers') : null,
            'organizerRequests' => $requests,
            'claimScopes' => $requests ? $groups->summaries($requests->getCollection()) : collect(),
            'claimDates' => $needsDates ? Market::whereIn('status', ['draft', 'published'])->whereNull('superseded_by_market_id')
                ->where('ends_at', '>=', now())->orderBy('starts_at')->orderBy('name')
                ->get(['id', 'name', 'address', 'starts_at', 'ends_at', 'timezone', 'status']) : collect(),
            'markets' => \App\Models\Marketplace\Market::with('makers', 'pickupLocation')->latest('starts_at')->limit(100)->get(),
            'tab' => $tab, 'settings' => $settings, 'connection' => Connection::query()->find($settings->connection_id), 'blockers' => $checkout->blockers(),
            'merchantStore' => $merchantStore, 'consoleBusinessName' => $brandName,
            'accounting' => $accounting,
            'reviewOrders' => $reviewOrders,
            'reviewDay' => $reviewDay,
            'cashControl' => $accounting ? app(MarketplaceCashControl::class)->status($accounting) : null,
            'stripeSandbox' => $tab === 'payments' ? app(\App\Services\Marketplace\MarketplaceStripeSandbox::class) : null,
            'consoleBusinessHint' => filled($context['confirmed_at'] ?? null) ? ($context['specialty'] ?? null) : null,
            'walletConnection' => app(\App\Services\Marketplace\MarketplaceWallet::class)->connection(),
            'makers' => $makers, 'makerReview' => $makerReview,
            'pendingMakerCount' => $makerReview ? $makers->total() : (in_array($tab, ['overview', 'makers'], true) ? $pendingMakers->count() : 0),
            'listings' => Listing::query()->where('status', '!=', 'draft')->with('maker', 'levels')->latest('id')->limit(100)->get(),
            'orders' => $tab === 'orders' ? ($request->boolean('include_test') ? Order::with('lines.maker')->whereBetween('created_at', [$report['from']->utc(), $report['to']->utc()])->when($request->filled('maker'), fn ($q) => $q->whereHas('lines', fn ($line) => $line->where('maker_id', $request->integer('maker'))))->when($request->filled('customer'), fn ($q) => $q->where('email_hash', hash('sha256', strtolower(trim($request->query('customer'))))))->latest('id')->limit(2000)->get() : $report['salesOrders']) : Order::query()->with('lines.maker')->latest('id')->limit(50)->get(), 'statements' => Statement::query()->with('maker', 'entries')->latest('id')->limit(50)->get(),
            'rates' => RateAgreement::query()->latest('id')->limit(100)->get(), 'locations' => PickupLocation::query()->get(),
            'events' => WebhookEvent::query()->select('id', 'topic', 'status', 'failure_code', 'created_at')->latest('id')->limit(30)->get(),
            'operations' => Operation::query()->select('id', 'uuid', 'kind', 'subject_id', 'status', 'created_at')->latest('id')->limit(30)->get(),
            'nativeEvents' => \App\Models\Marketplace\PaymentEvent::select('id', 'provider', 'status', 'failure_code', 'created_at')->latest('id')->limit(30)->get(),
            'attempts' => \App\Models\Marketplace\Checkout::select('id', 'uuid', 'provider', 'status', 'failure_code', 'created_at')->latest('id')->limit(50)->get(),
            'audits' => Audit::where('action', '!=', \App\Services\Marketplace\SignupAttribution::ACTION)->latest('id')->limit(30)->get(),
        ], 200, ['Cache-Control' => 'private, no-store']);
    }

    /** Only operators see these references. An elapsed deadline cannot establish payment or release stock. */
    private function unresolvedCards(Request $request): LengthAwarePaginator
    {
        $page = LengthAwarePaginator::resolveCurrentPage('review_page');
        $size = 25;
        $rows = [];
        $count = 0;
        $now = now();
        $open = Checkout::where('provider', 'stripe')->whereNull('paid_at')->doesntHave('order')
            ->where(fn ($q) => $q->where(fn ($missing) => $missing->whereNull('provider_session_ref')
                ->where('failure_code', 'stripe_session_review')->where('status', 'unknown'))
                ->orWhere(fn ($event) => $event->where('group_key', 'like', 'pickup:%')->where('expires_at', '<=', $now)
                    ->whereIn('status', ['creating', 'sending', 'ready', 'unknown', ...MarketplaceCardWindow::OPEN])))
            ->oldest('created_at')->oldest('id')
            ->select(['uuid', 'created_at', 'snapshot', 'status', 'failure_code', 'provider_session_ref', 'group_key', 'expires_at']);
        // Snapshot terms are encrypted. Filter before paging so an unrelated pickup can't hide a later expired attempt.
        foreach ($open->cursor() as $attempt) {
            $snapshot = $attempt->snapshot;
            $deadline = collect($snapshot['lines'] ?? [])->pluck('pickup_terms.cutoff_at')->filter()
                ->map(fn ($at) => Carbon::parse($at))->min();
            $overdue = $deadline && $deadline->lte($now) && $attempt->expires_at->lte($now)
                && str_starts_with($attempt->group_key, 'pickup:');
            if (! $overdue && ! ($attempt->status === 'unknown' && $attempt->failure_code === 'stripe_session_review'
                && ! $attempt->provider_session_ref)) {
                continue;
            }
            if (intdiv($count++, $size) === $page - 1) {
                $rows[] = ['uuid' => $attempt->uuid, 'live' => $snapshot['merchant']['livemode'] ?? false,
                    'time' => ($overdue ? $deadline : $attempt->created_at)->timezone(config('marketplace.timezone', 'America/New_York')),
                    'overdue' => $overdue];
            }
        }

        return (new LengthAwarePaginator($rows, $count, $size, $page, ['path' => $request->url(), 'pageName' => 'review_page']))
            ->withQueryString()->fragment('payment-review');
    }

    private function accountingEnabled(?string $slug): bool
    {
        return $slug === 'markets-and-makers' && config('marketplace.checkout_provider') === 'everbranch';
    }

    public function accountingCsv(MarketplaceAccess $access): StreamedResponse
    {
        abort_unless($this->accountingEnabled($access->store()?->tenant?->slug), 404);
        $report = app(MarketplaceAccounting::class)->report();
        abort_unless($report['ok'], 409, 'Resolve order discrepancies before exporting.');
        $mode = $report['live'] ? 'live' : 'sandbox';

        return response()->streamDownload(function () use ($report, $mode): void {
            // Allowlist only financial fields. Shipping is informational and can be part of maker earnings.
            $columns = ['captured', 'refunded', 'net', 'maker', 'pending', 'eligible', 'transferred',
                'deposited', 'reversed', 'tax', 'shipping', 'postage', 'organizer', 'platform', 'protected', 'receivable', 'processing_cost'];
            $file = fopen('php://output', 'w');
            fputcsv($file, ['mode', 'order_id', 'order_number', 'paid_at', ...array_map(fn ($key) => $key.'_usd', $columns)], ',', '"', '');
            foreach ($report['rows'] as $row) {
                $amounts = array_map(fn ($key) => $row[$key.'_cents'] === null ? '' : MarketCloseout::decimal($row[$key.'_cents']), $columns);
                fputcsv($file, [$mode, (int) $row['order_id'], $this->csvText($row['number']), $this->csvText($row['paid_at']), ...$amounts], ',', '"', '');
            }
            fclose($file);
        }, 'markets-and-makers-'.$mode.'-orders-'.now()->format('Y-m-d').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store',
        ]);
    }

    private function csvText(?string $text): string
    {
        $value = trim((string) preg_replace('/[\x00-\x1f\x7f]/', ' ', (string) $text));

        return $value === '' || preg_match('/^[A-Za-z0-9#]/', $value) ? $value : "'".$value;
    }

    public function makerDetail(Request $request, int $id)
    {
        $maker = Maker::with('memberships.identity')->findOrFail($id);
        $returnFilters = $request->only(['q', 'status', 'from', 'to', 'maker', 'customer', 'include_test', 'detail', 'review', 'maker_page']);
        $request->query->set('maker', $id);

        return view('marketplace.operator-maker', ['returnFilters' => $returnFilters, ...app(\App\Services\Marketplace\MarketplaceReporting::class)->overview($request), 'maker' => $maker, 'listings' => $maker->listings()->where('status', '!=', 'draft')->with('levels')->get(), 'statements' => Statement::where('maker_id', $id)->latest('id')->get(), 'links' => \App\Models\Marketplace\StoreLink::where('maker_id', $id)->where('status', 'shared')->get(), 'markets' => \App\Models\Marketplace\Market::whereHas('makers', fn ($q) => $q->where('marketplace_makers.id', $id))->with(['makers' => fn ($q) => $q->where('marketplace_makers.id', $id)])->orderBy('starts_at')->get()]);
    }

    public function settings(Request $request, MarketplaceAccess $access)
    {
        $data = $request->validate(['shipping_policy' => 'nullable|string|max:20000', 'return_policy' => 'nullable|string|max:20000', 'privacy_policy' => 'nullable|string|max:20000', 'support_email' => 'nullable|email:rfc|max:254', 'promotion_subsidy_limit' => ['required', 'regex:/^[0-9]{1,5}(\.[0-9]{1,2})?$/']]);

        return DB::transaction(function () use ($request, $data, $access) {
            $settings = Setting::lockForUpdate()->findOrFail($access->settings()->id);
            $readiness = MarketplacePilotReview::save($request, $settings->readiness ?? []);
            foreach (['merchant_setup', 'tax', 'policies'] as $key) {
                $readiness[$key] = $request->boolean($key);
            }
            $readiness['promotion_subsidy_limit_cents'] = MarketplaceShopify::cents($data['promotion_subsidy_limit']);
            if (config('marketplace.checkout_provider') === 'everbranch') {
                $native = $request->validate(['shipping_per_maker' => [app(\App\Services\Marketplace\MarketplaceFedEx::class)->required() ? 'exclude' : 'required', 'regex:/^[0-9]{1,5}(\.[0-9]{1,2})?$/'], 'promotion_percent' => ['required', 'numeric', 'min:0', 'max:100']]);
                if (isset($native['shipping_per_maker'])) {
                    $readiness['shipping_per_maker_cents'] = MarketplaceShopify::cents($native['shipping_per_maker']);
                }
                $readiness['promotion_bps'] = MarketplaceShopify::cents((string) $native['promotion_percent']);
                if ($request->has('maker_sale_percent')) {
                    abort_unless(config('marketplace.maker_sale_terms'), 403);
                    $sale = $request->validate(['maker_sale_percent' => 'required|integer|min:0|max:10']);
                    $readiness['maker_sale_bps'] = (int) $sale['maker_sale_percent'] * 100;
                }
                if ($readiness['promotion_bps'] && ! empty($readiness['maker_sale_bps'])) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'maker_sale_percent' => 'Choose a maker sale or a marketplace-funded discount. Only one may run at a time.',
                    ]);
                }
                $readiness['free_shipping_promotion'] = $request->boolean('free_shipping_promotion');
                if ($readiness['free_shipping_promotion']) {
                    $request->validate(['free_shipping_credit' => ['required', 'regex:/^[0-9]{1,5}(\.[0-9]{1,2})?$/'], 'free_shipping_approved' => 'required|accepted']);
                    $readiness['free_shipping_credit_per_maker_cents'] = MarketplaceShopify::cents($request->input('free_shipping_credit'));
                    abort_unless($readiness['free_shipping_credit_per_maker_cents'] > 0, 422, 'Define a positive maker shipping credit.');
                    $readiness['free_shipping_approved_by'] = $request->user()->id;
                }
            }
            $readiness['methods'] = [];
            foreach (['shop_pay', 'apple_pay', 'google_pay', 'paypal', 'cards'] as $method) {
                $readiness['methods'][$method] = $request->boolean('methods.'.$method);
            }
            unset($data['promotion_subsidy_limit']);
            $settings->forceFill([...$data, 'readiness' => $readiness])->save();
            Audit::query()->create(['actor_user_id' => $request->user()->id, 'action' => 'settings.updated', 'subject_id' => 1, 'details' => ['checkout_enabled' => $settings->checkout_enabled, 'readiness' => $readiness]]);

            return back()->with('status', 'Settings saved. Review launch readiness to open checkout.');
        });
    }

    public function connection(Request $request, MarketplaceShopify $shopify)
    {
        $data = $request->validate(['shop_domain' => ['required', 'regex:/^[a-z0-9][a-z0-9-]*\.myshopify\.com$/'], 'shop_gid' => ['required', 'regex:#^gid://shopify/Shop/[0-9]+$#'], 'publication_gid' => ['required', 'regex:#^gid://shopify/Publication/[0-9]+$#'], 'admin_token' => 'required|string|max:1000', 'storefront_token' => 'required|string|max:1000', 'webhook_secret' => 'required|string|max:1000']);
        $connection = Connection::query()->create(['uuid' => (string) Str::uuid(), 'shop_domain' => $data['shop_domain'], 'shop_gid' => $data['shop_gid'], 'publication_gid' => $data['publication_gid'], 'credentials' => array_intersect_key($data, array_flip(['admin_token', 'storefront_token', 'webhook_secret'])), 'test_mode' => $request->boolean('test_mode'), 'created_by' => $request->user()->id]);
        $shopify->verify($connection);

        return back()->with('status', 'Dedicated store verified. Checkout remains disabled until launch checks pass.');
    }

    public function maker(Request $request, int $id)
    {
        $status = $request->validate(['status' => 'required|in:approved,pending,suspended'])['status'];
        $maker = DB::transaction(function () use ($id, $request, $status) {
            $maker = Maker::lockForUpdate()->findOrFail($id);
            abort_unless($maker->memberships()->where('active', true)->where('role', 'owner')->exists(), 422);
            $details = $maker->private_details ?? [];
            if ($status === 'approved' && $maker->status !== 'approved' && empty($details['studio_revoked'])) {
                DB::table('marketplace_video_invitations')->insertOrIgnore(['maker_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
                unset($details['video_access_requested']);
                Audit::create(['actor_user_id' => $request->user()->id, 'action' => 'video.pilot_invited', 'subject_id' => $id]);
            }
            if ($status !== 'approved') {
                unset($details['video_trust'],$details['studio_grant']['publish']);
            }
            $maker->forceFill(['status' => $status, 'private_details' => $details, 'approved_by' => $request->user()->id, 'approved_at' => $status === 'approved' ? now() : null])->save();

            if ($status === 'approved' && $maker->wasChanged('status')) {
                app(\App\Services\Marketplace\DirectoryConnections::class)->announce($maker->id, $maker->id);
                app(\App\Services\Marketplace\MarketplaceNotifications::class)->makerPageApproved($maker);
            }

            return $maker;
        });
        if ($status !== 'approved') {
            foreach ($maker->listings()->whereNotNull('published_revision')->get() as $listing) {
                app(MarketplaceShopify::class)->pause($listing);
            }
        }
        Audit::query()->create(['actor_user_id' => $request->user()->id, 'action' => 'maker.'.$status, 'subject_id' => $id]);

        return back()->with('status', $status === 'approved' ? 'Maker page published.' : 'Maker status updated.');
    }

    public function listing(Request $request, int $id, MarketplaceCatalog $catalog, MarketplaceShopify $shopify)
    {
        $data = $request->validate(['action' => 'required|in:approve,publish,pause,location,sync_inventory', 'uuid' => 'nullable|uuid', 'location_gid' => ['nullable', 'regex:#^gid://shopify/Location/[0-9]+$#']]);
        $listing = Listing::query()->where('status', '!=', 'draft')->findOrFail($id);
        $native = config('marketplace.checkout_provider') === 'everbranch';
        if ($data['action'] === 'approve' || ($native && $data['action'] === 'publish')) {
            try {
                $catalog->approve($listing, $request->user());
            } catch (ValidationException|HttpExceptionInterface $exception) {
                if ($request->expectsJson() || ($exception instanceof HttpExceptionInterface && $exception->getStatusCode() !== 422)) {
                    throw $exception;
                }

                return redirect()->route('marketplace.operator.index', ['tab' => 'listings', 'detail' => 'product-'.$listing->id])
                    ->with('listing_review_id', $listing->id)
                    ->withErrors(['approval' => $exception->getMessage()], 'listingReview');
            }
            if ($native) {
                $listing->forceFill(['published_revision' => $listing->revision, 'synced_at' => now()])->save();
            }

            return back()->with('status', 'Listing updated.');
        }
        if ($native) {
            if ($data['action'] === 'pause') {
                $listing->forceFill(['status' => 'paused', 'published_revision' => null])->save();
            }
            if ($data['action'] === 'location') {
                abort_if(app(\App\Services\Marketplace\MarketplaceFedEx::class)->required(), 422);
                $fee = $request->validate(['shipping_fee' => ['nullable', 'regex:/^[0-9]{1,5}(\.[0-9]{1,2})?$/']])['shipping_fee'] ?? null;
                $listing->forceFill(['shipping_fee_cents' => $fee !== null ? MarketplaceShopify::cents($fee) : null])->save();
                Audit::create(['actor_user_id' => $request->user()->id, 'action' => 'listing.shipping_rate_updated', 'subject_id' => $listing->id, 'details' => ['shipping_fee_cents' => $listing->shipping_fee_cents]]);
            }

            return back()->with('status', 'Listing updated.');
        }
        switch ($data['action']) {
            case 'publish': $shopify->publish($listing, $data['uuid'] ?? (string) Str::uuid(), $request->user()->id);
                break;
            case 'pause': $listing->forceFill(['status' => 'paused'])->save();
                $shopify->pause($listing);
                break;
            case 'sync_inventory': $shopify->syncInventory($listing);
                break;
            case 'location':
                $location = $this->locationIdentity($data['location_gid'] ?? '', $shopify);
                abort_if($listing->shipping_location_gid && $listing->shipping_location_gid !== $location && $listing->stock_quantity > 0, 422, 'Withdraw existing stock before changing shipping origins.');
                $listing->forceFill(['shipping_location_gid' => $location, 'published_revision' => null])->save();
                break;
        }

        return back()->with('status', 'Listing updated.');
    }

    public function pickup(Request $request, MarketplaceShopify $shopify)
    {
        if (config('marketplace.checkout_provider') === 'everbranch') {
            $data = $request->validate(['name' => 'required|string|max:160', 'address' => 'required|string|max:3000', 'instructions' => 'required|string|max:3000']);
            $tax = $request->validate(PickupLocation::taxAddressRules($request->boolean('active')));
            $location = PickupLocation::create([...$data, ...$tax, 'shopify_location_gid' => 'eb:'.Str::uuid(), 'active' => $request->boolean('active')]);
            $location->forceFill(['shopify_location_gid' => 'eb:pickup:'.$location->id])->save();

            return back()->with('status', 'Pickup location created.');
        }
        $data = $request->validate(['name' => 'required|string|max:160', 'address' => 'required|string|max:3000', 'instructions' => 'required|string|max:3000', 'shopify_location_gid' => 'required|string|max:100']);
        $data['shopify_location_gid'] = $this->locationIdentity($data['shopify_location_gid'], $shopify);
        PickupLocation::query()->create([...$data, 'active' => $request->boolean('active')]);

        return back()->with('status', 'Pickup location created. Confirm its pickup and inventory settings in Shopify.');
    }

    public function rate(Request $request, MarketplaceRates $rates)
    {
        $data = $request->validate(['scope_key' => 'required|string|max:80', 'kind' => 'required|in:percentage,fixed', 'value' => ['required', 'regex:/^[0-9]{1,7}(\.[0-9]{1,2})?$/'], 'terms' => 'required|string|max:5000']);
        $rates->revise($data['scope_key'], $data['kind'], MarketplaceShopify::cents($data['value']), $data['terms'], $request->user()->id);

        return back()->with('status', 'New rate terms saved. Makers must accept them before new sales.');
    }

    public function order(Request $request, int $id, MarketplaceOrders $orders)
    {
        $order = Order::query()->with('checkout')->findOrFail($id);
        $action = $request->validate(['action' => 'required|in:reconcile,shipping,shipping_refund,review,cost,pickup_update'])['action'];
        if ($action === 'reconcile') {
            if ($order->provider === 'paypal') {
                app(\App\Services\Marketplace\MarketplacePayPal::class)->reconcile($order->checkout);
            } elseif ($order->provider === 'stripe') {
                app(\App\Services\Marketplace\MarketplaceNativeCheckout::class)->reconcile($order->checkout);
            } else {
                $orders->reconcile(Connection::query()->findOrFail($order->connection_id), $order->provider_order_gid);
            }
        }
        if ($action === 'shipping') {
            $data = $request->validate(['credits' => 'required|array', 'credits.*' => ['required', 'regex:/^[0-9]{1,5}(\.[0-9]{1,2})?$/'], 'subsidy_amount' => ['required', 'regex:/^[0-9]{1,5}(\.[0-9]{1,2})?$/']]);
            $subsidy = MarketplaceShopify::cents($data['subsidy_amount']);
            if ($subsidy > 0) {
                abort_unless($request->boolean('subsidy_approved'), 422, 'Approve the marketplace-funded shipping amount.');
            }
            $orders->allocateShipping($order, array_map([MarketplaceShopify::class, 'cents'], $data['credits']), $subsidy, $request->user()->id);
        }
        if ($action === 'review') {
            abort_if($orders->providerWorkPending($order), 409, 'Reconcile outstanding original-provider operations before resolving this review.');
            abort_if(! empty($order->fulfillment_details['unallocated_refunds']), 409, 'Reconcile external refunds with their original line and supplier obligations before releasing this order.');
            abort_if($order->provider === 'paypal' && in_array($order->review_reason, ['PayPal tax posting needs reconciliation.', 'PayPal refund needs reconciliation.'], true), 409, 'Complete PayPal reconciliation before resolving this review.');
            abort_if($order->provider === 'shop_pay' && $order->review_reason === 'Wallet tax posting needs reconciliation.', 409, 'Complete the Wallet tax reconciliation first.');
            $reason = $request->validate(['reason' => 'required|string|min:12|max:3000'])['reason'];
            abort_unless($order->lines()->count() === count($order->checkout->snapshot['lines']), 422, 'Resolve the provider item mismatch through the original payment first.');
            $order->forceFill(['review_required' => false, 'review_reason' => null])->save();
            Audit::query()->create(['actor_user_id' => $request->user()->id, 'action' => 'order.review_resolved', 'subject_id' => $order->id, 'details' => ['reason' => $reason]]);
            $orders->releaseEarnings($order);
        }
        if ($action === 'pickup_update') {
            abort_unless($order->group_key !== 'shipping', 422);
            $pickup = $request->validate(['pickup_name' => 'required|string|max:160', 'pickup_address' => 'required|string|max:3000', 'pickup_instructions' => 'required|string|max:3000']);
            $order->forceFill(['fulfillment_details' => [...($order->fulfillment_details ?? []), 'pickup' => ['name' => $pickup['pickup_name'], 'address' => $pickup['pickup_address'], 'instructions' => $pickup['pickup_instructions']]]])->save();
            Audit::create(['actor_user_id' => $request->user()->id, 'action' => 'order.pickup_updated', 'subject_id' => $order->id, 'details' => ['review_required' => $order->review_required]]);
        }
        if ($action === 'cost') {
            $value = MarketplaceShopify::cents($request->validate(['processing_cost' => ['required', 'regex:/^[0-9]{1,5}(\.[0-9]{1,2})?$/']])['processing_cost']);
            $order->forceFill(['processing_cost_cents' => $value])->save();
            Audit::query()->create(['actor_user_id' => $request->user()->id, 'action' => 'order.processing_cost_reconciled', 'subject_id' => $id, 'details' => ['cost_cents' => $value]]);
        }
        if ($action === 'shipping_refund') {
            $data = $request->validate(['refund_gid' => 'required|string|max:100', 'credits' => 'required|array', 'credits.*' => ['required', 'regex:/^[0-9]{1,5}(\.[0-9]{1,2})?$/'], 'platform_cost' => ['required', 'regex:/^[0-9]{1,5}(\.[0-9]{1,2})?$/']]);
            $orders->allocateShippingRefund($order, $data['refund_gid'], array_map([MarketplaceShopify::class, 'cents'], $data['credits']), MarketplaceShopify::cents($data['platform_cost']), $request->user()->id);
        }

        return back()->with('status', 'Order updated.');
    }

    public function previewRefund(Request $request, int $id, MarketplaceFulfillment $fulfillment)
    {
        $data = $request->validate(['quantity' => 'required|integer|min:0|max:99', 'shipping_amount' => ['required', 'regex:/^[0-9]{1,5}(\.[0-9]{1,2})?$/']]);
        $line = OrderLine::query()->with('order')->findOrFail($id);
        $case = $this->returnCase($request, $line, (int) $data['quantity']);
        $preview = $fulfillment->refundPreview($line, $data['quantity'], MarketplaceShopify::cents($data['shipping_amount']));

        return view('marketplace.refund-confirm', ['line' => $line, 'preview' => $preview, 'returnCase' => $case]);
    }

    public function refund(Request $request, int $id, MarketplaceFulfillment $fulfillment)
    {
        $data = $request->validate([
            'quantity' => 'required|integer|min:0|max:99', 'shipping_cents' => 'required|integer|min:0',
            'remaining_shipping_cents' => 'required_if:quantity,0|integer|min:1',
            'expected_cents' => 'required|integer|min:1', 'uuid' => 'required|uuid', 'confirm' => 'required|accepted',
        ]);
        $line = OrderLine::query()->findOrFail($id);
        $case = $this->returnCase($request, $line, (int) $data['quantity']);
        $fulfillment->refund($line, $data['quantity'], $data['shipping_cents'], $data['expected_cents'], $case?->refundKey() ?? $data['uuid'], $request->user()->id, $data['remaining_shipping_cents'] ?? null);

        $notice = (int) $data['quantity'] === 0
            ? 'Shipping refund submitted. After confirmation, allocate the shipping credit on this order.'
            : 'Refund sent to the original provider. Supplier adjustments follow verified refund completion.';

        return redirect('/marketplace/operations?tab=orders')->with('status', $notice);
    }

    private function returnCase(Request $request, OrderLine $line, int $quantity): ?\App\Models\Marketplace\MakerReturn
    {
        if (! $request->has('return_id')) {
            return null;
        }
        abort_unless($quantity > 0, 422, 'A shipping refund cannot close a merchandise return.');
        $id = $request->validate(['return_id' => 'required|integer|min:1'])['return_id'];
        $case = $line->returns()->where('status', 'received')->findOrFail($id);
        abort_unless($case->quantity === $quantity, 409, 'The quantity must match the items received by the maker.');

        return $case;
    }

    public function statement(Request $request, MarketplaceOrders $orders)
    {
        $data = $request->validate([
            'action' => 'required|in:create,approve,paid,transfer,lookup,release',
            'destination' => 'required_if:action,transfer,lookup|string',
            'confirm_transfer' => 'required_if:action,transfer|accepted_if:action,transfer',
            'maker_id' => 'nullable|integer',
            'statement_id' => 'required_if:action,approve,paid,transfer,lookup,release|integer',
            'bank_reference' => 'required_if:action,paid|string|max:160',
            'expected_cents' => 'required_if:action,approve,paid,transfer,lookup,release|integer|min:1',
        ]);
        if ($data['action'] === 'create') {
            $orders->statement(Maker::query()->findOrFail($data['maker_id'] ?? 0)->id, $request->user()->id);
        } else {
            $statement = Statement::query()->findOrFail($data['statement_id'] ?? 0);
            if ($data['action'] === 'approve') {
                $orders->approveStatement($statement, $request->user()->id, $data['expected_cents']);
            } elseif ($data['action'] === 'release') {
                app(\App\Services\Marketplace\MarketplaceSupplierTransfers::class)->releaseRejected($statement, $request->user(), $data['expected_cents']);

                return back()->with('status', 'Returned to unpaid earnings. No transfer was sent.');
            } elseif (in_array($data['action'], ['transfer', 'lookup'], true)) {
                abort_unless(app(\App\Services\Marketplace\MarketplaceAccess::class)->canConfirmOrganizer($request->user()), 403);
                app(\App\Services\Marketplace\MarketplaceSupplierTransfers::class)->send($statement, $request->user()->id, $data['expected_cents'], $data['destination'], $data['action'] === 'lookup');
            } else {
                $orders->recordPayment($statement, $request->user()->id, $data['bank_reference'] ?? '', $data['expected_cents'] ?? 0);
            }
        }

        return back()->with('status', 'Supplier statement updated.');
    }

    public function retryEvent(int $id, ShopifyWebhookController $webhooks)
    {
        $webhooks->process(WebhookEvent::query()->findOrFail($id));

        return back()->with('status', 'Stored webhook reconciliation attempted. No payment request was replayed.');
    }

    private function locationIdentity(string $gid, MarketplaceShopify $shopify): string
    {
        abort_unless(preg_match('#^gid://shopify/Location/[0-9]+$#', $gid), 422);
        $data = $shopify->graph($shopify->current(), 'query MarketplaceLocation($id: ID!) { location(id: $id) { id isActive } }', ['id' => $gid]);
        abort_unless(($data['location']['id'] ?? '') === $gid && ! empty($data['location']['isActive']), 422, 'Choose an active location in the dedicated Shopify store.');

        return $gid;
    }
}
