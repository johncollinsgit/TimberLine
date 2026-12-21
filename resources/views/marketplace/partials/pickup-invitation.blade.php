@if($identity)
    <p>Pickup orders are invite-only for now.</p>
@else
    <a class="button" href="{{ route('marketplace.public.account') }}">Sign in with your invitation</a>
@endif
