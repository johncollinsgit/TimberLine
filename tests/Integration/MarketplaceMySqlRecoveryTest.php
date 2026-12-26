<?php

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class);

it('repairs interrupted Squarespace ownership indexes and preserves the original grant', function () {
    $db = DB::connection();
    if ($db->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Requires disposable MySQL.');
    }
    if (! app()->environment('testing') || ! preg_match('/(^|_)(ci|test|testing)(_|$)/i', $db->getDatabaseName())
        || ! in_array($db->getConfig('host'), ['127.0.0.1', 'localhost'], true)) {
        throw new RuntimeException('Refusing Squarespace recovery outside disposable local MySQL.');
    }

    $migration = require database_path('migrations/2026_12_26_181000_create_marketplace_squarespace_stores.php');
    $migration->up();
    $table = 'marketplace_squarespace_stores';
    $row = ['maker_id' => 9412601, 'website_id' => 'testsite1', 'name' => 'Test site', 'status' => 'connected',
        'access_token' => 'encrypted-test-access', 'refresh_token' => 'encrypted-test-refresh', 'revision' => 2];
    $id = DB::table($table)->insertGetId($row);
    try {
        $original = (array) DB::table($table)->find($id);
        foreach (['mm_sq_store_maker', 'mm_sq_store_site'] as $index) {
            Schema::table($table, fn (Blueprint $t) => $t->dropUnique($index));
            $migration->up();
            expect(Schema::hasIndex($table, $index, 'unique'))->toBeTrue();
        }
        $migration->down();
        $migration->up();
        expect((array) DB::table($table)->find($id))->toBe($original);
        expect(fn () => DB::table($table)->insert([...$row, 'maker_id' => 9412602]))->toThrow(QueryException::class);
        expect(fn () => DB::table($table)->insert([...$row, 'website_id' => 'testsite2']))->toThrow(QueryException::class);
    } finally {
        DB::table($table)->whereIn('maker_id', [9412601, 9412602])->delete();
        $migration->up();
    }
});

it('recovers both Squarespace stock mapping constraints and preserves the original variant', function (): void {
    $db = DB::connection();
    if ($db->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Requires disposable MySQL.');
    }
    if (! app()->environment('testing') || ! preg_match('/(^|_)(ci|test|testing)(_|$)/i', $db->getDatabaseName())
        || ! in_array($db->getConfig('host'), ['127.0.0.1', 'localhost'], true)) {
        throw new RuntimeException('Refusing mapping recovery outside disposable local MySQL.');
    }

    $migration = require database_path('migrations/2026_12_26_181100_create_marketplace_squarespace_variants.php');
    $migration->up();
    $table = 'marketplace_squarespace_variants';
    $row = ['store_id' => 9234567, 'listing_id' => 9345678, 'product_id' => 'product-1', 'variant_id' => 'variant-1', 'sku' => '0002', 'confirmed_at' => now()];
    DB::table($table)->insert($row);
    try {
        $before = (array) DB::table($table)->where('store_id', $row['store_id'])->sole();
        DB::statement('ALTER TABLE marketplace_squarespace_variants DROP INDEX mm_sqv_listing, DROP INDEX mm_sqv_store_variant');
        $migration->up();
        DB::statement('ALTER TABLE marketplace_squarespace_variants DROP INDEX mm_sqv_store_variant');
        $migration->up();
        $migration->down();
        $migration->up();
        expect((array) DB::table($table)->where('store_id', $row['store_id'])->sole())->toBe($before)
            ->and(Schema::hasIndex($table, 'mm_sqv_listing', 'unique'))->toBeTrue()
            ->and(Schema::hasIndex($table, 'mm_sqv_store_variant', 'unique'))->toBeTrue();
        expect(fn () => DB::table($table)->insert([...$row, 'variant_id' => 'variant-2']))->toThrow(QueryException::class);
        expect(fn () => DB::table($table)->insert([...$row, 'listing_id' => $row['listing_id'] + 1]))->toThrow(QueryException::class);
    } finally {
        DB::table($table)->where('store_id', $row['store_id'])->delete();
        $migration->up();
    }
});

it('recovers Maker Plus billing indexes after partial MySQL DDL and keeps the original consent and payment', function (): void {
    $db = DB::connection();
    if ($db->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Requires disposable MySQL.');
    }
    if (! app()->environment('testing') || ! preg_match('/(^|_)(ci|test|testing)(_|$)/i', $db->getDatabaseName())
        || ! in_array($db->getConfig('host'), ['127.0.0.1', 'localhost'], true)) {
        throw new RuntimeException('Refusing subscription recovery outside disposable local MySQL.');
    }

    $migration = require database_path('migrations/2026_12_26_100300_create_maker_plus_subscriptions.php');
    $migration->up();
    $uuid = (string) \Illuminate\Support\Str::uuid();
    $row = [
        'uuid' => $uuid, 'maker_id' => 991281, 'identity_id' => 991282, 'account_id' => 'acct_fixture',
        'livemode' => false, 'platform_fingerprint' => hash('sha256', $uuid), 'api_version' => '2026-12-16.endive',
        'price_id' => 'price_fixture', 'product_id' => 'prod_fixture', 'checkout_request' => '{"mode":"subscription"}',
        'subscription_id' => 'sub_'.$uuid, 'charge_id' => 'ch_'.$uuid, 'paid_through' => now()->addMonth(),
    ];
    $table = 'maker_plus_subscriptions';
    DB::table($table)->insert($row);
    try {
        $original = (array) DB::table($table)->where('uuid', $uuid)->sole();
        DB::statement('ALTER TABLE maker_plus_subscriptions DROP INDEX mp_subscription, DROP INDEX mp_customer, DROP INDEX mp_charge');
        $migration->up();
        $migration->down();
        $migration->up();
        expect((array) DB::table($table)->where('uuid', $uuid)->sole())->toBe($original);
        foreach (['mp_subscription', 'mp_customer', 'mp_charge'] as $index) {
            expect(Schema::hasIndex($table, $index, 'unique'))->toBeTrue();
        }
        expect(fn () => DB::table($table)->insert([...$row, 'uuid' => (string) \Illuminate\Support\Str::uuid(), 'charge_id' => null]))
            ->toThrow(\Illuminate\Database\QueryException::class);
    } finally {
        DB::table($table)->where('subscription_id', 'sub_'.$uuid)->delete();
        $migration->up();
    }
});

