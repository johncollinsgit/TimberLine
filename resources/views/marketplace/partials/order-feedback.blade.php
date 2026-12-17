@push('head')
<style>
.order-feedback {display:grid;gap:14px;padding:20px;overflow-wrap:anywhere}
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
        <strong id="maker-{{ $makerId }}">{{ $entry['maker'] }}</strong>
        <h3 id="question-{{ $makerId }}">{{ $entry['canAnswer'] ? 'Would you buy from this maker again?' : 'Your previous answer' }}</h3>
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
        <small>Only you and Markets &amp; Makers can see your answer.</small>
        @if(session('feedback_updated') === $makerId)
            <strong role="status">{{ $entry['answer'] ? 'Answer saved' : 'Answer removed' }}</strong>
        @endif
    </section>
@endforeach
@if(session('feedback_updated') && ! $feedback->has(session('feedback_updated')))
    <p id="feedback-{{ session('feedback_updated') }}" role="status">Answer removed</p>
@endif

<details class="order-problem" @if((int) old('order_id') === $order->id) open @endif>
    <summary>Report a problem</summary>
    <form class="stack" method="post" action="{{ route('marketplace.public.help.send') }}">
        @csrf
        <input type="hidden" name="request_id" value="{{ (string) Str::uuid() }}">
        <input type="hidden" name="order_id" value="{{ $order->id }}">
        <input type="hidden" name="topic" value="Orders">
        <label>What happened with order {{ $order->number }}?
            <textarea name="message" required minlength="5" maxlength="3000">{{ (int) old('order_id') === $order->id ? old('message') : '' }}</textarea>
        </label>
        <button class="button compact">Send to Markets &amp; Makers support</button>
    </form>
</details>
