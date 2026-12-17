<details class="customize-block" @if($errors->has('visit*')) open @endif>
    <summary><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.6"/></svg>Plan your visit</summary>
    <div class="customize-fields">
        @if(!empty($brand['fallback_visit']))<small>Leave a field blank to use the market’s note.</small>@endif
        @foreach(\App\Services\Marketplace\MarketPages::VISIT_LABELS as $key => $label)
            <label>{{ $label }}
                <textarea name="visit[{{ $key }}]" data-visit="{{ $key }}" maxlength="200" rows="2" placeholder="{{ $brand['fallback_visit'][$key] ?? '' }}">{{ old('visit.'.$key, $brand['visit'][$key] ?? '') }}</textarea>
            </label>
        @endforeach
    </div>
</details>
