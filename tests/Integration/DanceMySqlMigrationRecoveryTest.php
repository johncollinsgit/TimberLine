<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

uses(Tests\TestCase::class);

it('resumes interrupted dance schema creation and retains registrations on rollback', function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Disposable MySQL required.');
    }
    $this->assertMatchesRegularExpression('/(?:^|_)(?:ci|test|testing)(?:_|$)/i', DB::connection()->getDatabaseName());

    $migration = require database_path('migrations/2026_12_01_180000_create_dance_registration_tables.php');
    $migration->up();

    // Recreate the committed state after the first table exists, before the others.
    Schema::drop('dance_registrations');
    Schema::drop('dance_family_links');
    Schema::drop('dance_families');
    Schema::table('dance_program_schedules', function (Blueprint $table) {
        $table->dropUnique('dance_program_scope');
    });
    $scheduleId = DB::table('dance_program_schedules')->insertGetId([
        'tenant_id' => 987654, 'program_id' => 'recovery-fixture', 'start_date' => '2027-07-01',
    ]);
    $migration->up();

    expect(Schema::hasIndex('dance_program_schedules', ['tenant_id', 'program_id'], 'unique'))->toBeTrue()
        ->and(DB::table('dance_program_schedules')->where('id', $scheduleId)->value('start_date'))->toBe('2027-07-01')
        ->and(DB::table('dance_program_schedules')->where('id', $scheduleId)->value('registration_deadline'))->toBeNull();
    DB::table('dance_program_schedules')->where('id', $scheduleId)->update(['registration_deadline' => '2027-06-09']);

    // Later CREATE TABLE statements may have committed before their ALTER INDEX statements.
    $registrationId = (string) Str::uuid();
    $details = encrypt('Fictional recovery fixture');
    $familyId = DB::table('dance_families')->insertGetId(['tenant_id' => 987654, 'email' => 'family@example.test']);
    $tokenHash = hash('sha256', (string) Str::uuid());
    $consumedAt = '2027-06-02 10:00:00';
    $linkId = DB::table('dance_family_links')->insertGetId([
        'tenant_id' => 987654, 'email' => 'family@example.test', 'token_hash' => $tokenHash,
        'expires_at' => '2027-06-02 10:15:00', 'consumed_at' => $consumedAt, 'created_at' => $consumedAt,
    ]);
    DB::table('dance_registrations')->insert([
        'id' => $registrationId, 'tenant_id' => 987654, 'family_id' => $familyId, 'program_id' => 'recovery-fixture',
        'session_id' => 'session', 'family_details' => $details, 'status' => 'confirmed', 'active_key' => $registrationId,
    ]);
    Schema::table('dance_registrations', function (Blueprint $table) {
        $table->dropUnique('dance_active_signup');
        $table->dropIndex('dance_family_scope');
        $table->dropIndex('dance_session_scope');
    });
    Schema::table('dance_families', function (Blueprint $table) {
        $table->dropUnique('dance_family_email');
    });
    Schema::table('dance_family_links', function (Blueprint $table) {
        $table->dropUnique('dance_link_token');
        $table->dropIndex('dance_link_email');
    });

    $migration->up();
    $migration->up();
    $migration->down();

    expect(Schema::hasIndex('dance_registrations', ['tenant_id', 'active_key'], 'unique'))->toBeTrue()
        ->and(Schema::hasIndex('dance_registrations', ['tenant_id', 'family_id', 'created_at']))->toBeTrue()
        ->and(Schema::hasIndex('dance_registrations', ['tenant_id', 'program_id', 'session_id', 'status']))->toBeTrue()
        ->and(Schema::hasIndex('dance_families', ['tenant_id', 'email'], 'unique'))->toBeTrue()
        ->and(Schema::hasIndex('dance_family_links', ['tenant_id', 'token_hash'], 'unique'))->toBeTrue()
        ->and(Schema::hasIndex('dance_family_links', ['tenant_id', 'email', 'created_at']))->toBeTrue()
        ->and(DB::table('dance_families')->where('id', $familyId)->value('email'))->toBe('family@example.test')
        ->and(DB::table('dance_family_links')->where('id', $linkId)->where('token_hash', $tokenHash)->value('consumed_at'))->toBe($consumedAt)
        ->and((int) DB::table('dance_registrations')->where('id', $registrationId)->value('family_id'))->toBe($familyId)
        ->and(DB::table('dance_registrations')->where('id', $registrationId)->value('family_details'))->toBe($details)
        ->and(DB::table('dance_program_schedules')->where('id', $scheduleId)->value('start_date'))->toBe('2027-07-01')
        ->and(DB::table('dance_program_schedules')->where('id', $scheduleId)->value('registration_deadline'))->toBe('2027-06-09');

    DB::table('dance_registrations')->where('id', $registrationId)->delete();
    DB::table('dance_family_links')->where('id', $linkId)->delete();
    DB::table('dance_families')->where('id', $familyId)->delete();
    DB::table('dance_program_schedules')->where('id', $scheduleId)->delete();
});
