@php
    $providers = array_filter(['google' => 'Google', 'facebook' => 'Facebook'], fn ($key) =>
        (empty($onlyProvider) || $key === $onlyProvider) && (empty($hideFacebook) || $key !== 'facebook')
        && \App\Services\Marketplace\CommunityLogin::available($key), ARRAY_FILTER_USE_KEY);
@endphp
@if($providers)
    @empty($onlyProvider)
        <details class="more-login"><summary>More ways to sign in</summary>
    @endempty
    <div class="social-login" aria-label="{{ ($signup ?? false) ? 'Sign up with a provider' : 'Social sign-in' }}">
    @foreach($providers as $provider => $name)
        @php($label = ($signup ?? false) ? 'Sign up with '.$name : (($signIn ?? false) ? 'Sign in with '.$name : 'Continue with '.$name))
        @if($accountForm ?? false)
            <button class="social-login-choice social-login-{{ $provider }}" type="submit" data-provider-signup
                formaction="{{ route('marketplace.public.join.oauth', ['path' => $joinPath ?? 'maker', 'provider' => $provider]) }}" formnovalidate>
                <img src="/images/marketplace/{{ $provider }}-signin.png" width="20" height="20" alt="">{{ $label }}
            </button>
        @else
            <a class="social-login-choice social-login-{{ $provider }}" href="{{ route('marketplace.public.oauth.start', ['provider' => $provider, ...Arr::except($context, 'security'), ...(($signIn ?? false) ? ['entry' => 'signin'] : [])]) }}">
                <img src="/images/marketplace/{{ $provider }}-signin.png" width="20" height="20" alt="">{{ $label }}
            </a>
        @endif
    @endforeach
    </div>
    @empty($onlyProvider)</details>@endempty
@endif
