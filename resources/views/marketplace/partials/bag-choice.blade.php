@php($destination=$choice['lines'][0])
<form class="option" action="{{ route('marketplace.public.cart.delivery') }}" method="post">
    @csrf
    <input type="hidden" name="choice" value="{{ $choice['token'] }}">
    @if($destination['target']!=='shipping')
        <strong>{{ $choice['title'] }}</strong>
        @if(isset($destination['window']))<p>{{ $destination['window'] }}</p>@endif
        <p>{{ $destination['address'] }}</p>
    @endif
    @if(isset($destination['agreement']))
        @php($byPolicy=collect($choice['lines'])->groupBy(fn ($line)=>hash('sha256',json_encode([$line['cutoff_at'],$line['terms']]))))
        @foreach($byPolicy as $policy)
            @foreach($policy as $selection)
            <p><strong>{{ $selection['maker'] }}</strong>@if($selection['booth'] ?? null) · {{ $selection['booth'] }}@endif · {{ $selection['title_item'] }} × {{ $selection['quantity'] }}</p>
            @endforeach
            @include('marketplace.pickup.deadline', ['until' => \Illuminate\Support\Carbon::parse($policy->first()['cutoff_at']), 'formatted' => $policy->first()['cutoff']])
            <p>{{ $policy->first()['terms'] }}</p>
        @endforeach
        @include('marketplace.pickup.attendance', ['eventSelected' => true])
        <label class="check"><input type="checkbox" name="accept" value="1" required> I agree to these pickup terms.</label>
    @endif
    @if(isset($destination['previous_quantity']))
        <p>{{ $destination['quantity'] }} of {{ $destination['previous_quantity'] }} available with this option.</p>
        <button @class(['button', 'secondary' => empty($primaryChoice), 'wide'])>{{ $destination['target'] === 'shipping' ? 'Ship' : 'Pick up' }} {{ $destination['quantity'] }} instead</button>
    @else
        <button class="button secondary wide">{{ $destination['target']==='shipping' ? 'Ship this item' : 'Choose pickup' }}</button>
    @endif
</form>
