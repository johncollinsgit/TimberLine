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
    Schema::drop('dance_family_access');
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
    DB::table('dance_registrations')->insert([
        'id' => $registrationId, 'tenant_id' => 987654, 'user_id' => 876543, 'program_id' => 'recovery-fixture',
        'session_id' => 'session', 'family_details' => $details, 'status' => 'confirmed', 'active_key' => $registrationId,
    ]);
    $accessId = DB::table('dance_family_access')->insertGetId(['tenant_id' => 987654, 'email' => 'family@example.test']);
    Schema::table('dance_registrations', function (Blueprint $table) {
        $table->dropUnique('dance_active_signup');
        $table->dropIndex('dance_family_scope');
        $table->dropIndex('dance_session_scope');
    });
    Schema::table('dance_family_access', function (Blueprint $table) {
        $table->dropUnique('dance_access_email');
    });

    $migration->up();
    $migration->up();
    $migration->down();

    expect(Schema::hasIndex('dance_registrations', ['tenant_id', 'active_key'], 'unique'))->toBeTrue()
        ->and(Schema::hasIndex('dance_registrations', ['tenant_id', 'user_id', 'created_at']))->toBeTrue()
        ->and(Schema::hasIndex('dance_registrations', ['tenant_id', 'program_id', 'session_id', 'status']))->toBeTrue()
        ->and(Schema::hasIndex('dance_family_access', ['tenant_id', 'email'], 'unique'))->toBeTrue()
        ->and(DB::table('dance_family_access')->where('id', $accessId)->value('email'))->toBe('family@example.test')
        ->and(DB::table('dance_registrations')->where('id', $registrationId)->value('family_details'))->toBe($details)
        ->and(DB::table('dance_program_schedules')->where('id', $scheduleId)->value('start_date'))->toBe('2027-07-01')
        ->and(DB::table('dance_program_schedules')->where('id', $scheduleId)->value('registration_deadline'))->toBe('2027-06-09');

    DB::table('dance_family_access')->where('id', $accessId)->delete();
    DB::table('dance_registrations')->where('id', $registrationId)->delete();
    DB::table('dance_program_schedules')->where('id', $scheduleId)->delete();
});
