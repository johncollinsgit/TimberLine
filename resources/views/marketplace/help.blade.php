@extends('marketplace.layout')
@section('title', 'Help & Support')
@push('head')
<style>
.market-help{max-width:960px;margin:auto;padding:clamp(16px,4vw,48px) 14px;overflow-wrap:anywhere}
.market-help h1{font-size:clamp(30px,4vw,42px);margin:0 0 16px}
.market-help-grid{display:grid;gap:16px;align-items:start}
.market-help .panel{display:grid;gap:12px;padding:clamp(16px,3vw,24px);margin:0}
.market-help h2{font-size:23px;margin:0}
.market-help p{font-size:15px;line-height:1.45;margin:0}
.market-help label{gap:4px}
.market-help :is(textarea,select){font-size:16px;width:100%}
.market-help textarea{resize:vertical;min-height:104px}
.market-help .button{padding:12px 8px;gap:7px}
.market-help .help-phone{background:#edf3eb;border:1px solid #d8e3d5;box-shadow:none}
.help-phone .help-number{color:#153f31;font-size:23px;font-variant-numeric:tabular-nums;user-select:all}
.help-phone-actions,.help-topics{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.help-phone-actions a{flex:1 0 auto}
.help-topics{gap:0 18px;margin-top:8px}
.help-topics a{min-height:44px;display:flex;align-items:center;text-decoration:underline;text-underline-offset:4px}
@media(min-width:760px){
    .market-help-grid:has(.help-phone){grid-template-columns:1.3fr minmax(320px,1fr)}
}
</style>
@endpush
@section('content')
@php
    $phone = (string) config('marketplace.support_phone');
    $hasPhone = preg_match('/^\+[1-9]\d{7,14}$/D', $phone);
    $displayPhone = preg_replace('/^\+1(\d{3})(\d{3})(\d{4})$/D', '($1) $2-$3', $phone);
@endphp
<section class="market-help">
    <h1>Help &amp; Support</h1>
    <div class="market-help-grid">
        @if($member)
            <form class="panel" method="post" action="{{ route('marketplace.public.help.send') }}">
                @csrf
                <input type="hidden" name="request_id" value="{{ old('request_id', (string) Str::uuid()) }}">
                <h2>Contact the team</h2>
                <p>We can reply to {{ $member->email }}.</p>
                <label>Topic
                    <select name="topic">
                        @foreach(['Orders', 'Pickup', 'Shopify', 'Account', 'Other'] as $topic)
                            <option @selected(old('topic', $payoutReference ? 'Account' : null) === $topic)>{{ $topic }}</option>
                        @endforeach
                    </select>
                </label>
                <label>How can we help?
                    <textarea name="message" required minlength="5" maxlength="3000" aria-describedby="order-help">{{ old('message', $payoutReference ? "Payout setup reference: ".$payoutReference."\n\n" : '') }}</textarea>
                </label>
                <p id="order-help">{{ $payoutReference ? 'The reference helps us find the Stripe error. Keep bank and identity details in Stripe.' : 'For order questions, include the order number and maker’s name.' }}</p>
                <button class="button">Send support request</button>
            </form>
        @else
            <section class="panel">
                <h2>Contact the team</h2>
                <p>Sign in to send a private request and get a reference number.</p>
                <a class="button" href="{{ route('marketplace.public.account') }}">Sign in</a>
            </section>
        @endif
        @if($hasPhone)
            <section class="panel help-phone">
                <h2>{{ $member ? 'Text or leave a voicemail' : 'Get help without signing in' }}</h2>
                <strong class="help-number">{{ $displayPhone }}</strong>
                <div class="help-phone-actions">
                    <a class="button secondary" href="sms:{{ $phone }}">
                        <svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M5 4h14a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H9l-6 4V6a2 2 0 0 1 2-2Z"/><path d="M7 9h10M7 13h7"/></svg>
                        Text us
                    </a>
                    <a class="button secondary" href="tel:{{ $phone }}">
                        <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><circle cx="6" cy="12" r="4.5"/><circle cx="18" cy="12" r="4.5"/><path d="M6 16.5h12"/></svg>
                        Leave voicemail
                    </a>
                </div>
                <p>Include your email for a reply. We can’t reply by text yet.</p>
            </section>
        @endif
    </div>
    <nav class="help-topics" aria-label="Help topics">
        <a class="text-link" href="{{ route('marketplace.public.account.orders') }}">Your orders</a>
        <a class="text-link" href="/policies/shipping">Shipping &amp; pickup</a>
        <a class="text-link" href="/policies/return">Returns</a>
    </nav>
</section>
@endsection