it('preserves Local Ad consent and aggregate counts when interrupted advertising indexes are replayed', function (): void {
    $migration = require database_path('migrations/2026_12_08_110000_create_marketplace_local_ads.php');
    $migration->up();
    $request = 93701;
    DB::table('marketplace_local_ads')->insert(['request_id' => $request, 'maker_id' => 2, 'listing_id' => 3, 'revision' => (string) \Illuminate\Support\Str::uuid(), 'status' => 'approved', 'headline' => 'Fixture', 'copy' => 'Fixture copy', 'starts_on' => '2026-12-07', 'ends_on' => '2026-12-10', 'approved_by' => 12, 'reviewer_id' => 17]);
    DB::table('marketplace_local_ad_days')->insert(['request_id' => $request, 'day' => '2026-12-07', 'views' => 2, 'clicks' => 1]);
    try {
        Schema::table('marketplace_local_ads', fn (Blueprint $t) => $t->dropIndex('mm_local_ad_dates'));
        Schema::table('marketplace_local_ad_visits', fn (Blueprint $t) => $t->dropUnique('mm_local_ad_daily_viewer'));
        Schema::table('marketplace_local_ad_days', fn (Blueprint $t) => $t->dropUnique('mm_local_ad_daily_report'));
        $migration->up();
        $migration->up();
        expect(Schema::hasIndex('marketplace_local_ads', 'mm_local_ad_dates'))->toBeTrue()
            ->and(Schema::hasIndex('marketplace_local_ad_visits', 'mm_local_ad_daily_viewer'))->toBeTrue()
            ->and(Schema::hasIndex('marketplace_local_ad_days', 'mm_local_ad_daily_report'))->toBeTrue()
            ->and((int) DB::table('marketplace_local_ads')->where('request_id', $request)->value('approved_by'))->toBe(12)
            ->and((int) DB::table('marketplace_local_ad_days')->where('request_id', $request)->value('clicks'))->toBe(1);
    } finally {
        DB::table('marketplace_local_ads')->where('request_id', $request)->delete();
        DB::table('marketplace_local_ad_days')->where('request_id', $request)->delete();
    }
});

it('recovers message indexes and relationships without losing privacy choices or message history', function () {
    (require database_path('migrations/2026_10_20_120000_create_marketplace_tables.php'))->up();
    (require database_path('migrations/2026_12_07_045000_create_marketplace_maker_follows.php'))->up();
    $migration = require database_path('migrations/2026_12_11_020000_create_marketplace_maker_conversations.php');
    $migration->up();
    $member = DB::table('marketplace_identities')->insertGetId(['email' => 'chat-recovery@example.test', 'active' => true]);
    $maker = DB::table('marketplace_makers')->insertGetId(['name' => 'QA Paper', 'slug' => 'recovery-paper', 'city' => 'Greenville', 'story' => 'Fixture', 'status' => 'approved']);
    $pair = ['identity_id' => $member, 'maker_id' => $maker];
    try {
        DB::table('marketplace_maker_follows')->insert($pair);
        $room = DB::table('marketplace_maker_conversations')->insertGetId([...$pair, 'stopped_at' => now()]);
        $messages = 'marketplace_maker_messages';
        $row = DB::table($messages)->insertGetId(['conversation_id' => $room, 'request_id' => (string) \Illuminate\Support\Str::uuid(), 'body' => 'fixture-ciphertext', 'from_maker' => false, 'created_at' => now()]);
        Schema::table($messages, fn (Blueprint $t) => $t->dropForeign('mm_chat_history'));
        Schema::table($messages, fn (Blueprint $t) => $t->dropUnique('mm_chat_submission'));
        $migration->up();
        $migration->up();
        $migration->down();
        expect(Schema::hasIndex($messages, 'mm_chat_submission', 'unique'))->toBeTrue()
            ->and(collect(Schema::getForeignKeys($messages))->firstWhere('columns', ['conversation_id'])['foreign_table'])->toBe('marketplace_maker_conversations')
            ->and(DB::table($messages)->where('id', $row)->value('body'))->toBe('fixture-ciphertext')
            ->and(DB::table('marketplace_maker_conversations')->where('id', $room)->value('stopped_at'))->not->toBeNull()
            ->and((bool) DB::table('marketplace_maker_follows')->where($pair)->value('share_name'))->toBeFalse();
    } finally {
        DB::table('marketplace_maker_follows')->where($pair)->delete();
        DB::table('marketplace_identities')->where('id', $member)->delete();
        DB::table('marketplace_makers')->where('id', $maker)->delete();
    }
});

