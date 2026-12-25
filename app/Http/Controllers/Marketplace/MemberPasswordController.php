<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
use App\Models\Marketplace\LoginLink;
use App\Models\Marketplace\Maker;
use App\Services\Marketplace\MakerPlus;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceAlertTransport;
use App\Services\Marketplace\MemberAuthenticator;
use App\Services\Marketplace\MemberSession;
use App\Services\Marketplace\PickupReminders;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class MemberPasswordController extends Controller
{
    public function login(Request $request, MemberSession $sessions, MemberAuthenticator $authenticator)
    {
        $input = $request->validate(['email' => 'required|email:rfc|max:254', 'password' => 'required|string|max:1024',
            'role' => 'nullable|in:customer,maker,market', 'maker' => 'nullable|string|max:160', 'follow' => 'nullable|boolean', 'claim_market' => 'nullable|integer|min:1']);
        $identity = Identity::where('email', strtolower(trim($input['email'])))->where('active', true)->first();
        $factor = $identity ? IdentityFactor::find($identity->id) : null;
        if (! $factor?->password_hash) {
            Hash::make('timing-only');
        }
        if (! $factor?->password_hash || strlen($input['password']) > 72 || str_contains($input['password'], "\0") || ! Hash::check($input['password'], $factor->password_hash)) {
            throw ValidationException::withMessages(['email' => 'That email and password didn’t match. Try again or request an email link.']);
        }

        $maker = isset($input['maker']) ? Maker::where('status', 'approved')->where('slug', $input['maker'])->first() : null;

        return $authenticator->locked($identity->id, $factor->version, fn (Identity $member) => $sessions->afterPrimary($request, $member, null, [
            'role' => $input['role'] ?? $member->returningRole(), 'maker' => $maker?->slug, 'claim_market' => $input['claim_market'] ?? null,
            ...MemberSession::shopperIntent($request->only(MemberSession::SHOPPER_DESTINATIONS)),
            'action' => $request->input('action') === 'propose' ? 'propose' : null,
            'follow_id' => ! empty($input['follow']) ? $maker?->id : null, 'security' => $request->boolean('security'),
        ]));
    }

    public function setup(Request $request, MarketplaceAccess $access)
    {
        if (! ($member = $this->verifiedMember($request, $access))) {
            return redirect()->route('marketplace.public.account', ['access' => 'reset'])->with('status', 'Request a fresh email link to set your password.');
        }

        $pickupSignup = $this->pickupSignup($request) ? app(PickupReminders::class)->settings($member)['revision'] : null;
        $offerTexts = $pickupSignup && app(MarketplaceAlertTransport::class)->smsReady(pickup: true);

        return response()->view('marketplace.set-password', compact('pickupSignup', 'offerTexts'))->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, MarketplaceAccess $access, MemberAuthenticator $authenticator)
    {
        $member = $this->verifiedMember($request, $access);
        if (! $member) {
            return redirect()->route('marketplace.public.account', ['access' => 'reset'])->with('status', 'Request a fresh email link to set your password.');
        }
        $password = $request->validate(['password' => 'required|string|min:12|max:72|confirmed'])['password'];
        if (strlen($password) > 72 || str_contains($password, "\0")) {
            throw ValidationException::withMessages(['password' => 'Choose a password up to 72 bytes long without null characters.']);
        }
        $signup = $this->pickupSignup($request);
        $version = $authenticator->locked($member->id, (int) $member->factor_version, function (Identity $member, IdentityFactor $factor) use ($password, $request, $signup) {
            if ($signup && $request->input('pickup_email') === '1') {
                $data = $request->validate(['pickup_revision' => 'required|string|size:64']);
                app(PickupReminders::class)->save($member, $data['pickup_revision'], true, signup: true);
            }
            $factor->forceFill(['password_hash' => Hash::make($password), 'version' => $factor->version + 1])->save();
            LoginLink::where('email', $member->email)->whereNull('consumed_at')->update(['consumed_at' => now()]);

            return $factor->version;
        });
        $next = $request->session()->pull('marketplace_password_setup')['next'];
        $request->session()->regenerate(true);
        $request->session()->put('marketplace_factor_version', $version);

        if ($signup && $request->boolean('setup_pickup_texts') && app(MarketplaceAlertTransport::class)->smsReady(pickup: true)
            && ! app(MakerPlus::class)->textSettings($member->id)) {
            $request->session()->forget('plus_code');
            $request->session()->put('pickup_setup_return', [
                'member' => $member->id, 'url' => $next, 'expires' => now()->addMinutes(15)->timestamp,
            ]);

            return redirect()->to(route('marketplace.public.plus.preferences').'#texts-title');
        }

        return redirect()->to($next)->with('status', 'Your password is saved.');
    }

    private function pickupSignup(Request $request): bool
    {
        return config('marketplace_alerts.pickup_reminders') && $request->session()->get('marketplace_password_setup.new_shopper') === true;
    }

    private function verifiedMember(Request $request, MarketplaceAccess $access): ?Identity
    {
        $member = $access->identity($request);
        $setup = $request->session()->get('marketplace_password_setup');

        return $member && $setup && $setup['id'] === $member->id && $setup['expires'] > now()->timestamp ? $member : null;
    }
}
