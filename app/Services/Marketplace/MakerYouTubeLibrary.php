<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use Carbon\CarbonImmutable;
use DateInterval;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

class MakerYouTubeLibrary
{
    public function channel(Maker $maker): ?string
    {
        $id = config('marketplace.maker_youtube_channels', [])[$maker->slug] ?? null;

        return filled(config('marketplace.youtube_read_key')) && is_string($id) && preg_match('/^UC[\w-]{22}$/D', $id) ? $id : null;
    }

    /** Never accept an arbitrary channel, media URL, title or privacy assertion from the browser. */
    public function available(Maker $maker, ?array $selected = null): array
    {
        $channel = $this->channel($maker);
        abort_unless($channel, 403);
        $api = Http::withoutRedirecting()->acceptJson()->timeout(10)
            ->withHeaders(['X-Goog-Api-Key' => config('marketplace.youtube_read_key')]);
        try {
            $ids = $selected ?? collect($api->get('https://www.googleapis.com/youtube/v3/playlistItems', [
                'part' => 'contentDetails', 'playlistId' => 'UU'.substr($channel, 2), 'maxResults' => 50,
            ])->throw()->json('items'))->pluck('contentDetails.videoId')->all();
            if (! $ids) {
                return [];
            }
            $rows = $api->get('https://www.googleapis.com/youtube/v3/videos', [
                'part' => 'contentDetails,snippet,status', 'id' => implode(',', $ids),
                'fields' => 'items(id,snippet(title,description,channelId,liveBroadcastContent,publishedAt),status(privacyStatus,uploadStatus),contentDetails(duration))',
            ])->throw()->json('items', []);
            $films = [];
            foreach ($rows as $item) {
                $id = $item['id'] ?? '';
                $info = $item['snippet'] ?? [];
                if (! in_array($id, $ids, true) || ! preg_match('/^[\w-]{11}$/D', $id)
                    || ($info['channelId'] ?? '') !== $channel || ($info['liveBroadcastContent'] ?? '') !== 'none'
                    || ($item['status']['privacyStatus'] ?? '') !== 'public' || ($item['status']['uploadStatus'] ?? '') !== 'processed'
                    || blank($info['title'] ?? null)) {
                    continue;
                }
                $published = $info['publishedAt'] ?? '';
                if (! is_string($published) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?Z$/D', $published)) {
                    continue;
                }
                $instant = CarbonImmutable::parse($published);
                if ($instant->isFuture() || $instant->format('Y-m-d\TH:i:s') !== substr($published, 0, 19)) {
                    continue;
                }
                $span = new DateInterval($item['contentDetails']['duration']);
                $seconds = (($span->d * 24 + $span->h) * 60 + $span->i) * 60 + $span->s;
                if ($seconds < 1 || $seconds > 14400) {
                    continue;
                }
                $films[$id] = ['title' => mb_substr(trim($info['title']), 0, 160),
                    'description' => mb_substr(trim($info['description'] ?? ''), 0, 5000),
                    'duration' => $seconds, 'published_at' => $instant->toIso8601ZuluString(),
                    'date' => $instant->setTimezone('America/Los_Angeles')->toDateString()];
            }
        } catch (Throwable) {
            throw ValidationException::withMessages(['films' => 'Could not verify the public channel. Try again later.']);
        }

        return $this->withoutExisting($maker, $films);
    }

    private function withoutExisting(Maker $maker, array $films): array
    {
        $known = MakerVideo::where('maker_id', $maker->id)->where(function ($query) {
            $query->where('source_type', MakerVideo::YOUTUBE)->orWhereNotNull('source_post_url');
        })->get(['source_type', 'source_path', 'source_post_url']);
        foreach ($known as $video) {
            if ($video->source_type === MakerVideo::YOUTUBE) {
                unset($films[$video->source_path]);
            }
            if (preg_match('~^https://(?:(?:www\.|m\.)?youtube\.com/(?:watch\?v=|shorts/)|youtu\.be/)([\w-]{11})(?:$|[?&/])~D', (string) $video->source_post_url, $match)) {
                unset($films[$match[1]]);
            }
        }

        return $films;
    }

    public function import(Maker $maker, array $ids): int
    {
        $films = $this->available($maker, $ids);

        return DB::transaction(function () use ($maker, $films) {
            $current = Maker::where('status', 'approved')->lockForUpdate()->findOrFail($maker->id);
            abort_unless(MakerVideo::invited($maker->id) && $this->channel($maker) === $this->channel($current), 403);
            $new = $this->withoutExisting($current, $films);
            foreach ($new as $id => $film) {
                MakerVideo::create([
                    'maker_id' => $maker->id, 'title' => $film['title'], 'description' => $film['description'],
                    'duration' => $film['duration'], 'theme' => 'maker-showcases', 'format' => $film['duration'] > 60 ? 'long' : 'short',
                    'source_type' => MakerVideo::YOUTUBE, 'source_path' => $id,
                    'studio_options' => ['youtube_published_at' => $film['published_at']],
                    'source_post_url' => 'https://www.youtube.com/watch?v='.$id, 'status' => 'draft',
                ]);
            }

            return count($new);
        });
    }
}
