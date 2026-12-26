<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class);

it('resumes a circle poll after adding options and preserves votes on retry', function () {
    (require database_path('migrations/2026_12_08_140000_create_marketplace_social_communities.php'))->up();
    $migration = require database_path('migrations/2026_12_26_100100_add_marketplace_circle_polls.php');
    if (! Schema::hasColumn('marketplace_circle_posts', 'poll_options')) {
        Schema::table('marketplace_circle_posts', fn (Blueprint $t) => $t->json('poll_options')->nullable());
    }
    $key = ['entry_id' => 826614112];
    $post = DB::table('marketplace_circle_posts')->where($key);
    $ballot = DB::table('marketplace_circle_votes')->where($key);
    $options = ['Travelers Rest', 'Greenville'];
    $post->insert($key + ['circle_id' => 501, 'poll_options' => json_encode($options)]);
    try {
        $migration->up();
        $ballot->insert($key + ['identity_id' => 151, 'choice' => 2]);
        $migration->up();
        $migration->down();
        expect(json_decode((clone $post)->value('poll_options'), true))->toBe($options)
            ->and((int) (clone $ballot)->value('choice'))->toBe(2)
            ->and(Schema::hasIndex('marketplace_circle_votes', ['entry_id', 'identity_id'], 'primary'))->toBeTrue();
    } finally {
        if (Schema::hasTable('marketplace_circle_votes')) {
            $ballot->delete();
        }
        $post->delete();
    }
});
