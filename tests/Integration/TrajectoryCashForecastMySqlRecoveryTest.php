<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class);

it('restores the cash forecast space constraint and preserves encrypted scenarios on replay and rollback', function (): void {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('A disposable MySQL database is required.');
    }
    expect(app()->environment('testing'))->toBeTrue()
        ->and(DB::connection()->getDatabaseName())->toMatch('/(?:^|_)(?:ci|test|testing)(?:_|$)/i');
    $migration = require database_path('migrations/2026_12_01_200000_create_trajectory_cash_forecasts.php');
    $migration->up();
    $space = DB::table('trajectory_spaces')->insertGetId(['tenant_id' => 18906740, 'owner_user_id' => 18906740, 'kind' => 'business', 'name' => 'Forecast migration fixture']);
    try {
        $cipher = Crypt::encryptString('Fictional private forecast');
        $id = DB::table('trajectory_cash_forecasts')->insertGetId(['space_id' => $space, 'name' => 'Fixture', 'inputs' => $cipher]);
        Schema::table('trajectory_cash_forecasts', fn (Blueprint $table) => $table->dropForeign('traj_forecast_space_fk'));
        $migration->up();
        $migration->up();
        $migration->down();
        $key = collect(Schema::getForeignKeys('trajectory_cash_forecasts'))->firstWhere('columns', ['space_id']);
        expect($key['foreign_table'])->toBe('trajectory_spaces')->and($key['foreign_columns'])->toBe(['id'])
            ->and(strtolower($key['on_delete']))->toBe('cascade')->and(DB::table('trajectory_cash_forecasts')->where('id', $id)->value('inputs'))->toBe($cipher);
    } finally {
        DB::table('trajectory_spaces')->where('id', $space)->delete();
    }
});
