<?php

use App\Jobs\ReleaseDueAutomationWorkflowRunItemsJob;
use App\Models\TenantWholesaleSetting;
use App\Services\FieldService\WorkspaceAssetService;
use App\Services\Marketplace\MarketplacePayoutCalendar;
use App\Services\Wholesale\WholesaleSuggestionGenerator;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('stock:sync')->everyMinute()->withoutOverlapping(5)->runInBackground();

// Only owner-reviewed original Square readers are enrolled; a connection grant alone never enables source polling.
Schedule::command('customer-sources:sync-square --limit=500')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->runInBackground();

// Drain default queued profile/order jobs even if a daemon worker is not running.
Schedule::command('queue:work database --queue=default --stop-when-empty --tries=1 --sleep=1 --timeout=120')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->runInBackground();

// Polling is the fallback for delayed/missed customers/merge webhooks. The
// coordinator is idempotent, so a webhook and this poller may safely overlap.
Schedule::command('marketing:reconcile-pending-customer-merges', ['--limit' => 25])
    ->everyMinute()
    ->withoutOverlapping(10)
    ->runInBackground();

// Liveness heartbeat: proves the scheduler cron itself is running. Web requests check
// its freshness (see EvaluateSchedulerHeartbeat) so a stopped cron becomes detectable.
Schedule::command('scheduler:heartbeat')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->runInBackground();

// A data-free information_schema signature catches unexpected live DDL. It is
// intentionally read-only and shares the existing Forge scheduler heartbeat.
Schedule::command('schema:fingerprint')
    ->dailyAt('03:10')
    ->withoutOverlapping(20)
    ->runInBackground();

// Shopify webhook subscription drift audit for BOTH storefronts (non-destructive;
// repair is manual). Auditing wholesale too keeps its real-time order webhooks healthy.
foreach (['retail', 'wholesale'] as $shopifyStoreKey) {
    Schedule::command('shopify:webhooks:verify', [
        '--store' => $shopifyStoreKey,
    ])
        ->dailyAt('01:35')
        ->withoutOverlapping(60)
        ->runInBackground();
}

// Keep Shopify order snapshots fresh for BOTH storefronts (retail: theforestrystudio.com,
// wholesale: modernforestrywholesale.com) so their orders import automatically.
// Scheduled per-store on purpose: the no-arg import only covers active_store_keys
// (retail by default), which would silently skip wholesale entirely.
foreach (['retail', 'wholesale'] as $shopifyStoreKey) {
    Schedule::command('shopify:import-orders', [
        '--store' => $shopifyStoreKey,
        '--days' => 14,
        '--status' => 'any',
        '--limit' => 250,
    ])
        ->everyThirtyMinutes()
        ->withoutOverlapping(120)
        ->runInBackground();
}

// Surface stale/stopped Shopify order imports per store (expired token, broken cron,
// revoked scopes) as integration health alerts, and auto-clear them when imports resume.
Schedule::command('shopify:import-health', [
    '--stale-after' => 90,
])
    ->hourlyAt(15)
    ->withoutOverlapping(30)
    ->runInBackground();

// Refresh only evidence-based wholesale reorder/risk suggestions. The command
// reads through WholesaleQualifiedOrderScope, so retail and ambiguous legacy
// records cannot influence the queue.
Schedule::call(function (): void {
    $generator = app(WholesaleSuggestionGenerator::class);
    TenantWholesaleSetting::query()
        ->whereNotNull('confirmed_at')
        ->orderBy('tenant_id')
        ->pluck('tenant_id')
        ->each(fn ($tenantId) => $generator->refresh((int) $tenantId));
})
    ->name('wholesale:suggestions:refresh-active-tenants')
    ->dailyAt('06:15')
    ->timezone('America/New_York')
    ->withoutOverlapping(60);

Schedule::call(function (): void {
    TenantWholesaleSetting::query()->whereNotNull('confirmed_at')->with('tenant')->get()
        ->each(function ($setting): void {
            if ($setting->tenant) {
                Artisan::call('wholesale:refresh-reporting', ['--tenant' => $setting->tenant->slug]);
            }
        });
})
    ->name('wholesale:reporting:refresh-active-tenants')
    ->everyThirtyMinutes()
    ->withoutOverlapping(25);

// Owner-requested internal outreach list. Customer buttons open personal drafts;
// this command never sends customer outreach. Keep the schedule in Eastern time.
Schedule::command('wholesale:send-outreach-digest', [
    '--tenant' => 'modern-forestry',
    '--email' => 'info@theforestrystudio.com',
])
    ->weeklyOn(1, '08:00')
    ->timezone('America/New_York')
    ->withoutOverlapping(60)
    ->runInBackground();

