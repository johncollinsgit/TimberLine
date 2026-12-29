@extends('marketplace.layout')
@section('title', 'Your notifications')
@section('content')
@include('marketplace.partials.chat-style')
<div class="mm-chat chat-index mm-notifications">
    <div class="chat-title">
        <h1>Notifications</h1>
        <a class="chat-tool" href="{{ route('marketplace.public.account.messages') }}">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 13l3-9h12l3 9v5a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zM3 13h5l1.5 3h5l1.5-3h5"/></svg>
            Inbox
        </a>
    </div>
    <nav class="notice-tabs" aria-label="Filter notifications">
        <a href="{{ route('marketplace.public.account.notifications') }}" @unless($messages) aria-current="page" @endunless>All</a>
        <a href="{{ route('marketplace.public.account.notifications',['messages'=>1]) }}" @if($messages) aria-current="page" @endif>Messages</a>
        <a href="{{ route('marketplace.public.account.notifications.preferences') }}">Alert settings</a>
        <a href="{{ route('marketplace.public.account.messages',['new'=>1]) }}">New message</a>
    </nav>
    @unless($messages)
        @if(session('study_result'))<p role="status">{{ session('study_result') }}</p>@endif
        @if($study ?? null)
            <details class="notice-video" id="return-study" @if(session('study_private_changed')) open @endif>
                <summary>Shopping study · {{ $study['joined'] ? 'Joined' : 'Optional' }}</summary>
                <p>For 90 days, share visit days, shop suggestions, reply opens and order issues. We compare public replies, orders, refunds, blocks and muted alerts.</p>
                <p>The team sees totals. No messages or card details. Leave anytime to erase study data.</p>
                <form method="post" action="{{ route('marketplace.public.account.notifications.study') }}">
                    @csrf
                    <input type="hidden" name="version" value="{{ $study['version'] }}">
                    <button class="button compact secondary" name="enabled" value="{{ $study['joined'] ? 0 : 1 }}">
                        {{ $study['joined'] ? 'Leave and erase study data' : 'Join the study' }}
                    </button>
                </form>
                @if($study['privateReplies'] || $study['canEnablePrivate'])
                    <div class="notice-study-option">
                        <p><strong>Private product questions</strong><br>Optional. Share reply times and when you open a reply. Message text stays private.</p>
                        <form method="post" action="{{ route('marketplace.public.account.notifications.study') }}">
                            @csrf
                            <input type="hidden" name="version" value="{{ $study['version'] }}">
                            <input type="hidden" name="scope" value="private_replies">
                            <button class="button compact secondary" name="enabled" value="{{ $study['privateReplies'] ? 0 : 1 }}">
                                {{ $study['privateReplies'] ? 'Stop and erase reply data' : 'Count my private replies' }}
                            </button>
                        </form>
                    </div>
                @endif
            </details>
        @endif
    @endunless
    <ul class="market-notices">
        @forelse($items as $item)
            @if(in_array($item->kind, ['maker_chat', 'shopper_chat'], true))
                @php
                    $toShop = $item->kind === 'maker_chat';
                    $sender = $shops->get($toShop ? $item->maker_id : $item->subject_id);
                    $created = \Illuminate\Support\Carbon::parse($item->created_at);
                @endphp
                <li @class(['chat-notice', 'chat-notice-unread' => !$item->read_at])>
                    <form class="notice-chat-open" method="post" action="{{ route('marketplace.public.account.notifications.message', $item->event_key) }}">
                        @csrf
                        <input type="hidden" name="page" value="{{ $items->currentPage() }}">
                        @if($messages)<input type="hidden" name="messages" value="1">@endif
                        <button type="submit" class="notice-chat-row">
                            <span class="chat-photo" aria-hidden="true">
                                @if($sender?->avatarUrl())
                                    <img alt="" width="44" height="44" src="{{ $sender->avatarUrl() }}" referrerpolicy="no-referrer">
                                @else
                                    @include('marketplace.partials.icon',['name'=>'bell'])
                                @endif
                            </span>
                            <span class="notice-chat-summary">
                                <strong>{{ $sender?->name ?? 'Private message' }}</strong>
                                <span>{{ !$toShop && $item->message === \App\Services\Marketplace\MarketplaceNotifications::SHOPPER_CHAT_MESSAGE ? 'Sent you a message' : $item->message }}</span>
                                <time datetime="{{ $created->toIso8601String() }}">{{ $created->diffInSeconds(now()) < 60 ? 'Just now' : $created->diffForHumans() }}</time>
                            </span>
                            <span class="notice-chat-label">Open message</span>
                        </button>
                    </form>
                    @unless($item->read_at)
                        <form class="notice-chat-dismiss" method="post" action="{{ route('marketplace.public.account.notifications.read', $item->event_key) }}">
                            @csrf
                            @if($messages)<input type="hidden" name="messages" value="1">@endif
                            <button type="submit" aria-label="Unread. Mark as read" title="Mark as read">
                                <svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12l5 5L20 6"/></svg>
                            </button>
                        </form>
                    @endunless
                </li>
                @continue
            @endif
            @if($entry = $storyAlerts->get($item->event_key))
                @include('marketplace.community.notice')
                @continue
            @endif
            @if($entry = $videoAlerts->get($item->event_key))
                @php
                    [$heading, $action] = match ($item->kind) {
                        'video_reply' => [$entry->public_name.' replied', 'Read reply'],
                        'video_question' => [$entry->public_name.' commented', 'Open question'],
                        default => $entry->parent_id ? ['Your reply is live', 'View your reply'] : ['Your comment is live', 'View comment'],
                    };
                    $created = \Illuminate\Support\Carbon::parse($item->created_at);
                @endphp
                <li class="notice-discussion" id="video-notice-{{ $entry->id }}">
                    <div class="notice-film">
                        @if($photo = $entry->video->maker->avatarUrl())
                            <img alt="" width="54" height="54" loading="lazy" src="{{ $photo }}" referrerpolicy="no-referrer">
                        @else
                            <span class="notice-camera" aria-hidden="true"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><rect x="2" y="5" width="14" height="14" rx="3"/><path d="m16 10 6-4v12l-6-4"/></svg></span>
                        @endif
                        <div>
                            <strong>@unless($item->read_at)<span class="notice-dot" aria-label="Unread" role="img"></span>@endunless{{ $heading }}</strong>
                            <span>{{ $entry->video->title }}</span>
                        </div>
                    </div>
                    <p>{{ Str::limit(Str::squish($entry->body), 120, '…') }}</p>
                    <form method="post" action="{{ route('marketplace.public.account.notifications.discussion', $item->event_key) }}">
                        @csrf
                        <input type="hidden" name="page" value="{{ $items->currentPage() }}">
                        <time datetime="{{ $created->toIso8601String() }}">{{ $created->diffInSeconds(now()) < 60 ? 'Just now' : $created->diffForHumans() }}</time>
                        <a class="button compact secondary notice-alert-settings" href="{{ route('marketplace.public.account.notifications.preferences', ['video' => $entry->video_id]) }}">Video alerts</a>
                        <button class="button compact">{{ $action }}</button>
                    </form>
                </li>
                @continue
            @endif
            @php($canceledBooth = $item->kind === \App\Services\Marketplace\MarketplaceNotifications::MAKER_BOOTH && isset($canceledBooths[$item->subject_id]))
            <li @if($item->kind === \App\Services\Marketplace\MarketplaceNotifications::PRODUCT_REVIEW_DECISION)id="review-notice-{{ $item->event_key }}"@endif>
                <div>
                    @unless($item->read_at)<small class="notice-unread">Unread</small>@endunless
                    @if($item->kind === \App\Services\Marketplace\MarketplaceNotifications::PRODUCT_REVIEW_DECISION && ($reviewLine = $reviewUpdates->get($item->subject_id)?->line))
                        <div class="notice-product">
                            @if($photo = $reviewLine->order?->itemPhoto($reviewLine))
                                <img src="{{ $photo }}" alt="" width="64" height="64" referrerpolicy="no-referrer">
                            @endif
                            <div><strong>{{ $item->message }}</strong><span>{{ $reviewLine->title }}</span></div>
                        </div>
                    @elseif($product = $products[$item->event_key] ?? null)
                        <div class="notice-product">
                            @if($product['image_url'])
                                <img src="{{ $product['image_url'] }}" alt="" width="64" height="64" referrerpolicy="no-referrer">
                            @endif
                            <div>
                                <strong>{{ $product['title'] }}</strong>
                                <span>{{ $item->kind === 'buyer_order_message' ? $product['maker'] : 'Buyer message' }}</span>
                                <span>Qty {{ $product['quantity'] }}@if($product['line_total_cents'] !== null) · {{ \App\Services\Marketplace\MarketCloseout::money($product['line_total_cents']) }}@endif</span>
                            </div>
                        </div>
                    @elseif($canceledBooth)
                        <p>{{ $canceledBooths[$item->subject_id] }} · Market canceled</p>
                    @elseif($item->kind === 'application_result' && str_ends_with($item->message, ' · '.\App\Models\Marketplace\MakerApplication::STATES['offered']))
                        <p>{{ Str::beforeLast($item->message, ' · '.\App\Models\Marketplace\MakerApplication::STATES['offered']) }} · Space offered</p>
                    @elseif($item->kind === 'social_circle')
                        @if($circleAlert = $circleAlerts->get($item->event_key))
                            <p><strong>{{ $circleAlert['name'] }}</strong></p>
                            <p>{{ $circleAlert['invited'] ? 'Membership invitation' : 'Circle membership' }}@if($circleAlert['profile']) · {{ $circleAlert['profile'] }}@endif</p>
                        @else
                            <p>This circle invitation or membership is no longer available.</p>
                        @endif
                    @else
                        <p>{{ in_array($item->kind, ['video_question', 'video_reply'], true) ? 'This discussion is no longer available.' : $item->message }}</p>
                    @endif
                    @php($created = \Illuminate\Support\Carbon::parse($item->created_at))
                    <time datetime="{{ $created->toIso8601String() }}">{{ $created->diffInSeconds(now()) < 60 ? 'Just now' : $created->diffForHumans() }}</time>
                </div>
                <div class="inline-actions">
                    @if($item->kind === \App\Services\Marketplace\MarketplaceNotifications::PRODUCT_REVIEW_DECISION)
                        @if($reviewUpdates->has($item->subject_id))
                            <form method="post" action="{{ route('marketplace.public.account.notifications.review', $item->event_key) }}">
                                @csrf
                                <input type="hidden" name="page" value="{{ $items->currentPage() }}">
                                <button type="submit" class="button notice-action">View my review</button>
                            </form>
                        @endif
                    @elseif(in_array($item->kind, ['market_question', 'market_answer'], true))
                        <a class="text-link" href="{{ route('marketplace.public.account.market-chat', $item->subject_id) }}">Open market conversation</a>
                    @elseif($item->kind === 'pickup_contact_chat')
                        <a class="text-link" href="{{ route('marketplace.public.account.pickup-chat', $item->subject_id) }}">Open pickup chat</a>
                    @elseif($item->kind === 'maker_order_message')
                        <a class="notice-action" href="{{ route('marketplace.public.maker.order-contact', [$item->subject_id, $item->maker_id]) }}">Open order messages</a>
                    @elseif($item->kind === 'buyer_order_message')
                        <a class="notice-action" href="{{ route('marketplace.public.account.order', $item->subject_id) }}#order-messages">Open order messages</a>
                    @elseif($item->kind === 'pickup_booth' && isset($boothOrders[$item->subject_id]))
                        <a class="text-link" href="{{ route('marketplace.public.account.order', $boothOrders[$item->subject_id]) }}#market-pickup-{{ $item->subject_id }}">View pickup directions</a>
                    @elseif(in_array($item->kind, ['market_weather', 'vendor_weather'], true))
                        <a class="notice-action" href="{{ route('marketplace.public.market.questions', [$item->subject_id, $item->kind === 'vendor_weather' ? 'vendors' : 'public']) }}">View update</a>
                    @elseif(in_array($item->kind, ['pickup_ready', 'pickup_collected', 'pickup_reminder', 'pickup_option', 'return_update', 'pickup_weather'], true))
                        <a class="text-link" href="{{ route('marketplace.public.account.order', $item->subject_id) }}">View order</a>
                    @elseif($item->kind === 'maker_joined' && $shops->has($item->subject_id))
                        <a class="text-link" href="{{ route('marketplace.public.maker',$shops[$item->subject_id]->slug) }}">View maker</a>
                    @elseif($item->kind === \App\Services\Marketplace\MarketplaceNotifications::MAKER_PAGE_APPROVED)
                        <a class="button compact" href="{{ route('marketplace.public.maker.setup', $item->maker_id) }}">Open Shop setup</a>
                    @elseif($item->kind === 'tr_organizer')
                        <a class="text-link" href="{{ route('marketplace.public.tr') }}">Open market</a>
                    @elseif(in_array($item->kind, ['market_change','organizer_joined'], true))
                        <a class="text-link" href="{{ route('marketplace.public.markets', ['market' => $item->subject_id]) }}">View market</a>
                    @elseif($item->kind === 'vendor_reminder')
                        <a class="text-link" href="{{ route('marketplace.public.vendor.show', $item->subject_id) }}">Review booth details</a>
                    @elseif($canceledBooth)
                        <a class="notice-action" href="{{ route('marketplace.public.applications.apply', ['marketId' => $item->subject_id, 'maker' => $item->maker_id]) }}">View date</a>
                    @elseif($item->kind === \App\Services\Marketplace\MarketplaceNotifications::MAKER_INVITATION)
                        <a class="notice-action" href="{{ route('marketplace.public.maker.dashboard', $item->maker_id) }}?tab=markets#market-{{ $item->subject_id }}">View invitation</a>
                    @elseif($item->kind === \App\Services\Marketplace\MarketplaceNotifications::MAKER_BOOTH)
                        <a class="notice-action" href="{{ route('marketplace.public.applications.apply', ['marketId' => $item->subject_id, 'maker' => $item->maker_id]) }}#your-booth">View booth</a>
                    @elseif($item->kind === 'application_result')
                        <a class="notice-action" href="{{ route('marketplace.public.applications.apply', ['marketId' => $item->subject_id, 'maker' => $item->maker_id]) }}">View application</a>
                    @elseif($item->kind === 'application_review')
                        @if($item->maker_id)
                            <a class="notice-action" href="{{ route('marketplace.public.applications.manage', ['marketId' => $item->subject_id, 'application' => $item->maker_id]) }}#application-{{ $item->maker_id }}">Open application</a>
                        @else
                            <a class="notice-action" href="{{ route('marketplace.public.applications.manage', $item->subject_id) }}#review">Review applications</a>
                        @endif
                    @elseif($item->kind === \App\Services\Marketplace\MarketplaceNotifications::QUALITY_REVIEW)
                        <a class="notice-action" href="{{ route('marketplace.public.maker.quality', ['id' => $item->maker_id, 'review' => $item->subject_id]) }}#quality-review">Read reply</a>
                    @elseif($item->kind === 'social_circle')
                        @if($circleAlert)
                            <form method="post" action="{{ route('marketplace.public.account.notifications.circle', $item->event_key) }}">
                                @csrf<input type="hidden" name="page" value="{{ $items->currentPage() }}">
                                <button class="button notice-action" type="submit">{{ $circleAlert['invited'] ? 'View invitation' : 'Open discussion' }}</button>
                            </form>
                        @endif
                    @elseif($item->kind === 'social_friend')
                        <a class="text-link" href="{{ route('marketplace.public.social.hub', ['as' => $item->maker_id ? 'maker:'.$item->maker_id : null]) }}#connections">Your friends</a>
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
                    @elseif(in_array($item->kind, ['video_question', 'video_reply'], true))
                        <a class="text-link" href="{{ route('marketplace.public.watch') }}">Browse videos</a>
                    @elseif($item->kind === 'community_review')
                        <a class="text-link" href="{{ route('marketplace.public.community.mine') }}">Your contributions</a>
                    @else
                        <a class="text-link" href="{{ route('marketplace.public.maker.dashboard', $item->maker_id) }}{{ $item->kind === 'invitation' ? '?tab=markets' : '' }}">{{ $item->kind === 'invitation' ? 'Open market invitations' : 'Open maker workspace' }}</a>
                    @endif
                    @unless($item->read_at)
                        <form method="post" data-read-notice action="{{ route('marketplace.public.account.notifications.read', $item->event_key) }}">
                            @csrf
                            @if($messages)<input type="hidden" name="messages" value="1">@endif
                            <button class="text-button">Mark as read</button>
                        </form>
                    @endunless
                </div>
            </li>
        @empty
            <li class="mm-notices-empty"><p>You’re all caught up. New updates will appear here.</p></li>
        @endforelse
    </ul>
    {{ $items->links('marketplace.partials.pagination') }}
    @if($items->hasPages() || $items->contains(fn ($notice) => !$notice->read_at))
        <form class="notice-read" method="post" action="{{ route('marketplace.public.account.notifications.read-all') }}">
            @csrf
            @if($messages)<input type="hidden" name="messages" value="1">@endif
            <button class="text-button">{{ $messages ? 'Mark all messages as read' : 'Mark all as read' }}</button>
        </form>
    @endif
</div>
@endsection
