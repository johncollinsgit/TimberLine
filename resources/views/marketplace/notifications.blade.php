@extends('marketplace.layout')
@section('title', 'Your notifications')
@section('content')
<div class="page-shell customer-account favorite-page">
    <a href="{{ route('marketplace.public.account') }}" class="back-link">Your account</a>
    <h1>Your notifications</h1>
    @if($items->isNotEmpty())
        <form method="post" action="{{ route('marketplace.public.account.notifications.read-all') }}">
            @csrf<button class="text-button">Mark all as read</button>
        </form>
    @endif
    <ul class="market-notices">
        @forelse($items as $item)
            <li>
                <div>
                    @unless($item->read_at)<small class="notice-unread">Unread</small>@endunless
                    <p>{{ $item->message }}</p>
                    <time datetime="{{ \Illuminate\Support\Carbon::parse($item->created_at)->toIso8601String() }}">{{ \Illuminate\Support\Carbon::parse($item->created_at)->diffForHumans() }}</time>
                </div>
                <div class="inline-actions">
                    @if(in_array($item->kind, ['pickup_ready', 'pickup_collected', 'pickup_reminder', 'pickup_option', 'return_update'], true))
                        <a class="text-link" href="{{ route('marketplace.public.account.order', $item->subject_id) }}">View order</a>
                    @elseif($item->kind === 'market_change')
                        <a class="text-link" href="{{ route('marketplace.public.markets', ['market' => $item->subject_id]) }}">View market</a>
                    @elseif($item->kind === 'vendor_reminder')
                        <a class="text-link" href="{{ route('marketplace.public.vendor.show', $item->subject_id) }}">Review booth details</a>
                    @elseif($item->kind === 'application_result')
                        <a class="text-link" href="{{ route('marketplace.public.applications.apply', ['marketId' => $item->subject_id, 'maker' => $item->maker_id]) }}">View application</a>
                    @elseif($item->kind === 'application_review')
                        <a class="text-link" href="{{ route('marketplace.public.applications.manage', $item->subject_id) }}#review">Review applications</a>
                    @elseif($item->kind === 'social_circle')
                        <a class="text-link" href="{{ route('marketplace.public.social.circle',$item->subject_id) }}">Open circle</a>
                    @elseif($item->kind === 'social_friend')
                        <a class="text-link" href="{{ route('marketplace.public.social.hub') }}">Your friends</a>
                    @elseif($item->kind === 'social_recommendation')
                        <a class="text-link" href="{{ route('marketplace.public.community.permalink',$item->subject_id) }}">View recommendation</a>
                    @elseif($item->kind === 'return_requested')
                        <a class="text-link" href="{{ route('marketplace.public.returns.maker', $item->maker_id) }}">Review returns</a>
                    @elseif($item->kind === 'pickup_ask_received')
                        <a class="text-link" href="{{ route('marketplace.public.pickup.maker', $item->maker_id) }}">Review pickup requests</a>
                    @elseif($item->kind === 'maker_packing')
                        <a class="text-link" href="{{ route('marketplace.public.pickup.maker', $item->maker_id) }}#packing">Open handoff list</a>
                    @elseif($item->kind === 'maker_pickup_arrangement')
                        <a class="text-link" href="{{ route('marketplace.public.pickup.maker', $item->maker_id) }}#arrangements">Review pickup arrangements</a>
                    @elseif($item->kind === 'pickup_ask')
                        <a class="text-link" href="{{ route('marketplace.public.pickup.asks') }}">View pickup requests</a>
                    @elseif(in_array($item->kind, ['community_like', 'community_reply'], true))
                        <a class="text-link" href="{{ route('marketplace.public.community.permalink', $item->subject_id) }}">View conversation</a>
                    @elseif($item->kind === 'community_review')
                        <a class="text-link" href="{{ route('marketplace.public.community.mine') }}">Your contributions</a>
                    @else
                        <a class="text-link" href="{{ route('marketplace.public.maker.dashboard', $item->maker_id) }}{{ $item->kind === 'invitation' ? '?tab=markets' : '' }}">{{ $item->kind === 'invitation' ? 'Open market invitations' : 'Open maker workspace' }}</a>
                    @endif
                    @unless($item->read_at)
                        <form method="post" action="{{ route('marketplace.public.account.notifications.read', $item->event_key) }}">
                            @csrf<button class="text-button">Mark as read</button>
                        </form>
                    @endunless
                </div>
            </li>
        @empty
            <li><p>You’re all caught up. New updates will appear here.</p></li>
        @endforelse
    </ul>
    {{ $items->links('marketplace.partials.pagination') }}
</div>
@endsection
