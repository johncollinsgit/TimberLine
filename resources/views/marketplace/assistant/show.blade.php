@extends('marketplace.layout')
@section('title', 'Application · '.$maker->name)
@push('head')
    @vite(['resources/css/marketplace-applications-desk.css','resources/js/marketplace-applications-desk.js'])
@endpush
@section('content')
@php
    $post = route('marketplace.public.assistant.update',[$maker->id,$app->id]);
    $get = fn($file)=>route('marketplace.public.assistant.file',[$maker->id,$app->id,$file]);
    $editable = $active && !$app->submitted_at;
    $pending = collect($data['fields'])->filter(function ($f) use ($data) {
        $required = ($f['required'] ?? false) || (!empty($f['condition']) && ($data['answers'][$f['condition']] ?? '') === '1');
        $answer = $data['answers'][$f['id']] ?? '';
        return $f['type'] !== 'manual' && $required && ($f['type'] === 'checkbox' ? $answer !== '1' : blank($answer));
    });
    $manual = collect($data['fields'])->where('type','manual');
    $last = $data['cursor'] ?? '';
@endphp
<section class="ap-desk" data-application-desk>
    <div class="ap-nav"><a href="{{ route('marketplace.public.assistant.index',$maker->id) }}"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 5-7 7 7 7"/></svg>My applications</a><strong>{{ $maker->name }}</strong></div>
    <header class="ap-banner"><h1>{{ $data['name'] }}</h1>
        <span>{{ implode(' · ',array_filter([$data['organizer'] ?? '',$data['season'] ?? '',!empty($data['deadline'])?'Apply by '.\Carbon\Carbon::parse($data['deadline'])->format('M j, Y'):null])) }}</span>
    </header>
    @unless($active)<p class="ap-panel">Read only · Your answers and files are available to download or copy.</p>@endunless
    @if($app->submitted_at)
        <section class="ap-panel">
            <h2>You marked this submitted</h2><p>{{ $app->submitted_at->timezone(config('marketplace.timezone'))->format('M j, Y · g:i a T') }} · Private record only</p>
            @if($active)
                <form method="post" action="{{ $post }}" class="ap-actions" enctype="multipart/form-data">
                    @csrf <input type="hidden" name="version" value="{{ $app->version }}">
                    <label class="ap-file">{{ isset($data['files']['receipt']) ? 'Replace receipt' : 'Add receipt' }}<input type="file" name="attachment" accept=".pdf,image/jpeg,image/png" required></label>
                    <button name="action" value="receipt">Save receipt</button>
                    <button name="action" value="undo" formnovalidate>Undo submission mark</button>
                </form>
            @endif
        </section>
    @endif
    <div class="ap-layout">
        <div class="ap-stack">
            <section class="ap-panel">
                <div class="ap-line"><h2>{{ $data['manual'] ? 'Your answer kit' : 'Your answers' }}</h2>
                    @if($editable)<small role="status" data-save-status>Saved privately</small>@endif
                </div>
                @if(!empty($data['warning']))<p class="ap-warn">{{ $data['warning'] }}</p>@endif
                @if(!empty($data['full']))<p class="ap-warn">This form was replaced. Review every question.</p>@endif
                @if(!empty($data['check']))<p class="ap-warn">Changed · {{ count($data['check']) }} to review</p>@endif
                @if($pending->count())<a class="ap-warn" href="#q-{{ $pending->first()['id'] }}">Missing · {{ $pending->count() }} {{ $pending->count() === 1 ? 'answer' : 'answers' }}</a>@endif
                @if(!empty($data['instructions']) || $manual->count())
                    <details class="ap-fold"><summary>Check with organizer @if(isset($data['answers']['demo_yes']))· Initials &amp; signature @elseif($manual->count())· {{ $manual->count() }} on original @endif</summary>
                        @foreach($data['instructions'] ?? [] as $instruction)<p>{{ $instruction }}</p>@endforeach
                        @if($manual->count())<p>Complete on the original · {{ $manual->pluck('label')->implode(', ') }}</p>@endif
                    </details>
                @endif
                @if($last && collect($data['fields'])->contains('id',$last))<a class="ap-resume" href="#q-{{ $last }}">Resume last question</a>@endif
                <form action="{{ $post }}" method="post" data-answers>
                    @csrf <input type="hidden" name="version" value="{{ $app->version }}">
                    <input type="hidden" name="action" value="answers"><input type="hidden" name="cursor" value="{{ $last }}">
                    @foreach(collect($data['fields'])->sortByDesc(fn($f)=>isset($data['check'][$f['id']])) as $field)
                        @php
                            $key = $field['id'];
                            $value = $data['answers'][$key] ?? '';
                            $input = 'answers['.$key.']';
                            $isChoice = $field['type'] === 'checkbox';
                        @endphp
                        @if($field['type']==='manual' && !isset($data['check'][$key])) @continue @endif
                        <div class="ap-field" id="q-{{ $key }}" data-id="{{ $key }}" @if(!empty($field['condition'])) data-requires="{{ $field['condition'] }}" @endif>
                            @if($isChoice)
                                <input type="hidden" name="{{ $input }}" value="0">
                                <label class="form-choice">
                                    <input id="a-{{ $key }}" name="{{ $input }}" type="checkbox" value="1" @checked($value==='1') @disabled(!$editable)>
                                    <span>{{ $field['label'] }}{{ $field['required'] ? ' *' : '' }}</span>
                                </label>
                            @else
                                <div class="ap-line">
                                    <label for="a-{{ $key }}">{{ $field['label'] }}{{ $field['required'] ? ' *' : '' }}</label>
                                    @if($field['type']==='text')<button hidden type="button" data-copy>Copy</button>@endif
                                </div>
                            @endif
                            @if(isset($field['page']))<small>Page {{ $field['page'] }}{{ !empty($field['suggested']) ? ' · AI suggestion' : '' }}</small>@endif
                            @if(!empty($field['condition']))<small data-condition>Required if {{ collect($data['fields'])->firstWhere('id',$field['condition'])['label'] ?? $field['condition'] }}</small>@endif
                            @unless($isChoice)
                                @if($field['type']==='manual')<span>Complete on original</span>
                                @elseif(!empty($field['choices']))
                                    <select id="a-{{ $key }}" name="{{ $input }}" @disabled(!$editable)><option value="">Choose…</option>
                                        @foreach($field['choices'] as $option)<option @selected($option===$value)>{{ $option }}</option>@endforeach
                                    </select>
                                @else
                                    <textarea name="{{ $input }}" id="a-{{ $key }}" rows="{{ mb_strlen($value)>80?4:2 }}" maxlength="3500" @readonly(!$editable)>{{ $value }}</textarea>
                                @endif
                            @endunless
                            @if(isset($data['check'][$key]))
                                <p class="ap-warn">Before · {{ $data['check'][$key] }}</p>
                                @if($editable)<label class="form-choice"><input type="checkbox" name="review[]" value="{{ $key }}"><span>I reviewed this change</span></label>@endif
                            @endif
                        </div>
                    @endforeach
                    @if($editable)<button class="ap-primary">Save answers</button>@endif
                </form>
                @if(isset($data['previous']))
                    <details class="ap-fold"><summary>Previous answers</summary>
                        @foreach($data['previous']['fields'] as $old)<p><strong>{{ $old['label'] }}</strong><br>{{ $data['previous']['answers'][$old['id']] ?? '—' }}</p>@endforeach
                    </details>
                @endif
            </section>
        </div>
        <div class="ap-stack">
            @include('marketplace.assistant.tools')
        </div>
    </div>
</section>
@endsection
