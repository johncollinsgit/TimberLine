@if($scanAt)
    <small class="carrier-scan-time">First FedEx scan · <time datetime="{{ $scanAt }}">{{ \Illuminate\Support\Carbon::parse($scanAt)->timezone(config('marketplace.timezone'))->format('M j, g:i a T') }}</time></small>
@endif
