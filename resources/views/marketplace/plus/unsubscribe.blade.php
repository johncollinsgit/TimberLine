@extends('marketplace.layout')
@section('title','Event emails')
@section('content')
@php($label = match ($topic ?? 'all') { 'digest' => 'Market Monday emails', 'reminder' => 'Day-before market emails', default => 'All event emails' })
<div class="page-shell narrow"><h1>{{ $label }}</h1>
@if($done)<p>{{ $label }} are off.</p>
@else <form method="post">@csrf<button class="button">Unsubscribe from {{ $label }}</button></form>@endif
</div>
@endsection
