@extends('marketplace.layout')
@section('title', 'Policies & setup')
@include('marketplace.series.styles')
@section('content')
@php
    $base = route('marketplace.public.organizer.policies', $market->id);
    $scope = $defaults ? 'series' : 'date';
    $custom = in_array($field, $date['overrides'], true);
    $targetDates = $future->reject(fn ($item) => in_array($field, $dates[$item->id]->payload['overrides'], true));
@endphp
<div class="mm-series">
    <div class="series-line">
        <h1>Policies &amp; setup</h1>
        <a class="series-action" href="{{ route('marketplace.public.organizer.dashboard',['date'=>$market->id]) }}">Market day</a>
    </div>
    <p>{{ $series?->payload['name'] ?? $market->name }} · {{ $market->dateLabel() }}</p>
    @if($canManage)
        <nav class="series-tabs" aria-label="Apply to">
            @foreach(['date' => 'This date', 'series' => 'Series defaults'] as $key => $label)
                <a class="series-action" href="{{ $base }}?scope={{ $key }}&amp;field={{ $field }}" @if($scope===$key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    @endif
    <div class="series-grid series-settings">
        <nav class="series-options" aria-label="Settings">
            @foreach($fields as $key => $label)
                <a class="series-action" href="{{ $base }}?scope={{ $scope }}&amp;field={{ $key }}" @if($key===$field) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <form class="series-mobile" method="get" action="{{ $base }}">
            <input type="hidden" name="scope" value="{{ $scope }}">
            <select name="field" aria-label="Settings">
                @foreach($fields as $key => $label)<option value="{{ $key }}" @selected($field===$key)>{{ ['booth_policy' => 'Booth cancellation', 'questions' => 'Questions'][$key] ?? $label }}</option>@endforeach
            </select>
            <button class="secondary">Open</button>
        </form>
        <section class="series-box">
            <div class="series-line">
                <h2>{{ $fields[$field] }}</h2>
                @if($series && !$defaults)<small>{{ $custom ? 'Date override' : 'From series' }}</small>@endif
            </div>
            <form method="post" action="{{ $base }}?scope={{ $scope }}&amp;field={{ $field }}">
                @csrf
                <input type="hidden" name="scope" value="{{ $scope }}">
                <input type="hidden" name="field" value="{{ $field }}">
                <input type="hidden" name="version" value="{{ $version }}">
                @if($field === 'booth_policy')
                    @php($currentTemplate = array_search($values[$field] ?? '', $templates, true) ?: (filled($values[$field] ?? null) ? 'custom' : null))
                    <div class="series-choice">
                    @foreach($templates as $type => $policy)
                        <label class="series-check"><input type="radio" value="{{ $type }}" name="template" @checked(old('template', $currentTemplate) === $type)> {{ ['refund'=>'Refund the fee paid', 'credit'=>'Credit toward another date', 'retain'=>'No refund'][$type] }}</label>
                    @endforeach
                    <label class="series-check"><input type="radio" name="template" value="custom" @checked(old('template', $currentTemplate)==='custom')>My own policy</label>
                    <textarea name="value" aria-label="Custom booth cancellation policy" maxlength="4000" rows="3" placeholder="Add custom terms for manual review.">{{ old('value', $currentTemplate==='custom' ? ($values[$field] ?? '') : '') }}</textarea>
                    </div>
                    <small>Only new offers change. Existing agreements stay in place.</small>
                @elseif($field === 'fee')
                    <input aria-label="Booth fee in dollars" inputmode="decimal" name="value" value="{{ old('value', $values[$field] ?? '') }}" placeholder="25.00">
                    <small>For new offers. Existing agreements stay the same.</small>
                @else
                    <textarea aria-label="{{ $fields[$field] }}" name="value" rows="5" maxlength="4000" placeholder="{{ ['weather'=>'We open in light rain. Check here for storm updates.', 'questions'=>'One question per line, up to six.', 'booth_policy'=>'Tell makers when booth fees are refunded or credited.'][$field] ?? '' }}">{{ old('value', $values[$field] ?? '') }}</textarea>
                    @if($field === 'questions')<small>Up to six questions. The first one is required.</small>@endif
                @endif
                @if($defaults)
                    <strong>{{ $targetDates->count() }} upcoming {{ Str::plural('date', $targetDates->count()) }}@if($future->count() > $targetDates->count()) · {{ $future->count()-$targetDates->count() }} overrides @endif</strong>
                    <button name="action" value="save">Save series default</button>
                    <div class="series-list">
                        @foreach($future as $item)
                            <p>{{ $item->dateLabel() }} @unless($targetDates->contains($item))<strong> · Override kept</strong>@endunless</p>
                        @endforeach
                    </div>
                @else
                    <button name="action" value="save">Save for this date</button>
                @endif
                @if($series && !$defaults && $custom)
                    <p class="series-note">{{ $series->payload['values'][$field] ?? 'No series default yet.' }}</p>
                    <button class="secondary" name="action" value="inherit">Use series policy</button>
                @endif
            </form>
        </section>
    </div>
</div>
@endsection
