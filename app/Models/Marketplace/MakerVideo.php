<?php

namespace App\Models\Marketplace;

use App\Services\Marketplace\MakerCommunity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MakerVideo extends Model
{
    public const YOUTUBE = 'video/youtube';

    public const THEMES = [
        'starting-a-business' => 'Starting a business',
        'behind-the-scenes' => 'Behind the scenes',
        'maker-showcases' => 'Maker showcases',
    ];

    protected $table = 'marketplace_videos';

    protected $guarded = [];

    protected $hidden = ['source_path', 'render_path', 'studio_options'];

    protected function casts(): array
    {
        return ['publish_at' => 'datetime', 'revision' => 'integer', 'duration' => 'float', 'studio_options' => 'array'];
    }

    public function scopeEditable(Builder $query): Builder
    {
        return $query->where(fn ($sources) => $sources->where('source_type', '!=', self::YOUTUBE)
            ->orWhere(fn ($pending) => $pending->where('status', 'draft')->whereNull('render_path')->whereNull('publish_at'))
            ->orWhere(fn ($linked) => $linked->where('source_type', self::YOUTUBE)->published()));
    }

    // YouTube's public calendar uses Pacific time. The archive predates Studio
    // and has its verified original instant in publish_at, before the import.
    public function youtubePublishedAt(): ?CarbonImmutable
    {
        if (! preg_match('~^https://www\.youtube\.com/watch\?v=([\w-]{11})$~D', (string) $this->source_post_url, $match)) {
            return null;
        }
        $instant = $this->studio_options['youtube_published_at'] ?? null;
        if ($instant) {
            return CarbonImmutable::parse($instant)->setTimezone('America/Los_Angeles');
        }

        $archive = config('marketplace.youtube_films', [])[$match[1]] ?? null;
        if ($archive && $this->publish_at && $this->created_at && $this->publish_at->lt($this->created_at)
            && $archive['maker_slug'] === $this->maker?->slug) {
            return $this->publish_at->toImmutable()->setTimezone('America/Los_Angeles');
        }

        return null;
    }

    public function commentsEnabled(): bool
    {
        return ($this->studio_options['comments'] ?? true) && ! ($this->studio_options['children'] ?? false);
    }

    public function releaseStatus(): string
    {
        return ($this->studio_options['visibility'] ?? 'public') === 'unlisted' ? 'unlisted' : 'approved';
    }

    public function shareKey(): string
    {
        return hash_hmac('sha256', implode(':', ['unlisted', $this->id, $this->revision, $this->publish_at?->timestamp]), config('app.key'));
    }

    public function maker(): BelongsTo
    {
        return $this->belongsTo(Maker::class, 'maker_id');
    }

    public function tags(): HasMany
    {
        return $this->hasMany(MakerVideoTag::class, 'video_id');
    }

    public static function invited(int $makerId): bool
    {
        return DB::table('marketplace_video_invitations')->where('maker_id', $makerId)->exists();
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'approved')->where(function (Builder $sources) {
            $sources->where(fn ($upload) => $upload->where('source_type', '!=', self::YOUTUBE)->whereNotNull('render_path'));
            foreach (config('marketplace.youtube_films', []) as $id => $film) {
                $sources->orWhere(fn ($youtube) => $youtube->where('source_type', self::YOUTUBE)->where('source_path', $id)
                    ->whereHas('maker', fn ($maker) => $maker->where('slug', $film['maker_slug'])));
            }
        })->where('publish_at', '<=', now())
            ->whereHas('maker', fn (Builder $maker) => $maker->where('status', 'approved'));
    }

    public function scopeWithoutBlockedShops(Builder $query, ?Identity $viewer): Builder
    {
        return $query->when($viewer, fn (Builder $videos) => $videos->whereNotIn(
            'maker_id', app(MakerCommunity::class)->blockedShops($viewer)
        ));
    }

    public function isPlayable(): bool
    {
        return $this->source_type === self::YOUTUBE
            ? $this->youtubeFilm() !== null
            : filled($this->render_path) && Storage::disk('marketplace_video')->exists($this->render_path);
    }

    public function youtubeFilm(): ?array
    {
        if ($this->source_type !== self::YOUTUBE) {
            return null;
        }
        $film = config('marketplace.youtube_films.'.$this->source_path);

        return $film && $this->maker->slug === $film['maker_slug']
            ? [...$film, 'video_id' => $this->source_path, 'url' => 'https://www.youtube.com/watch?v='.$this->source_path] : null;
    }
}