// Reconcile click->order attributions after order imports and webhook drift.
Schedule::command('marketing:sync-message-order-attributions', [
    '--days' => 14,
])
    ->everyThirtyMinutes()
    ->withoutOverlapping(120)
    ->runInBackground();

Schedule::command('marketing:sync-google-business-reviews')
    ->everyFifteenMinutes()
    ->withoutOverlapping(30)
    ->runInBackground();

// Bound integration-health event volume by pruning old resolved records.
Schedule::command('integration-health:prune')
    ->dailyAt('02:20')
    ->withoutOverlapping(30)
    ->runInBackground();

// Location data is intentionally short-lived. Each tenant setting is capped at
// 30 days and this command permanently removes points past that retention limit.
Schedule::command('fleet-tracking:prune-location-points')
    ->dailyAt('02:35')
    ->withoutOverlapping(20)
    ->runInBackground();

Schedule::command('marketing:process-tenant-rewards-reminders', [
    '--limit' => 200,
])
    ->hourlyAt(10)
    ->withoutOverlapping(120)
    ->runInBackground();

Schedule::command('marketing:send-tenant-rewards-finance-reports')
    ->dailyAt('06:10')
    ->withoutOverlapping(120)
    ->runInBackground();

Schedule::command('marketing:send-modern-forestry-scent-quiz-report')
    ->weeklyOn(1, '08:15')
    ->withoutOverlapping(120)
    ->runInBackground();

Schedule::command('marketing:send-weekly-rewards-wishlist-summary', [
    '--tenant' => 'modern-forestry',
    '--email' => 'info@theforestrystudio.com',
    '--days' => 7,
    '--calendar-week' => true,
])
    ->weeklyOn(1, '08:00')
    ->timezone('America/New_York')
    ->withoutOverlapping(120)
    ->runInBackground();

// Detect imported BSF-tagged Shopify orders into the review queue. A purchased
// label cost must be verified before an order can be approved for invoicing.
Schedule::command('modern-forestry:detect-fundraiser-orders')
    ->hourlyAt(40)
    ->withoutOverlapping(30)
    ->runInBackground();

// The first-of-month job prepares a review package only. Staff explicitly
// creates the QuickBooks invoice and sends it from the Fundraising desk.
Schedule::command('modern-forestry:prepare-fundraiser-monthly-packages')
    ->monthlyOn(1, '09:00')
    ->timezone('America/New_York')
    ->withoutOverlapping(30)
    ->runInBackground();

Schedule::command('operator:send-weekly-snapshot')
    ->weeklyOn(1, '08:00')
    ->timezone('America/New_York')
    ->withoutOverlapping(30)
    ->runInBackground();

Schedule::command('marketing:send-modern-forestry-bag-reminders', [
    '--tenant' => 1,
    '--limit' => 100,
])
    ->hourlyAt(25)
    ->withoutOverlapping(120)
    ->runInBackground();

// Native Everbranch replacement for Happy Birthday: issue the annual reward
// at the prior 10:00 AM cadence, then send one consent-gated reminder only
// for unredeemed expiring code rewards. Each delivery is idempotent.
Schedule::command('marketing:issue-birthday-rewards', [
    '--tenant-id' => 1,
    '--limit' => 500,
])
    ->dailyAt('10:00')
    ->timezone('America/New_York')
    ->withoutOverlapping(120)
    ->runInBackground();

Schedule::command('marketing:send-birthday-followups', [
    '--tenant-id' => 1,
    '--limit' => 500,
])
    ->dailyAt('10:15')
    ->timezone('America/New_York')
    ->withoutOverlapping(120)
    ->runInBackground();

// Zap-style internal workflow automations (Asana -> Google Calendar, etc).
Schedule::command('automation:dispatch')
    ->everyMinute()
    ->withoutOverlapping(15)
    ->runInBackground();

// Resume delayed and retryable v2 run items from their durable checkpoints.
Schedule::job(new ReleaseDueAutomationWorkflowRunItemsJob)
    ->everyMinute()
    ->withoutOverlapping(5);

// Native event payloads are encrypted but can include customer data. Mark old
// events only after every cursor-based consumer has advanced, then retain that
// acknowledgement for a short audit/recovery window before deletion.
Schedule::command('automation:prune-domain-events')
    ->dailyAt('02:40')
    ->withoutOverlapping(30)
    ->runInBackground();

