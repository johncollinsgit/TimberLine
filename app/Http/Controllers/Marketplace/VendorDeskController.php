<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerApplication;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\VendorAccount;
use App\Services\Marketplace\BoothCancellation;
use App\Services\Marketplace\BoothFeeSandbox;
use App\Services\Marketplace\BoothInvoices;
use App\Services\Marketplace\MarketApplications;
use App\Services\Marketplace\MarketNotices;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\VendorDesk;
use App\Services\Marketplace\VendorNotices;
use App\Services\Pos\PosException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VendorDeskController extends Controller
{
    private const PER_PAGE = 15;

    private const MONEY = 'regex:/^\d{1,6}(\.\d{1,2})?$/D';

    public function __construct(private MarketplaceAccess $access, private MarketApplications $applications, private VendorDesk $desk,
        private VendorNotices $notices) {}

    private function organizer(Request $request, int $marketId): Identity
    {
        $identity = $this->access->identity($request) ?? abort(403);
        $this->applications->managed($marketId, $identity);

        return $identity;
    }

    public function index(Request $request, int $marketId)
    {
        $identity = $this->access->identity($request) ?? abort(403);
        $market = $this->applications->managed($marketId, $identity);
        app(MarketNotices::class)->attach($market->newCollection([$market]));
        $request->validate(['filter' => 'nullable|in:all,unpaid,forms,hold,closed', 'q' => 'nullable|string|max:120']);
        $settings = $this->desk->settings($marketId);
        $call = $this->applications->settings($marketId);
        $reserved = $this->applications->reserved($marketId);
        $all = VendorAccount::where('market_id', $marketId)->orderBy('name')->orderBy('id')->get();
        $balances = Operation::where('kind', BoothCancellation::KIND)->whereIn('subject_id', $all->modelKeys())->get()->keyBy('subject_id');
        $active = $all->filter->active();
        $roster = $market->makers()->wherePivotIn('status', ['approved', 'invited'])->get();
        $offered = Maker::whereIn('id', MakerApplication::select('maker_id')->where('market_id', $marketId)->where('status', 'offered'))->get();
        $untracked = $roster->merge($offered)->where('status', 'approved')->whereNotIn('id', $all->pluck('maker_id')->filter())->sortBy('name');
        $editable = in_array($market->status, ['draft', 'published'], true) && $market->ends_at->isFuture();
        $emailEnabled = $this->notices->emailEnabled();
        $q = trim((string) $request->input('q'));
        $filter = $request->input('filter') ?? 'all';
        $matches = $all->filter(fn ($v) => ($q === '' || str_contains(mb_strtolower($v->name.' '.$v->booth), mb_strtolower($q))) && match ($filter) {
            'unpaid' => $v->active() && $v->balanceCents() > 0,
            'forms' => $v->active() && array_diff(array_keys($v->outstanding()), ['balance']),
            'hold' => $v->status === 'invited' && $v->accepted_at,
            'closed' => ! $v->active(),
            default => true,
        });
        $vendors = new \Illuminate\Pagination\LengthAwarePaginator(
            $matches->forPage($page = \Illuminate\Pagination\Paginator::resolveCurrentPage(), self::PER_PAGE)->values(), $matches->count(), self::PER_PAGE, $page,
            ['path' => $request->url(), 'query' => $request->only('q', 'filter'), 'fragment' => 'records']);
        $vendors->getCollection()->load('maker:id,slug,image_url,status');
        $deliveries = Operation::where('kind', VendorNotices::MAIL)->whereIn('id', $vendors->getCollection()->pluck('details.mail_id')->filter())->pluck('status', 'id');

        return view('marketplace.vendors.index', compact('market', 'identity', 'settings', 'call', 'reserved', 'active', 'untracked', 'balances',
            'editable', 'emailEnabled', 'q', 'filter', 'vendors', 'deliveries'));
    }

    private function fields(): array
    {
        return ['revision' => 'required|integer|min:0', 'fee' => ['nullable', self::MONEY], 'due_on' => 'nullable|date_format:Y-m-d',
            'booth' => 'nullable|string|max:100', 'channels' => 'nullable|array|list|max:2',
            'channels.*' => 'required|in:email,inbox|distinct'];
    }

    public function configure(Request $request, int $marketId)
    {
        $identity = $this->organizer($request, $marketId);
        $data = $request->validate([...$this->fields(),
            'confirmation' => 'required|in:payment,acceptance', 'hold_hours' => 'required|integer|min:1|max:720',
            'overdue' => 'required|in:manual,release,waitlist',
            'schedule' => 'nullable|array|list|max:3', 'schedule.*' => ['required', Rule::in(array_keys(VendorNotices::TIMES)), 'distinct'],
            'forms' => 'nullable|array|list|max:5', 'forms.*' => ['required', Rule::in(array_keys(VendorAccount::FORMS)), 'distinct'],
            'links' => 'nullable|array:'.implode(',', array_keys(VendorAccount::FORMS)),
            'links.*' => ['nullable', 'string', 'url:https', 'max:1000', function ($field, $value, $fail) {
                $host = (string) parse_url($value, PHP_URL_HOST);
                if (str_contains($value, '\\') || parse_url($value, PHP_URL_USER) !== null || parse_url($value, PHP_URL_PASS) !== null
                    || ! str_contains($host, '.') || ! preg_match('/\.[a-z]{2,}$/iD', $host) || str_ends_with(strtolower($host), '.local')) {
                    $fail('Use a public HTTPS form without login details.');
                }
            }],
        ]);
        $this->desk->configure($marketId, $identity, $data);

        return back()->with('status', 'Defaults saved for new offers. Form links and reminder schedules apply to this date.');
    }

    public function invite(Request $request, int $marketId)
    {
        $identity = $this->organizer($request, $marketId);
        $data = $request->validate([...$this->fields(),
            'maker_id' => 'nullable|integer|min:1', 'name' => 'required_without:maker_id|nullable|string|max:180',
            'contact_name' => 'nullable|string|max:120', 'contact_email' => 'required_without:maker_id|nullable|email:rfc|max:254',
        ]);
        $vendor = $this->desk->invite($marketId, $identity, $data);

        $before = VendorAccount::where('market_id', $marketId)->where(fn ($query) => $query->where('name', '<', $vendor->name)
            ->orWhere(fn ($q) => $q->where('name', $vendor->name)->where('id', '<', $vendor->id)))->count();
        $url = route('marketplace.public.organizer.vendors', ['marketId' => $marketId, 'page' => intdiv($before, self::PER_PAGE) + 1]);

        return redirect()->to($url.'#vendor-'.$vendor->id)
            ->with('status', empty($data['channels']) ? 'Vendor added. No notices sent.' : 'Vendor added and notice requested.');
    }

    public function update(Request $request, int $marketId, int $vendorId)
    {
        $identity = $this->organizer($request, $marketId);
        $data = $request->validate([...$this->fields(),
            'action' => 'required|in:save,payment,refund,offer,remind,extend,renew,rotate,release,waitlist',
            'confirmation' => 'sometimes|required|in:payment,acceptance', 'hold_hours' => 'sometimes|required|integer|min:1|max:720',
            'overdue' => 'sometimes|required|in:manual,release,waitlist',
            'amount' => ['required_if:action,payment,refund', 'nullable', self::MONEY],
            'method' => ['required_if:action,payment,refund', 'nullable', Rule::in(array_keys(VendorDesk::METHODS))],
            'forms' => 'nullable|array:'.implode(',', array_keys(VendorAccount::FORMS)),
            'forms.*' => ['required', Rule::in(array_keys(VendorAccount::STATES))],
            'items' => 'required_if:action,remind|array|list|max:6',
            'items.*' => ['required', Rule::in(['balance', ...array_keys(VendorAccount::FORMS)]), 'distinct'],
            'channels' => 'required_if:action,offer,remind|array|list|max:2',
        ]);
        $this->desk->update($marketId, $vendorId, $identity, $data);

        return back()->with('status', match ($data['action']) {
            'offer', 'remind' => 'Notice requested. Check the vendor record for delivery status.',
            'payment', 'refund' => 'Ledger updated. No money moved here.',
            'rotate' => 'Private link replaced. The previous link no longer works.',
            default => 'Vendor details saved.',
        });
    }

    public function show(Request $request, int $vendorId)
    {
        $identity = $this->access->identity($request);
        $vendor = VendorAccount::with('market')->findOrFail($vendorId);
        $key = is_string($request->query('key')) ? $request->query('key') : null;
        if ($vendor->market?->status === 'cancelled') {
            $this->desk->authorizeOwner($vendor, $identity, $key);
            $balance = Operation::where('kind', BoothCancellation::KIND)->where('subject_id', $vendor->id)->firstOrFail();

            return response()->view('marketplace.series.canceled-offer', compact('vendor', 'balance'))->header('Cache-Control', 'private, no-store')
                ->header('Referrer-Policy', 'no-referrer')->header('X-Robots-Tag', 'noindex, nofollow, noarchive');
        }
        $this->desk->authorizeVendor($vendor, $identity, $key);
        $market = $vendor->market;
        app(MarketNotices::class)->attach($market->newCollection([$market]));
        $links = $this->desk->settings($market->id)['links'];
        $paymentUrl = app(BoothInvoices::class)->paymentUrl($vendor);
        $booking = BoothFeeSandbox::enabled() ? app(BoothFeeSandbox::class)->offer($vendor, $identity, $key) : null;
        $application = $vendor->maker_id ? MakerApplication::find(MakerApplication::keyFor($market->id, $vendor->maker_id)) : null;

        $credits = $market->hasCancellationNotice || $paymentUrl ? collect() : app(BoothCancellation::class)->credits($vendor);

        return response()->view('marketplace.vendors.show', compact('vendor', 'market', 'links', 'paymentUrl', 'application', 'identity', 'booking', 'credits'))
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer')->header('X-Robots-Tag', 'noindex, nofollow, noarchive');
    }

    public function respond(Request $request, int $vendorId)
    {
        $vendor = VendorAccount::findOrFail($vendorId);
        $identity = $this->access->identity($request);
        $key = is_string($request->query('key')) ? $request->query('key') : null;
        $this->desk->authorizeVendor($vendor, $identity, $key);
        if ($request->input('action') === 'sandbox-pay') {
            abort_unless(BoothFeeSandbox::enabled(), 403);
            $data = $request->validate(['revision' => 'required|integer|min:1', 'fee_consent' => 'required|accepted',
                'offer' => 'required|string|size:64']);
            try {
                app(BoothFeeSandbox::class)->pay($vendor, $identity, $key, (int) $data['revision'], $data['offer']);
            } catch (PosException|ConnectionException) {
                return redirect()->to($vendor->privateUrl())->withErrors(['payment' => 'Square could not confirm this test. Check the original payment here before using another method.']);
            }

            return redirect()->to($vendor->privateUrl())->with('status', 'Sandbox payment verified. No real money moved.');
        }
        if ($request->input('action') === 'credit') {
            abort_unless($identity && $vendor->maker_id, 403);
            $data = $request->validate(['credit' => 'required|integer|min:1', 'revision' => 'required|integer|min:1', 'amount' => 'required|integer|min:1']);
            app(BoothCancellation::class)->apply($vendor, $identity, $data['credit'], $data['revision'], $data['amount']);

            return redirect()->to($vendor->privateUrl())->with('status', 'Booth credit applied.');
        }
        $data = $request->validate(['action' => 'required|in:accept,accept-policy,decline', 'revision' => 'required|integer|min:1', 'agreement' => 'accepted_if:action,accept,accept-policy']);
        $this->desk->respond($vendor, $identity, $key, $data);

        return $data['action'] === 'decline'
            ? redirect()->route('marketplace.public.markets.show', $vendor->market->slug)->with('status', 'Your space was released.')
            : redirect()->to($vendor->privateUrl())->with('status', 'Acceptance recorded. Check your booth status below.');
    }

    public function refunded(Request $request, int $marketId, int $vendorId)
    {
        $identity = $this->organizer($request, $marketId);
        $data = $request->validate(['revision' => 'required|integer|min:1', 'method' => ['required', Rule::in(array_keys(VendorDesk::METHODS))],
            'reference' => 'required|string|max:120', 'confirmed' => 'required|accepted']);
        $this->desk->recordBoothRefund($marketId, $vendorId, $identity, $data['revision'], $data['method'], $data['reference']);

        return back()->with('status', 'External refund recorded. No payment sent.');
    }
}
