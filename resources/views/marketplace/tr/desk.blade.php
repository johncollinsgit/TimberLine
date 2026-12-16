@extends('marketplace.tr.layout')
@section('title','Organizer desk')
@section('body')
@if(app(\App\Services\Marketplace\TravelersRestManagers::class)->allowed($member))
    <div class="desklinks">
        <a class="primary" href="{{ route('marketplace.public.tr.roster') }}">Manage makers</a>
        <a class="outline" href="{{ route('marketplace.public.tr.design') }}">Customize TR page</a>
    </div>
@endif
@if(!$market)
<p>Manage vendors, booth fees and setup for dates you organize. Markets &amp; Makers reviews organizer requests before granting access.</p>
@forelse($dates as $date)
<section><h3>{{ $date->name }}</h3><p>{{ $date->dateLabel() }}</p>
<a class="primary" href="{{ route('marketplace.public.organizer.setup',['claim_market'=>$date->id]) }}">Claim this market date</a></section>
@empty
<a href="{{ route('marketplace.public.organizer.setup') }}">Request organizer access</a>
@endforelse
@else
<form method="get"><label>Market date<select name="date">@foreach($owned as $date)<option value="{{ $date->id }}" @selected($market->is($date))>{{ $date->name }} · {{ $date->dateLabel() }}</option>@endforeach</select></label>
<button class="outline">Open date</button> <a class="outline" href="{{ route('marketplace.public.organizer.setup') }}">Request another date</a></form>
@if($market->ends_at->isFuture())<a class="outline" href="{{ route('marketplace.public.organizer.design', $market->id) }}">Customize this date</a>@endif
<h3>{{ $market->name }}</h3><p>{{ $market->dateLabel() }} · {{ $market->address }}</p>
<p>{{ $vendors->where('status','confirmed')->count() }} confirmed · {{ $vendors->where('status','invited')->count() }} invited · {{ $vendors->where('status','waitlist')->count() }} waitlisted</p>
<div class="desklinks">
@include('marketplace.partials.organizer-inbox-link')
@foreach(['organizer.vendors'=>'Vendor forms & reminders','organizer.payments'=>'Booth payments & invoices','applications.manage'=>'Applications & waitlist','organizer.layout'=>'Booths & check-in','organizer.messages'=>'Setup notes & messages','organizer.closeout'=>'Market closeout'] as $key=>$label)
<a class="outline" href="{{ route('marketplace.public.'.$key,$market->id) }}">{{ $label }}</a>
@endforeach</div>
@if(!$canInvoice)<p>Online invoices require an enabled and connected Square account. Check booth payments for setup.</p>@endif
@if($market->ends_at->isFuture())
<details><summary>Add a vendor</summary>
<form method="post" action="{{ route('marketplace.public.organizer.vendors.invite',$market->id) }}">@csrf
<input type="hidden" name="revision" value="{{ $settings['revision'] }}">
<label>Business name<input name="name" required maxlength="180"></label><label>Contact email<input name="contact_email" type="email" required></label>
<label>Booth<input name="booth" maxlength="100"></label><label>Booth fee in dollars<input name="fee" type="number" min="0" step="0.01"></label>
<label>Due date<input name="due_on" type="date"></label>
<button class="primary">Add without sending an invitation</button></form></details>
@endif
<h3>Vendor checklist</h3>
@forelse($vendors as $vendor)
<section><strong>{{ $vendor->name }}</strong><p>{{ $vendor->booth ?? 'Unassigned' }} · {{ ucfirst($vendor->status) }} · ${{ number_format($vendor->paid_cents/100,2) }} paid of ${{ number_format($vendor->fee_cents/100,2) }}</p>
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
