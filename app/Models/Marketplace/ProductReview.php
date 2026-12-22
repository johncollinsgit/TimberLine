<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductReview extends Model
{
    public const REASONS = [
        'privacy' => 'Personal information',
        'abuse' => 'Abuse or harassment',
        'spam' => 'Spam or advertising',
        'unrelated' => 'Unrelated to this item',
    ];

    protected $table = 'marketplace_product_reviews';

    protected $guarded = [];

    protected $hidden = ['identity_id', 'order_line_id'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'rating' => 'integer'];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'listing_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(Identity::class, 'identity_id');
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(OrderLine::class, 'order_line_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(ProductReviewReport::class, 'review_id');
    }

    public function scopeDecidedFor(Builder $query, Identity $buyer): Builder
    {
        return $query->where('identity_id', $buyer->id)->whereIn('status', ['published', 'rejected', 'hidden'])
            ->whereHas('line', fn ($line) => $line
                ->whereColumn('marketplace_order_lines.maker_id', 'marketplace_product_reviews.maker_id')
                ->whereColumn('marketplace_order_lines.listing_id', 'marketplace_product_reviews.listing_id')
                ->whereHas('order', fn ($order) => $order->forBuyer($buyer)->where('identity_id', $buyer->id)->where('test_mode', false)));
    }

    public function scopeVisibleTo(Builder $query, ?Identity $viewer): Builder
    {
        return $query->where('status', 'published')->where('published_at', '<=', now())
            ->whereHas('author', fn ($member) => $member->where('active', true))
            ->whereHas('listing', fn ($product) => $product->publiclyVisible()
                ->whereColumn('marketplace_listings.maker_id', 'marketplace_product_reviews.maker_id'))
            ->when($viewer, fn ($visible) => $visible->whereNotExists(fn ($edge) => $edge->from('marketplace_friendships')
                ->where('actor_kind', 'person')->where(fn ($q) => $q->where('low_blocked', true)->orWhere('high_blocked', true))
                ->where(fn ($pair) => $pair->where(fn ($left) => $left->where('low_id', $viewer->id)
                    ->whereColumn('high_id', 'marketplace_product_reviews.identity_id'))
                    ->orWhere(fn ($right) => $right->where('high_id', $viewer->id)
                        ->whereColumn('low_id', 'marketplace_product_reviews.identity_id')))));
    }
}