it('resumes saved-event watch columns and the outbox index while retaining existing consent', function () {
    (require database_path('migrations/2026_10_20_120000_create_marketplace_tables.php'))->up();
    (require database_path('migrations/2026_10_20_140000_add_marketplace_markets_and_reporting.php'))->up();
    (require database_path('migrations/2026_12_11_000000_create_marketplace_event_alerts.php'))->up();
    $migration = require database_path('migrations/2026_12_11_030000_add_saved_event_change_alert_preferences.php');
    $saves = 'marketplace_saved_events';
    $deliveries = 'marketplace_alert_deliveries';
    $migration->up();
    Schema::table($saves, fn (Blueprint $t) => $t->dropColumn('sms_change_watch'));
    Schema::table($deliveries, fn (Blueprint $t) => $t->dropIndex('mm_alert_queued'));
    $member = DB::table('marketplace_identities')->insertGetId(['email' => 'qa-change-recovery@example.test']);
    $event = DB::table('marketplace_markets')->insertGetId(['slug' => 'qa-change-recovery', 'name' => 'Fixture', 'address' => 'Fixture',
        'starts_at' => now(), 'ends_at' => now()->addHour(), 'created_by' => 1]);
    $key = ['identity_id' => $member, 'market_id' => $event];
    try {
        DB::table($saves)->insert([...$key, 'saved_at' => now(), 'maker_ids' => '[]', 'email_change_watch' => 'existing-consent']);
        $migration->up();
        $migration->up();
        expect(DB::table($saves)->where($key)->value('email_change_watch'))->toBe('existing-consent')
            ->and(DB::table($saves)->where($key)->value('sms_change_watch'))->toBeNull()
            ->and(Schema::hasIndex($deliveries, 'mm_alert_queued'))->toBeTrue();
    } finally {
        DB::table($saves)->where($key)->delete();
        DB::table('marketplace_markets')->where('id', $event)->delete();
        DB::table('marketplace_identities')->where('id', $member)->delete();
    }
});

it('recovers a partially installed direct Shopify catalog without losing retail or channel rows', function () {
    $name = 'marketplace_channel_variants';
    (require database_path('migrations/2026_12_07_234000_create_marketplace_channel_variants_table.php'))->up();
    $migration = require database_path('migrations/2026_12_11_010000_add_direct_shopify_channel_to_variants.php');
    $row = ['shop_domain' => 'direct-recovery.myshopify.com', 'maker_id' => 1, 'variant_id' => '31', 'product_id' => '30'];
    $retail = DB::table($name)->insertGetId([...$row, 'shopify_store_id' => 91, 'inventory_item_id' => '32']);
    if (! Schema::hasColumn($name, 'channel_installation_id')) {
        Schema::table($name, fn (Blueprint $table) => $table->unsignedBigInteger('channel_installation_id')->nullable());
    }
    if (Schema::hasIndex($name, 'mm_cv_install_variant_uq')) {
        Schema::table($name, fn (Blueprint $table) => $table->dropUnique('mm_cv_install_variant_uq'));
    }
    try {
        $migration->up();
        $direct = DB::table($name)->insertGetId([...$row, 'channel_installation_id' => 77]);
        $migration->up();
        expect(Schema::hasIndex($name, 'mm_cv_install_variant_uq', 'unique'))->toBeTrue()
            ->and((int) DB::table($name)->where('id', $retail)->value('shopify_store_id'))->toBe(91)
            ->and((int) DB::table($name)->where('id', $direct)->value('channel_installation_id'))->toBe(77)
            ->and(DB::table($name)->where('id', $direct)->value('shopify_store_id'))->toBeNull();
    } finally {
        DB::table($name)->where('shop_domain', 'direct-recovery.myshopify.com')->delete();
    }
});

it('restores alert delivery constraints without dropping a previous delivery', function () {
    (require database_path('migrations/2026_10_20_120000_create_marketplace_tables.php'))->up();
    (require database_path('migrations/2026_10_20_140000_add_marketplace_markets_and_reporting.php'))->up();
    $migration = require database_path('migrations/2026_12_11_000000_create_marketplace_event_alerts.php');
    $migration->up();
    $table = 'marketplace_alert_deliveries';
    $member = DB::table('marketplace_identities')->insertGetId(['email' => 'alert-recovery@example.test', 'active' => true]);
    try {
        $row = DB::table($table)->insertGetId(['identity_id' => $member, 'channel' => 'email', 'state' => 'accepted',
            'delivery_key' => 'recovery', 'delivery_ref' => (string) \Illuminate\Support\Str::uuid(), 'maker_ids' => '[]']);
        Schema::table($table, fn (Blueprint $t) => $t->dropForeign('marketplace_alert_deliveries_identity_id_fk'));
        Schema::table($table, fn (Blueprint $t) => $t->dropUnique('mm_alert_send_uq'));
        $migration->up();
        $migration->up();
        expect(Schema::hasIndex($table, 'mm_alert_send_uq', 'unique'))->toBeTrue()
            ->and(collect(Schema::getForeignKeys($table))->firstWhere('columns', ['identity_id'])['foreign_table'])->toBe('marketplace_identities')
            ->and(DB::table($table)->where('id', $row)->value('state'))->toBe('accepted');
    } finally {
        DB::table($table)->where('identity_id', $member)->delete();
        DB::table('marketplace_identities')->where('id', $member)->delete();
    }
});

it('restores marketplace social account constraints without losing a confirmed login', function (): void {
    (require database_path('migrations/2026_10_20_120000_create_marketplace_tables.php'))->up();
    $migration = require database_path('migrations/2026_12_10_220000_create_marketplace_social_logins.php');
    $migration->up();
    $table = 'marketplace_social_logins';
    $id = DB::table('marketplace_identities')->insertGetId(['email' => 'social-recovery@example.test', 'active' => true]);
    try {
        $subject = ['provider' => 'google', 'subject' => 'recovery-fixture'];
        DB::table($table)->insert([...$subject, 'identity_id' => $id]);
        Schema::table($table, fn (Blueprint $t) => $t->dropForeign('mm_social_login_identity'));
        Schema::table($table, fn (Blueprint $t) => $t->dropUnique('mm_social_login_subject'));
        $migration->up();
        $migration->up();
        $migration->down();
        expect(Schema::hasIndex($table, 'mm_social_login_subject', 'unique'))->toBeTrue()
            ->and(collect(Schema::getForeignKeys($table))->firstWhere('columns', ['identity_id'])['foreign_table'])->toBe('marketplace_identities')
            ->and((int) DB::table($table)->where($subject)->value('identity_id'))->toBe($id);
    } finally {
        DB::table($table)->where('identity_id', $id)->delete();
        DB::table('marketplace_identities')->where('id', $id)->delete();
    }
});

