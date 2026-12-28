@extends('marketplace.layout')
@section('title', 'Messages · '.$order->number)
@push('head')
<style>
    .page-shell.mm-order-chat{max-width:40rem;padding-block:10px 32px;margin-block:0;overflow-wrap:anywhere}
    .mm-order-chat .back-link{display:inline-flex;align-items:center;min-height:44px;margin:0;font-size:.96rem;color:var(--leaf);text-decoration:underline}
    .mm-order-chat h1,.mm-order-chat h2{font-family:var(--market-display);letter-spacing:-.02em;line-height:1.2;color:#183e30;margin:0}
    .mm-order-chat h1{font-size:clamp(1.6rem,4vw,2.1rem)}
    .mm-order-chat h2{font-size:1.22rem}
    .mm-order-chat p{margin:0;line-height:1.45}
    .mm-order-chat>p{margin-block:.35rem .8rem}
    .mm-order-chat .panel{padding:16px;margin-block:12px}
    .mm-order-chat .stack{gap:12px}
    .mm-order-chat .button{border-radius:12px;min-height:46px;font-size:1rem;line-height:1.3;white-space:normal}
</style>
@endpush
@section('content')
@if(isset($desk))
    @include('marketplace.partials.chat-style')
    <div class="inbox-shell has-thread" data-inbox>
    @include('marketplace.partials.chat-list', ['current'=>'order-'.$order->id.'-'.$maker->id])
@endif
<div class="page-shell narrow mm-order-chat">
    @if(isset($desk))
        <a class="back-link" href="{{ $desk['url'] }}">Back to Inbox</a>
    @endif
    <a class="back-link" href="{{ $shop ? route('marketplace.public.maker.dashboard', ['id'=>$maker->id,'tab'=>$pickup ? 'pickups' : 'orders']) : route('marketplace.public.account.order',$order->id) }}">{{ $shop ? ($pickup ? 'Pickups' : 'Orders') : 'Your order' }}</a>
    <h1>Order {{ $order->number }}</h1>
    <p>{{ $maker->name }} · {{ $pickup ? 'Pickup' : 'Shipping' }}</p>
    @include('marketplace.partials.conversation-items', ['cards'=>$orderItems])
    @if($warning)<p class="notice error" role="alert">{{ $warning }}</p>@endif
    <section class="panel stack">
        <h2>{{ $pickup ? 'Pickup contact' : 'Order contact' }}</h2>
        <p>Buyer · @if($shop)<a class="text-link" href="mailto:{{ str_replace('%40', '@', rawurlencode($email)) }}?subject={{ rawurlencode('Order '.$order->number) }}">{{ $email }}</a>@else{{ $email }}@endif</p>
        @if($pickup)
            @if($contact)
                <p><strong>{{ $contact['name'] }}</strong> · Shared by the buyer for this pickup
                    @if($contact['email'])<br><a class="text-link" href="mailto:{{ str_replace('%40', '@', rawurlencode($contact['email'])) }}?subject={{ rawurlencode('Pickup '.$order->number) }}">{{ $contact['email'] }}</a>@endif
                    @if($contact['phone'])<br><a class="text-link" href="tel:{{ preg_replace('/[^+0-9]/','',$contact['phone']) }}">{{ $contact['phone'] }}</a>@endif
                </p>
                @unless($shop)
                    <form method="post">@csrf
                        <input type="hidden" name="request_id" value="{{ Str::uuid() }}">
                        <button class="button compact secondary" name="action" value="remove">Remove pickup contact</button>
                    </form>
                @endunless
            @elseif($active)
                <p>{{ $shop ? 'The buyer has not shared a separate pickup contact.' : 'Enter your name or the name of someone picking up for you.' }}</p>
            @endif
            @if(!$shop && $active)
                <details>
                    <summary>{{ $contact ? 'Update' : 'Add' }} pickup contact</summary>
                    <form class="stack" method="post">@csrf
                        <input type="hidden" name="request_id" value="{{ Str::uuid() }}">
                        <label>Name<input name="name" required maxlength="90" value="{{ $contact['name'] ?? '' }}" autocomplete="off"></label>
                        <label>Email (optional)<input name="email" type="email" maxlength="254" value="{{ $contact['email'] ?? '' }}" autocomplete="off"></label>
                        <label>Phone (optional)<input name="phone" type="tel" maxlength="30" value="{{ $contact['phone'] ?? '' }}" autocomplete="off"></label>
                        <label class="form-choice"><input type="checkbox" name="invite" value="1">
                            <span>Invite them to a separate pickup chat<small>If this email matches their account, they can respond in Notifications.</small></span>
                        </label>
                        <label class="form-choice"><input type="checkbox" name="authorize_name" value="1" @checked($contact['authorize_name'] ?? false)>
                            <span>Let them pick up by name<small>Their full name is enough to collect this order.</small></span>
                        </label>
                        <label class="form-choice"><input type="checkbox" name="permission" value="1" required>
                            <span>I have permission to share these details with {{ $maker->name }} for this pickup.</span>
                        </label>
                        <button class="button" name="action" value="contact">Share for this pickup</button>
                    </form>
                </details>
            @endif
            <p class="help">The buyer and shop can message each other here. A pickup contact does not get access to this conversation. Keep pickup codes private until collection.</p>
        @endif
    </section>
    <section class="panel stack" id="conversation">
        <h2>Order messages</h2>
        @forelse($events as $event)
            @php($own = $shop === $event['from_shop'])
            <article style="background:{{ !in_array($event['type'], ['message','collector'], true) ? '#fff2cf' : ($own ? '#e6f3e8' : '#f3f5f3') }};border-radius:12px;padding:14px">
                @if($event['type'] === 'collector')
                    <strong>{{ $event['from_shop'] ? 'Shop to pickup contact' : 'Pickup contact to shop' }}</strong>
                @else
                <strong>{{ $event['type'] === 'message' ? ($own ? 'You' : ($shop ? 'Buyer' : $maker->name)) : (['call'=>'Call note','email'=>'Email note','note'=>'Note'][$event['type']].' · Shop only') }}</strong>
                @endif
                <small> · {{ \Illuminate\Support\Carbon::parse($event['time'])->timezone('America/New_York')->format('M j, Y · g:i A T') }}</small>
                <p class="preserve-lines">{{ $event['body'] }}</p>
            </article>
        @empty
            <p>No messages yet.</p>
        @endforelse
        @if($enabled && $canChat)
            <form method="post" class="stack">@csrf
                <input type="hidden" name="request_id" value="{{ Str::uuid() }}">
                @include('marketplace.partials.pickup-drafts')
                <label>In-app message<textarea name="body" required maxlength="1500" rows="3" placeholder="Write about this order…"></textarea></label>
                <button class="button" name="action" value="message">Send in app</button>
            </form>
        @elseif($shop || !$canChat)
            <p class="help">Messaging requires a linked buyer account and the buyer’s permission for this order.</p>
        @endif
        @if(!$shop && ($canChat || $enabled))
            <form method="post" class="stack">@csrf
                <input type="hidden" name="request_id" value="{{ Str::uuid() }}">
                @unless($enabled)
                    <p class="help">Messages are saved with this order. You can stop replies at any time.</p>
                @endunless
                <button class="{{ $enabled ? 'text-button' : 'button secondary compact' }}" name="action" value="{{ $enabled ? 'stop' : 'allow' }}">{{ $enabled ? 'Stop order messages' : 'Allow messages for this order' }}</button>
            </form>
        @endif
    </section>
    @if($collectorChat)
        <section class="panel stack">
            <h2>Message {{ $contact['name'] }}</h2>
            <p>Only this pickup person and your shop see these messages. They’re saved under this order.</p>
            <form method="post" class="stack">@csrf
                <input type="hidden" name="request_id" value="{{ Str::uuid() }}">
                <input type="hidden" name="recipient" value="{{ $contact['key'] }}">
                <label>Pickup message<textarea name="body" required maxlength="1500" rows="3"></textarea></label>
                <button class="button" name="action" value="collector">Send to pickup contact</button>
            </form>
        </section>
    @endif
    @if($shop)
        <section class="panel stack">
            <h2>Record a conversation</h2>
            <p>Calls and emails happen outside the app. Save a summary here for your shop. The customer won’t see it.</p>
            <form class="stack" method="post">@csrf
                <input type="hidden" name="request_id" value="{{ Str::uuid() }}">
                <label>Contact method<select name="action"><option value="email">Email</option><option value="call">Phone</option><option value="note">Other note</option></select></label>
                <label>Private note<textarea name="body" required maxlength="1500" rows="3"></textarea></label>
                <button class="button secondary">Save private note</button>
            </form>
        </section>
    @endif
</div>
@if(isset($desk))</div>@endif
@endsection
