<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class);

it('repairs interrupted video comment indexing without losing edition or moderation history', function (): void {
    if (DB::connection()->getDriverName() !== 'mysql' || ! preg_match('/(^|_)(ci|test|testing)(_|$)/i', DB::connection()->getDatabaseName())) {
        $this->markTestSkipped('Requires a disposable MySQL test database.');
    }
    $migration = require database_path('migrations/2026_12_12_110000_add_marketplace_video_comments.php');
    $migration->up();
    $name = 'marketplace_community_entries';
    $id = DB::table($name)->insertGetId([
        'request_key' => (string) Illuminate\Support\Str::uuid(), 'identity_id' => 1, 'actor_kind' => 'customer',
        'public_name' => 'Studio visitor', 'body' => 'How long does the clay dry?', 'status' => 'reported',
        'reported_at' => now(), 'report_reason' => 'Fixture for review', 'video_id' => 23, 'video_revision' => 4,
    ]);
    try {
        $before = (array) DB::table($name)->find($id);
        Schema::table($name, fn (Blueprint $table) => $table->dropIndex('mm_video_comments'));
        expect(Schema::hasIndex($name, 'mm_video_comments'))->toBeFalse();
        $migration->up();
        $migration->up();
        $index = collect(Schema::getIndexes($name))->firstWhere('name', 'mm_video_comments');
        expect(Schema::hasColumns($name, ['video_id', 'video_revision']))->toBeTrue()
            ->and($index['columns'])->toBe(['video_id', 'video_revision', 'status', 'published_at', 'id'])
            ->and((array) DB::table($name)->find($id))->toBe($before);
    } finally {
        DB::table($name)->where('id', $id)->delete();
    }
});

it('recovers the live show maker relationship and discovery indexes without losing shows', function (): void {
    if (DB::connection()->getDriverName() !== 'mysql' || ! preg_match('/(^|_)(ci|test|testing)(_|$)/i', DB::connection()->getDatabaseName())) {
        $this->markTestSkipped('Requires a disposable MySQL test database.');
    }
    $migration = require database_path('migrations/2026_12_03_220000_create_marketplace_studio_live_shows.php');
    $migration->up();
    $name = 'marketplace_studio_live_shows';
    $id = (string) Illuminate\Support\Str::uuid();
    $maker = DB::table('marketplace_makers')->insertGetId(['name' => 'Studio fixture', 'slug' => 'studio-'.$id, 'city' => 'Easley', 'story' => 'Fictional maker.']);
    try {
        DB::table($name)->insert(['id' => $id, 'maker_id' => $maker, 'maker_ids' => json_encode([$maker]), 'title' => 'Private rehearsal', 'state' => 'ended', 'last_seen_at' => now()]);
        $before = (array) DB::table($name)->find($id);
        Schema::table($name, function (Blueprint $table) {
            $table->dropForeign(['maker_id']);
            $table->dropIndex(['state']);
            $table->dropIndex(['last_seen_at']);
        });
        $migration->up();
        $migration->up();
        $migration->down();
        $foreign = collect(Schema::getForeignKeys($name))->firstWhere('columns', ['maker_id']);
        expect((array) DB::table($name)->find($id))->toBe($before)
            ->and($foreign['foreign_table'])->toBe('marketplace_makers')
            ->and(strtolower($foreign['on_delete']))->toBe('cascade')
            ->and(Schema::hasIndex($name, ['state']))->toBeTrue()
            ->and(Schema::hasIndex($name, ['last_seen_at']))->toBeTrue();
    } finally {
        DB::table($name)->where('id', $id)->delete();
        DB::table('marketplace_makers')->where('id', $maker)->delete();
    }
});

it('restores interrupted video indexes and missing invitation table while preserving media and historical product attribution', function () {
    if (DB::connection()->getDriverName() !== 'mysql' || ! preg_match('/(^|_)(ci|test|testing)(_|$)/i', DB::connection()->getDatabaseName())) {
        $this->markTestSkipped('Requires a disposable MySQL test database.');
    }
    $migration = require database_path('migrations/2026_11_22_010000_create_marketplace_videos.php');
    $migration->up();
    $maker = DB::table('marketplace_makers')->insertGetId(['name' => 'Recovery maker', 'slug' => 'video-recovery', 'city' => 'Easley', 'story' => 'A fictional maker.']);
    $video = DB::table('marketplace_videos')->insertGetId(['maker_id' => $maker, 'title' => 'Private draft', 'format' => 'short', 'source_path' => 'private/source.mp4', 'source_type' => 'video/mp4']);
    $tag = DB::table('marketplace_video_tags')->insertGetId(['video_id' => $video, 'product_key' => 'marketplace:123', 'label' => 'Retained product', 'clicks' => 5, 'active' => false]);
    $beforeVideo = DB::table('marketplace_videos')->find($video);
    $beforeTag = DB::table('marketplace_video_tags')->find($tag);
    try {
        Schema::drop('marketplace_video_invitations');
        Schema::table('marketplace_videos', fn (Blueprint $table) => $table->dropIndex('mm_video_publication'));
        Schema::table('marketplace_video_tags', fn (Blueprint $table) => $table->dropForeign(['video_id']));
        Schema::table('marketplace_video_tags', fn (Blueprint $table) => $table->dropUnique('mm_video_product_key'));
        $migration->up();
        $migration->up();
        $themes = require database_path('migrations/2026_11_22_140000_add_marketplace_video_themes.php');
        $themes->up();
        expect(DB::table('marketplace_videos')->where('id', $video)->value('theme'))->toBe('maker-showcases');
        Schema::table('marketplace_videos', fn (Blueprint $table) => $table->dropIndex('mm_video_theme_publication'));
        $themes->up();
        $themes->up();
        expect(Schema::hasIndex('marketplace_videos', 'mm_video_theme_publication'))->toBeTrue();
        expect(Schema::hasTable('marketplace_video_invitations'))->toBeTrue()
            ->and(Schema::hasIndex('marketplace_videos', 'mm_video_publication'))->toBeTrue()
            ->and(Schema::hasIndex('marketplace_video_tags', 'mm_video_product_key'))->toBeTrue()
            ->and(collect(Schema::getForeignKeys('marketplace_video_tags'))->pluck('foreign_table')->all())->toContain('marketplace_videos')
            ->and((array) DB::table('marketplace_videos')->find($video))->toBe([...((array) $beforeVideo), 'theme' => 'maker-showcases'])
            ->and((array) DB::table('marketplace_video_tags')->find($tag))->toBe((array) $beforeTag);
    } finally {
        DB::table('marketplace_video_tags')->where('id', $tag)->delete();
        DB::table('marketplace_videos')->where('id', $video)->delete();
        DB::table('marketplace_makers')->where('id', $maker)->delete();
    }
});

