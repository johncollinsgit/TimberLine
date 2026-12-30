@php($initialFinish = array_key_first($piece['offers']) ?? array_key_first($piece['finishes']))
<article class="sr-detail" id="{{ $slug }}" data-model="{{ $piece['model'] }}" aria-labelledby="title-{{ $slug }}">
    <a class="sr-back" href="#collection">Back to collection</a>
    <h2 id="title-{{ $slug }}">{{ $piece['name'] }}</h2>
    <p>{{ $piece['description'] }}</p>
    @if(isset($lifts[$slug]) && $piece['finishes'])
        <fieldset class="sr-finishes">
            <legend>Finish <span data-choice></span></legend>
            @foreach($piece['finishes'] as $key => $finish)
                <label>
                    <input type="radio" name="finish-{{ $slug }}" value="{{ $key }}" @checked($key === $initialFinish)>
                    <span class="sr-swatch" data-wood="{{ $key }}"></span>
                    <span class="sr-finish-name">{{ $finish }}</span>
                    <span class="sr-wood-name" aria-hidden="true">{{ ucfirst($key) }}</span>
                </label>
            @endforeach
        </fieldset>
    @endif
    <div class="sr-offers" aria-live="polite">
        @foreach($piece['offers'] as $key => $variant)
            <form method="post" action="{{ route('marketplace.public.cart.add') }}" data-add-to-bag data-finish="{{ $key }}">
                @csrf
                <input type="hidden" name="addition" value="{{ (string) Str::uuid() }}">
                <input type="hidden" name="listing_id" value="{{ $variant['id'] }}">
                <input type="hidden" name="group" value="shipping">
                <input type="hidden" name="quantity" value="1">
                <span class="sr-offer-name">{{ $piece['finishes'][$key] }}</span>
                <strong>${{ number_format($variant['price_cents'] / 100, 2) }}</strong>
                <button type="submit">@include('marketplace.partials.icon', ['name' => 'bag']) Add to bag</button>
            </form>
        @endforeach
        @if(!$piece['offers'])
            <p>Currently unavailable to order.</p>
        @elseif(array_diff_key($piece['finishes'], $piece['offers']))
            <p hidden>This finish is currently unavailable.</p>
        @endif
    </div>
</article>
