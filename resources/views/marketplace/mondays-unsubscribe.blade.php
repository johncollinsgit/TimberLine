@extends('marketplace.layout')
@section('title','Market Mondays email')
@section('content')
<div class="page-shell narrow">
    <h1>Market Mondays</h1>
    @if($done)
        <p role="status">Your weekly roundup is off. Your other preferences are unchanged.</p>
    @else
        <p>Stop receiving Market Mondays emails and keep your other alerts.</p>
        <form method="post">@csrf<button class="button">Unsubscribe from Market Mondays</button></form>
    @endif
</div>
@endsection
