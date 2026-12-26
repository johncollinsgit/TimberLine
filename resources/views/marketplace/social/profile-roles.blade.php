@if($affiliations->isNotEmpty())
    <div class="sp-roles" aria-label="Verified roles">
        @foreach($affiliations->take($roleLimit ?? $affiliations->count()) as $role)
            <a href="{{ $role['url'] }}">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" role="img" aria-label="Verified"><circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/></svg>
                <span><small>{{ $role['role'] }}</small>{{ $role['name'] }}</span>
                @isset($plusShops[$role['maker_id']])
                    @include('marketplace.partials.maker-plus-badge')
                @endisset
            </a>
        @endforeach
        @if(isset($roleLimit) && $affiliations->count() > $roleLimit)
            <a href="#about">All roles ({{ $affiliations->count() }})</a>
        @endif
    </div>
@endif
