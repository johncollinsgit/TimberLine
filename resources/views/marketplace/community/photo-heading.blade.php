<header class="community-photo-heading">
    <div class="community-heading-copy">
        @if(!empty($backUrl))<a class="community-back" href="{{ $backUrl }}">{{ $backLabel }}</a>@endif
        <h1>{{ $heading }}</h1>
        @if(!empty($description))<p>{{ $description }}</p>@endif
        @if(!empty($actionUrl))<a class="button" href="{{ $actionUrl }}">{{ $actionLabel }}</a>@endif
    </div>
    <figure>
        <img src="{{ $cover['src'] }}" alt="{{ $cover['alt'] }}" width="720" height="460" fetchpriority="high">
        @if(!empty($cover['credit']))
            <figcaption>@if(!empty($cover['url']))<a href="{{ $cover['url'] }}">{{ $cover['credit'] }}</a>@else{{ $cover['credit'] }}@endif</figcaption>
        @endif
    </figure>
</header>
