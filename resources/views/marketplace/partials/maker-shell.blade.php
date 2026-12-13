@php
    $base = route('marketplace.public.maker.dashboard', $maker->id);
    $links = [
        'home' => ['Home', $base],
        'orders' => ['Orders', $base.'?tab=orders'],
        'markets' => ['Markets', $base.'?tab=markets'],
        'audience' => ['Inbox', route('marketplace.public.maker.audience', $maker->id)],
        'more' => ['More', $base.'?tab=more'],
    ];
    $section = isset($links[$activeTab]) ? $activeTab : 'more';
@endphp
<header class="mh-head">
    <div class="mh-bar">
        <a class="mh-brand" href="{{ $base }}">
            <img src="/images/marketplace/markets-makers-wordmark.png?v=tent" width="800" height="270" alt="Markets &amp; Makers">
        </a>
        <a class="mh-switch" href="{{ route('marketplace.public.maker.switch') }}" aria-label="Switch shop, {{ $maker->name }}">
            @include('marketplace.partials.craft-avatar')
            <strong>{{ $maker->name }}</strong>
            @include('marketplace.partials.maker-glyph', ['glyph'=>'down'])
        </a>
        <nav class="mh-tabs" aria-label="Maker workspace">
            @foreach($links as $key => [$label, $url])
                <a href="{{ $url }}" @if($section === $key) aria-current="page" @endif>
                    @include('marketplace.partials.maker-glyph', ['glyph'=>$key])
                    {{ $label }}
                    @if($key === 'audience' && ($home['replies'] ?? 0))<span aria-label="awaiting reply">{{ min(99, $home['replies']) }}</span>@endif
                </a>
            @endforeach
        </nav>
        @include('marketplace.partials.notification-bell')
    </div>
</header>
<main class="mm-main mh-main {{ $activeTab === 'home' && isset($home) ? 'mh-daily' : '' }}" id="mm-main" tabindex="-1">
    @if(session('status'))<div class="notice" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())
        <div class="notice error" role="alert"><strong>Please check these details.</strong>
            <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    @if($section === 'more' && $activeTab !== 'more')
        <a class="mh-back" href="{{ $base }}?tab=more">‹ More</a>
    @endif
    @yield('content')
</main>
