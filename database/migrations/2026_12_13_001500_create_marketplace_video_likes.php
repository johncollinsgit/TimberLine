<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_video_likes')) {
            Schema::create('marketplace_video_likes', function (Blueprint $table) {
                $table->unsignedBigInteger('video_id');
                $table->unsignedInteger('video_revision');
                $table->unsignedBigInteger('identity_id');
                $table->timestamp('created_at');
                $table->primary(['video_id', 'video_revision', 'identity_id'], 'mm_video_like_primary');
            });
        }
        // MySQL can commit the table before either foreign key has been added.
        $keys = collect(Schema::getForeignKeys('marketplace_video_likes'))->pluck('columns');
        foreach (['video_id' => 'marketplace_videos', 'identity_id' => 'marketplace_identities'] as $key => $parent) {
            if (! $keys->containsStrict([$key])) {
                Schema::table('marketplace_video_likes', fn (Blueprint $table) => $table->foreign($key)->references('id')->on($parent)->cascadeOnDelete());
            }
        }
    }

    public function down(): void
    {
        // Preserve people's likes if the application code rolls back.
    }
};
