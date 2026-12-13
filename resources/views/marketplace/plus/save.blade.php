@if($market->ends_at->isFuture())
    @php($eventMember = app(\App\Services\Marketplace\MarketplaceAccess::class)->identity(request()))
    @if($eventMember && \Illuminate\Support\Facades\DB::table('marketplace_saved_events')->where(['identity_id'=>$eventMember->id,'market_id'=>$market->id])->exists())
        <a class="button secondary" href="{{ route('marketplace.public.plus.preferences') }}">Saved · Manage reminder</a>
    @elseif($eventMember)
        <form method="post" action="{{ route('marketplace.public.plus.event',$market->id) }}">@csrf<button class="button secondary">Save this event</button></form>
    @else
        <a class="text-link" href="{{ route('marketplace.public.account',['role'=>'customer']) }}">Sign in to save this event</a>
    @endif
@endif
