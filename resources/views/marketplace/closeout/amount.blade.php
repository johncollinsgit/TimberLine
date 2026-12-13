@php
    $amount = $restore ? old($inputKey, $amount ?? '') : ($amount ?? '');
    $amount = is_scalar($amount) ? (string) $amount : '';
@endphp
<label class="co-dollar">
    <span>{{ $label }}</span>
    <span><span aria-hidden="true">$</span><input name="{{ $inputName }}" type="text" inputmode="decimal" maxlength="10" pattern="[0-9]{1,7}([.][0-9]{1,2})?" value="{{ $amount }}" placeholder="{{ ($required ?? false) ? 'Count' : '0.00' }}" @required($required ?? false) @readonly(!$editable) data-value="{{ $key }}" autocomplete="off"></span>
</label>