// QuickBooks remains read-only. Only tenant connections explicitly enabled by
// their owner are included, and each connection also has its own cache lock.
Schedule::command('quickbooks:sync-enabled')
    ->hourlyAt(35)
    ->withoutOverlapping(55)
    ->runInBackground();

Schedule::command('quickbooks:sync-enabled', ['--full' => true])
    ->weeklyOn(0, '02:50')
    ->withoutOverlapping(240)
    ->runInBackground();

Schedule::command('field-service:send-upcoming-reminders')
    ->everyFifteenMinutes()
    ->withoutOverlapping(20)
    ->runInBackground();

Schedule::command('field-service:scan-equipment-maintenance')
    ->dailyAt('09:05')
    ->withoutOverlapping(30)
    ->runInBackground();

// Resumable document chunks are short-lived staging data. Expired sessions
// and any deterministic final file left by an interrupted promotion are safe
// to remove because completed assets use a different, durable database state.
Schedule::call(fn (): int => app(WorkspaceAssetService::class)->pruneExpiredUploads(250))
    ->name('workspace-assets:prune-expired-uploads')
    ->everyThirtyMinutes()
    ->withoutOverlapping(10);

// Give uploaded maker films a dedicated renderer even on scheduler-only installations.
Schedule::command('queue:work', [
    'maker_video', '--queue' => 'maker-video', '--stop-when-empty',
    '--max-jobs' => 1, '--tries' => 2, '--sleep' => 1, '--timeout' => 7200,
])->name('marketplace:render-maker-video')->everyMinute()->withoutOverlapping(125)->runInBackground()
    ->when(function () {
        if (! config('marketplace.enabled')) {
            return false;
        }
        $config = config('queue.connections.maker_video');
        $jobs = \Illuminate\Support\Facades\DB::connection($config['connection'])->table($config['table'])->where('queue', $config['queue']);

        return (clone $jobs)->where('available_at', '<=', now()->timestamp)
            ->where(fn ($q) => $q->whereNull('reserved_at')->orWhere('reserved_at', '<=', now()->timestamp - $config['retry_after']))
            ->exists();
    });

Schedule::call(fn (): int => app(\App\Services\Marketplace\MakerVideoUploads::class)->prune())
    ->name('marketplace:prune-staged-videos')
    ->everyThirtyMinutes()
    ->withoutOverlapping(10);

// Accepted contract allowances reset by calendar month. Once a period closes,
// create one auditable Stripe invoice for any metered overage and link it back
// to the immutable usage periods so retries cannot bill the same usage twice.
Schedule::command('messaging:invoice-closed-usage', ['--send' => true])
    ->dailyAt('09:15')
    ->withoutOverlapping(30)
    ->runInBackground();

Schedule::command('mailboxes:sync')
    ->everyMinute()
    ->when(fn (): bool => (bool) config('mailbox.direct_enabled'))
    ->withoutOverlapping(10)
    ->runInBackground();

Schedule::command('ai:invoice-closed-usage', ['--send' => true])
    ->dailyAt('09:20')
    ->withoutOverlapping(30)
    ->runInBackground();

\Illuminate\Support\Facades\Schedule::command('trajectory:refresh --notify')->dailyAt('13:00')->withoutOverlapping();
Schedule::command('trajectory:refresh-plaid')->hourly()->withoutOverlapping()->runInBackground();
\Illuminate\Support\Facades\Schedule::command('trajectory:sync-simplefin')->everyFifteenMinutes()->withoutOverlapping(10);

Schedule::command('wholesale:deliver-applications')->everyMinute()->withoutOverlapping(10)->runInBackground();

Schedule::command('trajectory:review-emails')->everyFifteenMinutes()->withoutOverlapping(10);

// Uses the existing scheduler and queue infrastructure; collection gates are
// evaluated again at processing time rather than when a delivery was accepted.
Schedule::command('highlevel:fleet-maintain')->everyFiveMinutes()->withoutOverlapping();

Schedule::command('highlevel:fleet-reconcile')->hourly()->withoutOverlapping();

Schedule::command('soccer:process')->everyMinute()->withoutOverlapping(5)->runInBackground();

