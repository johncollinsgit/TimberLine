@extends('marketplace.layout')
@section('title', 'Customer returns')
@section('content')
<div class="page-shell narrow stack">
    <a class="button secondary" style="align-self:start;justify-self:start;min-height:44px" href="{{ route('marketplace.public.maker.dashboard', $maker->id) }}?tab=orders">{{ $maker->name }} orders</a>
    <h1>Customer returns</h1>
    @forelse($cases as $case)
        <section class="panel stack">
            <h2>{{ $case->line->title }}</h2>
            <p>Order {{ $case->line->order->number }} · {{ $case->quantity }} {{ Str::plural('item', $case->quantity) }} · {{ $case->label() }}</p>
            <p class="preserve-lines">{{ $case->buyer_message }}</p>
            @if($case->maker_message)<p class="preserve-lines"><strong>Your reply</strong><br>{{ $case->maker_message }}</p>@endif
            @if($case->status === 'requested')
                <form class="stack" method="post" action="{{ route('marketplace.public.returns.review', [$maker->id, $case->id]) }}">
                    @csrf
                    <label>Your reply<textarea name="message" maxlength="1600" required></textarea></label>
                    <p class="fine-print">Give the buyer return instructions or explain why the item is ineligible under your policy.</p>
                    <div class="inline-actions">
                        <button class="button" name="status" value="approved">Approve return</button>
                        <button class="button secondary" name="status" value="declined">Decline return</button>
                    </div>
                </form>
            @elseif($case->status === 'approved')
                <form class="stack" method="post" action="{{ route('marketplace.public.returns.review', [$maker->id, $case->id]) }}">
                    @csrf
                    <p>When you have all {{ $case->quantity }} returned {{ Str::plural('item', $case->quantity) }}, notify the marketplace payments team.</p>
                    <button class="button" name="status" value="received">Confirm items received</button>
                </form>
            @endif
        </section>
    @empty
        <p>Customer requests will appear here when someone opens a return from their order.</p>
    @endforelse
    {{ $cases->links() }}
</div>
@endsection
