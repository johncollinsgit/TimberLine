<?php

namespace App\Http\Controllers\Trajectory;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Http\Controllers\Controller;
use App\Models\Trajectory\Space;
use App\Models\User;
use App\Notifications\TrajectoryVerifyEmail;
use App\Services\Trajectory\FinanceAccess;
use App\Services\Trajectory\PilotService;
use App\Support\Auth\TrajectoryApp;
use Illuminate\Auth\Events\Verified;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SignupController extends Controller
{
    use PasswordValidationRules, ProfileValidationRules;

    public function show(Request $request): View
    {
        abort_unless(TrajectoryApp::onHost($request) && TrajectoryApp::signupOpen(), 404);

        return view('trajectory.auth', ['screen' => 'signup']);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(TrajectoryApp::onHost($request) && TrajectoryApp::signupOpen(), 404);
        if (! $this->emailAvailable()) {
            return back()->withInput($request->only('name', 'email'))->withErrors(['email' => 'Signup is temporarily unavailable. Try again shortly.']);
        }

        $email = $request->input('email');
        if (is_string($email)) {
            $request->merge(['email' => Str::lower(trim($email))]);
        }
        $input = $request->validate([...$this->profileRules(), 'password' => $this->passwordRules(), 'terms' => 'accepted']);

        try {
            $user = User::query()->create([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => $input['password'],
                'role' => TrajectoryApp::CUSTOMER_ROLE,
                'requested_via' => TrajectoryApp::REGISTRATION_SOURCE,
                'is_active' => true,
            ]);
        } catch (UniqueConstraintViolationException $conflict) {
            if (! User::query()->where('email', $input['email'])->exists()) {
                throw $conflict;
            }

            throw ValidationException::withMessages(['email' => 'This email already has an account. Sign in to continue.']);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return $this->send($user);
    }

    public function start(Request $request, FinanceAccess $access): RedirectResponse|View
    {
        $user = $this->activeUser($request);
        if (! $user->hasVerifiedEmail()) {
            return view('trajectory.auth', ['screen' => 'verify']);
        }

        $spaces = $access->spaces($user);
        if ($spaces->contains('kind', 'household') || (! TrajectoryApp::signupOpen() && $spaces->isNotEmpty())) {
            return redirect()->to(route('trajectory.index', absolute: false));
        }

        return view('trajectory.auth', [
            'screen' => 'setup',
            'canCreateHousehold' => TrajectoryApp::signupOpen() && ! $this->hasOwnedHousehold($user),
            'canOpenBusiness' => $spaces->contains('kind', 'business'),
        ]);
    }

    public function setup(Request $request, PilotService $pilot, FinanceAccess $access): RedirectResponse
    {
        $user = $this->activeUser($request);
        abort_unless(TrajectoryApp::signupOpen() && $user->hasVerifiedEmail(), 403);

        DB::transaction(function () use ($user, $pilot, $access): void {
            $account = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($account->is_active && $account->hasVerifiedEmail(), 403);
            if ($access->spaces($account)->contains('kind', 'household')) {
                return;
            }
            // A disabled existing household may be paused by its operator. Never re-enable it here.
            abort_if($this->hasOwnedHousehold($account), 403);
            $pilot->prepare($account, null, true, 'personal');
        });

        return redirect()->to(route('trajectory.index', absolute: false));
    }

    public function resend(Request $request): RedirectResponse
    {
        $user = $this->activeUser($request);

        return $user->hasVerifiedEmail()
            ? redirect()->to(route('trajectory.start', absolute: false))
            : $this->send($user);
    }

    public function verify(Request $request, int $id, string $hash): RedirectResponse
    {
        abort_unless(TrajectoryApp::onHost($request) && config('trajectory.enabled'), 404);

        $user = User::query()->find($id);
        abort_unless($user?->is_active && hash_equals(sha1($user->getEmailForVerification()), $hash)
            && ($request->user() === null || $request->user()->is($user)), 403);

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return redirect()->to(route($request->user() ? 'trajectory.start' : 'login', absolute: false))
            ->with('status', 'Email verified.');
    }

    public function manifest(Request $request)
    {
        abort_unless(TrajectoryApp::onHost($request) && config('trajectory.enabled'), 404);

        return response()->json([
            'id' => '/trajectory',
            'name' => 'Trajectory',
            'short_name' => 'Trajectory',
            'start_url' => route('trajectory.start', absolute: false),
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#f5f8f4',
            'theme_color' => '#25766b',
            'icons' => [
                ['src' => '/trajectory-brand/personal-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => '/trajectory-brand/personal-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
            ],
        ])->header('Content-Type', 'application/manifest+json')->header('Cache-Control', 'no-cache');
    }

    private function activeUser(Request $request): User
    {
        abort_unless(TrajectoryApp::onHost($request) && config('trajectory.enabled'), 404);
        $user = $request->user();
        abort_unless($user instanceof User && $user->is_active, 403);

        return $user;
    }

    private function hasOwnedHousehold(User $user): bool
    {
        return Space::query()->where('kind', 'household')->where('owner_user_id', $user->id)->exists();
    }

    private function emailAvailable(): bool
    {
        return ! app()->isProduction() || ! in_array(config('mail.default'), [null, '', 'array', 'log'], true);
    }

    private function send(User $user): RedirectResponse
    {
        if ($this->emailAvailable()) {
            try {
                $user->notify(new TrajectoryVerifyEmail);

                return redirect()->to(route('trajectory.start', absolute: false))->with('status', 'Check your inbox for a verification link.');
            } catch (\Throwable $error) {
                report($error);
            }
        }

        return redirect()->to(route('trajectory.start', absolute: false))->withErrors(['email' => 'We could not send the verification email. Try again shortly.']);
    }
}