it('restores return request indexes and preserves the original correspondence', function (): void {
    $migration = require database_path('migrations/2026_12_08_110000_create_marketplace_returns.php');
    $migration->up();
    $id = DB::table('marketplace_returns')->insertGetId(['request_key' => (string) \Illuminate\Support\Str::uuid(), 'order_line_id' => 72, 'quantity' => 1, 'status' => 'requested', 'buyer_message' => 'encrypted-test-note']);
    try {
        Schema::table('marketplace_returns', fn (Blueprint $t) => $t->dropUnique('mm_return_request'));
        Schema::table('marketplace_returns', fn (Blueprint $t) => $t->dropIndex('mm_return_line'));
        $migration->up();
        $migration->up();
        $migration->down();
        expect(Schema::hasIndex('marketplace_returns', 'mm_return_request'))->toBeTrue()
            ->and(Schema::hasIndex('marketplace_returns', 'mm_return_line'))->toBeTrue()
            ->and(DB::table('marketplace_returns')->where('id', $id)->value('buyer_message'))->toBe('encrypted-test-note');
    } finally {
        DB::table('marketplace_returns')->where('id', $id)->delete();
    }
});

it('replays event pickup DDL without changing accepted offers or organizer earnings', function (): void {
    $migration = require database_path('migrations/2026_12_08_090000_create_marketplace_event_pickups.php');
    $migration->up();
    $offer = DB::table('marketplace_pickup_offers')->insertGetId(['market_id' => 993, 'listing_id' => 998, 'maker_id' => 776,
        'accepted_by' => 444, 'kind' => 'personalized', 'terms' => 'Original pickup agreement', 'active' => true]);
    $entry = DB::table('marketplace_pickup_organizer_entries')->insertGetId(['order_line_id' => 556, 'identity_id' => 343,
        'retained_quantity' => 1, 'amount_cents' => -31, 'created_at' => now()]);
    $checks = ['marketplace_pickup_offers' => 'mm_pickup_offer', 'marketplace_pickup_asks' => 'mm_pickup_ask_key',
        'marketplace_pickup_organizer_statements' => 'mm_organizer_week', 'marketplace_pickup_organizer_entries' => 'mm_organizer_line_qty'];
    try {
        foreach ($checks as $table => $index) {
            Schema::table($table, fn (Blueprint $t) => $t->dropUnique($index));
        }
        Schema::table('marketplace_event_pickup_lines', fn (Blueprint $t) => $t->dropIndex('mm_pickup_due'));
        $migration->up();
        $migration->up();
        $migration->down();
        foreach ($checks as $table => $index) {
            expect(Schema::hasIndex($table, $index))->toBeTrue();
        }
        expect(Schema::hasIndex('marketplace_event_pickup_lines', 'mm_pickup_due'))->toBeTrue()
            ->and(DB::table('marketplace_pickup_offers')->where('id', $offer)->value('terms'))->toBe('Original pickup agreement')
            ->and((int) DB::table('marketplace_pickup_organizer_entries')->where('id', $entry)->value('amount_cents'))->toBe(-31);
    } finally {
        DB::table('marketplace_pickup_organizer_entries')->where('id', $entry)->delete();
        DB::table('marketplace_pickup_offers')->where('id', $offer)->delete();
    }
});

it('repairs the authenticator identity relationship without restoring used codes or stale sessions', function (): void {
    (require database_path('migrations/2026_10_20_120000_create_marketplace_tables.php'))->up();
    $migration = require database_path('migrations/2026_12_08_001000_create_marketplace_identity_factors_table.php');
    $migration->up();
    $table = 'marketplace_identity_factors';
    $id = DB::table('marketplace_identities')->insertGetId(['email' => 'authenticator-recovery@example.test', 'active' => true]);
    try {
        DB::table($table)->insert(['identity_id' => $id, 'secret' => 'encrypted-secret', 'version' => 3, 'last_counter' => 1002,
            'recovery_hashes' => json_encode([hash('sha256', 'fixture')])]);
        $before = (array) DB::table($table)->where('identity_id', $id)->first();
        Schema::table($table, fn (Blueprint $t) => $t->dropForeign('mm_factor_identity_fk'));
        $migration->up();
        $migration->up();
        $migration->down();
        expect(collect(Schema::getForeignKeys($table))->firstWhere('columns', ['identity_id'])['foreign_table'])->toBe('marketplace_identities')
            ->and((array) DB::table($table)->where('identity_id', $id)->first())->toBe($before);
    } finally {
        DB::table($table)->where('identity_id', $id)->delete();
        DB::table('marketplace_identities')->where('id', $id)->delete();
    }
});

