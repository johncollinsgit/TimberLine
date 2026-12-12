<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
use App\Models\Marketplace\LoginLink;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MemberAuthenticator;
use App\Services\Marketplace\MemberSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

class MemberSecurityController extends Controller
{
    public function __construct(
        private MarketplaceAccess $access,
        private MemberAuthenticator $authenticator,
        private MemberSession $sessions
    ) {}

    public function challenge(Request $request)
    {
        $pending = $this->pending($request);
        if ($pending instanceof RedirectResponse) {
            return $pending;
        }

        return view('marketplace.member-challenge');
    }

    public function verify(Request $request)
    {
        $pending = $this->pending($request);
        if ($pending instanceof RedirectResponse) {
            return $pending;
        }
        $this->authenticator->attempt($pending['identity_id']);
        $code = $this->code($request);
        $identity = $this->authenticator->locked($pending['identity_id'], $pending['version'], function (Identity $identity, IdentityFactor $factor) use ($pending, $code) {
            // Advance the spent email link once so two simultaneous proofs cannot open two sessions.
            $claimed = LoginLink::whereKey($pending['link_id'])->where('email', $identity->email)
                ->where('token_hash', $pending['link_hash'])->whereNotNull('consumed_at')
                ->update(['token_hash' => hash('sha256', random_bytes(32))]);
            abort_unless($claimed === 1, 403, 'Request a fresh sign-in link.');
            $this->authenticator->consume($factor, $code);

            return $identity;
        });

        return $this->sessions->signIn($request, $identity, $pending['version'], $pending['destination']);
    }

    private function pending(Request $request): array|RedirectResponse
    {
        $pending = $request->session()->get('marketplace_challenge');
        if (! $pending || $pending['expires'] <= now()->timestamp) {
            if (isset($pending['destination']['role'])) {
                $request->session()->flashInput(['role' => $pending['destination']['role']]);
            }
            $request->session()->forget('marketplace_challenge');

            return redirect()->route('marketplace.public.account', MemberSession::organizerIntent($pending['destination'] ?? []))
                ->with('status', 'Request a fresh email link to sign in.');
        }

        return $pending;
    }

    private function code(Request $request): string
    {
        return $request->validate(['authenticator_code' => ['required', 'string', 'max:64']])['authenticator_code'];
    }

    private function member(Request $request, bool $fresh = false): Identity
    {
        $identity = $this->access->identity($request);
        abort_unless($identity, 403);
        abort_if($fresh && ! $this->sessions->recent($request), 403, 'Confirm your sign-in from Account security to continue.');

        return $identity;
    }

    public function settings(Request $request)
    {
        $identity = $this->member($request);
        $factor = IdentityFactor::find($identity->id);
        $enabled = $factor?->getRawOriginal('secret') !== null;
        $remaining = count($factor?->recovery_hashes ?? []);
        $recent = $this->sessions->recent($request);
        $enrollment = $this->enrollment($request, $identity);
        $secret = $recent && ! $enabled && $enrollment ? Crypt::decryptString($enrollment['secret']) : null;
        $qr = $secret ? $this->authenticator->qr($identity, $secret) : null;

        return view('marketplace.member-security', compact('identity', 'enabled', 'remaining', 'recent', 'secret', 'qr'));
    }

    public function start(Request $request)
    {
        $identity = $this->member($request, true);
        abort_if(IdentityFactor::whereKey($identity->id)->whereNotNull('secret')->exists(), 409);
        $request->session()->put('marketplace_enrollment', ['identity_id' => $identity->id, 'version' => (int) $identity->factor_version,
            'secret' => Crypt::encryptString($this->authenticator->newSecret()), 'expires' => now()->addMinutes(10)->timestamp]);

        return redirect()->route('marketplace.public.account.security');
    }

    private function enrollment(Request $request, Identity $identity): ?array
    {
        $setup = $request->session()->get('marketplace_enrollment');
        if (! $setup || $setup['identity_id'] !== $identity->id || $setup['version'] !== (int) $identity->factor_version || $setup['expires'] <= now()->timestamp) {
            $request->session()->forget('marketplace_enrollment');

            return null;
        }

        return $setup;
    }

    public function confirm(Request $request)
    {
        $identity = $this->member($request, true);
        $setup = $this->enrollment($request, $identity);
        abort_unless($setup, 409, 'Start authenticator setup again.');
        $this->authenticator->attempt($identity->id);
        $code = $this->code($request);
        $codes = $this->authenticator->locked($identity->id, $setup['version'], function (Identity $member, IdentityFactor $factor) use ($setup, $code) {
            abort_if($factor->getRawOriginal('secret') !== null, 409);
            $secret = Crypt::decryptString($setup['secret']);
            $factor->last_counter = $this->authenticator->counter($secret, $code, 0);
            $factor->secret = $secret;

            return $this->authenticator->replaceCodes($factor);
        });
        $this->changed($request, $setup['version'] + 1);

        return view('marketplace.member-recovery-codes', compact('codes'));
    }

    public function change(Request $request)
    {
        $identity = $this->member($request, true);
        $this->authenticator->attempt($identity->id);
        $code = $this->code($request);
        $version = (int) $identity->factor_version;
        $replace = $request->routeIs('marketplace.public.account.recovery.replace');
        $codes = $this->authenticator->locked($identity->id, $version, function (Identity $member, IdentityFactor $factor) use ($replace, $code) {
            $this->authenticator->consume($factor, $code);
            if ($replace) {
                return $this->authenticator->replaceCodes($factor);
            }
            $factor->forceFill(['secret' => null, 'last_counter' => 0, 'recovery_hashes' => null, 'version' => $factor->version + 1])->save();

            return [];
        });
        $this->changed($request, $version + 1);

        return $replace ? view('marketplace.member-recovery-codes', compact('codes'))
            : redirect()->route('marketplace.public.account.security')->with('status', 'Authenticator sign-in is off.');
    }

    private function changed(Request $request, int $version): void
    {
        $request->session()->regenerate(true);
        $request->session()->forget(['marketplace_enrollment', 'marketplace_challenge']);
        $request->session()->put('marketplace_factor_version', $version);
    }
}
