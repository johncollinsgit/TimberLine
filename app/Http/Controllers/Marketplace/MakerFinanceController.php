<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Maker;
use App\Services\Marketplace\MakerFinances;
use App\Services\Marketplace\MakerPayoutProviderFailure;
use App\Services\Marketplace\MakerPayoutStatements;
use App\Services\Marketplace\MakerStripeOnboarding;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MemberSession;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class MakerFinanceController extends Controller
{
    public function __construct(private MarketplaceAccess $access, private MakerStripeOnboarding $onboarding) {}

    private function ownerShop(Request $request, int $id): Maker
    {
        abort_if($request->attributes->has('studio_maker'), 403);
        $maker = $this->access->maker($request, $id);
        abort_unless($maker->status === 'approved', 403);

        return $maker;
    }

    public function statement(Request $request, int $id, string $uuid, MakerFinances $finances): Response
    {
        $maker = $this->ownerShop($request, $id);

        return response()->view('marketplace.maker-statement', ['maker' => $maker] + $finances->statement($maker, $uuid))
            ->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request, int $id, string $uuid, MakerFinances $finances, MakerPayoutStatements $statements): StreamedResponse
    {
        return $statements->download($finances->statement($this->ownerShop($request, $id), $uuid));
    }

    public function open(Request $request, int $id): RedirectResponse
    {
        $action = $request->validate(['action' => 'required|in:start,check,manage'])['action'];

        return $this->handoff($request, $id, $action);
    }

    public function resume(Request $request, int $id, string $action, string $state): RedirectResponse
    {
        abort_if($request->attributes->has('studio_maker'), 403);
        if (! $this->access->identity($request)) {
            // Keep only the requested shop. A fresh sign-in must never replay the Stripe callback.
            $request->session()->forget("marketplace.payouts.$id");
            $request->session()->put(MemberSession::PAYOUT_RETURN, ['maker' => $id, 'expires' => now()->addMinutes(30)->timestamp]);

            return redirect()->route('marketplace.public.account', ['role' => 'maker'], 303)
                ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
        }

        return $this->handoff($request, $id, $action, $state);
    }

    private function handoff(Request $request, int $id, string $action, ?string $state = null): RedirectResponse
    {
        abort_if($request->attributes->has('studio_maker'), 403);
        $maker = $this->access->maker($request, $id);
        $owner = $this->access->identity($request);
        $back = route('marketplace.public.maker.dashboard', ['id' => $id, 'tab' => 'earnings']).'#payout-setup';
        $key = "marketplace.payouts.$id.$owner->id";
        if ($state !== null) {
            $handoff = $request->session()->get($key);
            if (! $handoff || $handoff['expires'] < now()->timestamp || ! hash_equals($handoff['state'], $state)) {
                return redirect($back, 303)->with('maker_payout_feedback', ['kind' => 'expired', 'maker_id' => $id]);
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
            $httpStatus = $failure instanceof HttpExceptionInterface ? $failure->getStatusCode() : null;
            $setup = $this->onboarding->status($maker, $owner);
            $kind = match (true) {
                $setup === 'platform_blocked', $httpStatus === 423 => 'blocked',
                $setup === 'expired' => 'expired',
                $httpStatus === 409 && $failure->getMessage() === 'payout_setup_in_progress' => 'busy',
                default => 'unavailable',
            };
            $feedback = ['kind' => $kind, 'maker_id' => $id];
            if (in_array($kind, ['blocked', 'unavailable'], true)) {
                $feedback['reference'] = $this->onboarding->supportReference($maker, $owner) ?? 'MM-'.Str::upper(Str::random(10));
                Log::warning('Marketplace maker payout setup could not be confirmed.', [
                    'reference' => $feedback['reference'],
                    'maker_id' => $maker->id,
                    'action' => $action,
                    'setup' => $setup,
                    'status' => $httpStatus,
                ] + ($failure instanceof MakerPayoutProviderFailure ? $failure->diagnostic : []));
            }

            return redirect($back, 303)->with('maker_payout_feedback', $feedback);
        }

        if (! $url) {
            return redirect($back, 303)->with('maker_payout_feedback', ['kind' => 'checked', 'maker_id' => $id]);
        }
        $request->session()->put($key, ['state' => $nonce, 'action' => $action, 'expires' => now()->addHours(2)->timestamp]);

        return redirect()->away($url, 303)->header('Referrer-Policy', 'no-referrer');
    }
}