// Reconciles only explicitly versioned native Website attempts. Never enables commerce.
Schedule::command('website:reconcile-payments')->everyFiveMinutes()->withoutOverlapping(10)->runInBackground();
Schedule::command('website:reconcile-domains --limit=20')->everyMinute()->withoutOverlapping(15)->runInBackground();
Schedule::command('billing:reconcile-self-service')->everyFiveMinutes()->withoutOverlapping(10)->runInBackground();
// Rollout gates and customer/source proof remain mandatory for each due pilot charge.
// Existing accepted provider objects are reconciled independently of new collection.
Schedule::command('subscriptions:pilot-process --collect --reconcile')->everyFiveMinutes()->withoutOverlapping(10)->runInBackground();
Schedule::command('subscriptions:replacement-process --collect --reconcile')->everyFiveMinutes()->withoutOverlapping(10)->runInBackground();
Schedule::command('subscriptions:replacement-process --tax-preflight')->everyMinute()->withoutOverlapping(5)->runInBackground();
Schedule::command('payments:health')->everyFifteenMinutes()->withoutOverlapping(10)->runInBackground();
Schedule::command('website:reconcile-shipments')->everyFiveMinutes()->withoutOverlapping(10)->runInBackground();
Schedule::command('website:dispatch-order-notifications')->everyMinute()->withoutOverlapping(10)->runInBackground();

Artisan::command('bud:send-ended-transcripts', function (): void {
    app(\App\Services\Bud\PublicBudTranscriptNotifications::class)->sendDue();
})->purpose('Send completed public Bud conversation transcripts');
Schedule::command('bud:send-ended-transcripts')->everyMinute()->withoutOverlapping(10)->runInBackground();

\Illuminate\Support\Facades\Schedule::command('marketing:dispatch-desk')->everyMinute()->withoutOverlapping();

// Retention also applies while the paid AI runtime is disabled.
Schedule::command('team:sync-operations')->everyMinute()->when(fn () => (bool) config('team_operations.enabled'))->withoutOverlapping(5);
Schedule::command('team:refresh-event-performance')->everyMinute()->when(fn () => (bool) config('team_operations.enabled'))->withoutOverlapping(5);
Schedule::command('queue:work', ['event_performance', '--queue' => 'event-performance', '--stop-when-empty', '--tries' => 2, '--sleep' => 1, '--timeout' => 600])
    ->everyMinute()->when(fn () => (bool) config('team_operations.enabled'))->withoutOverlapping(15)->runInBackground();
Schedule::command('team:remind-operations')->everyMinute()->when(fn () => (bool) config('team_operations.enabled'))->withoutOverlapping(5);

Schedule::command('ai-branch:prune --apply')->dailyAt('03:40')->withoutOverlapping(20);

// Read-only provider reconciliation continues for accepted events while checkout is off.
Schedule::call(fn () => app(\App\Services\Marketplace\TextEnrollment::class)->run())
    ->name('marketplace:text-confirmations')->everyFiveMinutes()->withoutOverlapping()->when(fn () => config('marketplace.enabled') && (config('marketplace_alerts.sms_enabled') || \App\Services\Marketplace\ReminderChannels::enabled('day_before_sms')));
Schedule::call(fn () => app(\App\Services\Marketplace\ActivityEmails::class)->run(app(\App\Services\Marketplace\MarketplaceEventAlerts::class)))
    ->name('marketplace:activity-emails')->everyFiveMinutes()->withoutOverlapping()->when(fn () => config('marketplace.enabled') && config('marketplace_alerts.email_enabled'));
Schedule::call(fn () => app(\App\Services\Marketplace\MarketplaceEventAlerts::class)->run())
    ->name('marketplace:event-alerts')->everyFifteenMinutes()->withoutOverlapping()->when(fn () => config('marketplace.enabled') && (config('marketplace_alerts.email_enabled') || config('marketplace_alerts.sms_enabled') || \App\Services\Marketplace\ReminderChannels::scheduled()));

Schedule::call(fn () => app(\App\Services\Marketplace\MarketRoleTexts::class)->run())
    ->name('marketplace:market-texts')->everyFiveMinutes()->withoutOverlapping()->when(fn () => config('marketplace.enabled') && (config('marketplace_alerts.sms_enabled') || \App\Services\Marketplace\ReminderChannels::enabled('day_before_sms')));
Schedule::call(fn () => app(\App\Services\Marketplace\OrderUpdateTexts::class)->run())
    ->name('marketplace:order-texts')->everyFiveMinutes()->withoutOverlapping()->when(fn () => config('marketplace.enabled') && config('marketplace_alerts.sms_enabled'));
