<dl class="shopper-counts" aria-label="Marketplace totals">
    @foreach(['products'=>'Items bought','markets'=>'Markets visited','pickups'=>'Pickups'] as $key=>$label)
        <div><dt>{{ $label }}</dt><dd>{{ $activity[$key] }}</dd></div>
    @endforeach
</dl>
