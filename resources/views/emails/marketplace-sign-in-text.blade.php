{!! \App\Services\Marketplace\MarketplaceMailBrand::name() !!}

{{ ($passwordSetup ?? false) ? 'Set your password' : 'Your sign-in link' }}

{!! ($passwordSetup ?? false) ? 'Confirm your email address to choose a new '.\App\Services\Marketplace\MarketplaceMailBrand::name().' password.' : 'Open the link below, then confirm your sign-in on '.\App\Services\Marketplace\MarketplaceMailBrand::name().'.' !!}

{!! $signInUrl !!}

This link works once and expires in 15 minutes. If you didn’t request it, you can ignore this email.
