@php
    $questionGroups = collect(\App\Services\Marketplace\MarketQuestions::fields())->groupBy('group', true);
    $choices = old('requirements', $details['requirements'] ?? []);
    $customQuestions = old('extra_questions', $details['extra_questions'] ?? []);
    $choices = is_array($choices) ? $choices : [];
    $customQuestions = is_array($customQuestions) ? $customQuestions : [];
    $firstQuestion = old('question', $details['question'] ?? '');
    $hosted = old('mode', $call->mode) === 'hosted';
    $suggestions = [
        'Juried art' => 'biography process originality price_range portfolio_set',
        'Craft market' => 'process originality price_range stall demo',
        'Food vendors' => 'menu heat power water permits insurance',
        'Seasonal farmers market' => 'contact stall power water load_in permits previous',
    ];
@endphp
<fieldset class="full call-builder" data-mode="hosted" @if(! $hosted) hidden disabled @endif>
    <legend>Questions for makers</legend>
    <p>Ask only what you need for this date. Makers can bring saved answers to questions marked “Reusable”.</p>
    <div class="call-presets" data-presets hidden>
        <strong>Start with suggestions</strong>
        <p>Each set adds optional questions. You decide which answers to require.</p>
        <div class="inline-actions">
            @foreach($suggestions as $title => $codes)
                <button type="button" data-suggest="{{ $codes }}">{{ $title }}</button>
            @endforeach
            <button type="button" class="text-button" data-undo disabled>Reset suggestions</button>
        </div>
        <p role="status" data-count></p>
    </div>
    @foreach($questionGroups as $group => $questions)
        <details class="call-group" @if($questions->keys()->contains(fn ($key) => in_array($choices[$key] ?? 'off', ['optional', 'required'], true) || $errors->has('requirements.'.$key))) open @endif>
            <summary>{{ $group }} <span data-selected></span></summary>
            @foreach($questions as $code => $question)
                @php($selection = $choices[$code] ?? 'off')
                <div class="call-prompt">
                    <div>
                        <label for="ask-{{ $code }}">{{ $question['label'] }}</label>
                        <small id="hint-{{ $code }}">{{ $question['hint'] }} @if($question['reusable'])<em>Reusable</em>@endif</small>
                    </div>
                    <select id="ask-{{ $code }}" name="requirements[{{ $code }}]" data-code="{{ $code }}" aria-describedby="hint-{{ $code }}">
                        @foreach(['off' => 'Off', 'optional' => 'Optional', 'required' => 'Required'] as $value => $label)
                            <option value="{{ $value }}" @selected($selection === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach
        </details>
    @endforeach
    <div class="call-custom">
        <strong>Write your own questions</strong>
        <p>Every question you write requires an answer. Leave a field blank to remove it.</p>
        <label>One question for every maker (optional)<input name="question" maxlength="500" value="{{ is_string($firstQuestion) ? $firstQuestion : '' }}"></label>
        @for($i = 0; $i < 5; $i++)
            <label data-extra>Additional question {{ $i + 1 }}
                <input name="extra_questions[{{ $i }}]" maxlength="500" value="{{ is_string($customQuestions[$i] ?? null) ? $customQuestions[$i] : '' }}">
            </label>
        @endfor
        <button type="button" class="text-button" data-add-question hidden>Add another question</button>
    </div>
</fieldset>
@include('marketplace.applications.question-builder-style')
@push('scripts')
<script>
(() => {
    const builder = document.querySelector('#call-settings .call-builder');
    if (!builder) return;
    const resets = builder.querySelector('[data-undo]');
    const suggested = new Set();
    const manual = new Set();
    const fields = [...builder.querySelectorAll('[data-code]')];
    const redraw = () => {
        for (const group of builder.querySelectorAll('.call-group')) {
            const selected = [...group.querySelectorAll('select')].filter(field => field.value !== 'off');
            group.querySelector('[data-selected]').textContent = selected.length ? selected.length + ' selected' : '';
        }
        const count = mode => fields.filter(field => field.value === mode).length;
        builder.querySelector('[data-count]').textContent = count('optional') + ' optional · ' + count('required') + ' required from the list';
        resets.disabled = suggested.size === 0;
    };
    for (const field of fields) {
        field.addEventListener('change', () => {
            manual.add(field);
            suggested.delete(field);
            redraw();
        });
    }
    for (const button of builder.querySelectorAll('[data-suggest]')) {
        button.addEventListener('click', () => {
            const codes = button.dataset.suggest.split(' ');
            for (const field of fields) {
                if (field.value !== 'off' || manual.has(field) || !codes.includes(field.dataset.code)) continue;
                field.value = 'optional';
                field.closest('details').open = true;
                suggested.add(field);
            }
            redraw();
        });
    }
    resets.addEventListener('click', () => {
        for (const field of suggested) field.value = 'off';
        suggested.clear();
        redraw();
    });
    builder.querySelector('[data-presets]').hidden = false;
    redraw();
    const add = builder.querySelector('[data-add-question]');
    const extras = [...builder.querySelectorAll('[data-extra]')];
    let visible = 0;
    extras.forEach((row, i) => {
        if (row.querySelector('input').value) visible = i + 1;
    });
    extras.forEach((row, i) => row.hidden = i >= visible);
    add.hidden = visible === extras.length;
    add.addEventListener('click', () => {
        const row = extras[visible++];
        row.hidden = false;
        row.querySelector('input').focus();
        add.hidden = visible === extras.length;
    });
})();
</script>
@endpush