it('allows one of two simultaneous authenticator submissions on independent MySQL connections', function (string $kind): void {
    (require database_path('migrations/2026_10_20_120000_create_marketplace_tables.php'))->up();
    (require database_path('migrations/2026_12_08_001000_create_marketplace_identity_factors_table.php'))->up();
    $identity = \App\Models\Marketplace\Identity::create(['email' => 'factor-race-'.bin2hex(random_bytes(6)).'@example.test', 'active' => true]);
    $service = app(\App\Services\Marketplace\MemberAuthenticator::class);
    $secret = $service->newSecret();
    $recovery = bin2hex(random_bytes(16));
    $code = $kind === 'recovery' ? $recovery : app(\PragmaRX\Google2FA\Google2FA::class)->oathTotp($secret, intdiv(now()->timestamp, 30));
    $processes = [];
    $table = 'marketplace_identity_factors';
    try {
        \App\Models\Marketplace\IdentityFactor::create(['identity_id' => $identity->id, 'secret' => $secret, 'version' => 1, 'last_counter' => 0,
            'recovery_hashes' => [hash('sha256', $recovery)]]);
        $worker = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            [$id, $code] = json_decode(stream_get_contents(STDIN), true);
            $service = app(App\Services\Marketplace\MemberAuthenticator::class);
            echo "ready\n";
            flush();
            try {
                $service->locked($id, 1, function ($identity, $factor) use ($service, $code) {
                    $service->consume($factor, $code);
                });
                echo 'accepted';
            } catch (Illuminate\Validation\ValidationException) {
                echo 'already used';
            }
            PHP;
        $db = DB::connection()->getConfig();
        $env = ['APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'mysql', 'DB_HOST' => $db['host'],
            'DB_PORT' => (string) $db['port'], 'DB_DATABASE' => $db['database'], 'DB_USERNAME' => $db['username'], 'DB_PASSWORD' => $db['password'], 'LOG_CHANNEL' => 'null'];
        DB::beginTransaction();
        try {
            DB::table($table)->where('identity_id', $identity->id)->lockForUpdate()->first();
            foreach ([1, 2] as $attempt) {
                $process = new \Symfony\Component\Process\Process([PHP_BINARY, '-r', $worker], base_path(), $env, json_encode([$identity->id, $code]), 30);
                $process->start();
                $processes[] = $process;
            }
            foreach ($processes as $process) {
                while (! str_contains($process->getOutput(), "ready\n")) {
                    $process->checkTimeout();
                    expect($process->isRunning())->toBeTrue($process->getErrorOutput());
                    usleep(10_000);
                }
            }
        } finally {
            DB::rollBack();
        }
        $results = [];
        foreach ($processes as $process) {
            $process->wait();
            expect($process->isSuccessful())->toBeTrue($process->getErrorOutput());
            $results[] = trim(str_replace("ready\n", '', $process->getOutput()));
        }
        sort($results);
        expect($results)->toBe(['accepted', 'already used']);
    } finally {
        foreach ($processes as $process) {
            if ($process->isRunning()) {
                $process->stop();
            }
        }
        $identity->delete();
    }
})->with(['authenticator', 'recovery']);

it('repairs organizer access indexes without changing the operator decision', function (): void {
    $migration = require database_path('migrations/2026_12_07_120000_create_marketplace_market_organizers.php');
    $migration->up();
    $id = DB::table('marketplace_market_organizers')->insertGetId([
        'identity_id' => 711, 'market_id' => 722, 'requested_name' => 'Fixture market',
        'status' => 'approved', 'reviewed_by' => 733, 'context' => 'encrypted-sentinel',
    ]);
    $before = (array) DB::table('marketplace_market_organizers')->find($id);
    Schema::table('marketplace_market_organizers', fn (Blueprint $table) => $table->dropUnique('mm_organizer_identity_market'));
    Schema::table('marketplace_market_organizers', fn (Blueprint $table) => $table->dropIndex('mm_organizer_status'));
    $migration->up();
    $migration->up();
    $migration->down();
    expect(Schema::hasIndex('marketplace_market_organizers', 'mm_organizer_identity_market', 'unique'))->toBeTrue()
        ->and(Schema::hasIndex('marketplace_market_organizers', 'mm_organizer_status'))->toBeTrue()
        ->and((array) DB::table('marketplace_market_organizers')->find($id))->toBe($before);
    DB::table('marketplace_market_organizers')->where('id', $id)->delete();
});

beforeEach(function (): void {
    if (DB::connection()->getDriverName() !== 'mysql' || ! preg_match('/(^|_)(ci|test|testing)(_|$)/i', DB::connection()->getDatabaseName())) {
        $this->markTestSkipped('Requires a disposable MySQL test database.');
    }
});

it('resumes community table and index creation with the submitted content and original photo permissions intact', function (): void {
    $migration = require database_path('migrations/2026_12_08_080000_create_marketplace_community.php');
    $migration->up();
    $id = DB::table('marketplace_community_entries')->insertGetId(['request_key' => (string) \Illuminate\Support\Str::uuid(),
        'identity_id' => 111, 'actor_kind' => 'customer', 'public_name' => 'Studio visitor', 'body' => 'Test contribution', 'status' => 'pending']);
    DB::table('marketplace_community_photos')->insert(['entry_id' => $id, 'jpeg' => 'fixture', 'alt' => 'An unfinished bowl']);
    $entry = DB::table('marketplace_community_entries')->where('id', $id);
    $photo = DB::table('marketplace_community_photos')->where('entry_id', $id);
    $before = [(array) $entry->first(), (array) $photo->first()];
    try {
        Schema::table('marketplace_community_entries', fn (Blueprint $t) => $t->dropUnique('mm_community_request'));
        Schema::table('marketplace_community_entries', fn (Blueprint $t) => $t->dropIndex('mm_community_feed'));
        Schema::drop('marketplace_community_likes');
        $migration->up();
        $migration->up();
        $migration->down();
        expect(Schema::hasIndex('marketplace_community_entries', 'mm_community_request', 'unique'))->toBeTrue()
            ->and(Schema::hasIndex('marketplace_community_entries', 'mm_community_feed'))->toBeTrue()
            ->and(Schema::hasTable('marketplace_community_likes'))->toBeTrue()
            ->and([(array) $entry->first(), (array) $photo->first()])->toBe($before);
    } finally {
        $photo->delete();
        $entry->delete();
    }
});

