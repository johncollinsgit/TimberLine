<nav class="community-shortcuts" aria-label="Market shortcuts">
    <a href="{{ route('marketplace.public.markets') }}">@include('marketplace.partials.icon', ['name'=>'pin']) Find markets</a>
    <a href="{{ route('marketplace.public.makers') }}">@include('marketplace.partials.icon', ['name'=>'user']) Meet the makers</a>
    <a href="{{ route('marketplace.public.shop') }}">@include('marketplace.partials.icon', ['name'=>'bag']) Shop by category</a>
    @if(session('marketplace_identity'))
        <a href="{{ route('marketplace.public.home', ['feed'=>'following']) }}#feed">Following</a>
        <a href="{{ route('marketplace.public.account.favorites') }}">Favorites &amp; Top 8</a>
        <a href="{{ route('marketplace.public.account') }}">Your workspaces</a>
    @else
        <a href="{{ route('marketplace.public.join', ['role'=>'maker']) }}">Start a maker page</a>
        <a href="{{ route('marketplace.public.join', ['role'=>'market']) }}">Organize a market</a>
    @endif
</nav>
