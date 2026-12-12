@extends('marketplace.layout')
@section('title','Market Monday')
@section('content')
<div class="page-shell narrow"><h1>Market Monday</h1>
@if($done)<p>Your weekly Market Monday emails are off.</p>
@else <form method="post">@csrf<button class="button">Unsubscribe from all Market Monday emails</button></form>@endif
</div>
@endsection