it('retains studio disclosure and release options when the column migration is retried', function (): void {
    if (DB::connection()->getDriverName() !== 'mysql' || ! preg_match('/(^|_)(ci|test|testing)(_|$)/i', DB::connection()->getDatabaseName())) {
        $this->markTestSkipped('Requires a disposable MySQL test database.');
    }
    // The recovery runner starts before any of the video tables exist.
    (require database_path('migrations/2026_11_22_010000_create_marketplace_videos.php'))->up();
    $migration = require database_path('migrations/2026_12_12_180000_add_maker_video_studio_options.php');
    $migration->up();
    $maker = DB::table('marketplace_makers')->insertGetId(['name' => 'Studio test', 'slug' => 'studio-'.Illuminate\Support\Str::uuid(), 'city' => 'Easley', 'story' => 'Example']);
    try {
        $video = \App\Models\Marketplace\MakerVideo::create([
            'maker_id' => $maker, 'title' => 'An episode', 'source_path' => 'private/test.mp4', 'source_type' => 'video/mp4', 'format' => 'long',
            'studio_options' => ['visibility' => 'unlisted', 'paid' => true, 'playlist' => 'Maker stories'],
        ]);
        $migration->up();
        expect($video->refresh()->releaseStatus())->toBe('unlisted')
            ->and($video->studio_options['paid'])->toBeTrue()
            ->and($video->whereKey($video->id)->where('studio_options->playlist', 'Maker stories')->exists())->toBeTrue();
    } finally {
        DB::table('marketplace_videos')->where('maker_id', $maker)->delete();
        DB::table('marketplace_makers')->where('id', $maker)->delete();
    }
});

it('restores interrupted video like keys without losing the liked edition', function (): void {
    if (DB::connection()->getDriverName() !== 'mysql' || ! preg_match('/(^|_)(ci|test|testing)(_|$)/i', DB::connection()->getDatabaseName())) {
        $this->markTestSkipped('Requires a disposable MySQL test database.');
    }
    (require database_path('migrations/2026_11_22_010000_create_marketplace_videos.php'))->up();
    $migration = require database_path('migrations/2026_12_13_001500_create_marketplace_video_likes.php');
    $migration->up();
    $table = 'marketplace_video_likes';
    $maker = DB::table('marketplace_makers')->insertGetId(['name' => 'Pottery studio', 'slug' => 'reactions-'.Illuminate\Support\Str::uuid(), 'city' => 'Easley', 'story' => 'Example']);
    $member = DB::table('marketplace_identities')->insertGetId(['email' => Illuminate\Support\Str::uuid().'@fixture.test']);
    $video = DB::table('marketplace_videos')->insertGetId(['maker_id' => $maker, 'title' => 'Pottery', 'source_path' => 'mock.mp4', 'source_type' => 'video/mp4', 'format' => 'short']);
    try {
        $like = ['video_id' => $video, 'video_revision' => 2, 'identity_id' => $member];
        DB::table($table)->insert([...$like, 'created_at' => now()]);
        Schema::table($table, function (Blueprint $table) {
            $table->dropForeign(['video_id']);
            $table->dropForeign(['identity_id']);
        });
        $migration->up();
        $migration->up();
        $migration->down();
        expect(collect(Schema::getForeignKeys($table))->pluck('foreign_table')->all())->toContain('marketplace_videos', 'marketplace_identities')
            ->and(Schema::hasIndex($table, ['video_id', 'video_revision', 'identity_id'], 'primary'))->toBeTrue()
            ->and(DB::table($table)->where($like)->count())->toBe(1);
        DB::table('marketplace_identities')->where('id', $member)->delete();
        expect(DB::table($table)->where($like)->exists())->toBeFalse();
    } finally {
        DB::table($table)->where('video_id', $video)->delete();
        DB::table('marketplace_videos')->where('id', $video)->delete();
        DB::table('marketplace_identities')->where('id', $member)->delete();
        DB::table('marketplace_makers')->where('id', $maker)->delete();
    }
});
