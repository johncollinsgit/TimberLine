@extends('marketplace.management-layout', ['consoleRole' => 'operator', 'consoleTab' => 'referrals', 'consoleBase' => route('marketplace.operator.index'), 'consoleContext' => 'Markets & Makers', 'consoleTitle' => 'Barrel referrals'])
@section('title', 'Barrel referrals')
@section('content')
<h1>Carolina Barrel Co. referrals</h1>
<p>${{ number_format($unitRate / 100, 2) }} per qualifying barrel. {{ $confirmed ? 'Confirmed terms apply from '.config('marketplace_barrel_referrals.effective_on').'.' : 'The rate is provisional until Sean confirms the agreement and return window.' }}</p>
@forelse($leads as $lead)
    <section class="panel">
        <h2>Inquiry #{{ $lead['id'] }}</h2>
        <p>{{ $lead['product'] === 'lift-barrel' ? 'Lift Barrel' : 'Convertible Lift Barrel Bar' }} · {{ $lead['requested'] }} requested · {{ $lead['submitted_at']?->toDateString() }}</p>
        @foreach($lead['orders'] as $order)
            <p><strong>{{ $order['number'] }}</strong> · {{ $order['state'] }}
            @if($order['issued_units'] !== null) · {{ $order['issued_units'] }} qualifying {{ \Illuminate\Support\Str::plural('barrel', $order['issued_units']) }} on the issued document @endif</p>
        @endforeach
        <p>Estimated <strong>${{ number_format($lead['estimate_cents'] / 100, 2) }}</strong> · Payable <strong>${{ number_format($lead['payable_cents'] / 100, 2) }}</strong></p>
    </section>
@empty
    <p class="panel">No referred barrel inquiries have arrived.</p>
@endforelse
{{ $leads->links() }}
@endsection
