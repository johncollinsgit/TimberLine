@push('head')
<style>
.order-detail .order-feedback {display:flex;align-items:center;flex-wrap:wrap;gap:6px 10px;padding:12px;overflow-wrap:anywhere}
.order-feedback .question-label {flex:1 1 10em;min-width:0}
.order-feedback .question-label strong {font:600 .83rem/1.35 var(--sans);color:var(--leaf)}
.order-feedback .question-label small {font:400 .81rem/1.35 var(--sans);color:#536353;white-space:nowrap}
.order-feedback .question-label h3 {margin:3px 0 0;font:600 clamp(.9rem,4vw,1.05rem)/1.35 var(--sans);text-wrap:balance}
.order-feedback .answer-row {display:flex;align-items:center;gap:6px}
.order-feedback form.answer-row .button {display:flex;justify-content:center;min-width:0;width:clamp(52px,15vw,76px);min-height:44px;gap:3px;border-radius:10px;font:600 .92rem/1 var(--sans);padding:6px 3px}
.order-feedback .remove-answer {flex-basis:100%;text-align:right}
.order-feedback .text-button {text-decoration:underline;min-height:44px}
@media (max-width:360px) {
    .order-detail .order-feedback {padding:10px;column-gap:6px}
    .order-feedback .question-label {flex-basis:9rem}
}
.order-detail details>summary {display:flex;align-items:center;gap:10px;min-height:44px;list-style:none}
.order-detail details>summary::-webkit-details-marker {display:none}
.order-detail details>summary::before {content:'+';font-size:22px}
.order-detail details[open]>summary::before {content:'−'}
.order-detail details {padding-block:8px}
.order-problem .stack {margin-top:12px;gap:12px}
</style>
@endpush
@foreach($feedback as $makerId => $entry)
    <section class="panel order-feedback" id="feedback-{{ $makerId }}" aria-labelledby="maker-{{ $makerId }} question-{{ $makerId }}">
        <div class="question-label">
            <strong id="maker-{{ $makerId }}">{{ $entry['maker'] }}</strong>
            <small>· Private<span class="sr-only"> to you and {{ ($basketPreview ?? false) ? 'Maker & Basket' : 'Markets & Makers' }}</span></small>
            <h3 id="question-{{ $makerId }}">{{ $entry['canAnswer'] ? 'Would you buy again?' : 'Your previous answer' }}</h3>
        </div>
        <div class="answer-row">
            @if($entry['canAnswer'])
                <form action="{{ route('marketplace.public.order.feedback', [$order->id, $makerId]) }}" method="post" class="answer-row">
                    @csrf
                    @foreach(['yes' => 'Yes', 'no' => 'No'] as $value => $label)
                        @php($chosen = $entry['answer'] === $value)
                        <button class="button compact {{ $chosen ? '' : 'secondary' }}" name="answer" value="{{ $value }}" aria-pressed="{{ $chosen ? 'true' : 'false' }}">@if($chosen)<span aria-hidden="true">✓</span>@endif{{ $label }}</button>
                    @endforeach
                </form>
            @else
                <span>{{ ucfirst($entry['answer']) }}</span>
            @endif
        </div>
        @if($entry['answer'])
            <form class="remove-answer" action="{{ route('marketplace.public.order.feedback', [$order->id, $makerId]) }}" method="post">
                @csrf
                @method('DELETE')
                <button class="text-button">Remove answer</button>
            </form>
        @endif
        @if(session('feedback_updated') === $makerId)
            <strong role="status">{{ $entry['answer'] ? 'Answer saved' : 'Answer removed' }}</strong>
        @endif
    </section>
@endforeach
@if(session('feedback_updated') && ! $feedback->has(session('feedback_updated')))
    <p id="feedback-{{ session('feedback_updated') }}" role="status">Answer removed</p>
@endif

<details class="order-problem" @if((int) old('order_id') === $order->id) open @endif>
    <summary>{{ ($compactReceipt ?? false) ? 'Report a problem' : 'Report a problem privately' }}</summary>
    <form class="stack" method="post" action="{{ route('marketplace.public.help.send') }}">
        @csrf
        <input type="hidden" name="request_id" value="{{ (string) Str::uuid() }}">
        <input type="hidden" name="order_id" value="{{ $order->id }}">
        <input type="hidden" name="topic" value="Orders">
        @if($compactReceipt ?? false)<small>Private to the support team</small>@endif
        <label>What happened with order {{ $order->number }}?
            <textarea name="message" required minlength="5" maxlength="3000">{{ (int) old('order_id') === $order->id ? old('message') : '' }}</textarea>
        </label>
        <button class="button compact">Send to {{ ($basketPreview ?? false) ? 'Maker & Basket' : 'Markets & Makers' }} support</button>
    </form>
</details>
