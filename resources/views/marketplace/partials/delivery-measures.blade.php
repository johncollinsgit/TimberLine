<div class="pair" role="group" aria-label="{{ $container ? 'Empty box measurements' : 'One item without its shipping box' }}">
    @foreach(['weight'=>'Weight, oz', 'length'=>'Length, in', 'width'=>'Width, in', 'height'=>'Height, in'] as $key=>$caption)
        <label>{{ $caption }}
            <input name="{{ $key }}" value="{{ $field($key,$sizes[$key] ?? '') }}" type="number" inputmode="decimal" step="any" min="{{ $key==='weight' ? '0.001' : '0.01' }}" max="{{ $key==='weight' ? $carrier->maxOunces() : $carrier->maxLength() }}" data-required @required($container)>
        </label>
    @endforeach
</div>
