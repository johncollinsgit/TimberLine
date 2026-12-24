{!! \App\Services\Marketplace\MarketplaceMailBrand::name() !!} · Travelers Rest Farmers Market

An invitation for {{ $business }}

A member wants to see your shop on {!! \App\Services\Marketplace\MarketplaceMailBrand::name() !!}. Your business is in the market directory. Sign in and request a profile review to share your work and connect with shoppers.

{{ $claimUrl }}
@if(!empty($welcomeUrl))

Watch John’s 47-second welcome
{!! $welcomeUrl !!}
@endif

We verify ownership before granting access. This one-time invitation did not create an account or subscription. For corrections, visit {{ route('marketplace.public.help') }}