it('recovers interrupted marketplace table and index DDL without changing encrypted evidence', function (): void {
    $migration = require database_path('migrations/2026_10_20_120000_create_marketplace_tables.php');
    $migration->up();
    $identity = DB::table('marketplace_identities')->insertGetId(['email' => 'recovery@example.test', 'active' => true]);
    $event = DB::table('marketplace_webhook_events')->insertGetId(['connection_id' => 987654321, 'event_id' => 'recovery-event', 'topic' => 'orders/paid', 'payload_hash' => str_repeat('a', 64), 'payload' => 'encrypted-sentinel', 'status' => 'pending']);
    $before = (array) DB::table('marketplace_webhook_events')->find($event);
    Schema::drop('marketplace_audits');
    Schema::table('marketplace_identities', fn (Blueprint $t) => $t->dropUnique('mm_identity_email'));
    Schema::table('marketplace_webhook_events', fn (Blueprint $t) => $t->dropUnique('mm_webhook_event'));
    $migration->up();
    $migration->up();
    expect(Schema::hasTable('marketplace_audits'))->toBeTrue()
        ->and(Schema::hasIndex('marketplace_identities', 'mm_identity_email'))->toBeTrue()
        ->and(Schema::hasIndex('marketplace_webhook_events', 'mm_webhook_event'))->toBeTrue()
        ->and((array) DB::table('marketplace_webhook_events')->find($event))->toBe($before)
        ->and(Schema::getColumnType('marketplace_webhook_events', 'payload'))->toBe('longtext');
    DB::table('marketplace_webhook_events')->where('id', $event)->delete();
    DB::table('marketplace_identities')->where('id', $identity)->delete();
});

it('restores the source key without duplicating a verified market occurrence', function (): void {
    $migration = require database_path('migrations/2026_12_07_230000_create_marketplace_market_sources.php');
    $migration->up();
    $row = ['market_id' => 98123, 'source_key' => 'fixture:verified-market', 'source_url' => 'https://example.test/market',
        'verified_on' => '2026-12-07', 'content_hash' => hash('sha256', 'verified-market')];
    DB::table('marketplace_market_sources')->insert($row);
    Schema::table('marketplace_market_sources', fn (Blueprint $table) => $table->dropUnique('mm_market_source_key'));
    $migration->up();
    $migration->up();
    $migration->down();
    expect(Schema::hasIndex('marketplace_market_sources', 'mm_market_source_key', 'unique'))->toBeTrue()
        ->and(DB::table('marketplace_market_sources')->where($row)->count())->toBe(1);
    DB::table('marketplace_market_sources')->where('market_id', 98123)->delete();
});

it('repairs private support inbox keys and retains encrypted messages and read receipts', function (): void {
    if (! Schema::hasTable('tenants')) {
        (require database_path('migrations/2026_02_04_031802_create_tenants_table.php'))->up();
    }
    $migration = require database_path('migrations/2026_12_07_235000_create_marketplace_support_messages.php');
    $migration->up();
    $tenant = DB::table('tenants')->insertGetId(['name' => 'Support fixture', 'slug' => 'support-recovery-'.Illuminate\Support\Str::uuid()]);
    $table = 'marketplace_support_messages';
    try {
        $id = DB::table($table)->insertGetId(['tenant_id' => $tenant, 'kind' => 'sms', 'provider_id' => 'SM'.str_repeat('0', 32),
            'sender' => 'encrypted-sender', 'body' => 'encrypted-body', 'media' => 'encrypted-media', 'read_at' => now(), 'read_by' => 71]);
        $before = (array) DB::table($table)->find($id);
        Schema::table($table, fn (Blueprint $t) => $t->dropForeign('mm_support_tenant_fk'));
        Schema::table($table, fn (Blueprint $t) => $t->dropUnique('mm_support_provider'));
        Schema::table($table, fn (Blueprint $t) => $t->dropIndex('mm_support_received'));
        $migration->up();
        $migration->up();
        $migration->down();
        expect(collect(Schema::getForeignKeys($table))->firstWhere('columns', ['tenant_id'])['foreign_table'])->toBe('tenants')
            ->and(Schema::hasIndex($table, 'mm_support_provider', 'unique'))->toBeTrue()
            ->and(Schema::hasIndex($table, 'mm_support_received'))->toBeTrue()
            ->and((array) DB::table($table)->find($id))->toBe($before);
    } finally {
        DB::table($table)->where('tenant_id', $tenant)->delete();
        DB::table('tenants')->where('id', $tenant)->delete();
    }
});

it('does not delete conflicting marketplace identities to force a unique key repair', function (): void {
    $migration = require database_path('migrations/2026_10_20_120000_create_marketplace_tables.php');
    $migration->up();
    Schema::table('marketplace_identities', fn (Blueprint $t) => $t->dropUnique('mm_identity_email'));
    DB::table('marketplace_identities')->insert([['email' => 'conflict@example.test'], ['email' => 'conflict@example.test']]);
    try {
        expect(fn () => $migration->up())->toThrow(\Illuminate\Database\QueryException::class);
        expect(DB::table('marketplace_identities')->where('email', 'conflict@example.test')->count())->toBe(2);
    } finally {
        DB::table('marketplace_identities')->where('email', 'conflict@example.test')->delete();
        $migration->up();
    }
});

