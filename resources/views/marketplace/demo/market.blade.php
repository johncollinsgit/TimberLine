@extends('marketplace.demo.frame')
@section('title', 'Fern Hollow Market · Organizer demo')
@section('visitor-label', 'Visit the market')
@section('workspace-label', 'Organizer workspace')
@push('head')
<style>
.fh-plan { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:clamp(4px,1vw,12px); border-radius:14px; background:#e8eee3; padding:clamp(8px,2vw,20px); margin:18px 0 6px; }
.fh-plan .fh-path { grid-column:1/-1; text-align:center; font-size:.85rem; padding:10px 0; color:#41543b; }
.trade-sample .fh-plan button { display:grid; justify-items:center; align-content:center; gap:5px; background:white; border:1px solid #d1decd; min-height:88px; box-shadow:0 2px 0 #19302215; color:var(--fern); }
.trade-sample .fh-plan button:before { content:""; width:min(65%,70px); height:12px; background:repeating-linear-gradient(90deg,#437159 0 15%,#f7ecd2 15% 30%); clip-path:polygon(13% 0,87% 0,100% 100%,0 100%); }
.trade-sample .fh-plan button span { font-weight:450; font-size:.82rem; max-width:100%; overflow-wrap:anywhere; }
.trade-sample .fh-plan button[data-open] { border:1px dashed #6f876a; background:transparent; box-shadow:none; }
.trade-sample .fh-plan button[data-open]:before { visibility:hidden; }
.trade-sample .fh-plan button[aria-pressed=true] { color:white; background:var(--fern); }
.trade-sample .fh-plan button[aria-pressed=true]:before { background:repeating-linear-gradient(90deg,#efb974 0 15%,#fff9e7 15% 30%); }
@media(max-width:500px){.trade-sample .fh-plan button span { font-size:.71rem; }.fh-plan .fh-path { font-size:.76rem; }}
</style>
@endpush
@section('visitor')
<header class="mm-profile-header">
    <div class="try-hero">
        <div class="mm-profile-cover"><img src="/images/marketplace/welcome/market.webp" width="1280" height="360" alt="An illustration of canvas tents at a market"></div>
        @include('marketplace.demo.logo', ['kind' => 'market'])
        <div class="mm-profile-name">
            <h1>Fern Hollow Market</h1>
            <p class="mm-profile-location">Blue Ridge, Georgia</p>
        </div>
    </div>
    <div class="try-details">
        <div>
            <strong>Saturday, {{ $date->format('M j, Y') }} · 9 am – 1 pm ET</strong>
            <p>Follow the sycamore path to the music lawn. Pick up your soap at the green tent.</p>
        </div>
        <div class="try-actions">
            <button class="try-alt" data-save-event aria-pressed="false">Save market</button>
            <button class="try-btn" data-apply>Try applying</button>
        </div>
    </div>
    <nav class="mm-profile-nav" aria-label="Event sections">
        <a href="#booths-visitor">Booths</a><a href="#fh-makers">Makers</a><a href="#fh-visit">Schedule</a>
    </nav>
</header>
@include('marketplace.demo.booths', ['side' => 'visitor'])
<div class="try-cols">
    <section class="mm-profile-panel" id="fh-makers">
        <h2>Meet the makers</h2>
        <div data-directory>
            @foreach($vendors as $vendor)
                <div class="try-row try-divider"><strong>{{ $vendor['name'] }}</strong><span>{{ $vendor['booth'] }}</span></div>
            @endforeach
        </div>
    </section>
    <section class="mm-profile-panel" id="fh-visit">
        <h2>Saturday at the hollow</h2>
        <div class="try-divider"><strong>9 am · Market opens</strong><p>Fresh rolls and honey at the entrance.</p></div>
        <div class="try-divider"><strong>10 am · Weave a basket</strong><p>Watch the first willow ribs take shape at booth B10.</p></div>
        <div class="try-divider"><strong>Noon · Music on the lawn</strong><p>Old-time tunes until the tents come down at 1 pm.</p></div>
        <div class="try-divider"><strong>Exhibitors</strong><p data-how></p></div>
    </section>
</div>
@endsection
@section('workspace')
<header class="try-desk">
    <h1>Fern Hollow Market</h1>
    <p>Organizer workspace · {{ $date->format('D, M j, Y') }} · Eight booths at $55 each</p>
    <div class="try-stats">
        <div><strong data-count-confirmed></strong>Confirmed makers</div>
        <div><strong data-count-paid></strong>Sample fees recorded</div>
        <div><strong data-count-due></strong>Still due</div>
    </div>
</header>
<section class="mm-profile-panel">
    <div class="try-row">
        <div><h2>Vendor signup</h2><small>Change this event without changing your other markets.</small></div>
        <label>How makers apply
            <select data-intake>
                @foreach($modes as $key => $label)<option value="{{ $key }}" @selected($key === 'hosted')>{{ $label }}</option>@endforeach
            </select>
        </label>
    </div>
    <p data-mode-copy class="try-note"></p>
    <button class="try-link" data-go="visitor">Preview the event page →</button>
</section>
<div class="try-cols">
    <section class="mm-profile-panel">
        <div class="try-stack">
            <h2>Applications</h2>
            <label>Review a maker<select data-review></select></label>
            <div class="try-line try-story"><img class="try-thumb" data-photo alt="Illustrative craft photo" width="88" height="88">
                <div class="try-spread"><strong data-app-name></strong><small data-app-goods></small><small>Single 10 × 10 ft booth · $55</small></div>
            </div>
            <p data-proposal></p>
            <div class="try-row"><span class="try-badge" data-decision aria-live="polite"></span><small>Sample submission</small></div>
            <div class="try-line" data-review-actions>
                <button class="try-btn" data-vote="Accepted">Accept</button>
                <button class="try-alt" data-vote="Waitlisted">Waitlist</button>
                <button class="try-alt" data-vote="Declined">Decline</button>
            </div>
            <div data-confirm-step class="try-stack" hidden>
                <p>Accepted makers still need to confirm their attendance.</p>
                <button class="try-alt" data-confirm-vendor>Simulate maker confirmation</button>
            </div>
            <div data-assign-step class="try-stack" hidden>
                <label>Choose an open booth<select data-available></select></label>
                <button class="try-btn" data-assign>Assign booth</button>
            </div>
        </div>
    </section>
    <section class="mm-profile-panel">
        <div class="try-stack">
            <h2>Fees &amp; paperwork</h2>
            <label>Confirmed maker<select data-ledger></select></label>
            <div class="try-note" data-balance></div>
            <label class="try-confirm"><input type="checkbox" data-paid> Record sample $55 booth payment</label>
            <label class="try-confirm"><input type="checkbox" data-papers> Vendor agreement reviewed</label>
            <h3>Reminder preview</h3>
            <label>Message
                <select data-message>
                    <option value="todo">Missing fees and paperwork</option>
                    <option value="arrival">Market morning instructions</option>
                </select>
            </label>
            <p data-preview class="try-note" aria-live="polite"></p>
            <small>Preview only. No message is sent and no money moves.</small>
        </div>
    </section>
</div>
@include('marketplace.demo.booths', ['side' => 'owner'])
@endsection
@section('dialogs')
<dialog class="try-modal" data-application aria-labelledby="fh-apply-title">
    <button class="try-close" data-dismiss aria-label="Close application">×</button>
    <div class="try-stack">
        <h2 id="fh-apply-title">Sample application</h2>
        <strong>Juniper Bench · Jewelry</strong>
        <p>Hammered brass earrings and pendants. I make each piece by hand and bring my own display racks.</p>
        <p>One 10 × 10 ft booth · $55 if confirmed</p>
        <button class="try-btn" data-submit-sample>Send to demo reviewer</button>
        <small>Only this page changes. No personal details needed.</small>
    </div>
</dialog>
@endsection
@section('tools')
    @include('marketplace.demo.market-tools')
@endsection
@section('counterpart')
    <a class="try-link" href="{{ route('marketplace.public.demo.soap') }}">Try Rill &amp; Fern’s maker workspace →</a>
@endsection
