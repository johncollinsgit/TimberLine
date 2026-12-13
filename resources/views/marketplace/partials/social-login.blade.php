<div class="social-login" aria-label="{{ ($signup ?? false) ? 'Sign up with a provider' : 'Social sign-in' }}">
    @foreach(['google' => 'Google', 'facebook' => 'Facebook'] as $provider => $name)
        @continue(($onlyProvider ?? null) && $onlyProvider !== $provider)
        @php($label = ($signup ?? false) ? 'Sign up with '.$name : (($signIn ?? false) ? 'Sign in with '.$name : 'Continue with '.$name))
        @if(!\App\Services\Marketplace\CommunityLogin::available($provider))
            @continue($availableOnly ?? false)
            <button class="social-login-choice" type="button" disabled>{{ $name }} <small>Coming soon</small></button>
        @elseif($accountForm ?? false)
            <button class="social-login-choice social-login-{{ $provider }}" type="submit" data-provider-signup
                formaction="{{ route('marketplace.public.oauth.start', $provider) }}" @unless($onlyProvider ?? null) formnovalidate @endunless>
                <img src="/images/marketplace/{{ $provider }}-signin.png" width="20" height="20" alt="">{{ $label }}
            </button>
        @else
            <a class="social-login-choice social-login-{{ $provider }}" href="{{ route('marketplace.public.oauth.start', ['provider' => $provider, ...Arr::except($context, 'security'), ...(($signIn ?? false) ? ['entry' => 'signin'] : [])]) }}">
                <img src="/images/marketplace/{{ $provider }}-signin.png" width="20" height="20" alt="">{{ $label }}
            </a>
        @endif
    @endforeach
</div>
