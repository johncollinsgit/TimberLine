<form id="community-access" action="{{ route('marketplace.public.join.submit', ['path' => $joinPath]) }}" method="post" class="stack">@csrf
    <input type="hidden" name="entry" value="signup">
    <input type="hidden" name="role" value="{{ $role }}">
    @foreach(Arr::except($context, ['role']) as $key => $value)@if(is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif @endforeach
    @if($role === 'maker' && !$makerClaim)<input type="hidden" name="maker_guide" value="1">@endif
    @if($makerEntry && !$makerClaim)<input type="hidden" name="quick_maker" value="1">@endif
    @unless($pendingProvider)
        <label>Email address<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" @if($makerEntry) placeholder="you@yourshop.com" inputmode="email" autocapitalize="none" spellcheck="false" enterkeyhint="go" @endif maxlength="254" required></label>
        <button class="button">{{ $makerInvitation ? 'Email me a link' : 'Continue with email' }}</button>
        @unless($makerInvitation)
            <small>{{ $makerEntry && !$makerClaim ? 'We’ll email you a sign-in link. No password required.' : 'Use the link within 15 minutes to set a password.' }}</small>
        @endunless
    @endunless
    @unless($makerEntry)
        @include('marketplace.partials.social-login', ['signup' => true, 'accountForm' => true, 'onlyProvider' => $pendingProvider, 'hideFacebook' => $role === 'customer' && !$pendingProvider])
    @endunless
</form>
