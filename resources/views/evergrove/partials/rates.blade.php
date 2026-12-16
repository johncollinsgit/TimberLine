@php($group = config('evergrove_site.rates.'.$key))
<section id="cost-{{ $key }}" class="panel">
    <span class="eyebrow">Service pricing · USD</span>
    <h2>{{ $group['title'] }}</h2>
    <div class="rates {{ count($group['options']) === 3 ? 'three' : '' }}">
        @foreach($group['options'] as $item)
            @php($price = ($item['from'] ? 'From ' : '').'$'.number_format($item['amount']))
            <article class="rate">
                <h3>{{ $item['name'] }}</h3>
                <p class="dollars"><span>{{ $item['from'] ? 'From' : '' }}</span><strong>${{ number_format($item['amount']) }}</strong><span>{{ $item['unit'] }}</span></p>
                <p class="desc"><span class="wide-copy">{{ $item['description'] }}</span><span class="phone-copy">{{ $item['brief'] }}</span></p>
                <details class="package-info"><summary>What’s included</summary><p>{{ $item['description'] }}</p></details>
                <button class="offer" data-contact="{{ $key }}" data-package="{{ $item['name'] }} · {{ $price }} {{ $item['unit'] }}">{{ $item['action'] }}</button>
            </article>
        @endforeach
    </div>
    <p class="fine">{{ $group['note'] }}</p>
    @if($key === 'model')
        <div class="actions"><a class="cta" href="/services/media#barrel">View the barrel in 3D</a></div>
    @endif
</section>
