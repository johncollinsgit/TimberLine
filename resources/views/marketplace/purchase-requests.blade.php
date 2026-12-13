@extends('marketplace.management-layout', ['consoleRole'=>'maker', 'consoleContext'=>$maker->name, 'consoleBase'=>'/maker/'.$maker->id, 'consoleTab'=>'orders'])
@section('title', 'Receipt requests · '.$maker->name)
@section('content')
<div class="page-shell">
    <a href="/maker/{{ $maker->id }}?tab=orders" class="text-link">Back to orders</a>
    <h1>Receipt requests</h1>
    <p>Customers can ask you to remember a past purchase for them. Match the receipt to a paid sale in your own records. Use the customer’s email only to check the order.</p>
    <p>Confirming adds a private note to their account. It creates no order, fee, reward or mailing-list signup.</p>
    @forelse($requests as $note)
        @php
            $email = $customers->get($note->subject_id);
            $allowed = $email && hash_equals($note->payload['email_hash'], hash('sha256',$email));
        @endphp
        <article class="panel">
            <h2>{{ $note->payload['product'] }}</h2>
            @if($allowed)
                <p>{{ $sources[$note->payload['source']] }} · {{ $note->payload['purchased'] }} · Receipt {{ $note->payload['reference'] }}</p>
                <p>{{ $email }}</p>
                <form action="{{ route('marketplace.public.purchases.review', [$maker->id, $note->uuid]) }}" method="post" class="stack">@csrf
                    <label class="check"><input type="checkbox" name="checked" value="1" required>I matched the customer’s email, item and receipt to a paid purchase.</label>
                    <button class="button" name="decision" value="confirm">Confirm purchase</button>
                </form>
            @else
                <p>This customer’s email is no longer available for matching.</p>
            @endif
            <form action="{{ route('marketplace.public.purchases.review', [$maker->id, $note->uuid]) }}" method="post">@csrf
                <button class="text-button" name="decision" value="decline">I can’t confirm this purchase</button>
            </form>
        </article>
    @empty
        <p class="notice">You have no receipts waiting for review.</p>
    @endforelse
    {{ $requests->links('marketplace.partials.pagination') }}
</div>
@endsection
