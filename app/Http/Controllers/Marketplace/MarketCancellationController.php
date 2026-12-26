<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Services\Marketplace\MarketAudience;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketSeries;
use App\Services\Marketplace\PickupDisruptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The organizer's weather tools have no path to this action. Only this date can be cancelled. */
final class MarketCancellationController extends Controller
{
    public function __construct(private MarketplaceAccess $access, private MarketSeries $series) {}

    private function review(Identity $identity, int $date, int $expires, bool $lock): array
    {
        $market = Market::whereNull('superseded_by_market_id')->where('status', 'published')
            ->where('ends_at', '>', now())->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($date);
        abort_unless(MarketAudience::team($date)->where('identity_id', $identity->id)->when($lock, fn ($q) => $q->lockForUpdate())->first()
            && $this->series->canCancel($identity, $market), 403);
        $policy = $this->series->settings($market)['booth_policy'] ?? null;
        $impact = app(PickupDisruptions::class)->preview($market);
        $proof = hash_hmac('sha256', json_encode([
            'cancel-market', $date, $identity->id, $market->only(['name', 'address', 'timezone', 'starts_at', 'ends_at', 'updated_at', 'pickup_location_id']),
            $expires, $policy, $impact,
        ], JSON_THROW_ON_ERROR), config('app.key'));

        return compact('market', 'policy', 'impact', 'expires', 'proof');
    }

    public function show(Request $request, int $marketId)
    {
        $identity = $this->access->identity($request);
        abort_unless($identity, 403);
        $preview = $this->review($identity, $marketId, now()->addMinutes(10)->timestamp, false);

        return response()->view('marketplace.event-cancel', $preview)
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex');
    }

    public function confirm(Request $request, int $marketId)
    {
        $market = DB::transaction(function () use ($request, $marketId) {
            $identity = $this->access->identity($request);
            abort_unless($identity, 403);
            $data = $request->validate([
                'confirm' => 'required|accepted', 'proof' => 'required|string|size:64', 'expires' => 'required|integer',
            ]);
            $review = $this->review($identity, $marketId, (int) $data['expires'], true);
            if ($review['expires'] <= now()->timestamp || ! hash_equals($review['proof'], $data['proof'])) {
                throw ValidationException::withMessages(['proof' => 'The date or affected orders changed, or the preview expired. Review the updated totals before canceling.']);
            }
            app(PickupDisruptions::class)->cancel($review['market'], $identity);

            return $review['market'];
        }, 3);

        return redirect()->route('marketplace.public.organizer.dashboard')
            ->with('status', 'Market date canceled. '.$market->name.' · '.$market->starts_at->timezone($market->timezone)->format('D, M j, Y'));
    }
}
