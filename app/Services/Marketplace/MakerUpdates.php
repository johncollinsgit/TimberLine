<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MakerUpdates
{
    public function __construct(private MakerPlus $plus, private MakerHome $home) {}

    /** Resolve the same public destinations for the draft and again at submission. */
    public function context(Request $request, Maker $maker): array
    {
        $request->validate([
            'neighbor' => 'nullable|integer|min:1|prohibits:market',
            'market' => 'nullable|integer|min:1',
        ]);
        $events = collect();
        $neighbor = $footer = $market = null;
        if ($request->filled('neighbor')) {
            $neighbor = $this->home->neighbors($maker)->find($request->integer('neighbor'));
            if (! $neighbor) {
                $this->unavailable($request, $maker, 'neighbor', 'Choose another public shop to thank.');
            }
            $footer = route('marketplace.public.maker', $neighbor->slug);
        } elseif ($request->isMethod('get') || $request->filled('market')) {
            $appearances = $this->plus->appearances()->where('maker.id', $maker->id)
                ->when($request->isMethod('post'), fn ($query) => $query->where('event.id', $request->integer('market')))
                ->get();
            $dates = Market::whereKey($appearances->pluck('market_id')->all())->get();
            app(MarketNotices::class)->attach($dates);
            $active = $dates->reject->hasCancellationNotice->keyBy('id');
            $events = $appearances->filter(fn ($event) => $active->has($event->market_id))
                ->mapWithKeys(fn ($event) => [$event->market_id => $this->eventDetails($event)]);
            if ($request->filled('market')) {
                $market = $request->integer('market');
                if (! $events->has($market)) {
                    $this->unavailable($request, $maker, 'market', 'Choose a confirmed upcoming market.');
                }
                $footer = $events[$market]['label']."\n".$events[$market]['url'];
            }
        }

        return compact('events', 'market', 'neighbor', 'footer');
    }

    private function eventDetails(object $event): array
    {
        $start = Carbon::parse($event->starts_at)->timezone($event->timezone);
        $end = Carbon::parse($event->ends_at)->timezone($event->timezone);
        $date = $start->isSameDay($end)
            ? $start->format('D, M j · g:i a T')
            : $start->format('M j · g:i a T').' – '.$end->format('M j · g:i a T');
        $booth = trim((string) $event->booth);
        if ($booth !== '' && ! preg_match('/^booth\b/i', $booth)) {
            $booth = 'Booth '.$booth;
        }

        return [
            'option' => $start->format('M j').' · '.$event->name,
            'label' => implode(' · ', array_filter([$event->name, $date, $booth])),
            'url' => route('marketplace.public.markets.show', $event->slug),
        ];
    }

    private function unavailable(Request $request, Maker $maker, string $field, string $message): never
    {
        abort_if($request->isMethod('get'), 404);
        throw ValidationException::withMessages([$field => $message])
            ->redirectTo(route('marketplace.public.maker.update', $maker->id));
    }

    /** Keep review and withdrawal on plain-text posts. Only link an exact local public URL. */
    public static function linkedBody(string $body): array
    {
        $url = Str::afterLast($body, "\n");
        if (preg_match('~/(makers|markets)/([a-z0-9-]+)$~D', $url, $matches)) {
            $shop = $matches[1] === 'makers';
            $route = $shop ? 'marketplace.public.maker' : 'marketplace.public.markets.show';
            if ($url === route($route, $matches[2])) {
                return [rtrim(substr($body, 0, -strlen($url))), $url, $shop ? 'Visit this maker' : 'Market details'];
            }
        }

        return [$body, null, null];
    }
}
