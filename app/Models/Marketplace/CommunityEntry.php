<?php

namespace App\Models\Marketplace;

use App\Services\Marketplace\CirclePolls;
use App\Services\Marketplace\CommunityAuthors;
use App\Services\Marketplace\MakerCircles;
use App\Services\Marketplace\MakerCommunity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

class CommunityEntry extends Model
{
    protected $table = 'marketplace_community_entries';

    protected $guarded = [];

    public bool $linksToProfile = false;

    public ?string $authorPortrait = null;

    protected function casts(): array
    {
        return ['story_context' => 'array', 'published_at' => 'datetime', 'reported_at' => 'datetime'];
    }

    public function identity(): BelongsTo
    {
        return $this->belongsTo(Identity::class);
    }

    public function maker(): BelongsTo
    {
        return $this->belongsTo(Maker::class);
    }

    public function market(): BelongsTo
    {
        return $this->belongsTo(Market::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function photo(): HasOne
    {
        return $this->hasOne(CommunityPhoto::class, 'entry_id')->select('entry_id', 'alt', 'feature_consented_at', 'featured_at');
    }

    public function likes(): HasMany
    {
        return $this->hasMany(CommunityLike::class, 'entry_id');
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(MakerVideo::class);
    }

    /** A reply, answer or photo inherits its root post's audience. Guests see only public circles. */
    public function scopeCircleAccess(Builder $query, ?Identity $viewer): Builder
    {
        return $query->whereNotIn(DB::raw('coalesce(parent_id, id)'), self::restrictedRoots($viewer));
    }

    private static function restrictedRoots(?Identity $viewer): \Illuminate\Database\Query\Builder
    {
        return DB::table('marketplace_circle_posts')
            ->whereNotIn('circle_id', app(MakerCircles::class)->readable($viewer)->select('id'))->select('entry_id');
    }

    public function scopeRestrictedCircle(Builder $query): Builder
    {
        return $query->whereIn(DB::raw('coalesce(parent_id, id)'), self::restrictedRoots(null));
    }

    /** A pending status alone is not a safety flag. This scope also powers aggregate counts. */
    public function scopeForModeration(Builder $query, bool $includeCases = true): Builder
    {
        return $query->where(function (Builder $rows) use ($includeCases) {
            $rows->circleAccess(null);
            if ($includeCases) {
                $rows->orWhere(fn ($flagged) => $flagged->where('status', 'pending')->whereNotNull('report_reason'))
                    ->orWhere(fn ($reported) => $reported->where('status', 'published')->whereNotNull('reported_at'));
            }
        });
    }

    public function scopePublished(Builder $query, int|array|Builder|null $videoId = null, bool $includeReplies = true, ?Identity $viewer = null): Builder
    {
        // Video discussions only belong on the public edition viewers commented on.
        return $query->where('status', 'published')
            ->when(is_array($videoId) || $videoId instanceof Builder, fn ($q) => $q->whereIn('video_id', $videoId), fn ($q) => $q->where('video_id', $videoId))
            // Story answers stay in the post's chronological thread. A removed question
            // also removes its answers from public counts, photos, likes and permalinks.
            ->when($videoId === null && $includeReplies, fn ($q) => $q->where(fn ($rows) => $rows
                ->whereNull('reply_to_id')->orWhereIn('reply_to_id', self::query()->published(null, false, $viewer)
                ->whereNotNull('parent_id')->whereNull('reply_to_id')->select('id'))))
            ->when($videoId !== null, fn ($q) => $q->whereHas('video', fn ($video) => $video->published()
                ->whereColumn('marketplace_videos.revision', 'marketplace_community_entries.video_revision')))
            ->when($videoId !== null && $includeReplies, fn ($q) => $q->where(fn ($rows) => $rows
                ->whereNull('parent_id')->orWhereIn('parent_id', self::published($videoId, false)->whereNull('parent_id')->select('id'))))
            ->when($videoId === null, fn ($q) => $q->circleAccess($viewer))
            ->whereHas('identity', fn ($identity) => $identity->where('active', true))
            ->where(fn ($q) => $q->whereNull('maker_id')->orWhereHas('maker', fn ($maker) => $maker->where('status', 'approved')))
            ->where(fn ($q) => $q->whereNull('market_id')->orWhereHas('market', fn ($market) => $market->where('status', 'published')));
    }

    public function scopeVisible(Builder $query, ?Identity $viewer = null): Builder
    {
        return $query->published(null, true, $viewer)->where(fn ($q) => $q->whereNull('parent_id')
            ->orWhereHas('parent', fn ($parent) => $parent->published(null, false, $viewer)));
    }

    public function scopeFeatured(Builder $query): Builder
    {
        return $query->visible()->whereHas('photo', fn ($photo) => $photo->whereNotNull('featured_at')->whereNotNull('feature_consented_at'))->with('photo');
    }

    // Scope the signed-in discussion, leaving publication and moderation independent.
    public function scopeForParticipant(Builder $query, ?Identity $viewer): Builder
    {
        if (! $viewer) {
            return $query;
        }

        $blocked = app(MakerCommunity::class)->blockedPeople($viewer);

        return $query->whereNotIn('identity_id', clone $blocked)
            ->where(fn ($rows) => $rows->whereNull('reply_to_id')
                ->orWhereNotIn('reply_to_id', self::query()->select('id')->whereIn('identity_id', clone $blocked)))
            ->where(fn ($rows) => $rows->whereNull('parent_id')
                ->orWhereNotIn('parent_id', self::query()->select('id')->whereIn('identity_id', $blocked)));
    }

    public function scopeWithAuthors(Builder $query, ?Identity $viewer): Builder
    {
        return $query->with(['maker:id,name,slug,image_url,status', 'market:id,name,slug,image_url'])
            ->afterQuery(fn ($entries) => app(CommunityAuthors::class)->attachProfiles($entries, $viewer));
    }

    public function authorUrl(bool $visitor = false): ?string
    {
        return match (true) {
            $this->actor_kind === 'maker' && $this->maker !== null => route('marketplace.public.maker', ['slug' => $this->maker->slug, ...($visitor ? ['visitor' => 1] : [])]),
            $this->actor_kind === 'market' && $this->market !== null => route('marketplace.public.markets.show', $this->market->slug),
            $this->actor_kind === 'customer' && $this->linksToProfile => route('marketplace.public.social.profile', ['person', $this->identity_id]),
            default => null,
        };
    }

    public function scopeForFeed(Builder $query, ?Identity $viewer): Builder
    {
        return $query->visible($viewer)->forParticipant($viewer)->withAuthors($viewer)->with(['photo', 'question:id,public_name,parent_id'])
            ->withCount(['likes', 'replies' => fn ($replies) => $replies->published(null, true, $viewer)->forParticipant($viewer)])
            ->withExists(['likes as viewer_likes' => fn ($likes) => $likes->where('identity_id', $viewer?->id ?? 0)])
            ->afterQuery(fn ($entries) => CirclePolls::prepare($entries, $viewer));
    }
}
