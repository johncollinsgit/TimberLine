@extends('marketplace.management-layout', ['consoleRole'=>'operator','consoleContext'=>'Everbranch','consoleTitle'=>'Daily review & pilot checklist','consoleTab'=>'hq','consoleBase'=>route('marketplace.operator.index')])
@section('title','Pilot checklist · Markets & Makers')
@push('head')
<style>
.mm-console .checks{--line:#d2dfd7;--ever:#174737;--soft:#e7f1ea;--warn:#85420e;color:#193d32;max-width:76rem;margin-inline:auto;overflow-wrap:anywhere}
.checks :is(h1,h2,h3,p,details){margin:0}
.checks h1{font-size:clamp(1.55rem,3vw,2.1rem)}
.checks h2{font-size:1.35rem}
.checks :is(p,small){color:#475d52;font-size:.88rem;line-height:1.4}
.checks :is(a,button,summary){min-height:42px;touch-action:manipulation}
.checks a{color:var(--ever);text-decoration:underline;text-underline-offset:3px;font-weight:600}
.checks .spread,.checks .pills{display:flex;align-items:center;justify-content:space-between;gap:.5rem;flex-wrap:wrap}
.checks .pills{justify-content:flex-start}
.checks .pills a{display:flex;align-items:center;background:#fff;border:1px solid var(--line);border-radius:.6rem;padding:.45rem .7rem;font-size:.88rem;text-decoration:none}
.checks .pills a[aria-current]{background:var(--ever);color:#fff}
.checks .tabs{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.45rem;margin:.7rem 0}
.checks .tabs a{display:flex;align-items:center;justify-content:space-between;gap:.35rem;line-height:1.2}
.checks .tabs b{font-variant-numeric:tabular-nums;white-space:nowrap}
.checks .review-menu{display:none}
.checks .review-sidebar{min-width:0}
.checks .review-sidebar p,.checks .review-menu p{margin-top:.45rem}
.checks .desk{display:grid;grid-template-columns:minmax(15rem,2fr) minmax(0,3fr);align-items:start;gap:.8rem}
.checks .sheet{border-radius:1rem;background:white;border:1px solid var(--line);padding:1rem;min-width:0;display:grid;gap:.7rem;scroll-margin-top:5rem}
.checks .list{display:grid;gap:.3rem;min-width:0}
.checks .list a{display:grid;align-items:center;grid-template-columns:minmax(0,1fr) auto;gap:.1rem .35rem;text-decoration:none;padding:.68rem .8rem;border:1px solid var(--line);border-radius:.65rem;background:white;min-width:0}
.checks .list a[aria-current]{background:var(--soft);border-color:var(--ever);box-shadow:inset 3px 0 var(--ever)}
.checks .list small{grid-column:1/-1;font-weight:400}
.checks .tag{font-size:.78rem;background:#edf1ee;font-weight:600;line-height:1.3;border-radius:1rem;padding:.25rem .55rem;color:#41554b}
.checks .done{background:#d9eedd;color:#194d33}
.checks .hold{color:var(--warn);background:#fff0d8}
.checks .note{border-radius:.75rem;padding:.65rem .8rem;background:#f0f6f1}
.checks .note.hold{background:#fff0d8}
.checks :is(.note p,.note small){color:inherit}
.checks details{border-top:1px solid var(--line);padding:0}
.checks summary{display:flex;align-items:center;justify-content:space-between;cursor:pointer;font-size:.92rem;font-weight:650}
.checks summary::after{content:'Show';font-size:.82rem;font-weight:500}
.checks details[open]>summary::after{content:'Hide'}
.checks .alerts{background:#fff0d8;border-radius:.7rem;padding:0 .85rem;color:#763b18;margin-bottom:.65rem}
.checks .alerts a{display:block;padding:.55rem 0;color:inherit}
.checks form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.65rem;margin:0}
.checks form label{font-size:.88rem;gap:.3rem;display:flex;flex-direction:column;color:inherit}
.checks form :is(input:not([type=checkbox]),select,textarea){padding:.5rem .6rem;min-height:42px;border:1px solid #b7c9bf;border-radius:.55rem;background:#fff;color:#1c382e;display:block;font-size:1rem;width:100%;min-width:0}
.checks textarea{min-height:4.7rem!important;resize:vertical}
.checks .wide{grid-column:1/-1}
.checks form label.tick{display:flex;flex-direction:row;align-items:center;min-height:38px;gap:.6rem}
.checks .tick input{width:18px;height:18px;flex-shrink:0;accent-color:var(--ever)}
.checks form:has([name=result] option[value=pass]:checked) .due,.checks form:has([name=result] option:not([value=pass]):checked) .tick{display:none}
.checks button{background:var(--ever);color:#fff;border:0;border-radius:.6rem;padding:.6rem 1rem;cursor:pointer;font-weight:600}
.checks .log{display:grid;gap:.4rem}
.checks .log article{border-left:3px solid var(--line);padding:.3rem .6rem}
.checks .log article+article{margin-top:.3rem}
@media(max-width:950px){
.checks .review-sidebar{display:none}
.checks .review-menu{display:block;min-width:0;border:1px solid var(--line);border-radius:.75rem;background:white;padding:0 .75rem}
.checks .review-menu details{border:0}
.checks .review-menu details[open]{padding-bottom:.7rem}
.checks .review-menu summary{font-weight:650}
.checks .desk{gap:.55rem}
.checks .tabs{grid-template-columns:repeat(2,minmax(0,1fr))}.checks .desk{grid-template-columns:minmax(0,1fr)}.checks .list{grid-template-columns:repeat(2,minmax(0,1fr))}.checks .list a{grid-template-columns:minmax(0,1fr);gap:.25rem;justify-items:start;padding:.55rem;font-size:.92rem}.checks .list small{font-size:.79rem}.checks .sheet{padding:.75rem}}
@media(max-width:365px){.checks .list{grid-template-columns:minmax(0,1fr)}.checks .list a{grid-template-columns:minmax(0,1fr) auto}}
@media(max-width:420px){.checks .tabs a{font-size:.8rem;padding:.45rem}.checks form{grid-template-columns:minmax(0,1fr)}}
</style>
@endpush
@section('content')
@php
    $areas = \App\Services\Marketplace\PilotChecklist::AREAS;
    $envs = \App\Services\Marketplace\PilotChecklist::ENVIRONMENTS;
    $results = \App\Services\Marketplace\PilotReviews::RESULTS;
    $daily = $area === 'daily';
    $active = $selected['records'][$stage];
    $held = $active && $active->status !== 'pass';
    $labels = ['hold' => 'Hold', 'rollback' => 'Rollback requested', 'pass' => 'Checked'];
    $link = static fn ($area, $key = null, $stage = null) => route('marketplace.operator.pilot-checks', ['area'=>$area,'check'=>$key,'stage'=>$stage]);
@endphp
<div class="checks">
    <div class="spread"><h1>Launch readiness</h1><a href="{{ route('marketplace.operator.hq') }}">Back to HQ</a></div>
    <p>{{ $today }} · Eastern time · {{ array_sum($progress) - $progress['daily'] }} of 24 checks documented</p>
    <nav class="pills tabs" aria-label="Review areas">
        @foreach($areas as $id => $title)
            <a href="{{ $link($id) }}" @if($area === $id) aria-current="page" @endif>{{ $title }} <b>{{ $progress[$id] }}/{{ count($checks[$id]) }}</b></a>
        @endforeach
    </nav>
    @if($blockers)
        <details class="alerts">
            <summary>{{ count($blockers) }} open {{ Str::plural('blocker', count($blockers)) }} across all areas</summary>
            @foreach($blockers as $issue)
                @php($entry = $issue['record']->payload)
                <a href="{{ $link($issue['area'], $issue['key'], $issue['stage']) }}#record">
                    {{ $issue['title'] }} · {{ $envs[$issue['stage']] }} · {{ $entry['reviewer'] }}
                    · {{ $entry['follow_up'] < $today ? 'Overdue' : 'Review' }} {{ $entry['follow_up'] }}
                    @if($entry['backup']) · Backup {{ $entry['backup'] }} @endif
                </a>
            @endforeach
        </details>
    @endif
    <div class="desk">
        <div class="review-menu">
            <details>
                <summary>{{ $daily ? 'Daily queues' : 'Choose a check' }} · {{ count($choices) }}</summary>
                @include('marketplace.partials.pilot-list')
            </details>
        </div>
        <div class="review-sidebar">
            @include('marketplace.partials.pilot-list')
        </div>
        <section class="sheet" id="record" aria-label="Record a review">
            <div class="spread">
                <h2>{{ $selected['title'] }}</h2>
                @if($daily)<a href="{{ $queues[$key][2] }}">Open records</a>@endif
            </div>
            @unless($daily)
                <nav class="pills" aria-label="Evidence environment">
                    @foreach($selected['records'] as $id => $record)
                        <a href="{{ $link($area, $key, $id) }}#record" @if($stage === $id) aria-current="page" @endif>
                            {{ $envs[$id] }} · {{ $record ? $labels[$record->status] : 'Open' }}
                        </a>
                    @endforeach
                </nav>
            @endunless
            <p>{{ $selected['instructions'] }}</p>
            @if($imports->isNotEmpty())
                <details open>
                    <summary>Oldest failed shop previews</summary>
                    @foreach($imports as $failure)
                        <p>Maker #{{ $failure->subject_id }} · {{ strtoupper($failure->details['source']) }}
                            · {{ $failure->details['category'] === 'connection' ? 'Connection' : 'Catalog' }} · {{ $failure->created_at->diffForHumans() }}</p>
                    @endforeach
                </details>
            @endif
            @if($active)
                @php($last = $active->payload)
                <div class="note {{ $held ? 'hold' : '' }}">
                    <strong>{{ $results[$active->status] }} · {{ $last['reviewer'] }} · {{ $last['date'] }}</strong>
                    <p>{{ $last['note'] }}</p>
                    <small>{{ $last['reference'] }}@if($last['backup']) · Backup {{ $last['backup'] }}@endif @if($held) · Review {{ $last['follow_up'] }}@endif</small>
                </div>
            @endif
            <details @if($held) open @endif>
                <summary>Safe recovery</summary>
                <p>Escalate a payment mismatch, exposed account or stock error immediately. Pause only the affected route through its authorized controls. Preserve order history and support. Match original references before retrying, then recheck with the backup operator.</p>
                <nav class="pills" aria-label="Recovery tools">
                    <a href="{{ route('marketplace.operator.launch') }}">Launch controls</a>
                    <a href="{{ route('marketplace.operator.sellers') }}">Seller readiness</a>
                    <a href="{{ route('marketplace.operator.support') }}">Support</a>
                </nav>
            </details>
            <form method="post" action="{{ route('marketplace.operator.pilot-checks.record', [$area, $key, $stage]) }}" autocomplete="off">
                @csrf
                <input type="hidden" name="previous" value="{{ $active?->id ?? 0 }}">
                <input type="hidden" name="day" value="{{ $today }}">
                @if($daily)<input type="hidden" name="count" value="{{ $queues[$key][0] }}"><input type="hidden" name="performed" value="{{ $today }}">@endif
                <label>Result
                    <select name="result" required>
                        <option value="">Select result</option>
                        @foreach($results as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                    </select>
                </label>
                @unless($daily)
                    <label>Evidence date<input type="date" name="performed" required value="{{ $today }}" max="{{ $today }}"></label>
                @endunless
                <label>Redacted record ID<input name="reference" required maxlength="66" placeholder="QA-184"></label>
                <label>Backup operator<input name="backup" maxlength="60" placeholder="Staff name" value="{{ $last['backup'] ?? '' }}"></label>
                <label class="due">Review hold by<input name="follow_up" type="date" min="{{ $today }}" value="{{ $today }}"></label>
                <label class="wide">Result, blocker or next action<textarea name="note" rows="2" required minlength="5" maxlength="220" placeholder="Leave out buyer details, account numbers and links."></textarea></label>
                <label class="wide tick"><input type="checkbox" name="verified" value="1">I reviewed the {{ strtolower($envs[$stage]) }} evidence for this check.</label>
                @if($held)
                    <label class="wide tick"><input type="checkbox" name="resolved" value="1">I verified recovery and repeated the failed check.</label>
                @endif
                <div class="wide spread">
                    <strong>{{ auth()->user()->name ?: 'Operator '.auth()->id() }}</strong>
                    <button type="submit">Record review</button>
                </div>
                <p class="wide">This records a staff assessment only. It cannot verify a provider, move money, change checkout or apply a rollback.</p>
            </form>
            @if($history->isNotEmpty())
                <details @if($history->currentPage() > 1) open @endif>
                    <summary>Review history · {{ $envs[$stage] }}</summary>
                    <div class="log">
                        @foreach($history as $item)
                            @php($log = $item->payload)
                            <article>
                                <strong>{{ $results[$item->status] }} · {{ $log['reviewer'] }} · {{ $log['date'] }}</strong>
                                <p>{{ $log['note'] }}</p>
                                <small>Evidence {{ $log['performed'] }} · {{ $log['reference'] }}@if($log['resolved']) · Recovery confirmed @endif</small>
                            </article>
                        @endforeach
                        <div class="spread">
                            @if($history->previousPageUrl())<a href="{{ $history->previousPageUrl() }}#record">Newer</a>@endif
                            @if($history->nextPageUrl())<a href="{{ $history->nextPageUrl() }}#record">Older</a>@endif
                        </div>
                    </div>
                </details>
            @endif
        </section>
    </div>
</div>
@endsection