Schedule::command('marketplace:order-emails')->everyMinute()->withoutOverlapping(5)->runInBackground()
    ->when(fn () => config('marketplace.enabled') && config('marketplace-mail.order_updates_enabled'));

Schedule::command('marketplace:market-mondays')->hourlyAt(5)->mondays()->between('08:00', '17:59')->timezone('America/New_York')->withoutOverlapping(60)->when(fn () => config('marketplace.enabled') && config('marketplace.monday_delivery'));
Schedule::command('marketplace:booth-reconcile')->everyFiveMinutes()->withoutOverlapping(20)->when(fn () => config('marketplace.enabled') && config('marketplace.booth_invoices'));
Schedule::command('marketplace:vendor-reminders')->everyFifteenMinutes()->withoutOverlapping()->when(fn () => config('marketplace.enabled'));

Schedule::command('marketplace:event-pickups')->everyFiveMinutes()->withoutOverlapping(15)->runInBackground();
Schedule::call(function (): void {
    \App\Models\Marketplace\Operation::where('kind', 'mm_support_alert')->where('status', 'pending')->orderBy('id')->limit(50)->pluck('id')
        ->each(fn ($id) => \App\Jobs\NotifyMarketplaceSupport::dispatch($id));
    app(\App\Services\Marketplace\MarketplaceSupportSms::class)->reconcile();
})->name('marketplace:notify-support')->everyFiveMinutes()->withoutOverlapping()->when(fn () => config('marketplace.enabled'));

