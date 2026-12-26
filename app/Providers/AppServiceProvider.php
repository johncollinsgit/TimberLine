<?php

namespace App\Providers;

use App\Models\FieldServiceJob;
use App\Models\FieldServiceTask;
use App\Models\MarketingProfile;
use App\Models\MarketingReviewHistory;
use App\Models\User;
use App\Observers\FieldServiceJobWorkflowObserver;
use App\Observers\FieldServiceTaskWorkflowObserver;
use App\Observers\MarketingProfileWorkflowObserver;
use App\Observers\MarketingReviewHistoryObserver;
use App\Services\Integrations\ConnectionManager;
use App\Services\Integrations\Instagram\InstagramConnector;
use App\Services\Integrations\QuickBooks\QuickBooksConnector;
use App\Services\Marketplace\MemberSession;
use App\Services\Onboarding\Rails\DirectOnboardingRailAdapter;
use App\Services\Onboarding\Rails\OnboardingRailAdapterRegistry;
use App\Services\Onboarding\Rails\ShopifyOnboardingRailAdapter;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Keep Laravel's URL service extenders (session, signing and cached
        // routes) and request rebinding while scoping authenticated app links.
        $this->app->singleton('url', function ($app) {
            $routes = $app['router']->getRoutes();
            $app->instance('routes', $routes);
            $request = $app->rebinding('request', fn ($app, $request) => $app['url']->setRequest($request));

            return new \App\Support\Tenancy\WorkspaceUrlGenerator($routes, $request, $app['config']['app.asset_url']);
        });

        $this->app->bind(\App\Services\PointOfSale\SimulatedReader::class, \App\Services\PointOfSale\DatabaseSimulatedReader::class);

        $this->app->singleton(OnboardingRailAdapterRegistry::class, function ($app): OnboardingRailAdapterRegistry {
            return new OnboardingRailAdapterRegistry([
                $app->make(ShopifyOnboardingRailAdapter::class),
                $app->make(DirectOnboardingRailAdapter::class),
            ]);
        });

        // The single registry for per-tenant external-provider connections.
        // QuickBooks is read/import-only for guided Collins Electric launch work.
        $this->app->singleton(ConnectionManager::class, function ($app): ConnectionManager {
            return new ConnectionManager([
                $app->make(QuickBooksConnector::class),
                $app->make(InstagramConnector::class),
            ]);
        });

        // Holds the tenant the current request/job acts for, read by the enforced
        // TenantScope. `scoped` so it is flushed between requests/jobs.
        $this->app->scoped(TenantContext::class);
        $this->app->scoped(\App\Services\Team\Operations\OperationsReadTransport::class);
        $this->app->scoped(\App\Services\Team\Studio\EventSquareAllocationFacts::class);
        $this->app->scoped(\App\Services\Team\Studio\EventCustomerReadView::class);
        $this->app->scoped(\App\Services\Marketing\Desk\MarketingReplyContext::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        \Illuminate\Support\Facades\View::composer('marketplace.*', static function (\Illuminate\View\View $view): void {
            $view->with('basketPreview', \App\Services\Marketplace\MarketplaceBrand::basket());
            $view->with('marketBrand', \App\Services\Marketplace\MarketplaceBrand::class);
        });
    }

    protected function configureDefaults(): void
    {
        \App\Models\Trajectory\Transaction::observe(\App\Observers\TrajectoryExpenseObserver::class);
        \App\Models\TeamOperationRecord::observe(\App\Observers\TeamSearchObserver::class);
        \Illuminate\Support\Facades\RateLimiter::for('team-search', fn ($request) => \Illuminate\Cache\RateLimiting\Limit::perMinute(240)->by((string) $request->user()?->id.':'.(string) $request->attributes->get('current_tenant')?->id));
        // The marketplace has its own session, separate from the staff guard.
        // Laravel's unnamed throttles would share one counter and one expiry
        // across unrelated actions and everyone using the same market Wi-Fi.
        foreach ([
            'mm-set-password' => [10, 10],
            'mm-shop-application' => [5, 60],
            'mm-organizer-claim' => [8, 60],
            'mm-organizer-date' => [8, 60],
            'mm-directory-claim' => [15, 10],
            'mm-community-entry' => [12, 1], // Posts and replies, including Watch.
            'mm-poll-vote' => [45, 1],
            'mm-community-like' => [90, 1],
            'mm-community-report' => [12, 60],
            'mm-social-report' => [6, 60],
            'mm-profile-post' => [30, 1],
            'mm-social-settings' => [30, 1],
            'mm-social-friend' => [30, 1],
            'mm-circle-members' => [30, 1],
            'mm-circle-moderation' => [30, 1],
        ] as $action => [$attempts, $minutes]) {
            RateLimiter::for($action, static function (Request $request) use ($action, $attempts, $minutes) {
                $identity = $request->session()->get('marketplace_identity');
                $key = $identity ? 'member:'.$identity : 'ip:'.$request->ip();
                if ($action === 'mm-directory-claim') {
                    // Opening the invitation must not spend a review submission.
                    $key = ($request->isMethod('POST') ? 'submit:' : 'view:').$key;
                }
                $limit = Limit::perMinutes($minutes, $attempts)->by($key);
                if ($action !== 'mm-circle-members') {
                    return $limit;
                }

                return $limit->response(static function (Request $request, array $headers) {
                    $seconds = max(1, (int) $headers['Retry-After']);
                    $message = 'Please try your circle change again in '.$seconds.' '.str('second')->plural($seconds).'.';

                    return $request->expectsJson()
                        ? response()->json(['message' => $message], 429, $headers)
                        : redirect()->route('marketplace.public.social.circle', ['id' => $request->route('id')])
                            ->withErrors(['membership' => $message])->withHeaders($headers);
                });
            });
        }

        // At a market many members can share Wi-Fi. Joining or updating a
        // profile must never spend a founder's Circle creation allowance.
        RateLimiter::for('marketplace-circle-create', function (Request $request) {
            $identity = $request->session()->get('marketplace_identity');

            return Limit::perHour(5)->by($identity ? 'member:'.$identity : 'ip:'.$request->ip())
                ->response(function (Request $request, array $headers) {
                    $minutes = max(1, (int) ceil($headers['Retry-After'] / 60));
                    $message = 'Try creating another circle in '.$minutes.' '.str('minute')->plural($minutes).'.';

                    return $request->expectsJson()
                        ? response()->json(['message' => $message], 429, $headers)
                        : redirect()->route('marketplace.public.social.hub', ['create_circle' => 1])
                            ->withFragment('circles')->withInput($request->only('name', 'introduction', 'visibility'))
                            ->withErrors(['circle_profile' => $message])->withHeaders($headers);
                });
        });
        RateLimiter::for('marketplace-password', fn (Request $request) => [
            Limit::perMinute(20)->by('ip:'.$request->ip()),
            Limit::perMinutes(10, 10)->by('email:'.hash('sha256', strtolower(trim(is_string($request->input('email')) ? $request->input('email') : '')))),
        ]);
        // Guests don't have an identity yet. Allow a full group of twelve to
        // confirm at once, with room for retries, and cap failed attempts.
        RateLimiter::for('mm-confirm-link', static fn (Request $request) => [
            Limit::perMinute(24)->by('network:'.$request->ip()),
            Limit::perMinute(10)->by('failed:'.$request->ip())->after(static fn ($response) => ! $response->isRedirection()),
        ]);
        RateLimiter::for('marketplace-sign-in-links', function (Request $request) {
            $joinPath = $request->routeIs('marketplace.public.join.submit') ? $request->route('path') : null;
            $response = static function (Request $request, array $headers, bool $recipientLimited = false) use ($joinPath) {
                $minutes = max(1, (int) ceil($headers['Retry-After'] / 60));
                $wait = 'Try again in '.$minutes.' '.str('minute')->plural($minutes).'.';
                $context = [...$request->only(['role', 'maker', 'follow', 'claim_market', 'action', 'security']),
                    ...MemberSession::makerClaimIntent($request->only('role', 'claim_maker')),
                    ...MemberSession::shopperIntent($request->only(MemberSession::SHOPPER_DESTINATIONS))];
                $retryUrl = match (true) {
                    $joinPath !== null => route('marketplace.public.join.path', ['path' => $joinPath, ...$context]),
                    $request->routeIs('marketplace.public.facebook.email.send') => route('marketplace.public.facebook.email'),
                    default => route('marketplace.public.account', [...$context, 'access' => $request->boolean('password_setup') ? 'reset' : 'email']),
                };

                return response()->view('marketplace.link-unavailable', [
                    'heading' => $recipientLimited ? 'Link already requested' : 'Try again shortly',
                    'message' => $recipientLimited ? 'Check your inbox for the latest link. '.$wait : 'This network has reached its link limit. '.$wait,
                    'retryUrl' => $retryUrl,
                    'retryLabel' => $joinPath !== null ? 'Back to sign-up' : 'Back to sign-in',
                ], 429, $headers)->header('Cache-Control', 'private, no-store');
            };

            // Give sign-ups at a market room to share Wi-Fi while keeping retries bounded per inbox.
            $network = $joinPath !== null ? 'join-ip:' : 'sign-in-ip:';
            $limits = [Limit::perMinutes(10, $joinPath !== null ? 12 : 3)->by($network.$request->ip())->response($response)];
            $email = $request->input('email');
            if (is_string($email) && trim($email) !== '') {
                $limits[] = Limit::perMinutes(10, 3)->by('email:'.hash('sha256', strtolower(trim($email))))
                    ->response(fn (Request $request, array $headers) => $response($request, $headers, true));
            }

            return $limits;
        });
        MarketingReviewHistory::observe(MarketingReviewHistoryObserver::class);
        MarketingProfile::observe(MarketingProfileWorkflowObserver::class);
        \App\Models\MessagingConversationMessage::observe(\App\Observers\MarketingDeskObserver::class);
        \App\Models\CustomerExternalProfile::observe(\App\Observers\MarketingDeskObserver::class);
        MarketingProfile::observe(\App\Observers\MarketingDeskObserver::class);
        FieldServiceJob::observe(FieldServiceJobWorkflowObserver::class);
        FieldServiceTask::observe(FieldServiceTaskWorkflowObserver::class);

        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null
        );

        $this->registerAuthorizationGates();
    }

    protected function registerAuthorizationGates(): void
    {
        Gate::define('manage-landlord-commercial', function (User $user): bool {
            if ($user->getAttribute('is_active') === false) {
                return false;
            }

            $role = strtolower(trim((string) ($user->role ?? '')));
            $allowedRoles = collect((array) config('tenancy.landlord.operator_roles', ['admin']))
                ->map(fn (mixed $candidate): string => strtolower(trim((string) $candidate)))
                ->filter()
                ->values()
                ->all();
            if ($allowedRoles === []) {
                $allowedRoles = ['admin'];
            }

            if (! in_array($role, $allowedRoles, true)) {
                return false;
            }

            $allowedEmails = collect((array) config('tenancy.landlord.operator_emails', []))
                ->map(fn (mixed $candidate): string => strtolower(trim((string) $candidate)))
                ->filter()
                ->values()
                ->all();

            if ($allowedEmails === []) {
                return true;
            }

            $email = strtolower(trim((string) ($user->email ?? '')));

            return $email !== '' && in_array($email, $allowedEmails, true);
        });

        Gate::define('view-tenant-module-store', function (User $user, ?int $tenantId = null): bool {
            if ($user->getAttribute('is_active') === false || $tenantId === null) {
                return false;
            }

            return $user->tenants()->whereKey($tenantId)->exists();
        });

        Gate::define('mutate-tenant-module-store', function (User $user, ?int $tenantId = null): bool {
            if ($user->getAttribute('is_active') === false || ! $user->canAccessMarketing() || $tenantId === null) {
                return false;
            }

            return $user->tenants()->whereKey($tenantId)->exists();
        });

        Gate::define('use-global-search', function (User $user): bool {
            return $user->getAttribute('is_active') !== false;
        });
    }
}
