<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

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
