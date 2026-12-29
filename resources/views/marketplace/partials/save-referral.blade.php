@if(isset($item['preference_id']))
    @if($shopIdentity ?? null)
        @php($selected = $savedReferralIds->containsStrict($item['preference_id']))
        <form class="shop-save-form" method="post" action="{{ route('marketplace.public.shop.referral.save', [$item['maker_slug'], $item['slug']]) }}">
            @csrf
            <input type="hidden" name="selected" value="{{ $selected ? 0 : 1 }}">
            <input type="hidden" name="from" value="{{ $referralSource ?? 'shop' }}">
            @if(($referralSource ?? 'shop') === 'home' && filled($term ?? null))
                <input type="hidden" name="find" value="{{ $term }}">
            @elseif(($referralSource ?? 'shop') === 'home')
                <input type="hidden" name="home_turn" value="{{ session('marketplace_home_turn') }}">
            @endif
            @if(($referralSource ?? 'shop') === 'profile')
                <input type="hidden" name="profile_slug" value="{{ $maker->slug }}">
                <input type="hidden" name="profile_section" value="{{ $section }}">
            @endif
            @if(($referralSource ?? 'shop') === 'shop')
                @if(request()->route('categorySlug'))<input type="hidden" name="category_slug" value="{{ request()->route('categorySlug') }}">@endif
                @foreach(request()->only(['q', 'city', 'delivery', 'budget', 'category', 'page', 'market']) as $key => $value)
                    @if(is_scalar($value) && filled($value))<input type="hidden" name="filters[{{ $key }}]" value="{{ $value }}">@endif
                @endforeach
            @endif
            <button class="shop-save-action" aria-pressed="{{ $selected ? 'true' : 'false' }}" aria-label="Save {{ $item['title'] }}">{{ $selected ? 'Saved · Remove' : 'Save' }}</button>
        </form>
    @else
        <a class="shop-save-action" href="{{ route('marketplace.public.account') }}" aria-label="Sign in to save {{ $item['title'] }}">Sign in to save</a>
    @endif
@endif