Schedule::call(function (): void {
    \App\Models\Marketplace\Operation::where('kind', 'mm_direct_commission')->where('status', 'pending')->chunkById(100, function ($rows): void {
        foreach ($rows as $notice) {
            try {
                app(\App\Services\Marketplace\ShopifyChannelCommission::class)->reconcile($notice->id);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }
    });
})->name('marketplace:shopify-commissions')->everyFiveMinutes()->withoutOverlapping();

Schedule::call(fn () => app(\App\Services\Marketplace\ChannelPrivacy::class)->prune())
    ->name('marketplace:shopify-channel-privacy')->dailyAt('03:25')->when(fn () => config('marketplace.enabled'))->withoutOverlapping();

Artisan::command('marketplace:fedex-tracking', function () {
    $count = app(\App\Services\Marketplace\MarketplaceLabels::class)->refreshTracking();
    $this->info('Verified '.$count.' FedEx shipment updates.');
})->purpose('Refresh confirmed FedEx handoffs with read-only provider requests');

Schedule::command('marketplace:fedex-tracking')->everyFifteenMinutes()->withoutOverlapping(10)->runInBackground()
    ->when(fn () => \App\Services\Marketplace\MarketplaceLabels::trackingEnabled());

Schedule::command('marketplace:deliver-maker-orders')->everyFiveMinutes()->withoutOverlapping(10)->runInBackground();
Schedule::call(function (): void {
    if (config('marketplace.enabled')) {
        \Illuminate\Support\Facades\DB::table('marketplace_local_ad_visits')->where('day', '<', now(config('marketplace.timezone'))->subDays(2)->toDateString())->delete();
    }
})->name('marketplace:prune-local-ad-visits')->dailyAt('03:15')->withoutOverlapping();
Schedule::command('marketplace:reconcile --limit=25')->everyFiveMinutes()->withoutOverlapping(10)->runInBackground();
Schedule::command('marketplace:process-cards')->everyMinute()->withoutOverlapping(5)->runInBackground();
Schedule::command('marketplace:recover-shopify-stock')->everyMinute()->withoutOverlapping(5)->runInBackground();
Schedule::command('marketplace:sync-squarespace --recover-only')->everyMinute()
    ->when(fn () => config('marketplace.squarespace.enabled') && now()->minute % 5 !== 0)->withoutOverlapping(10)->runInBackground();
Schedule::command('marketplace:sync-squarespace')->everyFiveMinutes()
    ->when(fn () => config('marketplace.squarespace.enabled'))->withoutOverlapping(20)->runInBackground();
Schedule::command('marketplace:check-funds')->everyFifteenMinutes()->withoutOverlapping(20)->runInBackground()
    ->when(fn () => config('marketplace.enabled') && config('marketplace.stripe_platform.enabled')
        && (config('marketplace.stripe_platform.live') || filled(config('marketplace.treasury.account_id'))));

Schedule::command('marketplace:settle-makers')->everyFifteenMinutes()->timezone(MarketplacePayoutCalendar::ZONE)
    ->when(fn () => config('marketplace.stripe_platform.automatic_payouts') && MarketplacePayoutCalendar::scheduled(now()))
    ->withoutOverlapping()->runInBackground();
Schedule::command('marketplace:reconcile-maker-payouts')->everyThirtyMinutes()
    ->when(fn () => config('marketplace.stripe_platform.enabled'))->withoutOverlapping()->runInBackground();

Schedule::call(function (): void {
    \App\Models\Marketplace\Operation::where('kind', 'mm_direct_store_install')->whereIn('status', ['connected', 'preview'])->select('id')->chunkById(100, function ($rows): void {
        foreach ($rows as $row) {
            \App\Jobs\SyncDirectShopifyCatalog::dispatch($row->id);
        }
    });
    \App\Models\Marketplace\ChannelVariant::whereNull('channel_installation_id')->where(fn ($query) => $query->whereNull('checked_at')->orWhere('checked_at', '<', now()->subMinutes(20)))
        ->select('id')->chunkById(150, function ($rows): void {
            foreach ($rows as $row) {
                \App\Jobs\RefreshMarketplaceChannelVariant::dispatch($row->id);
            }
        });
})->name('marketplace:refresh-selected-catalog')->everyFiveMinutes()->when(fn () => (bool) config('marketplace.enabled'))->withoutOverlapping();

// Default off; only recovers never-submitted durable platform email intents.
Schedule::command('email:ses-platform-dispatch')->everyMinute()->withoutOverlapping(5)->runInBackground();
Schedule::command('queue:work', [
    (string) config('ses_migration.platform_queue_connection', 'database'),
    '--queue' => (string) config('ses_migration.platform_queue', 'ses-platform'),
    '--stop-when-empty' => true, '--tries' => 0, '--sleep' => 1, '--timeout' => 35,
])->everyMinute()->when(fn (): bool => (bool) config('ses_migration.platform_enabled'))->withoutOverlapping(10)->runInBackground();

// Bounds anonymous Facilities voice calls independently of browser teardown.
Artisan::command('campus-facilities:expire-voice', function () {
    $count = app(\App\Services\CampusFacilities\LiveVoice::class)->expire(app(\App\Services\CampusFacilities\DemoStore::class));
    $this->info('Expired demo voice sessions: '.$count);
})->purpose('Close expired public Facilities demo voice calls');
Schedule::command('campus-facilities:expire-voice')->everyMinute()->withoutOverlapping(2);

\Illuminate\Support\Facades\Schedule::command('customer-sources:renew-square --limit=200')->dailyAt('00:40')->withoutOverlapping();

Schedule::command('watershed:process')->everyMinute()->withoutOverlapping(5)->runInBackground();

Schedule::call(function () {
    $stream = app(\App\Services\Marketplace\MakerLiveStream::class);
    $native = $stream->configured();
    if (! $native && ! filled(config('marketplace.youtube_read_key'))) {
        return;
    }
    $stale = \Illuminate\Support\Facades\DB::table('marketplace_studio_live_shows')->whereIn('state', ['ready', 'live', 'closing'])
        ->when(! $native, fn ($query) => $query->where('player_host', \App\Services\Marketplace\MakerYouTubeLive::HOST))
        ->where('last_seen_at', '<', now()->subMinutes(5))->orderBy('last_seen_at')->limit(20)->get();
    foreach ($stale as $show) {
        try {
            $stream->stop($show->maker_id, $show->id, true);
        } catch (\Throwable $e) {
            report($e);
        }
    }
})->name('marketplace:close-stale-live-shows')->everyFiveMinutes()->withoutOverlapping();

Schedule::call(fn () => app(\App\Services\Marketplace\NightWatchTraffic::class)->sample())
    ->name('marketplace:watch-traffic')->everyMinute()->withoutOverlapping(3)
    ->when(fn () => config('marketplace.enabled') && config('marketplace_watch.measure'));

Schedule::call(fn () => app(\App\Services\Marketplace\NightWatchAlerts::class)->sweep())
    ->name('marketplace:watch-owner')->everyFiveMinutes()->withoutOverlapping(10)
    ->when(fn () => config('marketplace.enabled') && (config('marketplace_watch.urgent') || config('marketplace_watch.daily')));

Schedule::call(fn () => app(\App\Services\Marketplace\NightWatchDot::class)->watch())
    ->name('marketplace:watch-strategy')->hourly()->withoutOverlapping(5)
    ->when(fn () => config('marketplace.enabled') && config('marketplace_watch.ai'));
