<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\MakerStripeOnboarding;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class MakerFinanceController extends Controller
{
    public function __construct(private MarketplaceAccess $access, private MakerStripeOnboarding $onboarding) {}

    public function open(Request $request, int $id): RedirectResponse
    {
        $action = $request->validate(['action' => 'required|in:start,check,manage'])['action'];

        return $this->handoff($request, $id, $action);
    }

    public function resume(Request $request, int $id, string $action, string $state): RedirectResponse
    {
        return $this->handoff($request, $id, $action, $state);
    }

    private function handoff(Request $request, int $id, string $action, ?string $state = null): RedirectResponse
    {
        abort_if($request->attributes->has('studio_maker'), 403);
        $maker = $this->access->maker($request, $id);
        $owner = $this->access->identity($request);
        $back = route('marketplace.public.maker.dashboard', ['id' => $id, 'tab' => 'earnings']);
        $key = "marketplace.payouts.$id.$owner->id";
        if ($state !== null) {
            $handoff = $request->session()->get($key);
            if (! $handoff || $handoff['expires'] < now()->timestamp || ! hash_equals($handoff['state'], $state)) {
                return redirect($back)->with('status', 'That link has expired. Check your payout setup here.');
            }
            $request->session()->forget($key);
            if ($action === 'refresh' && ($handoff['action'] ?? null) === 'manage') {
                $action = 'manage';
            }
        }

        $nonce = Str::random(48);
        $callback = 'https://'.config('marketplace.host')."/maker/$id/payouts/{action}/$nonce";
        try {
            $url = $this->onboarding->open($maker, $owner, $action, $callback);
        } catch (HttpExceptionInterface|ConnectionException $failure) {
            if ($failure instanceof HttpExceptionInterface && $failure->getStatusCode() === 403) {
                throw $failure;
            }
            if ($action === 'start' && $this->onboarding->status($maker, $owner) === 'platform_blocked') {
                return redirect($back, 303);
            }

            return redirect($back, 303)->withErrors(['payouts' => 'We couldn’t confirm your payout setup. Please try again.']);
        }

        if (! $url) {
            return redirect($back, 303)->with('status', 'Payout status checked with Stripe.');
        }
        $request->session()->put($key, ['state' => $nonce, 'action' => $action, 'expires' => now()->addHours(2)->timestamp]);

        return redirect()->away($url, 303)->header('Referrer-Policy', 'no-referrer');
    }
}
