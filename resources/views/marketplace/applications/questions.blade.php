@php
    $extraQuestions = $call->details['extra_questions'] ?? [];
    $requested = $requirements ? array_intersect_key(\App\Services\Marketplace\MarketQuestions::fields(), $requirements) : [];
    $groups = collect($requested)->groupBy('group', true);
    $previous = [];
    foreach ($requested as $code => $field) {
        $last = $reuse[$code] ?? null;
        if ($field['reusable'] && $field['type'] !== 'photos' && is_string($last) && filled($last)
            && ($field['type'] !== 'select' || in_array($last, $field['options'], true))) {
            $previous[$code] = $last;
        }
    }
@endphp
@if($requested || $extraQuestions)
    @push('head')
        <style>
            #maker-application .application-group{border:0;border-top:1px solid #ded9c9;min-width:0;margin:.5rem 0 0;padding:.9rem 0 0;display:grid;gap:1rem}
            #maker-application .application-group legend{color:#234535;font-size:1.2rem;font-weight:650;padding:0 .8rem 0 0}
            #maker-application .application-group :is(label,div,select,input,textarea){min-width:0;max-width:100%}
            #maker-application .application-group small{display:block;color:#4c604f;line-height:1.5;font-weight:400;font-size:.9rem}
            #maker-application .application-group :is(select,input,textarea){width:100%;font-size:1rem}
            #maker-application .application-group :is(select,input){min-height:44px}
            #maker-application .reuse-answer{border:0;background:none;min-height:44px;padding:.35rem 0;color:#235438;font-weight:650;cursor:pointer;text-decoration:underline;text-underline-offset:.22em;text-align:left}
            #maker-application .jury-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,6.2rem),1fr));gap:.5rem;margin:.75rem 0}
            #maker-application .jury-grid button{padding:.2rem;background:#fffef9;border:2px solid #ded9c9;border-radius:.6rem;color:#243b2e;position:relative;cursor:pointer}
            #maker-application .jury-grid img{width:100%;display:block;aspect-ratio:1;object-fit:cover;border-radius:.34rem}
            #maker-application .jury-grid button[aria-pressed=true]{border-color:#235438;background:#235438}
            #maker-application .jury-grid span{position:absolute;bottom:.2rem;left:.2rem;right:.2rem;background:#143a2ce8;color:white;font-size:.8rem;border-radius:.3rem;padding:.3rem}
            #maker-application .jury-grid span:empty{display:none}
            #maker-application .jury-slot{display:flex;align-items:center;gap:.75rem;margin-block:.8rem}
            #maker-application .jury-slot label{flex:1}
            #maker-application .jury-slot img{height:3.75rem;width:3.75rem;object-fit:cover;border-radius:.45rem;flex:none}
            #maker-application .field-error{font-size:.95rem;color:#92320f}
        </style>
    @endpush
    @if($previous)
        <div class="full" data-reuse-tools hidden>
            <button class="button compact secondary" type="button" data-reuse-all>Reuse my last answers</button>
            <p>Fill matching blank answers for {{ $maker->name }}. You can also copy one answer at a time. Review and edit before sending.</p>
            <span role="status" data-reuse-status></span>
        </div>
    @endif
    @foreach($groups as $group => $fields)
        <fieldset class="full application-group">
            <legend>{{ $group }}</legend>
            @foreach($fields as $code => $field)
                @php
                    $required = $requirements[$code] === 'required';
                    $saved = $draft['responses'][$code] ?? [];
                    $answer = $answerFor('answers.'.$code, ($saved['label'] ?? null) === $field['label'] ? ($saved['value'] ?? '') : '');
                    $invalid = $errors->has('answers.'.$code);
                @endphp
                @if($field['type'] === 'photos')
                    @php($slots = ['work_1' => 'Work sample 1', 'work_2' => 'Work sample 2', 'work_3' => 'Work sample 3', 'booth' => 'Booth setup', 'process' => 'Making process'])
                    <div data-jury data-complete-set="{{ $required ? 'required' : 'optional' }}">
                        <strong>{{ $field['label'] }} {{ $required ? '(required)' : '(optional)' }}</strong>
                        <small>{{ $field['hint'] }}</small>
                        <p>@unless($required)You can skip this set or send all five. @endunless Use a different gallery photo for each spot. These photos also appear on your public maker page once approved.</p>
                        @if(count($photos) < count($slots))
                            <p class="call-note">You have {{ count($photos) }} of the five photos needed for a full set. Save your draft before you <a class="text-link" href="{{ route('marketplace.public.maker.profile.edit', $maker->id) }}#gallery">update your gallery</a>.</p>
                        @endif
                        @if($photos)
                            <div data-jury-picker hidden>
                                <small>Tap photos in order, or choose by caption below. Tap a selected photo to remove it.</small>
                                <div class="jury-grid">
                                    @foreach($photos as $photo => $caption)
                                        <button type="button" data-jury-choice="{{ $photo }}" aria-pressed="false">
                                            <img src="{{ route('marketplace.public.maker.photos.preview', [$maker->id, $photo]) }}" alt="{{ $caption }}" loading="lazy">
                                            <span></span>
                                        </button>
                                    @endforeach
                                </div>
                                <small role="status" data-jury-status></small>
                            </div>
                        @endif
                        @foreach($slots as $slot => $purpose)
                            @php($selected = $answerFor('jury_photos.'.$slot, $draft['jury_photos'][$slot] ?? ''))
                            <div class="jury-slot">
                                <img alt="" hidden>
                                <label>{{ $purpose }}
                                    <select name="jury_photos[{{ $slot }}]" data-purpose="{{ $purpose }}" @required($required) @if($errors->has('jury_photos.'.$slot)) aria-invalid="true" @endif>
                                        <option value="">Choose a photo</option>
                                        @foreach($photos as $photo => $caption)
                                            <option value="{{ $photo }}" @selected($selected === (string) $photo)>{{ $caption }}</option>
                                        @endforeach
                                    </select>
                                    @error('jury_photos.'.$slot)<span class="field-error">{{ $message }}</span>@enderror
                                </label>
                            </div>
                        @endforeach
                        @error('jury_photos')<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                @else
                    <div data-answer-row>
                        <label for="answer-{{ $code }}">{{ $field['label'] }} {{ $required ? '(required)' : '(optional)' }}</label>
                        <small id="hint-{{ $code }}">{{ $field['hint'] }}</small>
                        @if($field['type'] === 'select')
                            <select id="answer-{{ $code }}" name="answers[{{ $code }}]" aria-describedby="hint-{{ $code }}" @required($required) @if($invalid) aria-invalid="true" @endif>
                                <option value="">Choose an answer</option>
                                @foreach($field['options'] as $option)
                                    <option value="{{ $option }}" @selected($option === $answer)>{{ $option }}</option>
                                @endforeach
                            </select>
                        @elseif($field['type'] === 'textarea')
                            <textarea rows="4" maxlength="1500" id="answer-{{ $code }}" name="answers[{{ $code }}]" aria-describedby="hint-{{ $code }}" @required($required) @if($invalid) aria-invalid="true" @endif>{{ $answer }}</textarea>
                        @else
                            <input type="text" maxlength="1500" id="answer-{{ $code }}" name="answers[{{ $code }}]" value="{{ $answer }}" aria-describedby="hint-{{ $code }}" @required($required) @if($invalid) aria-invalid="true" @endif>
                        @endif
                        @error('answers.'.$code)<span class="field-error">{{ $message }}</span>@enderror
                        @if(isset($previous[$code]))
                            <button class="reuse-answer" type="button" data-reuse="{{ $previous[$code] }}" aria-controls="answer-{{ $code }}" hidden>Use my last answer</button>
                        @endif
                    </div>
                @endif
            @endforeach
        </fieldset>
    @endforeach
    @if($extraQuestions)
        <fieldset class="full application-group">
            <legend>Questions from the organizer</legend>
            @foreach($extraQuestions as $index => $question)
                @php($saved = collect($draft['custom'] ?? [])->firstWhere('label', '===', $question))
                <label>{{ $question }} (required)
                    <textarea name="extra_answers[{{ $index }}]" rows="3" maxlength="1500" required @if($errors->has('extra_answers.'.$index)) aria-invalid="true" @endif>{{ $answerFor('extra_answers.'.$index, $saved['value'] ?? '') }}</textarea>
                    @error('extra_answers.'.$index)<span class="field-error">{{ $message }}</span>@enderror
                </label>
            @endforeach
        </fieldset>
    @endif
    @push('scripts')
        <script>
            (() => {
                const form = document.getElementById('maker-application');
                const tools = form.querySelector('[data-reuse-tools]');
                if (tools) {
                    const pairs = [...form.querySelectorAll('[data-reuse]')].map(button => ({
                        button, field: document.getElementById(button.getAttribute('aria-controls'))
                    }));
                    const status = tools.querySelector('[data-reuse-status]');
                    function refresh() {
                        for (const {field,button} of pairs) button.hidden = field.value !== '';
                        tools.querySelector('[data-reuse-all]').disabled = pairs.every(({button}) => button.hidden);
                    }
                    function fill(rows) {
                        let count = 0;
                        for (const {field,button} of rows) {
                            if (field.value !== '') continue;
                            field.value = button.dataset.reuse;
                            if (field.value !== '') count++;
                        }
                        refresh();
                        status.textContent = count === 1 ? 'One answer filled.' : count + ' answers filled.';
                    }
                    for (const pair of pairs) {
                        pair.field.addEventListener('input', refresh);
                        pair.button.addEventListener('click', () => { fill([pair]); pair.field.focus(); });
                    }
                    tools.querySelector('[data-reuse-all]').addEventListener('click', () => fill(pairs));
                    tools.hidden = false;
                    refresh();
                }

                const picker = form.querySelector('[data-jury-picker]');
                if (!picker) return;
                const slots = [...form.querySelectorAll('[data-purpose]')];
                const choices = [...picker.querySelectorAll('[data-jury-choice]')];
                const required = picker.closest('[data-jury]').dataset.completeSet === 'required';
                function syncPhotos() {
                    const empty = slots.find(slot => !slot.value);
                    const started = slots.some(slot => slot.value);
                    for (const choice of choices) {
                        const selected = slots.find(slot => slot.value === choice.dataset.juryChoice);
                        choice.setAttribute('aria-pressed', String(!!selected));
                        choice.querySelector('span').textContent = selected?.dataset.purpose ?? '';
                        choice.disabled = !empty && !selected;
                    }
                    for (const slot of slots) {
                        slot.required = required || started;
                        const preview = slot.closest('.jury-slot').querySelector('img');
                        const choice = choices.find(item => item.dataset.juryChoice === slot.value);
                        preview.hidden = !choice;
                        if (choice) preview.src = choice.querySelector('img').src;
                        for (const option of slot.options) {
                            option.disabled = !!option.value && option.value !== slot.value && slots.some(other => other.value === option.value);
                        }
                    }
                    picker.querySelector('[data-jury-status]').textContent = empty ? 'Choose a photo for ' + empty.dataset.purpose.toLowerCase() + '.' : 'All five photos selected.';
                }
                for (const choice of choices) choice.addEventListener('click', () => {
                    const selected = slots.find(slot => slot.value === choice.dataset.juryChoice);
                    const target = selected || slots.find(slot => !slot.value);
                    if (target) target.value = selected ? '' : choice.dataset.juryChoice;
                    syncPhotos();
                });
                for (const slot of slots) slot.addEventListener('change', syncPhotos);
                picker.hidden = false;
                syncPhotos();
            })();
        </script>
    @endpush
@endif
