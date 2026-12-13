<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A shopper-initiated question in an ordinary private thread, independent of pickup offers. */
class MarketDayRequests
{
    public function __construct(private MakerConversations $messages) {}

    private function upcoming(int $maker): Builder
    {
        return Market::query()->select('marketplace_markets.*')
            ->join('marketplace_market_makers as roster', 'roster.market_id', '=', 'marketplace_markets.id')
            ->where('roster.maker_id', $maker)->where('roster.status', 'approved')
            ->where('marketplace_markets.status', 'published')->whereNull('superseded_by_market_id')
            ->where('starts_at', '>', now())->whereColumn('ends_at', '>', 'starts_at')
            ->orderBy('starts_at')->orderBy('marketplace_markets.id');
    }

    public function options(?Identity $shopper, Maker $maker): ?array
    {
        if ($maker->status !== 'approved' || ($shopper && $this->owns($shopper, $maker->id))) {
            return null;
        }
        $markets = $this->upcoming($maker->id)->get();
        if ($markets->isEmpty()) {
            return null;
        }

        return [
            'markets' => $markets,
            'following' => $shopper && $this->messages->follow($shopper->id, $maker->id)->exists(),
            'closed' => $shopper && $this->messages->pair($shopper->id, $maker->id)->whereNotNull('stopped_at')->exists(),
        ];
    }

    private function owns(Identity $shopper, int $maker): bool
    {
        return $shopper->memberships()->where('maker_id', $maker)->where('active', true)->where('role', 'owner')->exists();
    }

    public function preview(Identity $shopper, int $makerId, string $key, int $marketId, bool $lock = false): ?array
    {
        $maker = Maker::where('status', 'approved')->when($lock, fn ($q) => $q->lockForUpdate())->find($makerId);
        if (! $maker || $this->owns($shopper, $makerId)) {
            return null;
        }
        $market = $this->upcoming($makerId)->when($lock, fn ($q) => $q->lockForUpdate())->find($marketId);
        if (! $market) {
            return null;
        }
        if (preg_match('/^listing:([1-9][0-9]{0,18})$/D', $key, $matches)) {
            $item = Listing::publiclyVisible()->where('maker_id', $makerId)
                ->when($lock, fn ($q) => $q->lockForUpdate())->find($matches[1]);
            if (! $item) {
                return null;
            }
            $product = route('marketplace.public.product', $item->slug);
            $title = $item->title;
            $option = $item->variant_label;
        } elseif (str_starts_with($key, 'good:')) {
            $item = app(EditorialShopCatalog::class)->items()->whereStrict('maker_slug', $maker->slug)->firstWhere('slug', '===', substr($key, 5));
            if (! $item || ($item['affiliate'] ?? false) || $item['purchase_mode'] === 'quote') {
                return null;
            }
            $product = route('marketplace.public.shop.good', [$maker->slug, $item['slug']]);
            $title = $item['title'];
            $option = $item['variant_label'] ?? null;
        } else {
            return null;
        }

        $label = $title.(filled($option) ? ' ('.$option.')' : '');
        $question = 'Could you bring “'.$label.'” to '.$market->name.' on '.$market->dateLabel().'? I’d like to see it in person.';
        // Bind the review to this shopper, exact option and published schedule. A reschedule needs a new review.
        $stamp = hash_hmac('sha256', json_encode([$shopper->id, $makerId, $maker->name, $key, $product, $question,
            $market->id, $market->address, $market->timezone, $market->starts_at->timestamp, $market->ends_at->timestamp], JSON_THROW_ON_ERROR), config('app.key'));

        return compact('market', 'key', 'product', 'label', 'question', 'stamp');
    }

    public function act(Identity $shopper, int $maker, array $data): void
    {
        DB::transaction(function () use ($shopper, $maker, $data) {
            $this->messages->lockShopper($shopper->id);
            $preview = $this->preview($shopper, $maker, $data['bring_item'], (int) $data['bring_market'], true);
            if (! $preview) {
                throw ValidationException::withMessages(['bring_market' => 'This item or market is no longer available. Nothing was sent.']);
            }
            if ($data['action'] === 'market_follow') {
                if ($this->messages->pair($shopper->id, $maker)->whereNotNull('stopped_at')->exists()) {
                    throw ValidationException::withMessages(['bring_market' => 'This conversation is closed.']);
                }
                app(MakerFollows::class)->follow($shopper, Maker::findOrFail($maker));

                return;
            }
            if (! hash_equals($preview['stamp'], $data['stamp'])) {
                throw ValidationException::withMessages(['bring_market' => 'The product or event changed. Review the current details before sending.']);
            }
            $note = trim((string) ($data['note'] ?? ''));
            $body = $preview['question'].($note !== '' ? "\n\n".$note : '');
            if (mb_strlen($body) > 2000) {
                throw ValidationException::withMessages(['note' => 'Shorten your note before sending.']);
            }
            $this->messages->send($shopper->id, $maker, false, ['request_id' => $data['request_id'], 'body' => $body]);
        }, 3);
    }
}
