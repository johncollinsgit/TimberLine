Market Mondays · {!! \App\Services\Marketplace\MarketMondays::AREAS[$area] !!}

@foreach($features as $item)
{!! $item->label() !!}
{!! $item->title !!}
{!! $item->description !!}
{!! $item->market->name !!} · {!! route('marketplace.public.markets.show', $item->market->slug) !!}

@endforeach
This week’s markets
@foreach($markets as $market)
{!! $market->name !!}
{!! $market->dateLabel() !!}
{!! $market->address !!}
{!! route('marketplace.public.markets.show', $market->slug) !!}

@endforeach
You chose the weekly roundup from Markets & Makers.
Manage preferences · {!! route('marketplace.public.market-life') !!}
Unsubscribe from Market Mondays · {!! $unsubscribe !!}
