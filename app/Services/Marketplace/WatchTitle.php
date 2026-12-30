<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\MakerVideo;
use Illuminate\Database\Eloquent\Builder;

final class WatchTitle
{
    private const MAKER = 'modern-forestry-nmeiji';

    // Editorial names only for the original imports. A maker edit always wins.
    private const ARCHIVE = [
        'Charlotte Evans  Modern Forestry and Charlotte Evans Discuss the CRAFT' => 'Talking craft with Charlotte Evans',
        'How to sell at a farmers market organizers REVEAL SECRET! - Travellers rest/Modern Forestry Podcast' => 'Advice from Travelers Rest market organizers',
        'How to sell at a Farmers Market -- TR Market - Modern Forestry Podcast' => 'Selling at Travelers Rest Farmers Market',
        'BEST Community Focused FARMERS MARKET - Travellers Rest Farmers Market - Modern Forestry Podcast' => 'Community at Travelers Rest Farmers Market',
        'OVERCOMING ADVERSITY - Modern Forestry Podcast - Part 3' => 'Overcoming adversity, part 3',
        'From the archive (2022) - Forestry Friday Announcement (Forestry Family Weekend)' => 'Forestry Family Weekend 2022',
        'COMMUNITY Focused small business - Modern Forestry Podcast - Ninja Warrior Coffee part 2' => 'Ninja Warrior Coffee on community, part 2',
        'Small business SUCCESS: NINJA COFFEE - Modern Forestry Podcast #2 - Part 1' => 'Building Ninja Coffee, part 1',
        'Three MIND BLOWING mindsets of a small business' => 'Three ways to think about small business',
        'The Story Of Modern Forestry SMALL BUSINESS SUCCESS' => 'The story of Modern Forestry',
        'Small Business Explains the importance of MINDSET' => 'Why mindset matters in business',
        'MF Podcast - Episode one: Beard Joy' => 'Beard Joy, episode 1',
    ];

    public static function display(MakerVideo $video): string
    {
        $title = (string) $video->title;
        if ($video->format !== 'long' || ! isset(self::ARCHIVE[$title]) || $video->maker?->slug !== self::MAKER) {
            return $title;
        }

        return self::ARCHIVE[$title];
    }

    /** Nested within the existing Watch search, preserving every visibility filter. */
    public static function match(Builder $archive, string $search): void
    {
        $titles = array_filter(self::ARCHIVE, fn (string $name) => mb_stripos($name, $search) !== false);
        if ($titles) {
            $archive->where('format', 'long')->whereIn('title', array_keys($titles))
                ->whereHas('maker', fn ($maker) => $maker->where('slug', self::MAKER));
        }
    }
}
