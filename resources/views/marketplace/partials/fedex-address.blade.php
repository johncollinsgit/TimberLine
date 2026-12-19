@foreach(['name'=>['Full name','name'], 'street1'=>['Street address','address-line1'], 'street2'=>['Apartment or suite (optional)','address-line2'], 'city'=>['City','address-level2'], 'state'=>['State (two letters)','address-level1'], 'zip'=>['ZIP code','postal-code'], 'phone'=>['Delivery phone','tel']] as $field=>[$label,$token])
<label>{{ $label }}
    <input name="{{ $field }}" type="{{ $field === 'phone' ? 'tel' : 'text' }}" value="{{ old($field, $quote['destination'][$field] ?? $addressHint[$field] ?? '') }}"
        @if($field === 'zip') inputmode="numeric" @elseif($field === 'state') autocapitalize="characters" @endif
        autocomplete="shipping {{ $token }}" maxlength="{{ $field === 'state' ? 2 : ($field === 'zip' ? 10 : 80) }}" @required($field !== 'street2')>
</label>
@endforeach
