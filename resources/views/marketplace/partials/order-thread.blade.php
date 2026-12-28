<section data-order-thread aria-label="Order messages">
    @include('marketplace.partials.conversation-items', ['cards'=>$orderItems])
    @php
        $chatViews = ['message'=>$shop ? 'Customer' : 'Messages'];
        if($shop) {
            if($collectorChat || $contact || $events->contains('type', 'collector')) $chatViews['collector'] = 'Pickup';
            $chatViews['notes'] = 'Notes';
        } elseif($pickup && ($contact || $active)) {
            $chatViews['contact'] = 'Pickup person';
        }
        $endpoint = route('marketplace.public.'.($shop ? 'maker' : 'account').'.order-contact.save', [$order->id, $maker->id, 'inline'=>1]);
    @endphp
    <div class="od-tabs" role="group" aria-label="Order conversation">
        @foreach($chatViews as $key=>$text)
            <button type="button" data-chat-tab="{{ $key }}" aria-pressed="{{ $loop->first ? 'true':'false' }}">{{ $text }}</button>
        @endforeach
    </div>
    @foreach($chatViews as $key=>$text)
        @php
            $notes = $key === 'notes';
            $thread = $notes ? $events->whereIn('type',['note','call','email']) : $events->where('type', $key);
            $canSend = $key === 'message' ? $enabled && $canChat : $collectorChat;
        @endphp
        <div data-chat-panel="{{ $key }}" @unless($loop->first) hidden @endunless>
            @if($key === 'contact')
                @include('marketplace.partials.order-share-pickup')
            @else
            @if($key === 'collector' && $contact)
                <div class="od-recipient">
                    <strong>{{ $contact['name'] }}</strong>
                    @if($contact['phone'])<a href="tel:{{ preg_replace('/[^+0-9]/','',$contact['phone']) }}">{{ $contact['phone'] }}</a>@endif
                    @if($contact['email'])<a href="mailto:{{ str_replace('%40','@',rawurlencode($contact['email'])) }}?subject={{ rawurlencode('Pickup '.$order->number) }}">Email</a>@endif
                </div>
            @endif
            @if($notes)<small>Private to your shop</small>@endif
            <div class="od-log" tabindex="0" aria-label="{{ $text }} history">
                @forelse($thread as $event)
                    <article @class(['od-outbound'=>$event['from_shop'] === $shop && !$notes,'od-private'=>$notes])>
                        <div>{{ $event['body'] }}</div>
                        <small>{{ $notes ? ['call'=>'Call','email'=>'Email','note'=>'Note'][$event['type']] : ($event['from_shop'] === $shop ? 'You' : ($shop ? $text : $maker->name)) }} · {{ \Illuminate\Support\Carbon::parse($event['time'])->timezone('America/New_York')->format('M j, g:i a') }}</small>
                    </article>
                @empty
                    <span>{{ $notes ? 'No notes yet' : 'No messages yet' }}</span>
                @endforelse
            </div>
            @if($notes || $canSend)
                <form class="od-compose" action="{{ $endpoint }}" method="post">
                    @csrf
                    <input type="hidden" name="request_id" value="{{ Str::uuid() }}">
                    @if($notes)
                        <select name="action" aria-label="Note type"><option value="note">Shop note</option><option value="call">Phone call</option><option value="email">Email</option></select>
                    @else
                        <input type="hidden" name="action" value="{{ $key }}">
                        @if($key==='collector')<input type="hidden" name="recipient" value="{{ $contact['key'] }}">@endif
                    @endif
                    @if($key === 'message')
                        @include('marketplace.partials.pickup-drafts')
                    @endif
                    <textarea name="body" aria-label="{{ $notes ? 'Private note' : 'Message to '.($key==='collector' ? $contact['name'] : ($shop ? 'customer' : $maker->name)) }}" placeholder="{{ $notes ? 'Add a private note…' : 'Write a message…' }}" required maxlength="1500" rows="1"></textarea>
                    <button type="submit" class="button" aria-label="{{ $notes ? 'Save private note' : 'Send in app' }}">{{ $notes ? 'Save' : 'Send' }}</button>
                </form>
            @elseif($shop)
                <small>{{ $key === 'collector' ? 'Pickup chat requires an accepted invitation.' : 'In-app replies require the customer’s permission.' }}</small>
            @endif
            @if(!$shop && ($canChat || $enabled))
                <form action="{{ $endpoint }}" method="post" data-chat-change>
                    @csrf
                    <input type="hidden" name="request_id" value="{{ Str::uuid() }}">
                    <input type="hidden" name="action" value="{{ $enabled ? 'stop':'allow' }}">
                    @unless($enabled)<small>Messages with {{ $maker->name }} stay on this order. You can stop replies anytime.</small>@endunless
                    <button class="{{ $enabled ? 'text-button':'button' }}" type="submit">{{ $enabled ? 'Stop order messages' : 'Allow messages for this order' }}</button>
                </form>
            @elseif(!$shop)
                <small>Messages are unavailable for this order.</small>
            @endif
            @endif
        </div>
    @endforeach
    <div role="status" class="od-feedback"></div>
</section>
