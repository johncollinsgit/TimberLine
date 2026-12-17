<nav class="ms-nav" aria-label="Shop management">
    @foreach(['orders' => ['orders','Orders'], 'pickups' => ['pickups', 'Pickups'], 'products' => ['bag','Products'], 'customers' => ['customers','Customers'], 'booth-fees' => ['fees', 'Booth fees']] as $key => [$icon,$label])
        <a href="?tab={{ $key }}" @if($tab === $key) aria-current="page" @endif>
            @include('marketplace.partials.maker-glyph', ['glyph' => $icon]) {{ $label }}
        </a>
    @endforeach
</nav>
