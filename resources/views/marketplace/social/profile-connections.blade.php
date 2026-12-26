@php
    $friends = $list === 'friends';
    $people = $friends ? $profileFriends : $profileFollowing;
    $pager = $friends ? $friendsPage : $followingPage;
    $heading = $friends ? 'Friends' : ($editing ? 'Makers I follow' : 'Following');
@endphp
<section class="sp-card sp-network" @if(!$compact) id="{{ $list }}" @endif aria-label="{{ $heading }}">
    <div class="sp-section-heading">
        <h2>{{ $heading }} @if($friends && $pager)<span>{{ $pager->total() }}</span>@endif</h2>
        @if($compact && $people->isNotEmpty())
            <a href="#{{ $list }}" aria-label="See all {{ strtolower($heading) }}">See all</a>
        @elseif(!$compact)
            <a href="#posts">Posts</a>
        @endif
    </div>
    @if($friends && $people->isNotEmpty())
        <div class="sp-people">
            @foreach($compact ? $people->take(6) : $people as $friend)
                <a href="{{ route('marketplace.public.social.profile', ['person', $friend->id]) }}" aria-label="{{ $friend->name }}">
                    @if($friend->portrait)
                        <img src="data:image/jpeg;base64,{{ $friend->portrait }}" alt="" loading="lazy">
                    @else
                        <span class="sp-initial" aria-hidden="true">{{ mb_strtoupper(mb_substr($friend->name,0,1)) }}</span>
                    @endif
                    <span>{{ $compact ? Str::before($friend->name,' ') : $friend->name }}</span>
                </a>
            @endforeach
        </div>
    @elseif(!$friends && $people->isNotEmpty())
        <div class="sp-shops-list">
            @foreach($compact ? $people->take(4) : $people as $maker)
                <a href="{{ route('marketplace.public.maker',$maker->slug) }}">
                    @include('marketplace.partials.craft-avatar')
                    <span>{{ $maker->name }}@if($maker->city)<small>{{ $maker->city }}</small>@endif</span>
                    @include('marketplace.partials.maker-glyph', ['glyph'=>'next'])
                </a>
            @endforeach
        </div>
    @endif
    @unless($compact){{ $pager?->links('marketplace.partials.pagination') }}@endunless
    @if($editing && (!$compact || $people->isEmpty()))
        <a class="button secondary compact" href="{{ $friends ? route('marketplace.public.social.hub').'#connections' : route('marketplace.public.makers') }}">
            @include('marketplace.partials.maker-glyph', ['glyph'=>$friends ? 'customers' : 'markets'])
            {{ $friends ? 'Find friends' : 'Discover makers' }}
        </a>
    @endif
</section>
