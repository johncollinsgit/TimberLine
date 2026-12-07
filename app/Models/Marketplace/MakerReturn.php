<?php

namespace App\Models\Marketplace;

use App\Services\Marketplace\MarketplaceNativeOperation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class MakerReturn extends Model
{
    protected $table = 'marketplace_returns';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['buyer_message' => 'encrypted', 'maker_message' => 'encrypted', 'quantity' => 'integer'];
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(OrderLine::class, 'order_line_id');
    }

    public function refundKey(): string
    {
        return app(MarketplaceNativeOperation::class)->key('maker-return:'.$this->id);
    }

    public function refundConfirmed(): bool
    {
        if ($this->status !== 'received') {
            return false;
        }
        $operation = Operation::where('uuid', $this->refundKey())->where('subject_id', $this->order_line_id)->first();
        if (! $operation) {
            return false;
        }
        $result = $operation->result;
        $receipt = match ($operation->kind) {
            'native_refund' => isset($result['id']) ? 'native-refund:'.$result['id'] : null,
            'paypal_refund' => isset($result['id']) ? 'paypal-refund:'.$result['id'] : null,
            'refund' => isset($result['refundCreate']['refund']['id']) ? 'refund:'.Str::afterLast($result['refundCreate']['refund']['id'], '/') : null,
            default => null,
        };

        return $receipt && LedgerEntry::where('source_key', $receipt.':'.$this->order_line_id)
            ->where('order_line_id', $this->order_line_id)->where('kind', 'refund')->exists();
    }

    public function label(): string
    {
        return match ($this->status) {
            'requested' => 'Waiting for the maker',
            'approved' => 'Return instructions from the maker',
            'declined' => 'Maker declined the return',
            'received' => $this->refundConfirmed() ? 'Refund confirmed' : 'Item received · awaiting refund',
        };
    }
}
