@if($noticeCounts ?? null)
    @php($unread = $noticeCounts->total)
    <a class="notice-bell" href="{{ route('marketplace.public.account.notifications') }}" aria-label="Notifications{{ $unread ? ', '.$unread.' unread' : '' }}"
        data-notice-settings="{{ route('marketplace.public.account.notifications.preferences') }}"
        data-notice-inbox="{{ route('marketplace.public.account.messages') }}"
        data-badge-source="{{ route('marketplace.public.account.notifications.counts', ['shop' => $badgeShop ?? null]) }}"
        data-initial-chats="{{ isset($badgeShop) ? $noticeCounts->shop_chats : $noticeCounts->chats }}"
        @if(request()->routeIs('marketplace.public.account.notifications')) aria-current="page" @endif>
        @include('marketplace.partials.icon', ['name' => 'bell'])
        @if($unread)<span aria-hidden="true">{{ $unread > 99 ? '99+' : $unread }}</span>@endif
    </a>
@endif
