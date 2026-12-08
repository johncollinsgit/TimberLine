<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
use App\Models\Marketplace\LoginLink;
use App\Models\Marketplace\Maker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MemberSession
{
    public function clear(Request $request): void
    {
        $request->session()->forget(['marketplace_identity', 'marketplace_factor_version', 'marketplace_authenticated_at',
            'marketplace_challenge', 'marketplace_enrollment']);
        $request->session()->regenerate(true);
    }

    public function afterEmail(Request $request, Identity $identity, LoginLink $link, array $destination): RedirectResponse
    {
        $factor = IdentityFactor::find($identity->id);
        if ($factor?->getRawOriginal('secret') !== null) {
            $this->clear($request);
            $request->session()->put('marketplace_challenge', [
                'identity_id' => $identity->id, 'version' => $factor->version,
                'link_id' => $link->id, 'link_hash' => $link->token_hash,
                'expires' => now()->addMinutes(10)->timestamp, 'destination' => $destination,
            ]);

            return redirect()->route('marketplace.public.account.challenge');
        }

        return $this->signIn($request, $identity, $factor?->version ?? 0, $destination);
    }

    public function signIn(Request $request, Identity $identity, int $version, array $destination): RedirectResponse
    {
        $this->clear($request);
        $request->session()->put(['marketplace_identity' => $identity->id, 'marketplace_factor_version' => $version,
            'marketplace_authenticated_at' => now()->timestamp]);

        if ($destination['security']) {
            return redirect()->route('marketplace.public.account.security');
        }
        if (! empty($destination['follow_id'])) {
            $maker = Maker::where('status', 'approved')->find($destination['follow_id']);
            if ($maker) {
                app(MakerFollows::class)->follow($identity, $maker);

                return redirect()->route('marketplace.public.maker', $maker->slug)->with('status', 'You are following '.$maker->name.'.');
            }

            return redirect()->route('marketplace.public.makers');
        }
        if ($destination['maker']) {
            return redirect()->route('marketplace.public.maker', $destination['maker'])->with('status', 'You’re signed in. You can now follow this maker.');
        }
        if ($destination['role'] === 'market') {
            return redirect()->route('marketplace.public.organizer.dashboard');
        }
        if ($destination['role'] === 'maker') {
            $shops = $identity->memberships()->where('active', true)->where('role', 'owner')->limit(2)->pluck('maker_id');

            return $shops->count() === 1
                ? redirect()->route('marketplace.public.maker.dashboard', $shops->first())
                : redirect()->route('marketplace.public.sell');
        }

        return redirect('/account')->with('status', 'You’re signed in.');
    }

    public function recent(Request $request): bool
    {
        return (int) $request->session()->get('marketplace_authenticated_at', 0) > now()->subMinutes(10)->timestamp;
    }
}
