@extends('marketplace.layout')
@section('title','Event emails')
@section('content')
<div class="page-shell narrow"><h1>Event emails</h1>
@if($done)<p>Your weekly market digests and saved-event update emails are off.</p>
@else <form method="post">@csrf<button class="button">Unsubscribe from all event emails</button></form>@endif
</div>
@endsection
