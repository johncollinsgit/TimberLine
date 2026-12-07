@if(request()->routeIs('marketplace.public.*') && session('marketplace_identity'))
    @php($viewer = app(\App\Services\Marketplace\MarketplaceAccess::class)->identity(request()))
    @if($viewer)
        @php($unread = app(\App\Services\Marketplace\MarketplaceNotifications::class)->inbox($viewer)->whereNull('read_at')->count())
        <a class="notice-bell" href="{{ route('marketplace.public.account.notifications') }}" aria-label="Notifications{{ $unread ? ', '.$unread.' unread' : '' }}"
            @if(request()->routeIs('marketplace.public.account.notifications')) aria-current="page" @endif>
            @include('marketplace.partials.icon', ['name' => 'bell'])
            @if($unread)<span aria-hidden="true">{{ $unread > 99 ? '99+' : $unread }}</span>@endif
        </a>
    @endif
@endif
