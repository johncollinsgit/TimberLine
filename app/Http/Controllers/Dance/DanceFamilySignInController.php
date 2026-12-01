<?php

namespace App\Http\Controllers\Dance;

use App\Http\Controllers\Controller;
use App\Http\Middleware\DanceStudioAccess;
use App\Models\DanceFamily;
use App\Notifications\Dance\DanceFamilySignInLink;
use App\Services\Dance\DanceCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class DanceFamilySignInController extends Controller
{
    public function send(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => 'required|string|email:rfc|max:254']);
        $email = strtolower(trim($data['email']));
        $tenant = $request->attributes->get('host_tenant');
        $key = 'dance:sign-in:'.$tenant->id.':'.hash('sha256', $email);
        RateLimiter::attempt($key, 5, function () use ($request, $tenant, $email) {
            $token = Str::random(64);
            $expires = now()->addMinutes(20);
            $returnTo = $this->familyPath($request->session()->get('url.intended'));
            $url = URL::temporarySignedRoute('dance.auth.activate', $expires, ['token' => $token, 'return_to' => $returnTo]);
            $id = DB::table('dance_family_links')->insertGetId([
                'tenant_id' => $tenant->id, 'email' => $email, 'token_hash' => hash('sha256', $token),
                'expires_at' => $expires, 'created_at' => now(), 'updated_at' => now(),
            ]);
            try {
                Notification::route('mail', $email)->notify(new DanceFamilySignInLink($url));
            } catch (\Throwable $exception) {
                DB::table('dance_family_links')->where('tenant_id', $tenant->id)->where('id', $id)->delete();
                throw $exception;
            }
        }, 3600);

        return back()->with('status', 'Check your email for your family sign-in link. It is valid for 20 minutes.');
    }

    public function confirm(Request $request, string $token): Response|RedirectResponse
    {
        if (! $request->hasValidSignature()) {
            return $this->expired();
        }
        $link = $this->availableLink($request, $token)->first();
        if (! $link) {
            return $this->expired();
        }
        $masked = Str::mask($link->email, '•', 1, max(0, strpos($link->email, '@') - 1));

        // Keep the token out of referrers while preserving the native form's same-origin POST.
        return response()->view('dance.activate', ['email' => $masked, 'action' => $request->fullUrl()])
            ->header('Referrer-Policy', 'origin');
    }

    public function activate(Request $request, string $token): RedirectResponse
    {
        $tenant = $request->attributes->get('host_tenant');
        if (! $request->hasValidSignature()) {
            return $this->expired();
        }
        $family = DB::transaction(function () use ($request, $tenant, $token) {
            $query = $this->availableLink($request, $token);
            $link = (clone $query)->lockForUpdate()->first();
            if (! $link) {
                return null;
            }
            $user = $request->user();
            if ($user && (! $user->is_active || ! $user->hasVerifiedEmail() || strtolower(trim($user->email)) !== $link->email)) {
                abort(409, 'Sign out of your existing Everbranch account before using a link for another family.');
            }
            if ($query->where('id', $link->id)->update(['consumed_at' => now(), 'updated_at' => now()]) !== 1) {
                return null;
            }

            return DanceFamily::verifiedEmail($tenant, $link->email);
        }, 3);
        if (! $family) {
            return $this->expired();
        }
        $request->session()->regenerate(true);
        $request->session()->forget('url.intended');
        $request->session()->put('dance', ['family_id' => $family->id, 'expires_at' => now()->addDays(30)->timestamp]);

        return redirect($this->familyPath($request->query('return_to')))->header('Referrer-Policy', 'no-referrer');
    }

    public function logout(Request $request): RedirectResponse
    {
        if ($request->user()) {
            Auth::guard('web')->logout();
        }
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    private function availableLink(Request $request, string $token): \Illuminate\Database\Query\Builder
    {
        return DB::table('dance_family_links')->where('tenant_id', $request->attributes->get('host_tenant')->id)
            ->where('token_hash', hash('sha256', $token))->whereNull('consumed_at')->where('expires_at', '>', now());
    }

    private function expired(): RedirectResponse
    {
        return redirect('/family/sign-in')->withErrors(['email' => 'This sign-in link has expired or was already used. Request a new link.'])->header('Referrer-Policy', 'no-referrer');
    }

    private function familyPath(mixed $intended): string
    {
        if (! is_string($intended)) {
            return '/family';
        }
        $parts = parse_url($intended);
        if (! is_array($parts) || ($parts['path'] ?? '') !== '/family' || (isset($parts['host']) && strtolower($parts['host']) !== DanceStudioAccess::HOST)) {
            return '/family';
        }
        parse_str($parts['query'] ?? '', $query);
        $selection = [];
        if (in_array($query['program'] ?? null, array_column(DanceCatalog::programs(), 'id'), true)) {
            $selection['program'] = $query['program'];
        }
        if (($selection['program'] ?? null) === DanceCatalog::TUESDAY && in_array($query['session'] ?? null, array_column(DanceCatalog::sessions(), 'id'), true)) {
            $selection['session'] = $query['session'];
        }

        return '/family'.($selection ? '?'.http_build_query($selection) : '');
    }
}
