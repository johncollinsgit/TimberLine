@extends('marketplace.layout')
@section('title', 'Booth map · '.$market->name)
@include('marketplace.partials.organizer-style')
@push('head')
<style>
.event-desk .map-viewport{max-height:min(44vh,29rem);overflow:auto;overscroll-behavior:contain;border:1px solid #c7d7c8;border-radius:1rem;background:#edf2ec}
.event-desk #map-stage{--pitch:74px;position:relative;min-width:100%;min-height:160px;background:radial-gradient(#bdcbbb 1px,transparent 1.5px) 0 0/var(--pitch) var(--pitch)}
.event-desk .map-cell{position:absolute;display:grid;place-content:center;gap:1px;width:calc(var(--pitch) - 6px);height:calc(var(--pitch) - 6px);left:calc(var(--x)*var(--pitch) + 3px);top:calc(var(--y)*var(--pitch) + 3px);padding:4px;border:1px solid #a7beb0;border-radius:.6rem;background:white;color:#164232;font-family:inherit;font-size:1rem;font-weight:700;cursor:pointer}
.event-desk .map-cell>*{display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;pointer-events:none;max-width:calc(var(--pitch) - 16px)}
.event-desk .map-cell small{font-size:.7rem;font-weight:500}
.event-desk .map-cell[data-state=reserved]{color:#fff;background:#285542}
.event-desk .map-cell[data-state=arrived]{color:#183928;background:#c6e7b8}
.event-desk .map-cell[data-state=held]{color:#61390f;background:#ffe7b3}
.event-desk .map-cell[data-state=landmark]{color:#24516b;background:#d1e5eb;border:1px dashed #54798c}
.event-desk .map-cell[aria-pressed=true],.event-desk .map-cell:focus-visible{outline:3px solid #b75d1c;z-index:1}
.event-desk #map-stage.editing .map-cell{cursor:grab;touch-action:none;user-select:none;-webkit-user-select:none}
.event-desk #map-stage .map-cell.dragging{z-index:2;opacity:.9;cursor:grabbing;box-shadow:0 4px 15px #143c2850}
.event-desk .desk-box#map-tools{margin-block:.65rem;border:1px solid #c4d3c5;border-radius:.7rem;background:white;padding-inline:.8rem}
.event-desk .map-fields{display:flex;gap:.5rem;align-items:end;flex-wrap:wrap;margin-block:.55rem}
.event-desk .map-fields label{min-width:0;flex:1 1 6rem;font-size:.88rem}
.event-desk .map-fields :is(input,select){min-width:0;width:100%;font-size:1rem;min-height:42px;padding:.48rem;border-radius:.45rem}
.event-desk .map-fields .wide{flex-basis:12rem}
.event-desk #map-notice{font-size:.95rem;font-weight:600}
.event-desk #map-notice[role=alert]{color:#93391f}
.event-desk .arrival{padding-block:.65rem;border-top:1px solid #c7d7c8}
.event-desk .arrival:target{background:#edf2ec}
.event-desk .arrival .desk-line>div{flex:1;min-width:7rem}
.event-desk .arrival small{display:block;color:#425948;font-size:.85rem}
.event-desk .arrival summary{padding-block:.35rem;font-size:.92rem}
.event-desk .arrival form{margin-block:0}
.event-desk .arrival .map-fields{max-width:26rem;padding-bottom:.4rem}
.event-desk .arrival .present{color:#216343}
.event-desk .map-actions{display:flex;align-items:center;gap:.45rem;flex-wrap:wrap;margin-block:.6rem}
.event-desk .map-actions .button{flex:1 0 auto}
.event-desk .button.compact:disabled{opacity:.55}
@media(max-width:500px){.event-desk #map-stage{--pitch:64px}.event-desk .button.compact{padding-inline:.7rem}}
</style>
@endpush
@section('content')
@php
    $base = route('marketplace.public.organizer.layout', $market->id);
    $confirmed = $roster->where('confirmed', true);
    $mapCount = count($available);
    $places = $roster->filter(fn ($r) => filled($r['booth']))->map(fn ($r) => \Illuminate\Support\Arr::only($r, ['name','booth','confirmed','arrived']));
@endphp
<div class="page-shell event-desk">
    <nav class="desk-tabs" aria-label="Manage this date">
        <a href="{{ route('marketplace.public.organizer.dashboard', ['date' => $market->id, 'when' => $market->ends_at->isPast() ? 'past' : null]) }}">Market dashboard</a>
        <a href="{{ route('marketplace.public.organizer.vendors', $market->id) }}">Vendor desk</a>
        <a href="#check-in">Check-in</a>
    </nav>
    <div class="desk-line"><h1>Booth map</h1><span class="badge">{{ $mapCount }} open</span></div>
    <p><strong>{{ $market->name }}</strong> · {{ $market->dateLabel() }}</p>
    <noscript>Enable JavaScript to edit the map. You can still assign booths and record attendance below.</noscript>
    @if($editable)
        <details class="desk-box" id="map-tools" hidden>
            <summary>Edit layout</summary>
            <details id="map-wizard">
                <summary>Start a new grid</summary>
                <form class="map-fields" id="make-grid">
                    <label>Rows<input type="number" name="rows" min="1" max="26" value="{{ $call->details['rows'] ?? 4 }}" required></label>
                    <label>Across<input type="number" name="columns" min="1" max="30" value="{{ $call->details['columns'] ?? 6 }}" required></label>
                    <label>Labels<select name="style"><option value="letters">A1, A2</option><option value="numbers">1, 2</option></select></label>
                    <button class="button compact secondary">Preview</button>
                </form>
                @if($templates->isNotEmpty())
                    <form class="map-fields" method="get" action="{{ $base }}">
                        <label class="wide">Reuse another map<select name="copy" required>
                            @foreach($templates as $date)
                                <option value="{{ $date->id }}" @selected(request()->integer('copy') === $date->id)>{{ $date->name }} · {{ $date->starts_at->timezone($date->timezone)->format('M j, Y') }}</option>
                            @endforeach
                        </select></label>
                        <button class="button compact secondary">Preview copy</button>
                    </form>
                    <p>Only the layout carries over. Vendors stay with their date.</p>
                @endif
            </details>
            <div class="map-actions">
                <button class="button compact secondary" type="button" id="add-booth">Add booth</button>
                <button class="button compact secondary" type="button" id="add-landmark">Add landmark</button>
                <button class="button compact secondary" type="button" id="map-undo" disabled>Undo</button>
            </div>
            <p>Drag to move or swap. Select a space to rename, move by coordinates or delete.</p>
        </details>
    @endif
    <div class="map-viewport" role="region" aria-label="Booth layout" tabindex="0" hidden>
        <div id="map-stage"></div>
    </div>
    <p id="map-notice" role="status"></p>
    <a class="text-link" href="#check-in" id="map-person" hidden></a>
    @if($editable)
        <form id="map-place" class="map-fields" hidden>
            <label class="wide">Choose a confirmed vendor
                <select name="vendor" required>
                    @foreach($confirmed as $key => $row)
                        <option value="{{ $key }}">{{ $row['name'] }}{{ filled($row['booth']) ? ' · '.$row['booth'] : '' }}</option>
                    @endforeach
                </select>
            </label>
            <button class="button compact secondary">Review assignment</button>
        </form>
        <form id="map-cell-editor" class="map-fields" hidden>
            <label class="wide">Name<input name="label" maxlength="100" required></label>
            <label>Column<input name="x" type="number" min="1" max="60" required></label>
            <label>Row<input name="y" type="number" min="1" max="100" required></label>
            <button class="button compact secondary">Apply</button>
            <button class="button compact secondary" type="button" id="map-delete">Delete</button>
        </form>
        <div class="map-actions" id="map-save" hidden>
            <a href="{{ $base }}" class="button compact secondary" id="map-discard">Discard</a>
            <button class="button compact" type="button" id="save-layout">Save layout</button>
        </div>
    @endif
    <section id="check-in">
        <div class="desk-line"><h2>Check-in</h2><strong>{{ $confirmed->whereNotNull('arrived')->count() }} of {{ $confirmed->count() }} here</strong></div>
        @if($roster->isNotEmpty())
            <div class="map-fields" id="map-search" hidden>
                <label class="wide">Vendor or booth<input type="search" id="vendor-search" placeholder="Search this date"></label>
                <label>Show<select id="vendor-filter"><option value="">Everyone</option><option value="waiting">Expected</option><option value="present">Here</option><option value="unassigned">To place</option><option value="held">Invitations</option></select></label>
            </div>
            <p id="map-empty" hidden>No vendors match these filters.</p>
            <datalist id="open-booths">
                @foreach($available as $booth)<option value="{{ $booth }}"></option>@endforeach
            </datalist>
            @foreach($roster as $key => $row)
                <article id="vendor-{{ $key }}" class="arrival" data-search="{{ $row['name'] }} {{ $row['booth'] }}"
                    data-state="{{ ! $row['confirmed'] ? 'held' : ($row['arrived'] ? 'present' : 'waiting') }}" data-unassigned="{{ $row['confirmed'] && blank($row['booth']) ? '1' : '0' }}">
                    <div class="desk-line">
                        <div><strong>{{ $row['name'] }}</strong>
                            <small>{{ filled($row['booth']) ? 'Booth '.$row['booth'] : 'Unassigned' }}{{ str_starts_with($key, 'v') ? ' · Private guest' : '' }}</small>
                            @if($row['arrived'])
                                <small class="present">Here since {{ \Illuminate\Support\Carbon::parse($row['arrived'])->timezone($market->timezone)->format('g:i a') }}</small>
                            @endif
                            @if($row['balance'] || $row['forms'])
                                <small>@if($row['balance']){{ '$'.number_format($row['balance']/100,2) }} due @endif @if($row['forms']){{ $row['forms'] }} missing forms @endif</small>
                            @endif
                        </div>
                        @if(! $row['confirmed'])
                            <span class="badge">Unconfirmed</span>
                        @elseif($editable && $market->status === 'published')
                            <form method="post" action="{{ route('marketplace.public.organizer.layout.check-in', $market->id) }}">@csrf
                                <input type="hidden" name="key" value="{{ $key }}">
                                <input type="hidden" name="version" value="{{ $row['version'] }}">
                                <input type="hidden" name="admission" value="{{ $row['admission'] }}">
                                <button class="button compact {{ $row['arrived'] ? 'secondary' : '' }}" name="present" value="{{ $row['arrived'] ? '0' : '1' }}" aria-label="{{ $row['arrived'] ? 'Undo check-in for' : 'Check in' }} {{ $row['name'] }}">{{ $row['arrived'] ? 'Undo check-in' : 'Check in' }}</button>
                            </form>
                        @endif
                    </div>
                    @if($editable && $row['confirmed'])
                        <details>
                            <summary>{{ filled($row['booth']) ? 'Change booth' : 'Assign booth' }}</summary>
                            <form class="map-fields" method="post" action="{{ route('marketplace.public.organizer.layout.assign', $market->id) }}">@csrf
                                <input type="hidden" name="revision" value="{{ $call->revision }}">
                                <input type="hidden" name="key" value="{{ $key }}">
                                <input type="hidden" name="previous" value="{{ $row['booth'] }}">
                                <input type="hidden" name="vendor_revision" value="{{ $row['vendor_revision'] }}">
                                <label>Booth<input list="open-booths" name="booth" maxlength="100" value="{{ $row['booth'] }}" placeholder="Leave blank to clear"></label>
                                <button class="button compact secondary">Save booth</button>
                            </form>
                        </details>
                    @endif
                </article>
            @endforeach
        @else
            <p>Add a vendor to start assigning spaces. Only confirmed vendors can check in.</p>
        @endif
        <a class="text-link" href="{{ route('marketplace.public.organizer.vendors', $market->id) }}">Manage vendor offers</a>
    </section>
</div>
@endsection
@include('marketplace.partials.organizer-layout-script')
