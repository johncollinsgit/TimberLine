<?php

namespace App\Console\Commands;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use DateInterval;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PublishModernForestryFilm extends Command
{
    protected $signature = 'marketplace:modern-forestry-film {--publish : Publish the official film and withdraw the original} {--restore : Restore the previous publication}';

    protected $description = 'Inspect or replace the Modern Forestry story with its official public YouTube film';

    private const VIDEO = 'HvqxBaLTTiY';

    private const OLD_TITLE = 'Pricing a first candle batch';

    public function handle(): int
    {
        if ($this->option('restore') && $this->option('publish')) {
            $this->error('Choose one action.');

            return self::FAILURE;
        }
        $source = config('marketplace.youtube_films.'.self::VIDEO);
        $maker = Maker::where('slug', $source['maker_slug'])->where('status', 'approved')->sole();
        $metadata = $this->option('restore') ? null : $this->verifiedSource($source);
        $result = DB::transaction(function () use ($maker, $source, $metadata) {
            Maker::whereKey($maker->id)->where('status', 'approved')->lockForUpdate()->firstOrFail();
            $videos = MakerVideo::where('maker_id', $maker->id);
            $previous = (clone $videos)->where('title', self::OLD_TITLE)->where('source_type', '!=', MakerVideo::YOUTUBE)->lockForUpdate()->sole();
            $film = (clone $videos)->where('source_type', MakerVideo::YOUTUBE)->where('source_path', self::VIDEO)->lockForUpdate()->first();
            $audit = $film ? Audit::where('action', 'video.story.published')->where('subject_id', $film->id)->latest('id')->first() : null;
            if ($film && (! $audit || ($audit->details['previous_id'] ?? null) !== $previous->id || ($audit->details['previous_revision'] ?? null) !== $previous->revision)) {
                throw new RuntimeException('The previous publication changed. Review both records before continuing.');
            }
            if ($this->option('restore')) {
                if ($previous->status === 'approved' && $film?->status === 'withdrawn') {
                    return 'The previous publication is already restored.';
                }
                if ($previous->status !== 'withdrawn' || $film?->status !== 'approved') {
                    throw new RuntimeException('There is no matching published replacement to restore.');
                }
                $film->update(['status' => 'withdrawn']);
                $previous->update(['status' => 'approved']);
                Audit::create(['action' => 'video.story.restored', 'subject_id' => $film->id, 'details' => ['previous_id' => $previous->id]]);

                return 'Restored video '.$previous->id.' and withdrew video '.$film->id.'.';
            }
            if (! $this->option('publish')) {
                return 'Verified '.$metadata['title'].' ('.$metadata['duration'].' seconds). Previous ID '.$previous->id.' is '.$previous->status.'.';
            }
            if ($film?->status === 'approved' && $previous->status === 'withdrawn') {
                return 'Already published as video '.$film->id.'.';
            }
            if ($previous->status !== 'approved' || ($film && $film->status !== 'withdrawn')) {
                throw new RuntimeException('The current publication changed. Review both records before continuing.');
            }
            $film ??= new MakerVideo(['maker_id' => $maker->id, 'source_type' => MakerVideo::YOUTUBE, 'source_path' => self::VIDEO]);
            $film->fill(['title' => $metadata['title'], 'description' => 'Modern Forestry shares the story behind its soy candle business.',
                'format' => 'long', 'theme' => 'starting-a-business', 'source_post_url' => 'https://www.youtube.com/watch?v='.self::VIDEO,
                'duration' => $metadata['duration'], 'status' => 'approved', 'publish_at' => now()])->save();
            $previous->update(['status' => 'withdrawn']);
            Audit::create(['action' => 'video.story.published', 'subject_id' => $film->id, 'details' => [
                'maker_id' => $maker->id, 'previous_id' => $previous->id, 'previous_revision' => $previous->revision,
                'channel_id' => $source['channel_id'], 'video_id' => self::VIDEO, 'title' => $metadata['title'], 'duration_seconds' => $metadata['duration'],
                'source' => 'YouTube Data API', 'public_embeddable' => true, 'cover' => 'Commissioned generated editorial illustration',
            ]]);

            return 'Published video '.$film->id.' and withdrew video '.$previous->id.'.';
        });
        $this->info($result);

        return self::SUCCESS;
    }

    private function verifiedSource(array $source): array
    {
        $key = config('marketplace.youtube_read_key');
        if (! $key || ! is_file(public_path($source['poster']))) {
            throw new RuntimeException('Configure the authorized YouTube read key and deploy the reviewed cover.');
        }
        $response = Http::withoutRedirecting()->withHeaders(['X-Goog-Api-Key' => $key])->timeout(10)
            ->get('https://www.googleapis.com/youtube/v3/videos', ['id' => self::VIDEO, 'part' => 'snippet,status,contentDetails',
                'fields' => 'items(id,snippet(title,channelId),status(privacyStatus,embeddable),contentDetails(duration))']);
        $row = $response->json('items.0');
        if (! $response->successful() || ($row['id'] ?? null) !== self::VIDEO || data_get($row, 'snippet.channelId') !== $source['channel_id']
            || data_get($row, 'status.privacyStatus') !== 'public' || data_get($row, 'status.embeddable') !== true) {
            throw new RuntimeException('YouTube did not confirm this public embeddable film on the approved maker channel.');
        }
        $interval = new DateInterval(data_get($row, 'contentDetails.duration'));
        $duration = ($interval->d * 24 + $interval->h) * 3600 + $interval->i * 60 + $interval->s;
        $title = trim((string) data_get($row, 'snippet.title'));
        if ($duration < 60 || $title === '' || mb_strlen($title) > 160) {
            throw new RuntimeException('The provider metadata changed. Review the current film before publication.');
        }

        return ['title' => $title, 'duration' => $duration];
    }
}
