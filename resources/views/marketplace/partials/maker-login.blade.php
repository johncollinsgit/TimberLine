@php
    $signingIn = $entry === 'signin';
    $shopifyLogin = app(\App\Services\Marketplace\EvergroveChannelInstallation::class)->canStartInstall()
        && !cache()->has('mm-shopify-handoff:'.hash('sha256', (string) session('mm_shopify_link')))
        && !session()->has('mm_shopify_disconnect');
@endphp
<div class="maker-login" role="group" aria-label="Maker sign-in options">
    @if($shopifyLogin)
        <form method="post" action="{{ route('marketplace.public.channel.sign-in') }}">
            @csrf
            <input type="hidden" name="entry" value="{{ $entry }}">
            @if(!empty($context['market']))<input type="hidden" name="market" value="{{ $context['market'] }}">@endif
            <button class="maker-shopify-start" type="submit" aria-describedby="maker-login-note">
                @include('marketplace.partials.shopify-label', ['verb' => 'Sign in with'])
            </button>
            <small id="maker-login-note">Choose products to import and keep stock in sync.</small>
        </form>
    @endif
    @if($signingIn)
        @include('marketplace.partials.social-login', ['signIn' => true, 'makerFirst' => true])
    @elseif(\App\Services\Marketplace\CommunityLogin::available('facebook') || \App\Services\Marketplace\CommunityLogin::available('google'))
        <form method="post" action="{{ route('marketplace.public.join.submit', 'maker') }}">
            @csrf
            <input type="hidden" name="entry" value="signup">
            <input type="hidden" name="role" value="maker">
            @foreach(Arr::except($context, 'role') as $key => $value)
                @if(is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
            @endforeach
            @include('marketplace.partials.social-login', ['signup' => true, 'accountForm' => true, 'joinPath' => 'maker', 'makerFirst' => true])
        </form>
    @endif
</div>
