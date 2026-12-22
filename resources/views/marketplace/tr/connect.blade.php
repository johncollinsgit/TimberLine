@extends('marketplace.tr.layout')
@section('title', $business?->name ?? 'Travelers Rest Farmers Market')
@push('head')
<link rel="stylesheet" href="/images/marketplace/tr/connect.css?v=2">
@endpush
@section('body')
<div class="tr-connections">
    @if($joined)
        <div class="tr-choice">
            <h3>{{ $business ? 'This maker is here' : 'The organizer is here' }}</h3>
            <a class="primary" href="{{ $business ? route('marketplace.public.maker',$business->slug) : route('marketplace.public.tr') }}">{{ $business ? 'Visit shop' : 'Visit market' }}</a>
        </div>
    @else
        <section class="tr-choice">
            @if($business?->avatarUrl())<img src="{{ $business->avatarUrl() }}" alt="" referrerpolicy="no-referrer" width="52" height="52">@endif
            <h3>{{ $watching ? 'Notification on' : 'Be the first to know' }}</h3>
            <p>Get one notification in {{ \App\Services\Marketplace\MarketplaceBrand::name() }} when {{ $business ? 'this maker goes live' : 'the market has a verified organizer' }}.</p>
            <form method="post">@csrf
                @if($member)
                    <button class="{{ $watching?'outline':'primary' }}" name="action" value="{{ $watching?'stop':'notify' }}">{{ $watching?'Turn off notification':'Notify me' }}</button>
                @else
                    <button class="primary" name="action" value="join">Sign up for notifications</button>
                    <button class="outline" name="action" value="login">Sign in</button>
                @endif
            </form>
        </section>
        @if(!$business || $business->status === 'unclaimed')
            @php
                $event = $business ? null : app(\App\Services\Marketplace\TravelersRest::class)->dates()->where('ends_at','>',now())->orderBy('starts_at')->first();
                $url = $business ? route('marketplace.public.tr.claim',$business->id)
                    : route('marketplace.public.organizer.setup',array_filter(['claim_market'=>$event?->id]));
            @endphp
            <section class="tr-choice" id="invite">
                <img class="invite-banner" src="/images/marketplace/welcome/blue-ridge-email.jpg" width="861" height="257" alt="">
                <h3>{{ $business ? 'Invite this maker' : 'Invite an organizer' }}</h3>
                @if(!$business)
                    <p>Know the market team? Share a link to request verified access.</p>
                @elseif($invitable)
                    <form method="post">@csrf
                        <label><input type="checkbox" name="confirm" value="1" required> Send one {{ \App\Services\Marketplace\MarketplaceBrand::name() }} invitation to the business email on file.</label>
                        <button class="primary" name="action" value="invite">Send invitation</button>
                    </form>
                @elseif(!$member)
                    <p>Sign in for email invitations where a business contact is available, or share the link below.</p>
                @else
                    <p>Email invitation unavailable. Share this link with the maker.</p>
                @endif
                <div class="tr-claim-link">
                    <input aria-label="Claim link" value="{{ $url }}" readonly>
                    <button class="outline" type="button" data-copy hidden>Copy link</button>
                    <button class="outline" type="button" data-share hidden>Share</button>
                </div>
                <p role="status" data-copy-status></p>
                <a class="textlink" href="{{ $url }}">{{ $business ? 'Is this your business? Claim this profile' : 'Claim this market' }}</a>
            </section>
            <script>
            (() => {
                const field = document.querySelector('.tr-claim-link input');
                const copy = document.querySelector('[data-copy]');
                const share = document.querySelector('[data-share]');
                const status = document.querySelector('[data-copy-status]');
                copy.hidden = !navigator.clipboard?.writeText;
                copy.onclick = async () => {
                    try { await navigator.clipboard.writeText(field.value); status.textContent = 'Link copied.' }
                    catch { field.select(); status.textContent = 'Copy the selected link.' }
                };
                share.hidden = !navigator.share;
                share.onclick = async () => {
                    try { await navigator.share({title:'Join ' + @js(\App\Services\Marketplace\MarketplaceBrand::name()),url:field.value}) }
                    catch (e) { if (e.name !== 'AbortError') status.textContent = 'Copy the link to share it.' }
                };
            })();
            </script>
        @endif
    @endif
    <a class="textlink" href="{{ route('marketplace.public.tr') }}#directory">Back to makers</a>
</div>
@endsection
