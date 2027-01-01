@php
    $mine = $rating['mine'] ?? null;
    $band = $rating['band'] ?? null;
    $average = $rating['average'] ?? null;
    $editable = $maker->status === 'approved';
@endphp
<details class="ed-rating">
    <summary>
        <span class="ed-tents" aria-hidden="true">
            @for($i=1; $i<=5; $i++)
                <svg viewBox="0 0 32 32" @class(['empty' => $i > round($average ?? 0)])><use href="#ed-rating-tent"/></svg>
            @endfor
        </span>
        <span data-rating-score>{{ $average === null ? 'Unrated' : number_format($average, 1).' / 5 · '.$rating['count'] }}</span>
        <b data-rate-label>{{ !$editable ? 'Ratings' : ($mine !== null || $band ? 'Your report' : 'Rate show') }}</b>
        @include('marketplace.partials.maker-glyph', ['glyph'=>'down'])
    </summary>
    @if($editable)
        <form method="post" action="{{ route('marketplace.public.plus.directory.rate', [$maker->id, $key]) }}" data-report>
            @csrf
            @method('PUT')
            <fieldset>
                <legend>How was {{ $show['name'] }}?</legend>
                <div class="ed-votes">
                    @for($n=0; $n<=5; $n++)
                        <label>
                            <input type="radio" name="rating" value="{{ $n }}" aria-label="{{ $n }} out of 5 tents" @checked($mine === $n)>
                            @if($n === 0)<span>0</span>@else<svg viewBox="0 0 32 32" aria-hidden="true"><use href="#ed-rating-tent"/></svg>@endif
                        </label>
                    @endfor
                </div>
                <button data-unrate type="button">Clear score</button>
            </fieldset>
            <label>Gross sales per {{ $show['net']['unit'] ?? 'show' }} · optional
                <select name="gross">
                    <option value="">Keep private</option>
                    @foreach($bands as $value => $label)
                        <option value="{{ $value }}" @selected((string)$value === $band)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <small>Before fees and expenses. Maker Plus shows a range after three shops share. Your shop’s score counts toward the average. No names appear.</small>
            <label class="ed-choice"><input type="checkbox" name="attended" value="1" required> I’ve sold at this show.</label>
            <div class="ed-report-actions">
                <button type="submit" name="intent" value="save">Save report</button>
                <button type="submit" name="intent" value="remove" formnovalidate @if($mine === null && !$band) hidden @endif>Remove report</button>
            </div>
            <small role="alert"></small>
        </form>
    @else
        <p>Approved makers can rate shows they’ve worked.</p>
    @endif
</details>
<small class="ed-receipt" data-receipt></small>
@php($estimate = $show['net']['range'] ?? null)
<details class="ed-sales" data-group-gross data-estimated="{{ $estimate }}" @if(!$estimate && empty($rating['gross'])) hidden @endif>
    <summary>
        <span>Gross sales for this event @include('marketplace.partials.maker-glyph',['glyph'=>'info'])</span>
        <b>Est. {{ $rating['gross'] ?? $estimate }}</b>
    </summary>
    <p data-history @if(!empty($rating['gross'])) hidden @endif>A rough planning range based on past net sales per {{ $show['net']['unit'] ?? 'show' }}. Gross receipts and processing fees weren’t recorded separately.</p>
    <p data-reported @if(empty($rating['gross'])) hidden @endif>Typical gross sales per {{ $show['net']['unit'] ?? 'show' }}, before fees and expenses. Each shop contributes one range. With four or more reports, the outer quarters are trimmed.</p>
</details>
