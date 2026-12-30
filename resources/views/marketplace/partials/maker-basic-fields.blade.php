<label>{{ !empty($preview['items']) ? 'Shop name' : 'Business or maker name' }}<input name="name" value="{{ $fields['name'] ?? '' }}" required maxlength="160" autocomplete="organization"></label>
<label>Town or city<input name="city" value="{{ $fields['city'] ?? '' }}" required maxlength="100" autocomplete="address-level2"></label>
<label>What do you make?<textarea name="story" required rows="2" maxlength="5000" placeholder="One sentence is enough.">{{ $fields['story'] ?? '' }}</textarea></label>
