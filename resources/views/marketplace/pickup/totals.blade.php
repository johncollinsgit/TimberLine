@foreach ($packingTotals as $group)
    <details class="panel" @if($loop->first) open @endif>
        <summary>
            <strong>{{ $group['name'] }}</strong> · {{ $group['date'] }}<br>
            {{ $group['paid'] }} paid · <strong>{{ $group['packing'] }} to pack</strong>
            @if($group['review']) · {{ $group['review'] }} under review @endif
        </summary>
        @foreach($group['products'] as $product)
            <p>
                <strong>{{ $product->title }}</strong> · {{ $product->paid }} paid<br>
                <strong>{{ $product->paid - $product->ready - $product->review }} to pack</strong>
                @if($product->ready) · {{ $product->ready }} ready @endif
                @if($product->review) · {{ $product->review }} under review @endif
            </p>
        @endforeach
    </details>
@endforeach
