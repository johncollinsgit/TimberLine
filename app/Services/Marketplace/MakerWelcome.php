<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\MakerVideo;

/** One reviewed edition for maker invitations, signup and the founder's own post. */
final class MakerWelcome
{
    public const VIDEO = 97;

    public const REVISION = 1;

    public static function clip(?CommunityEntry $post = null, ?Identity $viewer = null): ?MakerVideo
    {
        if (! MarketplaceBrand::tent()) {
            return null;
        }
        if ($post && ($post->actor_kind !== 'customer' || $post->parent_id || $post->status !== 'published'
            || ($post->story_context['video_ref'] ?? null) !== self::VIDEO.':'.self::REVISION)) {
            return null;
        }

        $clip = MakerVideo::published()->withoutBlockedShops($viewer)
            ->where('revision', self::REVISION)
            ->where('source_type', 'video/mp4')
            ->whereHas('maker', function ($maker) use ($post) {
                $maker->where('slug', 'john-collins-moloul');
                if ($post) {
                    $maker->whereHas('memberships', fn ($members) => $members
                        ->where('identity_id', $post->identity_id)->where('active', true)->where('role', 'owner'));
                }
            })->find(self::VIDEO);

        return $clip?->isPlayable() ? $clip : null;
    }

    public static function card(?CommunityEntry $post = null, ?Identity $viewer = null): ?array
    {
        $welcome = self::clip($post, $viewer);
        if (! $welcome) {
            return null;
        }

        $files = collect(MakerVideoQualities::options($welcome))->pluck('url', 'label');
        $edition = ['videoId' => $welcome->id, 'story_revision' => $welcome->revision];

        return [
            'label' => $welcome->title,
            'runtime' => $welcome->duration > 0 ? gmdate('i:s', (int) $welcome->duration) : null,
            'action' => 'Watch clip',
            'url' => self::link($welcome),
            'video' => true,
            'photo' => route('marketplace.public.watch.poster', $edition),
            'film' => $files->get('720p') ?? route('marketplace.public.watch.file', $edition),
            'light' => $files->get('360p'),
            'captions' => $welcome->captions ? route('marketplace.public.watch.captions', $edition) : null,
            'play' => route('marketplace.public.watch.play', $edition),
        ];
    }

    public static function link(MakerVideo $clip): string
    {
        return 'https://'.config('marketplace.host').route('marketplace.public.watch.show', [
            'videoId' => $clip->id, 'story_revision' => $clip->revision,
        ], false).'#clip-'.$clip->id;
    }
}
