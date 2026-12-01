<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('trajectory_cash_forecasts')) {
            Schema::create('trajectory_cash_forecasts', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('space_id');
                $table->foreign('space_id', 'traj_forecast_space_fk')->references('id')->on('trajectory_spaces')->cascadeOnDelete();
                $table->string('name', 160);
                $table->longText('inputs');
                $table->unsignedInteger('version')->default(1);
                $table->timestamps();
            });
        }
        // MySQL may commit the table before Laravel adds its foreign key.
        $spaceKey = collect(Schema::getForeignKeys('trajectory_cash_forecasts'))->firstWhere('columns', ['space_id']);
        if (! $spaceKey) {
            Schema::table('trajectory_cash_forecasts', function (Blueprint $table): void {
                $table->foreign('space_id', 'traj_forecast_space_fk')->references('id')->on('trajectory_spaces')->cascadeOnDelete();
            });
        } elseif ($spaceKey['foreign_table'] !== 'trajectory_spaces' || $spaceKey['foreign_columns'] !== ['id'] || strtolower($spaceKey['on_delete']) !== 'cascade') {
            throw new RuntimeException('Unexpected cash forecast space relationship.');
        }
    }

    public function down(): void
    {
        // Saved tenant forecasts remain available after an application rollback.
    }
};
