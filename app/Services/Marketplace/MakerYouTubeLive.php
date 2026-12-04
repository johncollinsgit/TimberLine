<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class MakerYouTubeLive
{
    public const HOST = 'www.youtube-nocookie.com';

    public function channel(Maker $maker): ?string
    {
        if (! filled(config('marketplace.youtube_read_key'))) {
            return null;
        }

        return config('marketplace.maker_youtube_channels')[$maker->slug] ?? null;
    }

    public function sync(Maker $maker, string $session, string $video): bool
    {
        $channel = $this->channel($maker);
        abort_unless($channel, 503, 'YouTube playback is unavailable for this maker.');

        return Cache::lock('maker-live:'.$session, 30)->block(10, function () use ($maker, $session, $video, $channel) {
            $shows = DB::table('marketplace_studio_live_shows');
            $row = (clone $shows)->where('id', $session)->first();
            if ($row) {
                abort_unless((int) $row->maker_id === (int) $maker->id && $row->player_host === self::HOST
                    && $row->input_uid === $video && in_array($row->state, ['live', 'ready'], true), 409);
            }
            // Only authenticated Studio heartbeats call Google. A cached result keeps its original proof time.
            $proof = Cache::remember('maker-youtube-proof:'.$channel.':'.$video, 25, function () use ($video, $channel) {
                $response = Http::withoutRedirecting()->acceptJson()->withHeaders(['X-Goog-Api-Key' => config('marketplace.youtube_read_key')])
                    ->connectTimeout(3)->timeout(8)->get('https://www.googleapis.com/youtube/v3/videos', [
                        'id' => $video, 'part' => 'snippet,status,liveStreamingDetails',
                        'fields' => 'items(id,snippet(channelId,title,liveBroadcastContent),status(privacyStatus,embeddable),liveStreamingDetails(actualStartTime,actualEndTime))',
                    ]);
                abort_unless($response->successful(), 503, 'YouTube could not verify this broadcast.');
                $item = $response->json('items.0');
                $live = data_get($item, 'id') === $video && data_get($item, 'snippet.channelId') === $channel
                    && data_get($item, 'status.privacyStatus') === 'public' && data_get($item, 'status.embeddable') === true
                    && data_get($item, 'snippet.liveBroadcastContent') === 'live' && filled(data_get($item, 'liveStreamingDetails.actualStartTime'))
                    && blank(data_get($item, 'liveStreamingDetails.actualEndTime'));

                return ['live' => $live, 'title' => mb_substr((string) data_get($item, 'snippet.title'), 0, 160), 'checked' => now()->toDateTimeString()];
            });
            if (! $proof['live']) {
                if ($row) {
                    $shows->where('id', $session)->update(['state' => 'ready', 'updated_at' => now()]);
                }

                return false;
            }
            $values = ['title' => $proof['title'], 'state' => 'live', 'last_seen_at' => $proof['checked'], 'updated_at' => now()];
            if ($row) {
                $shows->where('id', $session)->update($values);
            } else {
                $shows->insert([...$values, 'id' => $session, 'maker_id' => $maker->id, 'maker_ids' => json_encode([(int) $maker->id]),
                    'input_uid' => $video, 'player_host' => self::HOST, 'created_at' => now()]);
            }

            return true;
        });
    }
}
