@extends('marketplace.layout')
@section('title','Weekly event emails')
@section('content')
<div class="page-shell narrow"><h1>Weekly event emails</h1>
@if($done)<p>Your weekly market digests are off.</p>
@else <form method="post">@csrf<button class="button">Unsubscribe from all event emails</button></form>@endif
</div>
@endsection
