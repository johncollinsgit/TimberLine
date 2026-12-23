@extends('emails.marketplace-letter', ['title' => 'This week’s markets', 'eyebrow' => 'Market Mondays · '.\App\Services\Marketplace\MarketMondays::AREAS[$area]])
@section('body')
    @foreach($features as $item)
        <div style="padding:15px;border-radius:12px;background:#f6f2e8;margin-bottom:16px">
            <strong>{{ $item->label() }}</strong>
            <h2 style="font:normal 22px Georgia,serif">{{ $item->title }}</h2>
            <p>{{ $item->description }}</p>
            @include('emails.partials.marketplace-action', ['target' => route('marketplace.public.markets.show', $item->market->slug), 'label' => $item->market->name])
        </div>
    @endforeach
    @foreach($markets as $market)
        <p style="margin:14px 0 10px"><strong>{{ $market->name }}</strong><br>{{ $market->dateLabel() }}<br>{{ $market->address }}</p>
        @include('emails.partials.marketplace-action', ['target' => route('marketplace.public.markets.show', $market->slug), 'label' => 'View market'])
    @endforeach
@endsection
@section('note')
    You chose the weekly roundup from {{ \App\Services\Marketplace\MarketplaceMailBrand::name() }}.<br>
    <a href="{{ route('marketplace.public.market-life') }}">Manage preferences</a> · <a clicktracking="off" href="{{ $unsubscribe }}">Unsubscribe from Market Mondays</a>
@endsection
