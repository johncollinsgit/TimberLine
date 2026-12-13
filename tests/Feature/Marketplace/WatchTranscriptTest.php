<?php

use App\Models\Marketplace\MakerVideo;
use Illuminate\Support\Facades\Route;

it('orders maker chapters, escapes titles and limits the guide to playable timestamps', function () {
    config(['marketplace.enabled' => true, 'marketplace.host' => 'marketsandmakers.test']);
    Route::middleware('web')->group(base_path('routes/marketplace.php'));
    Route::getRoutes()->refreshNameLookups();

    $video = new MakerVideo([
        'id' => 123,
        'duration' => 3724,
        'source_type' => 'video/mp4',
        'description' => "1:02:03 — Glaze\n0:00 <b>Prepare</b>\n00:00 Duplicate\n1:02:04 End\n0:71 Bad\n1:60:10 Bad\nSee 2:00 later",
        'captions' => "WEBVTT\n\n00:00.000 --> 00:02.000\nHello from the studio\n",
    ]);
    $cards = collect([null, 0, 3724])->map(fn ($start, $id) => [
        'tag' => (object) ['id' => $id, 'start_seconds' => $start, 'end_seconds' => null, 'label' => 'Bowl'],
        'card' => null,
    ]);

    $html = view('marketplace.videos.transcript', compact('video', 'cards'))->render();
    expect($html)->toContain('data-captions-url=', '/watch/123/captions.vtt', 'data-label="&lt;b&gt;Prepare&lt;/b&gt;"', 'data-seconds="3723" data-label="Glaze"', 'href="#watch-product-1"')
        ->not->toContain('Duplicate', 'Bad', 'See 2:00', 'Hello from the studio', '<b>Prepare</b>')
        ->and(substr_count($html, 'data-mm-chapter'))->toBe(2)
        ->and(substr_count($html, 'data-mm-moment'))->toBe(1)
        ->and(strpos($html, 'Prepare'))->toBeLessThan(strpos($html, 'Glaze'));
});

it('omits empty guides and provider-only films while supporting chapter-only films', function () {
    $video = new MakerVideo(['source_type' => 'video/mp4']);
    $cards = collect();
    $render = fn () => view('marketplace.videos.transcript', ['video' => $video, 'cards' => $cards])->render();
    expect($render())->not->toContain('data-mm-guide');

    $video->description = '0:00 Introduction';
    expect($render())->toContain('data-mm-chapter')->not->toContain('data-captions-url', 'data-mm-query', 'data-mm-moment');

    $video->source_type = MakerVideo::YOUTUBE;
    expect($render())->not->toContain('data-mm-guide');
});
