@extends('marketplace.management-layout', ['consoleRole' => 'operator', 'consoleBase' => route('marketplace.operator.index'), 'consoleContext' => 'Marketplace operations'])
@section('title', 'Top Maker reviews')
@section('content')
<section class="maker-quality">
    <h1>Top Maker reviews</h1>
    @forelse($appeals as $appeal)
        @php($score = $appeal->payload['score'])
        <article class="mq-card">
            <small>{{ \App\Services\Marketplace\MakerQuality::REASONS[$appeal->payload['reason']] }} · {{ $appeal->created_at->format('M j, Y') }}</small>
            <h2>{{ $makers->get($appeal->subject_id)?->name ?? 'Former shop' }} #{{ $appeal->subject_id }}</h2>
            <p>{{ $appeal->payload['note'] }}</p>
            <strong>At submission</strong>
            <p>{{ $score['orders'] }} orders · {{ $score['shoppers'] }} shoppers · {{ $score['onTime'] }} of {{ $score['timed'] }} timed orders ready on time · {{ $score['weeks'] }} helpful weeks</p>
            @if($reviewedOrder = $appeal->payload['timing_order'] ?? null)
                <div class="mq-context">
                    <strong>{{ $reviewedOrder['number'] }}</strong><span>{{ $reviewedOrder['result'] }}</span>
                </div>
                @include('marketplace.partials.quality-timing', ['timingOrder' => $reviewedOrder])
            @endif
            <form method="post" action="{{ route('marketplace.operator.quality.answer', $appeal->id) }}">
                @csrf
                <label>Reply to the shop owner
                    <textarea name="answer" required maxlength="800" rows="3" placeholder="Explain what you checked and any corrections."></textarea>
                </label>
                <button>Reply and close review</button>
            </form>
        </article>
    @empty
        <p>No open reviews.</p>
    @endforelse
    {{ $appeals->links() }}
</section>
@endsection
