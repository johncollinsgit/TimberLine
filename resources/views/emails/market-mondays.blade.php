@if(\App\Services\Marketplace\MarketplaceMailBrand::preview())
    @include('emails.basket-mondays')
@else
<!doctype html>
<html lang="en"><body style="margin:0;background:#f3f4ee;color:#173c2e;font:16px/1.5 Arial,sans-serif">
<div style="max-width:580px;margin:auto;padding:26px;background:white">
    <p>Markets &amp; Makers · {{ \App\Services\Marketplace\MarketMondays::AREAS[$area] }}</p>
    <h1 style="font:600 36px/1.15 Georgia,serif">Market Mondays</h1>
    @foreach($features as $item)
        <div style="background:{{ $item->kind === 'editorial' ? '#eaf0e5' : '#fff2d8' }};padding:16px;margin-bottom:16px">
            <strong>{{ $item->label() }}</strong>
            <h2 style="font-size:20px">{{ $item->title }}</h2>
            <p>{{ $item->description }}</p>
            <a href="{{ route('marketplace.public.markets.show',$item->market->slug) }}">{{ $item->market->name }}</a>
        </div>
    @endforeach
    <h2>This week’s markets</h2>
    @foreach($markets as $market)
        <p><strong><a href="{{ route('marketplace.public.markets.show',$market->slug) }}">{{ $market->name }}</a></strong><br>
            {{ $market->dateLabel() }}<br>{{ $market->address }}</p>
    @endforeach
    <p style="border-top:1px solid #dce0d6;padding-top:16px;font-size:14px">You chose the weekly roundup from Markets &amp; Makers.<br>
        <a href="{{ route('marketplace.public.market-life') }}">Manage preferences</a> · <a href="{{ $unsubscribe }}">Unsubscribe from Market Mondays</a></p>
</div>
</body></html>
@endif
