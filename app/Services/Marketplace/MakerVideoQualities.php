<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\MakerVideo;
use Illuminate\Support\Facades\Storage;

class MakerVideoQualities
{
    public const BITRATES = [360 => 650, 720 => 2000];

    public static function path(string $render, int $revision, int $height): string
    {
        return $render.'.v'.$revision.'.'.$height.'p.mp4';
    }

    public static function files(string $render, int $revision): array
    {
        $files = [$render, $render.'.jpg'];
        foreach (array_keys(self::BITRATES) as $height) {
            $files[] = self::path($render, $revision, $height);
        }

        return $files;
    }

    public static function options(MakerVideo $video): array
    {
        if ($video->source_type === MakerVideo::YOUTUBE || ! $video->render_path || $video->status !== 'approved') {
            return [];
        }

        $options = [];
        foreach (array_keys(self::BITRATES) as $height) {
            if (self::availablePath($video, $height)) {
                $options[] = ['label' => $height.'p', 'url' => route('marketplace.public.watch.file', [
                    'videoId' => $video->id, 'quality' => $height, 'revision' => (int) $video->revision,
                ])];
            }
        }

        return $options;
    }

    public static function availablePath(MakerVideo $video, int $height): ?string
    {
        if (! isset(self::BITRATES[$height]) || ! $video->render_path || $video->source_type === MakerVideo::YOUTUBE) {
            return null;
        }
        $disk = Storage::disk('marketplace_video');
        $alternate = self::path($video->render_path, (int) $video->revision, $height);
        $file = $disk->path($alternate);

        return is_file($file) && filesize($file) > 0 && is_file($disk->path($video->render_path)) ? $alternate : null;
    }
}
