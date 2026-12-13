<?php

namespace App\Models\Marketplace;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MakerApplication extends Model
{
    protected $table = 'marketplace_maker_applications';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['reviews', 'submission', 'feedback'];

    public const REVIEWABLE = ['submitted', 'waitlisted'];

    public const STATES = [
        'draft' => 'Draft', 'submitted' => 'In review', 'revision' => 'Changes requested',
        'waitlisted' => 'On the waitlist', 'offered' => 'Accepted · awaiting your confirmation',
        'confirmed' => 'Confirmed', 'declined' => 'Declined', 'withdrawn' => 'Withdrawn',
    ];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'confirmed_at' => 'datetime', 'submission' => 'encrypted:array',
            'reviews' => 'encrypted:array', 'feedback' => 'encrypted', 'revision' => 'integer'];
    }

    public static function keyFor(int $marketId, int $makerId): string
    {
        return $marketId.'-'.$makerId;
    }

    public function maker(): BelongsTo
    {
        return $this->belongsTo(Maker::class);
    }

    public function score(): ?float
    {
        return collect($this->reviews)->avg('score');
    }
}
