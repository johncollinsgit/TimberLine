@extends('marketplace.layout')
@section('title', 'Messages · '.$order->number)
@section('content')
<div class="page-shell narrow" style="overflow-wrap:anywhere">
    <a class="back-link" href="{{ $shop ? route('marketplace.public.maker.dashboard', ['id'=>$maker->id,'tab'=>$pickup ? 'pickups' : 'orders']) : route('marketplace.public.account.order',$order->id) }}">{{ $shop ? ($pickup ? 'Pickups' : 'Orders') : 'Your order' }}</a>
    <h1>Order {{ $order->number }}</h1>
    <p>{{ $maker->name }} · {{ $lines->pluck('title')->join(', ') }}</p>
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
                        <label class="check"><input type="checkbox" name="invite" value="1">Invite the pickup person to a separate in-app chat if this email matches their account. They can accept or decline in Notifications.</label>
                        <label class="check"><input type="checkbox" name="authorize_name" value="1" @checked($contact['authorize_name'] ?? false)> Allow pickup by this full name without a code for this shop and order.</label>
                        <label class="check"><input type="checkbox" name="permission" value="1" required>I have permission to share these details with {{ $maker->name }} for this pickup.</label>
                        <button class="button" name="action" value="contact">Share for this pickup</button>
                    </form>
                </details>
            @endif
            <p class="help">The buyer and shop can message each other here. A pickup contact does not get access to this conversation. Keep pickup codes private until collection.</p>
        @endif
    </section>
    <section class="panel stack" id="conversation">
        <h2>Order history</h2>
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
        @if(!$shop && ($canChat || $enabled))
            <form method="post" class="stack">@csrf
                <input type="hidden" name="request_id" value="{{ Str::uuid() }}">
                <p class="help">Messages are saved with this order. You can stop replies at any time.</p>
                <button class="button secondary compact" name="action" value="{{ $enabled ? 'stop' : 'allow' }}">{{ $enabled ? 'Stop order messages' : 'Allow messages for this order' }}</button>
            </form>
        @endif
        @if($enabled && $canChat)
            <form method="post" class="stack">@csrf
                <input type="hidden" name="request_id" value="{{ Str::uuid() }}">
                <label>In-app message<textarea name="body" required maxlength="1500" rows="3" placeholder="Write about this order…"></textarea></label>
                <button class="button" name="action" value="message">Send in app</button>
            </form>
        @elseif($shop || !$canChat)
            <p class="help">Messaging requires a linked buyer account and the buyer’s permission for this order.</p>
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
@endsection
