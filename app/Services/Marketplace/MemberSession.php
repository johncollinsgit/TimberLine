<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
use App\Models\Marketplace\LoginLink;
use App\Models\Marketplace\Maker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MemberSession
{
    /** A public slug carries the requested shop, never permission to manage it. */
    public static function makerIntent(array $intent): array
    {
        $slug = $intent['maker'] ?? null;

        return ($intent['role'] ?? null) === 'maker' && is_string($slug) && preg_match('/^[a-z0-9-]{1,160}$/D', $slug)
            ? ['role' => 'maker', 'maker' => $slug] : [];
    }

    /** Carry only a public organizer destination through sign-in and retries. */
    public static function organizerIntent(array $intent): array
    {
        if (($intent['role'] ?? null) !== 'market') {
            return [];
        }
        $id = $intent['claim_market'] ?? null;
        if ((is_int($id) || is_string($id)) && filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false) {
            return ['role' => 'market', 'claim_market' => (int) $id];
        }

        return ($intent['action'] ?? null) === 'propose' ? ['role' => 'market', 'action' => 'propose'] : [];
    }

    public function clear(Request $request): void
    {
        $request->session()->forget(['marketplace_identity', 'marketplace_factor_version', 'marketplace_authenticated_at',
            'marketplace_challenge', 'marketplace_enrollment', 'marketplace_password_setup', 'marketplace_oauth', 'marketplace_facebook_email', 'marketplace_link_provider']);
        $request->session()->regenerate(true);
    }

    public function afterPrimary(Request $request, Identity $identity, ?LoginLink $link, array $destination): RedirectResponse
    {
        $factor = IdentityFactor::find($identity->id);
        if ($factor?->getRawOriginal('secret') !== null) {
            // The authenticator consumes this proof once, including for a returning social login.
            $link ??= LoginLink::create(['email' => $identity->email, 'token_hash' => hash('sha256', random_bytes(32)),
                'consumed_at' => now(), 'expires_at' => now()->addMinutes(10)]);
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
        if ($binding = $destination['social_login'] ?? null) {
            $logins = DB::table('marketplace_social_logins');
            $logins->insertOrIgnore([...$binding, 'identity_id' => $identity->id, 'created_at' => now(), 'updated_at' => now()]);
            abort_unless((int) $logins->where($binding)->value('identity_id') === $identity->id, 409);
        }
        $this->clear($request);
        $request->session()->put(['marketplace_identity' => $identity->id, 'marketplace_factor_version' => $version,
            'marketplace_authenticated_at' => now()->timestamp]);

        if (! empty($destination['remember_workspace']) && $identity->preferred_workspace === null) {
            Identity::whereKey($identity->id)->whereNull('preferred_workspace')->update(['preferred_workspace' => $destination['role']]);
        }

        if (($visit = $request->session()->pull('mm_invite_visit')) && $destination['role'] === 'maker') {
            DB::table('marketplace_invite_visits')->where('visit', $visit)->whereNull('joined_at')->where('opened_at', '>=', now()->subDay())
                ->update(['identity_id' => $identity->id, 'joined_at' => now()]);
        }
        OrganizerInvites::verified($request, $identity, $destination['role'] ?? '');
        $next = $this->destination($request, $identity, $destination);
        if (! empty($destination['password_setup'])) {
            $request->session()->put('marketplace_password_setup', ['id' => $identity->id, 'next' => $next->getTargetUrl(), 'expires' => now()->addMinutes(10)->timestamp]);

            return redirect()->route('marketplace.public.password.setup');
        }

        return $next;
    }

    private function destination(Request $request, Identity $identity, array $destination): RedirectResponse
    {
        if ($destination['security']) {
            return redirect()->route('marketplace.public.account.security');
        }
        if (($handle = $request->session()->pull('mm_shopify_link')) && cache()->has('mm-shopify-handoff:'.hash('sha256', $handle))) {
            return redirect()->route('marketplace.public.channel.link', $handle);
        }
        if (! empty($destination['follow_id'])) {
            $maker = Maker::where('status', 'approved')->find($destination['follow_id']);
            if ($maker) {
                app(MakerFollows::class)->follow($identity, $maker);

                if ($destination['role'] === 'customer') {
                    return redirect()->route('marketplace.public.maker', $maker->slug)->with('status', 'You are following '.$maker->name.'.');
                }
            } elseif ($destination['role'] === 'customer') {
                return redirect()->route('marketplace.public.makers');
            }
        }
        if ($destination['role'] === 'customer' && $destination['maker']) {
            return redirect()->route('marketplace.public.maker', $destination['maker'])->with('status', 'You’re signed in. You can now follow this maker.');
        }
        if ($destination['role'] === 'market') {
            $intent = self::organizerIntent($destination);
            unset($intent['role']);
            if ($intent) {
                return redirect()->route('marketplace.public.organizer.setup', $intent);
            }

            return redirect()->route('marketplace.public.organizer.dashboard');
        }
        if ($destination['role'] === 'maker') {
            $owned = $identity->memberships()->where('active', true)->where('role', 'owner');
            if (! empty($destination['maker'])) {
                $selected = (clone $owned)->whereHas('maker', fn ($shop) => $shop
                    ->where('status', 'approved')->where('slug', $destination['maker']))->value('maker_id');
                if ($selected) {
                    return redirect()->route('marketplace.public.maker.dashboard', $selected);
                }
            }
            $shops = $owned->limit(2)->pluck('maker_id');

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
