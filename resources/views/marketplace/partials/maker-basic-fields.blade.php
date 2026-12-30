<label>{{ !empty($preview['items']) ? 'Shop name' : 'Business or maker name' }}
    <input name="name" value="{{ $fields['name'] ?? '' }}" required maxlength="160" autocomplete="organization"
        @if($quickStart) autocapitalize="words" enterkeyhint="next" placeholder="Pine &amp; Clay" @endif>
</label>
<label>Town or city
    <input name="city" value="{{ $fields['city'] ?? '' }}" required maxlength="100" autocomplete="address-level2"
        @if($quickStart) autocapitalize="words" enterkeyhint="next" list="maker-towns" placeholder="Easley, SC" @endif>
</label>
<label>What do you make?
    <textarea name="story" required rows="2" maxlength="5000" placeholder="{{ $quickStart ? 'I make small batches of stoneware mugs.' : 'One sentence is enough.' }}">{{ $fields['story'] ?? '' }}</textarea>
</label>
