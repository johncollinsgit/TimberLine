<div class="pair">
    @foreach(['weight'=>$container ? 'Box weight (oz)' : 'Unit weight (oz)', 'length'=>'Length (in)', 'width'=>'Width (in)', 'height'=>'Height (in)'] as $key=>$caption)
        <label>{{ $caption }}
            <input name="{{ $key }}" value="{{ $field($key,$sizes[$key] ?? '') }}" type="number" inputmode="decimal" step="any" min="{{ $key==='weight' ? '0.001' : '0.01' }}" max="{{ $key==='weight' ? 2400 : 108 }}" data-required @required($container)>
        </label>
    @endforeach
</div>
