@php($reported = $balances->get($campaign->id))
@if($reported)
    <p>
        @if($reported->verified_days)
            <strong>&#36;{{ number_format($reported->cents / 100, 2) }} reported spend</strong>
        @else
            Spend pending
        @endif
        @if($reported->verified_days < $reported->days)
            · {{ $reported->days - $reported->verified_days }} {{ Str::plural('day', $reported->days - $reported->verified_days) }} awaiting verification
        @endif
    </p>
@endif
