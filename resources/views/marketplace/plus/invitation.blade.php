@php($terms = \App\Services\Marketplace\PilotPolicy::current())
<div class="plus-invite">
    <strong>{{ $shop->name }}</strong>
    @if($pending)<p>Invitation requested · You can start now.</p>@endif
    <p>{{ '$'.number_format($terms['plus_cents']/100, $terms['plus_cents'] % 100 ? 2 : 0) }}/month plus applicable tax if you continue. No card or automatic charge.</p>
    @include('marketplace.plus.start')
</div>
