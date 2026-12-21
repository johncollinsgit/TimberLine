@extends('marketplace.tr.layout')
@section('title','Organizer desk')
@push('head')
<style>
.trdesk .content>.desklinks{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
.trdesk .content>.desklinks a{margin:0;padding:10px;line-height:1.25}
.trdesk .date-switch{display:flex;align-items:end;gap:10px;margin:16px 0 0;padding:16px 0 0}
.trdesk .date-switch label{flex:1;min-width:0;margin:0}
.trdesk .date-switch select{height:46px;padding:0 40px 0 12px;text-overflow:ellipsis;appearance:none;background:#fff url("data:image/svg+xml,%3Csvg width='20' height='20' viewBox='0 0 24 24' xmlns='http://www.w3.org/2000/svg' fill='none' stroke='%23272c57' stroke-width='1.8' stroke-linecap='round'%3E%3Crect x='3' y='5' width='18' height='16' rx='3'/%3E%3Cpath d='M3 10h18M8 3v4m8-4v4'/%3E%3C/svg%3E") no-repeat right 11px center}
.trdesk .date-switch+h3{margin:16px 0 0}
.trdesk .date-summary{margin:4px 0;line-height:1.35}
.day-actions{display:flex;align-items:center;flex-wrap:wrap;column-gap:20px}
.day-actions a{font-size:14px;min-height:44px;text-decoration:underline;text-underline-offset:3px}
.day-counts{display:grid;grid-template-columns:repeat(3,1fr);text-align:center;margin:6px 0 16px;padding:11px 0;background:var(--soft);color:var(--ink);border-radius:12px}
.day-counts div{display:flex;flex-direction:column-reverse}
.day-counts dt{font-size:14px}
.day-counts dd{font-size:22px;font-weight:700;line-height:1.2;margin:0}
.trdesk .day-tools a:last-child:nth-child(odd){grid-column:1/-1}
.trdesk .day-tools+p{font-size:14px}
.trdesk .content>details form{margin:0;padding:0;border:none}
@media(max-width:560px){
    .trdesk .content>.desklinks{gap:8px}
    .trdesk .content>.desklinks a,.trdesk .date-switch button{font-size:14px;padding:8px}
    .trdesk .date-switch{gap:8px}
    .trdesk .date-summary{font-size:14px}
    .day-actions{column-gap:14px}
    .day-counts dt{font-size:13px}
}
</style>
@endpush
@section('body')
@if(app(\App\Services\Marketplace\TravelersRestManagers::class)->allowed($member))
    <div class="desklinks">
        <a class="primary" href="{{ route('marketplace.public.tr.roster') }}">Manage makers</a>
        <a class="outline" href="{{ route('marketplace.public.tr.design') }}">Customize TR page</a>
    </div>
@endif
@if(!$market)
<p>Manage vendors, booth fees and setup for dates you organize. {{ \App\Services\Marketplace\MarketplaceBrand::name() }} reviews organizer requests before granting access.</p>
@forelse($dates as $date)
<section><h3>{{ $date->name }}</h3><p>{{ $date->dateLabel() }}</p>
<a class="primary" href="{{ route('marketplace.public.organizer.setup',['claim_market'=>$date->id]) }}">Claim this market date</a></section>
@empty
<a href="{{ route('marketplace.public.organizer.setup') }}">Request organizer access</a>
@endforelse
@else
<form class="date-switch" method="get">
    <label>Market date
        <select name="date">
            @php($days = $owned->countBy(fn ($date) => $date->starts_at->timezone($date->timezone)->toDateString()))
            @foreach($owned->reverse() as $date)
                @php($local = $date->starts_at->timezone($date->timezone))
                <option value="{{ $date->id }}" @selected($market->is($date))>{{ $local->format('D, M j, Y') }}@if($days[$local->toDateString()] > 1) · {{ $local->format('g:i a') }} · {{ $date->name }}@endif</option>
            @endforeach
        </select>
    </label>
    <button class="outline">Open date</button>
</form>
<h3>{{ $market->name }}</h3>
<p class="date-summary">{{ $market->dateLabel() }}<br>{{ $market->address }}</p>
<div class="day-actions">
    @if($market->ends_at->isFuture())<a href="{{ route('marketplace.public.organizer.design', $market->id) }}">Customize this date</a>@endif
    <a href="{{ route('marketplace.public.organizer.dashboard', ['date' => $market->id, 'when' => $market->ends_at->isPast() ? 'past' : null]) }}">Market dashboard</a>
</div>
<dl class="day-counts">
    <div><dt>Confirmed</dt><dd>{{ $counts['confirmed'] }}</dd></div>
    <div><dt>Invited</dt><dd>{{ $counts['invited'] }}</dd></div>
    <div><dt>Waitlisted</dt><dd>{{ $counts['waitlisted'] }}</dd></div>
</dl>
<div class="desklinks day-tools">
@include('marketplace.partials.organizer-inbox-link')
@foreach(['organizer.messages'=>'Team & vendor chat','applications.manage'=>'Applications & waitlist','organizer.layout'=>'Booths & check-in','organizer.vendors'=>'Forms & reminders','organizer.payments'=>'Booth payments','organizer.closeout'=>'Market closeout'] as $key=>$label)
    <a class="outline" href="{{ route('marketplace.public.'.$key,$market->id) }}">{{ $label }}</a>
@endforeach
<a class="outline" href="{{ route('marketplace.public.organizer.setup') }}">Request another date</a>
</div>
@if(!$canInvoice)<p>Set up Square in Booth payments to send online invoices.</p>@endif
@if($market->ends_at->isFuture())
<details @if($errors->hasAny(['name', 'contact_email', 'fee', 'booth', 'due_on'])) open @endif><summary>Add a vendor</summary>
<form method="post" action="{{ route('marketplace.public.organizer.vendors.invite',$market->id) }}">@csrf
<input type="hidden" name="revision" value="{{ $settings['revision'] }}">
<label>Business name<input name="name" value="{{ old('name') }}" required maxlength="180"></label><label>Contact email<input name="contact_email" value="{{ old('contact_email') }}" type="email" required></label>
<label>Booth<input name="booth" value="{{ old('booth') }}" maxlength="100"></label><label>Booth fee in dollars<input name="fee" value="{{ old('fee') }}" type="number" min="0" step="0.01"></label>
<label>Due date<input name="due_on" value="{{ old('due_on') }}" type="date"></label>
<button class="primary">Add without sending an invitation</button></form></details>
@endif
<h3>Vendor checklist</h3>
@forelse($vendors as $vendor)
<section><strong>{{ $vendor->name }}</strong><p>{{ $vendor->booth ?? 'Unassigned' }} · {{ $vendor->rosterStatus() }} · @if($vendor->fee_cents > 0)${{ number_format($vendor->paid_cents/100,2) }} paid of ${{ number_format($vendor->fee_cents/100,2) }}@else{{ $vendor->fee_cents === null ? 'Fee not set' : 'Fee waived' }}@endif</p>
@if($vendor->active() && $market->ends_at->isFuture() && $vendor->outstanding())
@if(!$vendor->maker_id && !app(\App\Services\Marketplace\VendorNotices::class)->emailEnabled())
<p>Reminders need a linked maker inbox or enabled email delivery.</p>
@else
<form method="post" action="{{ route('marketplace.public.organizer.vendors.update',[$market->id,$vendor->id]) }}">@csrf
<input type="hidden" name="revision" value="{{ $vendor->revision }}">
<input type="hidden" name="action" value="remind">
@foreach($vendor->outstanding() as $key=>$label)<label><input type="checkbox" name="items[]" value="{{ $key }}"> {{ $label }}</label>@endforeach
<label>Delivery<select name="channels[]" required><option value="">Select a channel</option>@if($vendor->maker_id)<option value="inbox">Maker inbox</option>@endif @if(app(\App\Services\Marketplace\VendorNotices::class)->emailEnabled())<option value="email">Email</option>@endif</select></label>
<button class="outline">Send selected reminders</button></form>
@endif
@endif
</section>
@empty
<p>Add a vendor or review applications to start this date’s checklist.</p>
@endforelse
@endif
@endsection
