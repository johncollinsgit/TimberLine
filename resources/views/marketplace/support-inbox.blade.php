@extends('marketplace.management-layout', ['consoleRole' => 'operator', 'consoleTab' => 'support', 'consoleBase' => route('marketplace.operator.index'), 'consoleContext' => 'Markets & Makers', 'consoleTitle' => 'Support inbox'])
@section('title', 'Support inbox')
@section('content')
<h1>Support inbox</h1>
<p>Website requests, texts and voicemails @if(config('marketplace.support_phone')) · {{ config('marketplace.support_phone') }}@endif</p>
@unless($alertsEnabled)
    <details class="panel">
        <summary>Staff texts are paused. Check unread messages here.</summary>
        <p>Confirm the sender is in the approved Twilio campaign, then enable the staff messaging service for the opted-in recipient. New requests will still appear here.</p>
    </details>
@endunless
<form class="inline-actions" method="get" action="{{ route('marketplace.operator.support') }}">
    <label>Channel<select name="kind"><option value="">All messages</option>
        <option value="web" @selected(($filters['kind'] ?? '') === 'web')>Website requests</option>
        <option value="sms" @selected(($filters['kind'] ?? '') === 'sms')>Texts</option>
        <option value="voicemail" @selected(($filters['kind'] ?? '') === 'voicemail')>Voicemail</option></select></label>
    <label class="check"><input type="checkbox" name="unread" value="1" @checked(request()->boolean('unread'))> Unread only</label>
    <button class="button compact secondary">Apply filters</button>
</form>
<div class="dashboard-list">
    @forelse($messages as $item)
        <a class="order-summary panel" href="{{ route('marketplace.operator.support.show', $item->id) }}">
            <div><strong>{{ $item->sender }}</strong><p>{{ match ($item->kind) { 'web' => 'Support request MM-'. $item->id, 'voicemail' => 'Voicemail', default => 'Text message' } }} ·
                <time datetime="{{ $item->created_at->toIso8601String() }}">{{ $item->created_at->timezone(config('marketplace.timezone'))->format('M j, Y · g:i a T') }}</time></p>
                @if($item->body !== '')<p>{{ Str::limit($item->body, 140) }}</p>@elseif($item->media)<p>Attachment</p>@endif
                @if($alert = $alerts->get($item->id))
                    @include('marketplace.partials.support-receipt')
                @endif
            </div>
            @unless($item->read_at)<span class="badge">Unread</span>@endunless
        </a>
    @empty
        <p>{{ request()->filled('kind') || request()->boolean('unread') ? 'No messages match these filters.' : 'No support messages yet.' }}</p>
    @endforelse
</div>
{{ $messages->links('marketplace.partials.pagination') }}
@endsection
