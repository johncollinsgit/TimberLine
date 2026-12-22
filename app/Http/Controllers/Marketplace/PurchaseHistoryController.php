<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\PurchaseHistory;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PurchaseHistoryController extends Controller
{
    public function __construct(private MarketplaceAccess $access, private PurchaseHistory $purchases) {}

    private function customer(Request $request): Identity
    {
        $identity = $this->access->identity($request);
        abort_unless($identity, 403);

        return $identity;
    }

    public function index(Request $request)
    {
        $customer = $this->access->identity($request);
        if (! $customer) {
            abort_if($request->expectsJson(), 403);

            return response()->view('marketplace.purchases', ['customer' => null], 403)
                ->header('Cache-Control', 'private, no-store');
        }
        $request->validate(['find' => 'nullable|string|max:80', 'maker' => 'nullable|integer|min:1']);
        $find = trim((string) $request->string('find'));
        $available = Maker::where('status', 'approved')->whereNotIn('id', $customer->memberships()->where('active', true)->select('maker_id'));
        $shop = $request->filled('maker') ? (clone $available)->findOrFail($request->integer('maker')) : null;
        $matches = $find !== '' ? $available->where('name', 'like', '%'.$find.'%')->orderBy('name')->limit(20)->get() : collect();

        return response()->view('marketplace.purchases', [...($find !== '' || $shop ? [] : $this->purchases->history($customer)), ...compact('find', 'matches', 'shop', 'customer'),
            'sources' => PurchaseHistory::SOURCES])->header('Cache-Control', 'private, no-store');
    }

    public function claim(Request $request)
    {
        $customer = $this->customer($request);
        $data = $request->validate([
            'maker' => 'required|integer|min:1', 'source' => ['required', 'string', Rule::in(array_keys(PurchaseHistory::SOURCES))],
            'reference' => ['required', 'string', 'max:80', 'regex:/^#?[a-zA-Z0-9][a-zA-Z0-9._-]{1,78}$/D'],
            'product' => ['required', 'string', 'max:120', 'not_regex:~(?:https?://|www\.|@|[\r\n])~i'],
            'purchased' => 'required|date_format:Y-m-d|before_or_equal:today', 'consent' => 'required|accepted',
        ]);
        $this->purchases->claim($customer, Maker::where('status', 'approved')->findOrFail($data['maker']), $data);

        return redirect()->route('marketplace.public.purchases')->with('status', 'Receipt sent for confirmation.');
    }

    public function forget(Request $request, string $uuid)
    {
        $this->purchases->forget($this->customer($request), $uuid);

        return redirect()->route('marketplace.public.purchases')->with('status', 'Receipt removed from your history.');
    }

    private function seller(Request $request, int $id): Maker
    {
        $this->customer($request);
        $maker = $this->access->maker($request, $id);
        abort_unless($maker->status === 'approved', 403);

        return $maker;
    }

    public function requests(Request $request, int $id)
    {
        $maker = $this->seller($request, $id);
        $requests = $this->purchases->requests($maker)->oldest('id')->paginate(20);
        $customers = Identity::whereIn('id', $requests->pluck('subject_id'))->where('active', true)->pluck('email', 'id');

        return response()->view('marketplace.purchase-requests', compact('maker', 'requests', 'customers') + ['sources' => PurchaseHistory::SOURCES])
            ->header('Cache-Control', 'private, no-store');
    }

    public function review(Request $request, int $id, string $uuid)
    {
        $maker = $this->seller($request, $id);
        $data = $request->validate(['decision' => 'required|in:confirm,decline', 'checked' => 'required_if:decision,confirm|accepted_if:decision,confirm']);
        $this->purchases->review($maker, $uuid, $data['decision'] === 'confirm');

        return redirect()->route('marketplace.public.purchases.requests', $id)->with('status', 'Receipt reviewed.');
    }
}
