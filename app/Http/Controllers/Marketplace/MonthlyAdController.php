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
        abort_unless(MonthlyAdPilot::available($id) && ! $request->attributes->has('studio_maker'), 404);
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
        $price = MonthlyAdPilot::price();
        $enrolling = MonthlyAdPilot::enrolling($maker->id);
        $sandbox = MonthlyAdPilot::sandbox();

        $resultsPlan = $plan ?? Operation::where('kind', MonthlyAdPilot::CAMPAIGN)->where('subject_id', $id)
            ->where('status', 'canceled')->lazyByIdDesc()->first(fn (Operation $row) => $row->payload['owner_id'] === $owner->id);
        $paidPeriod = $resultsPlan ? Operation::where('kind', MonthlyAdPilot::PERIOD)
            ->where('subject_id', $resultsPlan->id)->where('status', 'paid')->latest('id')->first() : null;
        $current = $paidPeriod ? $reports->snapshot($paidPeriod, $resultsPlan, $maker) : null;

        return response()->view('marketplace.advertising.monthly', compact('maker', 'plan', 'sources',
            'history', 'price', 'paidPeriod', 'current', 'editing', 'enrolling', 'sandbox', 'resultsPlan'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function preview(Request $request, int $id)
    {
        [$maker, $owner] = $this->owner($request, $id);
        $input = $request->validate(['creative' => 'required|integer|min:1', 'placement' => 'sometimes|in:home,maker_feed']);
        $this->pilot->draft($maker, $owner, ['creative' => (int) $input['creative'], 'placement' => $input['placement'] ?? null,
            ...$this->goalSelection($request)]);

        return to_route('marketplace.public.maker.monthly-ads', $id);
    }

    private function goalSelection(Request $request): array
    {
        $input = $request->validate(['metric' => 'required|in:views,clicks', 'goal' => 'required|integer|min:1|max:1000000',
            'budget' => 'required|decimal:0,2|min:0.50|max:1000']);

        return ['metric' => $input['metric'], 'goal' => (int) $input['goal'], 'budget_cents' => (int) round(100 * (float) $input['budget'])];
    }

    public function nextGoal(Request $request, int $id)
    {
        [$maker, $owner] = $this->owner($request, $id);
        $input = $request->validate(['campaign' => 'required|uuid']);
        $plan = $this->pilot->campaign($maker, $owner);
        abort_unless($plan && $plan->uuid === $input['campaign'], 409, 'Reload to see the current ad plan.');
        $selection = $this->goalSelection($request);
        try {
            $this->pilot->nextGoal($plan, $selection);
        } catch (HttpExceptionInterface $error) {
            if (! in_array($error->getStatusCode(), [409, 422], true)) {
                throw $error;
            }

            return to_route('marketplace.public.maker.monthly-ads', $id)->with('status', $error->getMessage());
        }

        return to_route('marketplace.public.maker.monthly-ads', $id)->with('status', 'Budget and goal saved for the next paid month.');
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
                ? $error->getMessage() : 'Stripe could not open checkout. Try again from this page.';

            return to_route('marketplace.public.maker.monthly-ads', $id)->with('status', $feedback);
        }
    }

    public function stop(Request $request, int $id)
    {
        [$maker, $owner] = $this->owner($request, $id);
        $input = $request->validate(['action' => 'required|in:pause,resume,cancel', 'campaign' => 'required|uuid']);
        $plan = $this->pilot->campaign($maker, $owner);
        abort_unless($plan && $plan->uuid === $input['campaign'], 409, 'Reload to see the current ad plan.');

        try {
            if ($input['action'] === 'resume') {
                $this->pilot->resume($plan);
            } else {
                $this->pilot->stop($plan, $input['action'] === 'cancel');
            }
            $message = match ($input['action']) {
                'resume' => 'Your ad and monthly renewal are back on.',
                'cancel' => 'Plan canceled. Your reports are still available here.',
                default => 'Ad paused. Delivery and automatic renewal are off.',
            };
        } catch (HttpExceptionInterface|ConnectionException $error) {
            $message = $error instanceof HttpExceptionInterface && $error->getStatusCode() === 409
                ? $error->getMessage() : 'We could not update the ad. Check its status and try again.';
        }

        return to_route('marketplace.public.maker.monthly-ads', $id)->with('status', $message);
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

    public function reportEmail(Request $request, int $id)
    {
        [$maker, $owner] = $this->owner($request, $id);
        $input = $request->validate(['campaign' => 'required|uuid', 'report_email' => 'required|in:on,off']);
        $plan = Operation::where('kind', MonthlyAdPilot::CAMPAIGN)->where('subject_id', $maker->id)
            ->where('uuid', $input['campaign'])->firstOrFail();
        abort_unless($plan->payload['owner_id'] === $owner->id, 403);
        $enabled = $input['report_email'] === 'on';
        $this->pilot->reportEmail($plan, $enabled);

        return to_route('marketplace.public.maker.monthly-ads', $id)->with('status', $enabled
            ? 'Monthly report emails are on.' : 'Monthly report emails are off. Your reports stay here.');
    }
}