it('repairs a missing notification unread index while preserving the received and read event', function (): void {
    $migration = require database_path('migrations/2026_12_07_210200_create_marketplace_customer_notifications.php');
    $migration->up();
    $table = 'marketplace_customer_notifications';
    $key = ['identity_id' => 887731, 'event_key' => str_repeat('a', 64)];
    DB::table($table)->insert([...$key, 'kind' => 'follow', 'subject_id' => 123, 'maker_id' => 123,
        'message' => 'Fixture activity.', 'created_at' => now(), 'read_at' => now()]);
    $row = DB::table($table)->where($key);
    $before = (array) $row->first();
    try {
        Schema::table($table, fn (Blueprint $t) => $t->dropIndex('mm_notice_unread'));
        $migration->up();
        $migration->up();
        $migration->down();
        expect(Schema::hasIndex($table, 'mm_notice_unread'))->toBeTrue()->and((array) $row->first())->toBe($before);
    } finally {
        $row->delete();
    }
});

it('restores the missing top eight sharing index while retaining the customer list and sharing state', function (): void {
    $migration = require database_path('migrations/2026_12_07_210100_create_marketplace_customer_top_eights.php');
    $migration->up();
    $table = 'marketplace_customer_top_eights';
    $owner = 97832651;
    DB::table($table)->insert(['identity_id' => $owner, 'maker_ids' => json_encode([3, 7]), 'share_key' => (string) \Illuminate\Support\Str::uuid()]);
    $row = DB::table($table)->where('identity_id', $owner);
    $before = (array) $row->first();
    try {
        Schema::table($table, fn (Blueprint $t) => $t->dropUnique('mm_top_eight_share'));
        $migration->up();
        $migration->up();
        $migration->down();
        expect(Schema::hasIndex($table, 'mm_top_eight_share', 'unique'))->toBeTrue()
            ->and((array) $row->first())->toBe($before);
    } finally {
        $row->delete();
    }
});

it('recovers the daily advertising report index with its original evidence', function (): void {
    $migration = require database_path('migrations/2026_12_07_173100_create_marketplace_ad_reports.php');
    $migration->up();
    $id = DB::table('marketplace_ad_reports')->insertGetId(['request_id' => 923, 'report_date' => '2026-12-08', 'evidence' => 'fixture report', 'reviewer_id' => 5]);
    try {
        Schema::table('marketplace_ad_reports', fn (Blueprint $t) => $t->dropUnique('mm_ad_report_day'));
        $migration->up();
        $migration->up();
        expect(Schema::hasIndex('marketplace_ad_reports', 'mm_ad_report_day', 'unique'))->toBeTrue()
            ->and(DB::table('marketplace_ad_reports')->where('id', $id)->value('evidence'))->toBe('fixture report');
    } finally {
        DB::table('marketplace_ad_reports')->where('id', $id)->delete();
    }
});

it('repairs native merchant and payment keys after durable partial DDL without deleting evidence', function (): void {
    $migration = require database_path('migrations/2026_10_20_130000_add_native_marketplace_store.php');
    $migration->up();
    $id = DB::table('marketplace_payment_events')->insertGetId(['provider' => 'stripe', 'event_id' => 'evt_recovery', 'merchant_key' => 'acct_recovery', 'payload_hash' => str_repeat('b', 64), 'payload' => 'encrypted-native-sentinel', 'status' => 'pending']);
    $before = (array) DB::table('marketplace_payment_events')->find($id);
    Schema::table('marketplace_payment_events', fn (Blueprint $t) => $t->dropUnique('mm_payment_event'));
    Schema::drop('marketplace_stock_reservations');
    $migration->up();
    $migration->up();
    expect(Schema::hasTable('marketplace_stock_reservations'))->toBeTrue()->and(Schema::hasIndex('marketplace_payment_events', 'mm_payment_event'))->toBeTrue()->and((array) DB::table('marketplace_payment_events')->find($id))->toBe($before)->and(Schema::hasIndex('marketplace_checkouts', 'mm_native_session'))->toBeTrue();
    DB::table('marketplace_payment_events')->where('id', $id)->delete();
});

it('recovers unique and source lookup indexes with selected maker variants retained', function (): void {
    $migration = require database_path('migrations/2026_12_07_234000_create_marketplace_channel_variants_table.php');
    $migration->up();
    $table = 'marketplace_channel_variants';
    $id = DB::table($table)->insertGetId(['maker_id' => 887, 'shopify_store_id' => 1276, 'variant_id' => '97641', 'shop_domain' => 'test.myshopify.com',
        'product_id' => '124', 'inventory_item_id' => '173', 'snapshot' => '{"stock":9}']);
    Schema::table($table, fn ($t) => $t->dropUnique('mm_cv_store_variant_uq'));
    foreach (['mm_cv_store_product_ix', 'mm_cv_store_item_ix', 'mm_cv_public_ix', 'mm_cv_maker_ix'] as $index) {
        Schema::table($table, fn ($t) => $t->dropIndex($index));
    }
    $migration->up();
    $migration->up();
    $migration->down();
    foreach (['mm_cv_store_variant_uq', 'mm_cv_store_product_ix', 'mm_cv_store_item_ix', 'mm_cv_public_ix', 'mm_cv_maker_ix'] as $index) {
        expect(Schema::hasIndex($table, $index))->toBeTrue();
    }
    expect(json_decode(DB::table($table)->where('id', $id)->value('snapshot'), true)['stock'])->toBe(9);
    DB::table($table)->where('id', $id)->delete();
});

