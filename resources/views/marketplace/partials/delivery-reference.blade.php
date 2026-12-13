@if($reference)
    <details>
        <summary>Import details · Private</summary>
        <div>
            @foreach(['product_id'=>'Product ID','variant_id'=>'Variant ID','sku'=>'SKU','quantity'=>'Source quantity'] as $key=>$name)
                @if(isset($reference[$key]))<small>{{ $name }} · {{ $reference[$key] }}</small>@endif
            @endforeach
            @if(isset($reference['quantity']))<small>Source stock stays separate.</small>@endif
        </div>
    </details>
@endif
