<?php

use App\Support\Auth\HomeRedirect;
use App\Support\Diagnostics\ShopifyEmbeddedCsrfDiagnostics;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\FrameGuard;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->remove(FrameGuard::class);
        $middleware->prepend(\App\Http\Middleware\WebsiteDomainRelay::class);
        // A verified discovery alias must stop before routing, tenant selection and session creation.
        $middleware->append(\App\Http\Middleware\MarketplaceBasketAlias::class);
        // WebRTC SDP is line-oriented and its final CRLF is significant. Leave
        // other requests on Laravel's normal TrimStrings behavior.
        $middleware->replace(
            \Illuminate\Foundation\Http\Middleware\TrimStrings::class,
            \App\Http\Middleware\PreserveFieldLiveSdp::class,
        );
        $middleware->web(prepend: [
            \App\Http\Middleware\ProfileShopifyEmbeddedRequest::class,
            \App\Http\Middleware\ResolveHostTenantContext::class,
            \App\Http\Middleware\EnforceCanonicalRuntimeHost::class,
        ]);
        // Runs after the response (terminate), throttled — detects a stopped scheduler cron.
        $middleware->web(append: [
            \App\Http\Middleware\ScopeSelfServiceTrialRequests::class,
            \App\Http\Middleware\PreventSensitiveResponseCaching::class,
            \App\Http\Middleware\EvaluateSchedulerHeartbeat::class,
        ]);
        $middleware->validateCsrfTokens(except: [
            'shopify/app/api/dashboard/candle-cash-reminders',
            'shopify/app/api/rewards/earn/*',
            'shopify/app/api/rewards/redeem/*',
            'shopify/app/wholesale/applications/*/approve',
            'shopify/app/wholesale/applications/*/reject',
            'shopify/app/wholesale/applications/*/resend-activation',
        ]);

        $middleware->redirectUsersTo(function (Request $request): string {
            return HomeRedirect::pathFor($request->user());
        });

        $middleware->api(prepend: [\App\Http\Middleware\FieldWebSession::class]);
        $middleware->api(append: [\App\Http\Middleware\ScopeSelfServiceTrialRequests::class]);
        $middleware->appendToPriorityList(\Illuminate\Auth\Middleware\Authenticate::class, \App\Http\Middleware\ScopeSelfServiceTrialRequests::class);

        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureUserRole::class,
            'landlord.operator' => \App\Http\Middleware\EnsureLandlordOperator::class,
            'marketing.storefront.verify' => \App\Http\Middleware\VerifyMarketingStorefrontRequest::class,
            'tenant.access' => \App\Http\Middleware\EnsureTenantAccess::class,
            'auth.tenant.context' => \App\Http\Middleware\ResolveAuthTenantContext::class,
            'module' => \App\Http\Middleware\EnsureModuleAccess::class,
            'mobile.tenant' => \App\Http\Middleware\EnsureMobileTenantAccess::class,
            'shopify.embedded.surface' => \App\Http\Middleware\EnforceShopifyEmbeddedSurface::class,
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (InvalidSignatureException $exception, Request $request) {
            if (! $request->routeIs('verification.confirm', 'self-service.verify')) {
                return null;
            }

            if ($request->expectsJson()) {
                return response()->json(['message' => 'This verification link has expired or changed.'], 403)
                    ->header('Cache-Control', 'no-store, private');
            }

            // An invalid URL cannot identify an account. Recovery uses only
            // the current session, or asks the visitor to sign in first.
            return response()->view('onboarding.verification-link-expired', [
                'canResend' => $request->user()?->is_active && ! $request->user()->hasVerifiedEmail(),
            ], 403)->header('Cache-Control', 'no-store, private');
        });

        $exceptions->dontFlash(['api_token', 'admin_token', 'storefront_token', 'admin_access_token', 'storefront_access_token', 'webhook_secret', 'payment_method_token', 'braintree_public_key', 'reward_redemption', 'setup_token', 'authenticator_code']);
        $exceptions->respond(function (\Symfony\Component\HttpFoundation\Response $response, Throwable $exception, Request $request) {
            if ($response->getStatusCode() !== 419
                || ! $request->isMethod('POST')
                || $request->expectsJson()) {
                return $response;
            }

            // A second tab or the mail browser can finish signing in before this form posts.
            // Reject the POST. A clean GET resolves ownership again, including an already active session.
            if ($request->routeIs('marketplace.public.password.login', 'marketplace.public.account.link',
                'marketplace.public.account.consume', 'marketplace.public.oauth.start', 'marketplace.public.facebook.email.send')
                && $request->input('role') === 'customer'
                && is_string($return = $request->input('return_to'))
                && preg_match('/^(?:orders|receipt-[1-9][0-9]{0,17}|pickup-[1-9][0-9]{0,17}-[1-9][0-9]{0,17})$/D', $return)) {
                return redirect()->to(route('marketplace.public.account', [
                    'role' => 'customer', 'return_to' => $return, 'sign_in_expired' => 1,
                ], false), 303)->header('Cache-Control', 'private, no-store');
            }

            if ($request->routeIs('marketplace.public.reviews.store', 'marketplace.public.reviews.draft') && config('marketplace.product_reviews')) {
                // Open a fresh form after an expired session. Keep the failed POST out of session storage.
                return redirect()->to(route('marketplace.public.reviews.show', [
                    $request->route('orderId'), $request->route('lineId'),
                    'edit' => $request->routeIs('marketplace.public.reviews.store') && $request->has('revision') ? 1 : null,
                ], false), 303)
                    ->header('Cache-Control', 'private, no-store');
            }

            if ($request->routeIs('marketplace.public.account.shop-again') && config('marketplace.shop_again')
                && preg_match('/^[1-9][0-9]{0,17}$/D', (string) $request->route('id'))) {
                // Discard the rejected form. The fresh GET checks ownership and rebuilds every offer.
                return redirect()->to(route('marketplace.public.account.shop-again', [
                    'id' => $request->route('id'), 'session_expired' => 1,
                ], false), 303)->header('Cache-Control', 'no-store, private');
            }

            if (! $request->routeIs('proposals.unlock', 'proposals.accept', 'proposals.checkout')
                || ! in_array(strtolower($request->getHost()), (array) config('evergrove.hosts', []), true)) {
                return $response;
            }

            // Reject the stale POST. Never replay a signature or payment;
            // a new GET supplies a fresh session and CSRF token.
            return redirect()->to(route('proposals.show', [
                'token' => $request->route('token'),
                'session_expired' => 1,
            ], false), 303)->header('Cache-Control', 'no-store, private');
        });

        $exceptions->render(function (TokenMismatchException $e, Request $request) {
            if (! $request->isMethod('post') || ! $request->routeIs('field-service.fleet-tracking.settings.update')) {
                return null;
            }

            return redirect()->route('field-service.fleet-tracking.index')
                ->withInput($request->except(['_token', 'approval_confirmed']))
                ->withErrors(['session' => 'Your page was refreshed for security. Review the restored details and press Save again.']);
        });

        $exceptions->report(function (Throwable $e): void {
            try {
                $request = request();

                if (! ShopifyEmbeddedCsrfDiagnostics::shouldLog($request, $e)) {
                    return;
                }

                Log::warning('shopify.embedded.csrf.exception', ShopifyEmbeddedCsrfDiagnostics::forRequest($request, [
                    'exception_class' => get_class($e),
                    'exception_message' => $e->getMessage(),
                    'csrf_exception_source' => $e instanceof TokenMismatchException
                        ? 'middleware'
                        : (($e instanceof HttpExceptionInterface && $e->getStatusCode() === 419) ? 'http_419' : 'other'),
                ]));
            } catch (Throwable $diagError) {
                Log::error('ShopifyEmbeddedCsrfDiagnosticsLoggerFailed', [
                    'error' => $diagError->getMessage(),
                    'file' => $diagError->getFile(),
                    'line' => $diagError->getLine(),
                ]);
            }
        });

        $exceptions->report(function (Throwable $e): void {
            try {
                $request = request();
                if (! $request || ! $request->is('retail/plan')) {
                    return;
                }

                $queue = strtolower(trim((string) $request->query('queue', 'retail')));
                $allowedQueues = ['retail', 'wholesale', 'markets'];
                $checks = [];

                $checks[] = [
                    'label' => '01 route path is /retail/plan',
                    'status' => 'pass',
                    'detail' => 'path='.$request->path(),
                ];
                $checks[] = [
                    'label' => '02 queue query value is valid',
                    'status' => in_array($queue, $allowedQueues, true) ? 'pass' : 'not_pass',
                    'detail' => 'queue='.($queue !== '' ? $queue : '(empty)'),
                ];
                $checks[] = [
                    'label' => '03 route conflict with ?queue=markets',
                    'status' => 'pass',
                    'detail' => 'No route conflict; query string changes component mode, not route match.',
                ];

                $safe = function (callable $fn) {
                    try {
                        return $fn();
                    } catch (Throwable $t) {
                        return 'check_failed: '.class_basename($t).': '.$t->getMessage();
                    }
                };

                $checks[] = [
                    'label' => '04 retail.plan route registered',
                    'status' => ($safe(fn () => Route::has('retail.plan')) === true) ? 'pass' : 'not_pass',
                    'detail' => is_string($v = $safe(fn () => Route::has('retail.plan')))
                        ? $v
                        : ('route_has='.(($v ?? false) ? 'yes' : 'no')),
                ];

                $retailTables = $safe(fn () => [
                    Schema::hasTable('retail_plans'),
                    Schema::hasTable('retail_plan_items'),
                ]);
                $checks[] = [
                    'label' => '05 retail plan tables',
                    'status' => is_array($retailTables) && $retailTables[0] && $retailTables[1] ? 'pass' : (is_array($retailTables) ? 'not_pass' : 'check'),
                    'detail' => is_array($retailTables)
                        ? 'retail_plans='.($retailTables[0] ? 'yes' : 'no').', retail_plan_items='.($retailTables[1] ? 'yes' : 'no')
                        : $retailTables,
                ];

                $queueTypeCol = $safe(fn () => Schema::hasColumn('retail_plans', 'queue_type'));
                $checks[] = [
                    'label' => '06 retail_plans.queue_type column',
                    'status' => $queueTypeCol === true ? 'pass' : ($queueTypeCol === false ? 'not_pass' : 'check'),
                    'detail' => is_bool($queueTypeCol) ? ($queueTypeCol ? 'present' : 'missing') : $queueTypeCol,
                ];

                $inventoryQtyCol = $safe(fn () => Schema::hasColumn('retail_plan_items', 'inventory_quantity'));
                $checks[] = [
                    'label' => '07 retail_plan_items.inventory_quantity',
                    'status' => $inventoryQtyCol === true ? 'pass' : ($inventoryQtyCol === false ? 'not_pass' : 'check'),
                    'detail' => is_bool($inventoryQtyCol) ? ($inventoryQtyCol ? 'present' : 'missing') : $inventoryQtyCol,
                ];

                $lookupTables = $safe(fn () => [Schema::hasTable('scents'), Schema::hasTable('sizes')]);
                $checks[] = [
                    'label' => '08 scents/sizes tables',
                    'status' => is_array($lookupTables) && $lookupTables[0] && $lookupTables[1] ? 'pass' : (is_array($lookupTables) ? 'not_pass' : 'check'),
                    'detail' => is_array($lookupTables)
                        ? 'scents='.($lookupTables[0] ? 'yes' : 'no').', sizes='.($lookupTables[1] ? 'yes' : 'no')
                        : $lookupTables,
                ];

                if ($queue === 'markets') {
                    $marketTables = $safe(fn () => [
                        Schema::hasTable('market_pour_lists'),
                        Schema::hasTable('market_pour_list_lines'),
                        Schema::hasTable('events'),
                    ]);
                    $checks[] = [
                        'label' => '09 markets tables',
                        'status' => is_array($marketTables) && $marketTables[0] && $marketTables[1] && $marketTables[2] ? 'pass' : (is_array($marketTables) ? 'not_pass' : 'check'),
                        'detail' => is_array($marketTables)
                            ? 'market_pour_lists='.($marketTables[0] ? 'yes' : 'no').', market_pour_list_lines='.($marketTables[1] ? 'yes' : 'no').', events='.($marketTables[2] ? 'yes' : 'no')
                            : $marketTables,
                    ];

                    $marketExtras = $safe(fn () => [
                        Route::has('events.index'),
                        Route::has('markets.lists.index'),
                        Schema::hasColumn('order_lines', 'wick_type'),
                    ]);
                    $checks[] = [
                        'label' => '10 markets extras (routes + wick_type)',
                        'status' => is_array($marketExtras) && $marketExtras[0] && $marketExtras[1] && $marketExtras[2] ? 'pass' : (is_array($marketExtras) ? 'not_pass' : 'check'),
                        'detail' => is_array($marketExtras)
                            ? 'events.index='.($marketExtras[0] ? 'yes' : 'no').', markets.lists.index='.($marketExtras[1] ? 'yes' : 'no').', order_lines.wick_type='.($marketExtras[2] ? 'yes' : 'no')
                            : $marketExtras,
                    ];
                } else {
                    $orderTables = $safe(fn () => [Schema::hasTable('orders'), Schema::hasTable('order_lines')]);
                    $checks[] = [
                        'label' => '09 orders/order_lines tables',
                        'status' => is_array($orderTables) && $orderTables[0] && $orderTables[1] ? 'pass' : (is_array($orderTables) ? 'not_pass' : 'check'),
                        'detail' => is_array($orderTables)
                            ? 'orders='.($orderTables[0] ? 'yes' : 'no').', order_lines='.($orderTables[1] ? 'yes' : 'no')
                            : $orderTables,
                    ];

                    $orderCols = $safe(fn () => [
                        Schema::hasColumn('orders', 'published_at'),
                        Schema::hasColumn('order_lines', 'ordered_qty'),
                        Schema::hasColumn('order_lines', 'extra_qty'),
                    ]);
                    $checks[] = [
                        'label' => '10 core order columns',
                        'status' => is_array($orderCols) && $orderCols[0] && $orderCols[1] && $orderCols[2] ? 'pass' : (is_array($orderCols) ? 'not_pass' : 'check'),
                        'detail' => is_array($orderCols)
                            ? 'orders.published_at='.($orderCols[0] ? 'yes' : 'no').', order_lines.ordered_qty='.($orderCols[1] ? 'yes' : 'no').', order_lines.extra_qty='.($orderCols[2] ? 'yes' : 'no')
                            : $orderCols,
                    ];
                }

                Log::error('RetailPlanDiagnostics', [
                    'url' => $request->fullUrl(),
                    'method' => $request->method(),
                    'route_name' => $request->route()?->getName(),
                    'user_id' => $request->user()?->id,
                    'queue' => $queue,
                    'exception_class' => get_class($e),
                    'exception_message' => $e->getMessage(),
                    'exception_file' => $e->getFile(),
                    'exception_line' => $e->getLine(),
                    'checks' => $checks,
                ]);
            } catch (Throwable $diagError) {
                Log::error('RetailPlanDiagnosticsLoggerFailed', [
                    'error' => $diagError->getMessage(),
                    'file' => $diagError->getFile(),
                    'line' => $diagError->getLine(),
                ]);
            }
        });
    })->create();
