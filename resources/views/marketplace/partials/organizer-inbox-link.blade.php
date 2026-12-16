@if($market->status === 'published' && !$market->superseded_by_market_id)
    <a @unless(isset($selected)) class="outline" @endunless href="{{ route('marketplace.public.account.messages', ['inquiries' => $market->id]) }}#organizer-inbox">Shopper messages</a>
@endif