it('repairs market participation keys while retaining encrypted maker information', function (): void {
    $migration = require database_path('migrations/2026_10_20_140000_add_marketplace_markets_and_reporting.php');
    $migration->up();
    $id = DB::table('marketplace_markets')->insertGetId(['name' => 'Recovery market', 'slug' => 'recovery-market', 'kind' => 'market', 'status' => 'draft', 'address' => 'Example address', 'timezone' => 'America/New_York', 'starts_at' => now(), 'ends_at' => now()->addHour(), 'created_by' => 1]);
    $before = (array) DB::table('marketplace_markets')->find($id);
    Schema::table('marketplace_markets', fn (Blueprint $t) => $t->dropUnique('mm_market_slug'));
    Schema::drop('marketplace_store_links');
    $migration->up();
    $migration->up();
    expect(Schema::hasTable('marketplace_store_links'))->toBeTrue()->and(Schema::hasIndex('marketplace_markets', 'mm_market_slug'))->toBeTrue()->and((array) DB::table('marketplace_markets')->find($id))->toBe($before)->and(Schema::getColumnType('marketplace_makers', 'private_details'))->toBe('longtext');
    DB::table('marketplace_markets')->where('id', $id)->delete();
});

it('resumes social community indexes while retaining blocks and recognition consent', function (): void {
    $migration = require database_path('migrations/2026_12_08_140000_create_marketplace_social_communities.php');
    $migration->up();
    $pair = ['actor_kind' => 'person', 'low_id' => 98761, 'high_id' => 98762];
    DB::table('marketplace_friendships')->insert($pair + ['low_blocked' => true]);
    DB::table('marketplace_social_people')->insert(['identity_id' => 98761, 'public_name' => 'Test person', 'recognition' => false]);
    try {
        Schema::table('marketplace_friendships', fn (Blueprint $t) => $t->dropIndex('mm_friend_high'));
        Schema::table('marketplace_circle_members', fn (Blueprint $t) => $t->dropIndex('mm_circle_affiliation'));
        Schema::table('marketplace_circle_posts', fn (Blueprint $t) => $t->dropIndex('mm_circle_posts'));
        $migration->up();
        $migration->up();
        expect(Schema::hasIndex('marketplace_friendships', 'mm_friend_high'))->toBeTrue()
            ->and(Schema::hasIndex('marketplace_circle_members', 'mm_circle_affiliation'))->toBeTrue()
            ->and(Schema::hasIndex('marketplace_circle_posts', 'mm_circle_posts'))->toBeTrue()
            ->and((bool) DB::table('marketplace_friendships')->where($pair)->value('low_blocked'))->toBeTrue()
            ->and((bool) DB::table('marketplace_social_people')->where('identity_id', 98761)->value('recognition'))->toBeFalse();
    } finally {
        DB::table('marketplace_friendships')->where($pair)->delete();
        DB::table('marketplace_social_people')->where('identity_id', 98761)->delete();
    }
});

it('restores the event redirect column after cover storage without losing the organizer photo', function (): void {
    if (DB::connection()->getDriverName() !== 'mysql' || ! preg_match('/(^|_)(ci|test|testing)(_|$)/i', DB::connection()->getDatabaseName())) {
        $this->markTestSkipped('Requires a disposable MySQL test database.');
    }
    $migration = require database_path('migrations/2026_12_08_010000_add_market_cover_and_redirect.php');
    $migration->up();
    $cover = ['credit' => 'Local organizer', 'scope' => 'market'];
    $id = DB::table('marketplace_markets')->insertGetId(['name' => 'Festival recovery fixture', 'slug' => 'recovery-'.\Illuminate\Support\Str::uuid(),
        'address' => 'Greenville', 'starts_at' => now(), 'ends_at' => now()->addHours(3), 'created_by' => 1, 'cover_photo' => json_encode($cover)]);
    try {
        Schema::table('marketplace_markets', fn (Blueprint $table) => $table->dropColumn('superseded_by_market_id'));
        $migration->up();
        $migration->up();
        $migration->down();
        expect(Schema::hasColumn('marketplace_markets', 'superseded_by_market_id'))->toBeTrue()
            ->and(json_decode(DB::table('marketplace_markets')->where('id', $id)->value('cover_photo'), true))->toEqual($cover);
    } finally {
        DB::table('marketplace_markets')->where('id', $id)->delete();
    }
});

it('resumes partially added text choices without enrolling existing members', function (): void {
    (require database_path('migrations/2026_10_20_120000_create_marketplace_tables.php'))->up();
    (require database_path('migrations/2026_10_20_140000_add_marketplace_markets_and_reporting.php'))->up();
    (require database_path('migrations/2026_12_11_000000_create_marketplace_event_alerts.php'))->up();
    $migration = require database_path('migrations/2026_12_16_010000_add_marketplace_text_choices.php');
    $table = 'marketplace_alert_phones';
    $migration->up();
    $member = DB::table('marketplace_identities')->insertGetId(['email' => 'qa-text-recovery@example.test', 'active' => true]);
    try {
        Schema::table($table, fn (Blueprint $t) => $t->dropColumn(['deliveries_at', 'cancellations_at']));
        $at = now()->toDateTimeString();
        DB::table($table)->insert(['identity_id' => $member, 'phone' => 'encrypted-fixture', 'consented_at' => $at, 'events_at' => $at]);
        $migration->up();
        $migration->up();
        $migration->down();
        expect(Schema::hasColumns($table, ['events_at', 'pickups_at', 'deliveries_at', 'cancellations_at']))->toBeTrue();
        $record = DB::table($table)->where('identity_id', $member)->first();
        expect($record->phone)->toBe('encrypted-fixture')->and($record->consented_at)->toBe($at)
            ->and($record->events_at)->toBe($at)->and($record->pickups_at)->toBeNull()
            ->and($record->deliveries_at)->toBeNull()->and($record->cancellations_at)->toBeNull();
    } finally {
        $migration->up();
        DB::table($table)->where('identity_id', $member)->delete();
        DB::table('marketplace_identities')->where('id', $member)->delete();
    }
});
