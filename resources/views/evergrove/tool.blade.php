@extends('evergrove.layout', ['title' => $tool['title'], 'description' => $tool['summary']])

@section('content')
<div class="wrap detail tools">
    <a class="back" href="/services/tools">All planning tools</a>
    <h1>{{ $tool['title'] }}</h1>
    <p class="lede">{{ $tool['summary'] }}</p>
    <section data-evergrove-calculator data-tool-key="{{ $toolKey }}" class="planner"
        data-rates="{{ json_encode($toolKey === 'project_estimate' ? config('evergrove_site.rates') : []) }}">
        <div>
            @if($toolKey === 'ai_roi')
                <div class="numbers">
                    <label>
                        Hours repeated weekly
                        <input data-calc-input="hours" type="number" min="0" required max="10000" step="0.01" value="8" />
                    </label>
                    <label>
                        Hourly cost including benefits ($)
                        <input data-calc-input="hourly" type="number" min="0" required max="10000" step="0.01" value="55" />
                    </label>
                </div>
                <div class="numbers">
                    <label>
                        Automatable percent
                        <input data-calc-input="percent" type="number" min="0" required max="100" step="1" value="45" />
                    </label>
                    <label>
                        Monthly tool cost estimate
                        <input data-calc-input="cost" type="number" min="0" required max="1000000" step="0.01" value="250" />
                    </label>
                </div>
            @elseif($toolKey === 'automation_savings')
                <div class="numbers">
                    <label>
                        Manual handoffs per week
                        <input data-calc-input="handoffs" type="number" min="0" required max="1000000" step="1" value="40" />
                    </label>
                    <label>
                        Minutes per handoff
                        <input data-calc-input="minutes" type="number" min="0" required max="1000000" step="0.01" value="12" />
                    </label>
                </div>
                <div class="numbers">
                    <label>
                        Loaded hourly cost
                        <input data-calc-input="hourly" type="number" min="0" required max="10000" step="0.01" value="45" />
                    </label>
                    <label>
                        Automation coverage percent
                        <input data-calc-input="percent" type="number" min="0" required max="100" step="1" value="55" />
                    </label>
                </div>
            @else
                @include('evergrove.partials.project-fields')
            @endif

            @if($toolKey !== 'project_estimate')
                <div class="numbers">
                    @if($toolKey === 'automation_savings')
                        <label>Monthly software cost ($)
                            <input data-calc-input="cost" type="number" required min="0" max="1000000" step="0.01" value="0" />
                        </label>
                    @endif
                    <label>One-time setup ($)
                        <input data-calc-input="setup" type="number" required min="0" max="10000000" step="0.01" value="0" />
                    </label>
                </div>
                <a href="/tools/project-estimate?service=software" class="plain">Estimate a custom build</a>
            @endif
        </div>
        <div class="response">
            <h2>{{ $tool['result_label'] }}</h2>
            <strong data-calc-result aria-live="polite">Choose your inputs</strong>
            <p data-calc-note></p>
            <input type="hidden" data-calc-payload>
            <div class="actions">
                <button class="cta" data-estimate data-contact disabled>Discuss this estimate</button>
                <a class="plain" href="/services/pricing">View pricing</a>
            </div>
        </div>
    </section>
    <p class="fine">Planning estimates are in USD. John will confirm the scope and price before work begins.</p>
</div>
@endsection
