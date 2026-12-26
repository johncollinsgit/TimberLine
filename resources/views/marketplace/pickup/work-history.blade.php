@php
    $zone = $pickup->terms['timezone'] ?? 'UTC';
    $localTime = fn ($at) => \Illuminate\Support\Carbon::parse($at)->timezone($zone)->format('M j, Y · g:i a T');
@endphp
@foreach(['work_started_at' => 'Work started', 'work_completed_at' => 'Work completed', 'cancelled_at' => 'Market canceled'] as $stamp => $label)
    @if(isset($log[$stamp]))<small>{{ $label }} · {{ $localTime($log[$stamp]) }}</small>@endif
@endforeach
@if($dispute)
    <strong>{{ $dispute['status'] === 'open' ? 'Marketplace review in progress' : ($dispute['decision'] === 'refund' ? 'Refund review requested' : 'Arrange another pickup') }}</strong>
    @foreach(\App\Services\Marketplace\EventPickupReview::messages($pickup) as $message)
        @if($role === 'staff' || ($role === $message['role'] && $message['identity_id'] === $reviewMember))
            <div>
                <small>{{ $role === 'staff' ? ucfirst($message['role']) : 'Your private note' }} · {{ $localTime($message['at']) }}</small>
                <p class="preserve-lines">{{ $message['text'] }}</p>
            </div>
        @endif
    @endforeach
    @if($dispute['status'] === 'resolved')
        <div>
            <small>Marketplace decision · {{ $localTime($dispute['decided_at']) }}</small>
            <p class="preserve-lines">{{ $dispute['decision_note'] }}</p>
        </div>
    @endif
@endif
