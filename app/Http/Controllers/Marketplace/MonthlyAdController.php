<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Operation;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MemberSession;
use App\Services\Marketplace\MonthlyAdPilot;
use App\Services\Marketplace\MonthlyAdReports;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class MonthlyAdController extends Controller
{
    public function __construct(private MarketplaceAccess $access, private MonthlyAdPilot $pilot) {}

    private function owner(Request $request, int $id): array
    {
        abort_unless(MonthlyAdPilot::enabled() && ! $request->attributes->has('studio_maker'), 404);
        $owner = $this->access->identity($request);
        $maker = $this->access->maker($request, $id);
        abort_unless($owner && $this->pilot->owned($maker, $owner), 403);

        return [$maker, $owner];
    }

    public function index(Request $request, int $id, MonthlyAdReports $reports)
    {
        [$maker, $owner] = $this->owner($request, $id);
        $plan = $this->pilot->campaign($maker, $owner);
        $sources = $maker->status === 'approved' ? $this->pilot->sources($maker, $owner) : collect();
        $editing = $plan?->status === 'draft' && $request->boolean('edit');
        $history = $reports->history($id, $owner->id);
        $price = (int) config('marketplace_monthly_ads.monthly_cents');

        $period = $plan ? Operation::where('kind', MonthlyAdPilot::PERIOD)
            ->where('subject_id', $plan->id)->latest('id')->first() : null;

        return response()->view('marketplace.advertising.monthly', compact('maker', 'plan', 'sources', 'history', 'price', 'period', 'editing'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function preview(Request $request, int $id)
    {
        [$maker, $owner] = $this->owner($request, $id);
        $input = $request->validate(['creative' => 'required|integer|min:1', 'placement' => 'sometimes|in:home,maker_feed',
            'metric' => 'required|in:views,clicks', 'goal' => 'required|integer|min:1|max:1000000',
            'budget' => 'required|decimal:0,2|min:0.50|max:1000']);
        $this->pilot->draft($maker, $owner, ['creative' => (int) $input['creative'], 'placement' => $input['placement'] ?? null,
            'metric' => $input['metric'], 'goal' => (int) $input['goal'], 'budget_cents' => (int) round(100 * (float) $input['budget'])]);

        return to_route('marketplace.public.maker.monthly-ads', $id);
    }

    public function checkout(Request $request, int $id)
    {
        [$maker, $owner] = $this->owner($request, $id);
        $input = $request->validate(['renewal' => 'accepted', 'quote' => 'required|string|size:64']);
        $plan = $this->pilot->campaign($maker, $owner);
        abort_unless($plan && $maker->status === 'approved', 404);
        try {
            return redirect()->away($this->pilot->checkout($plan, $input['quote'], route('marketplace.public.maker.monthly-ads', $id)), 303);
        } catch (HttpExceptionInterface|ConnectionException $error) {
            $feedback = $error instanceof HttpExceptionInterface && $error->getStatusCode() === 409
                ? $error->getMessage() : 'Stripe could not open the sandbox checkout. Retry from this campaign.';

            return to_route('marketplace.public.maker.monthly-ads', $id)->with('status', $feedback);
        }
    }

    public function stop(Request $request, int $id)
    {
        [$maker, $owner] = $this->owner($request, $id);
        $input = $request->validate(['action' => 'required|in:pause,cancel']);
        $plan = $this->pilot->campaign($maker, $owner);
        abort_unless($plan, 404);
        $this->pilot->stop($plan, $input['action'] === 'cancel');

        return to_route('marketplace.public.maker.monthly-ads', $id)->with('status', 'Delivery stopped and automatic renewal is off.');
    }

    public function report(Request $request, int $id, string $report, MonthlyAdReports $reports)
    {
        abort_unless(MonthlyAdPilot::enabled() && ! $request->attributes->has('studio_maker'), 404);
        if (! $this->access->identity($request)) {
            $request->session()->put(MemberSession::MONTHLY_AD_REPORT_RETURN, [
                'maker' => $id, 'report' => $report, 'expires' => now()->addMinutes(30)->timestamp,
            ]);

            return to_route('marketplace.public.account', ['role' => 'maker'])->header('Cache-Control', 'private, no-store');
        }
        [$maker, $owner] = $this->owner($request, $id);

        return response()->view('marketplace.advertising.monthly-report', ['maker' => $maker,
            'report' => $reports->forOwner($id, $owner->id, $report)])->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex');
    }
}
