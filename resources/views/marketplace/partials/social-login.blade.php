<div class="social-login" aria-label="{{ ($signup ?? false) ? 'Sign up with a provider' : 'Social sign-in' }}">
    @foreach(['google' => 'Google', 'facebook' => 'Facebook'] as $provider => $name)
        @if(\App\Services\Marketplace\CommunityLogin::available($provider))
            <a class="social-login-choice social-login-{{ $provider }}" href="{{ route('marketplace.public.oauth.start', ['provider' => $provider, ...request()->only('role', 'maker', 'follow')]) }}">
                <img src="/images/marketplace/{{ $provider }}-signin.png" width="20" height="20" alt="">
                {{ ($signup ?? false) ? 'Sign up with '.$name : 'Continue with '.$name }}
            </a>
        @else
            <button class="social-login-choice" type="button" disabled>{{ $name }} <small>Coming soon</small></button>
        @endif
    @endforeach
</div>
