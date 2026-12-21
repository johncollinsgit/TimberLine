@push('head')
<style>
.order-detail .order-feedback {display:grid;gap:10px;padding:16px;overflow-wrap:anywhere}
.order-feedback .question-label {display:grid;gap:4px;align-content:center}
.order-feedback .question-label strong {font:600 .88rem/1.25 var(--sans);color:var(--leaf)}
.order-feedback .question-label h3 {font-size:1.25rem;line-height:1.25;text-wrap:balance}
.order-feedback small {font-size:.84rem;text-wrap:pretty}
.order-feedback form.answer-row {flex:1 1 150px;gap:8px}
.order-feedback form.answer-row .button {flex:1;border-radius:10px;font-size:.94rem;padding:8px 12px}
.order-feedback .text-button {text-decoration:underline}
@media (min-width:580px) {
    .order-detail .order-feedback {grid-template-columns:1fr minmax(155px,auto);align-items:center;column-gap:20px}
    .order-feedback small,.order-feedback [role=status] {grid-column:1/-1}
    .order-feedback>.answer-row {max-width:250px;justify-content:flex-end}
}
.order-feedback h3,.order-feedback p {margin:0}
.order-feedback .answer-row {display:flex;flex-wrap:wrap;align-items:center;gap:12px}
.order-feedback .answer-row button {min-height:44px;min-width:68px;gap:7px}
@media (max-width:360px) {
    .order-feedback .answer-row {gap:8px}
    .order-feedback .answer-row button.button {padding:10px;min-width:62px}
}
.order-feedback .answer-row .text-button {padding:6px}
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
            @if($entry['answer'])
                <form action="{{ route('marketplace.public.order.feedback', [$order->id, $makerId]) }}" method="post">
                    @csrf
                    @method('DELETE')
                    <button class="text-button">Remove answer</button>
                </form>
            @endif
        </div>
        <small>Private to you and {{ ($basketPreview ?? false) ? 'Maker & Basket' : 'Markets & Makers' }}.</small>
        @if(session('feedback_updated') === $makerId)
            <strong role="status">{{ $entry['answer'] ? 'Answer saved' : 'Answer removed' }}</strong>
        @endif
    </section>
@endforeach
@if(session('feedback_updated') && ! $feedback->has(session('feedback_updated')))
    <p id="feedback-{{ session('feedback_updated') }}" role="status">Answer removed</p>
@endif

<details class="order-problem" @if((int) old('order_id') === $order->id) open @endif>
    <summary>Report a problem privately</summary>
    <form class="stack" method="post" action="{{ route('marketplace.public.help.send') }}">
        @csrf
        <input type="hidden" name="request_id" value="{{ (string) Str::uuid() }}">
        <input type="hidden" name="order_id" value="{{ $order->id }}">
        <input type="hidden" name="topic" value="Orders">
        <label>What happened with order {{ $order->number }}?
            <textarea name="message" required minlength="5" maxlength="3000">{{ (int) old('order_id') === $order->id ? old('message') : '' }}</textarea>
        </label>
        <button class="button compact">Send to {{ ($basketPreview ?? false) ? 'Maker & Basket' : 'Markets & Makers' }} support</button>
    </form>
</details>
