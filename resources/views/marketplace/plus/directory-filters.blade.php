<div class="ed-filters" id="ed-filters" hidden>
    <div class="ed-origin">
        <select data-state aria-label="State">
            <option value="">All states</option>
            @foreach(['AL'=>'Alabama', 'FL'=>'Florida', 'GA'=>'Georgia', 'KY'=>'Kentucky', 'NC'=>'North Carolina', 'SC'=>'South Carolina', 'TN'=>'Tennessee', 'VA'=>'Virginia'] as $state => $label)
                <option value="{{ $state }}">{{ $label }}</option>
            @endforeach
        </select>
        <label>Distance from
            <input data-origin list="ed-towns" value="{{ $maker->city ?: 'Greenville, SC' }}" placeholder="City, state or ZIP" autocomplete="off">
            <datalist id="ed-towns"></datalist>
        </label>
        <button type="button" data-find>Use town or ZIP</button>
        <button type="button" data-locate>@include('marketplace.partials.maker-glyph',['glyph'=>'pin']) Use my location</button>
        <small data-location role="status"></small>
    </div>
    <div class="ed-checks">
        @foreach([
            'duration' => ['Show length', ['1'=>'1 day', '2'=>'2 days', '3'=>'3 days', '4'=>'4+ days']],
            'distance' => ['Radius', ['25'=>'Up to 25 mi', '50'=>'25–50 mi', '100'=>'50–100 mi', '200'=>'100–200 mi', 'far'=>'Over 200 mi']],
            'stars' => ['Tent rating', ['5'=>'5 tents', '4'=>'4–4.9 tents', '3'=>'3–3.9 tents', 'low'=>'Under 3', 'none'=>'Unrated']],
            'budget' => ['Booth fee', ['1'=>'$ · Under $100', '2'=>'$$ · $100–299', '3'=>'$$$ · $300+', '0'=>'Unconfirmed']],
            'details' => ['More options', ['confirmed'=>'Confirmed dates only', 'notes'=>'Maker notes', 'fees'=>'Fee listed', 'sales'=>'Sales reports', 'apply'=>'Application link', 'day'=>'Day trip', 'hotel'=>'Overnight']],
        ] as $filter => [$title, $options])
            <fieldset>
                <legend>{{ $title }}</legend>
                @foreach($options as $value => $label)
                    <label class="ed-choice"><input type="checkbox" name="{{ $filter }}" value="{{ $value }}"> {{ $label }}</label>
                @endforeach
            </fieldset>
        @endforeach
    </div>
    <div class="ed-finish">
        <button type="button" data-clear>Clear filters</button>
        <button type="button" data-done>Show events</button>
    </div>
</div>
