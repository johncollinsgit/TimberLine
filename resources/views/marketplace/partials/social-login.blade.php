<div class="social-login" aria-label="Social sign-in">
    @foreach(['google' => 'Google', 'facebook' => 'Facebook'] as $provider => $name)
        @php($available = \App\Services\Marketplace\CommunityLogin::available($provider))
        @if($available)
            <a class="social-login-choice" href="{{ route('marketplace.public.oauth.start', ['provider' => $provider, ...request()->only('role', 'maker', 'follow')]) }}"><span class="social-monogram {{ $provider }}" aria-hidden="true">{{ $name[0] }}</span>Continue with {{ $name }}</a>
        @else
            <button class="social-login-choice" type="button" disabled><span class="social-monogram {{ $provider }}" aria-hidden="true">{{ $name[0] }}</span>{{ $name }}<small>Coming soon</small></button>
        @endif
    @endforeach
</div>
