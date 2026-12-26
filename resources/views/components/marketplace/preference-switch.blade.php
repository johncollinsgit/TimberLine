@props(['name', 'label', 'glyph', 'checked', 'hint' => null, 'value' => '1'])
@php($id = 'preference-'.Str::slug($name.'-'.$value))
<label class="mm-preference" for="{{ $id }}">
    @include('marketplace.partials.maker-glyph', ['glyph' => $glyph])
    <span>
        <span id="{{ $id }}-label">{{ $label }}</span>
        @if($hint)<small id="{{ $id }}-hint">{{ $hint }}</small>@endif
    </span>
    <input type="checkbox" role="switch" id="{{ $id }}" name="{{ $name }}" value="{{ $value }}" @checked($checked)
        aria-labelledby="{{ $id }}-label" @if($hint) aria-describedby="{{ $id }}-hint" @endif>
</label>
