<?php

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;

it('only exposes approved episodes for the verified shop and retains the story film', function () {
    $shop = Maker::create(['name' => 'Studio', 'slug' => 'modern-forestry-nmeiji', 'city' => 'Easley', 'status' => 'approved', 'story' => 'Studio test']);
    $other = Maker::create(['name' => 'Other', 'slug' => 'another-maker', 'city' => 'Easley', 'status' => 'approved', 'story' => 'Studio test']);
    $films = collect(config('marketplace.youtube_films'))->where('maker_slug', $shop->slug);
    expect($films)->toHaveCount(12)->and($films->has('HvqxBaLTTiY'))->toBeTrue();
    $create = fn ($owner, $id, $status) => MakerVideo::create([
        'maker_id' => $owner, 'source_type' => MakerVideo::YOUTUBE, 'source_path' => $id,
        'title' => 'Studio episode', 'format' => 'long', 'status' => $status, 'publish_at' => now(),
    ]);
    foreach ($films as $id => $film) {
        expect($film['channel_id'])->toBe('UCbzQ9XZQutOW1ufaeD0tPFg')
            ->and(getimagesize(public_path($film['poster']))['mime'])->toBe('image/webp');
        $video = $create($shop->id, $id, 'approved');
        expect($video->youtubeFilm()['url'])->toBe('https://www.youtube.com/watch?v='.$id);
        $create($other->id, $id, 'approved');
        $create($shop->id, $id, 'draft');
    }
    $create($shop->id, 'other-film1', 'approved');
    expect(MakerVideo::published()->count())->toBe(12)->and(MakerVideo::published()->where('maker_id', $other->id)->exists())->toBeFalse();
});
