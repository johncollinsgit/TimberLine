@foreach($eventChoices as $choice)
    @php($offer = $choice['offer'])
    <details class="panel" @if(count($eventChoices) === 1) open @endif><summary>Pickup at {{ $offer->market->name }}</summary>
        <p id="event-pickup-{{ $offer->id }}">{{ $offer->market->starts_at->timezone($offer->market->timezone)->format('M j, g:i a T') }} · {{ $offer->market->address }}</p>
        <p>Reserve by {{ $choice['cutoff']->timezone($offer->market->timezone)->format('M j, g:i a T') }}.</p>
        <p class="preserve-lines">{{ $choice['terms'] }}</p>
        @if($offer->kind !== 'resellable')
            <p>{{ \App\Services\Marketplace\EventPickupPolicy::options($choice['policy']) }} The maker reviews missed pickups under the item terms above.</p>
        @endif
        <p class="fine-print">Please collect during the event. Bring the code on your order. If the event changes or the maker can’t attend, your order goes to review separately.</p>
        @if($choice['ready'] && $identity)
            <form class="stack" action="{{ route('marketplace.public.cart.add') }}" method="post">
                @csrf<input type="hidden" name="listing_id" value="{{ $listing->id }}"><input type="hidden" name="group" value="pickup:{{ $offer->market->pickup_location_id }}">
                @if($choice['ask'])<input type="hidden" name="ask_id" value="{{ $choice['ask']->id }}">@endif
                <label>Quantity<input name="quantity" type="number" min="1" max="{{ $choice['max'] }}" value="1" required></label>
                <label class="check"><input type="checkbox" name="agreement" value="{{ $choice['agreement'] }}" required> I agree to these pickup terms.</label>
                <button class="button">Add event pickup to your bag</button>
            </form>
        @elseif($identity)
            <form action="{{ route('marketplace.public.pickup.ask', $offer->id) }}" class="stack" method="post">@csrf
                <input type="hidden" name="request_key" value="{{ (string) Str::uuid() }}">
                <label>Requested quantity<input name="quantity" type="number" min="1" max="99" value="1" required></label>
                <button class="button secondary">Ask maker first</button>
                <p class="fine-print">The maker can confirm the item and allocate stock. This inquiry expires at the cutoff and carries no charge.</p>
            </form>
        @else
            <a class="button secondary" href="{{ route('marketplace.public.account') }}">{{ $choice['ready'] ? 'Sign in to reserve event pickup' : 'Sign in to ask the maker' }}</a>
        @endif
    </details>
@endforeach
