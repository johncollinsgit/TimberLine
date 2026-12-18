@extends('marketplace.tr.layout')
@section('title','Maker claims')
@section('body')
<a class="outline" href="{{ route('marketplace.operator.tr.roster') }}">Manage TR makers</a>
<p>{{ $count }} directory entries · {{ $claims->total() }} awaiting review</p>
@foreach($claims as $claim)
<section><h3>{{ $names[$claim->subject_id] ?? 'Unavailable maker' }}</h3>
<p>{{ $claim->payload['email'] }} · {{ $claim->payload['website'] ?? 'No website supplied' }}</p><p>{{ $claim->payload['evidence'] }}</p>
<form method="post" action="{{ route('marketplace.operator.tr.claims') }}">@csrf
<input type="hidden" name="claim" value="{{ $claim->id }}">
<label><input type="checkbox" name="verified" value="1"> I independently verified the claimant’s authority and the website.</label>
<button name="decision" value="approved" class="primary">Approve ownership</button>
<button name="decision" value="declined" class="outline">Decline</button>
</form></section>
@endforeach
@if($claims->previousPageUrl())<a href="{{ $claims->previousPageUrl() }}">Previous</a>@endif
@if($claims->nextPageUrl())<a href="{{ $claims->nextPageUrl() }}">More requests</a>@endif
<details><summary>Import the reviewed directory and event history</summary>
<form action="{{ route('marketplace.operator.tr.import') }}" method="post">@csrf
<label><input type="checkbox" name="confirmed" value="1" required> List 136 directory profiles, publish the reviewed dates and attach Modern Forestry to its confirmed appearances. Existing owners keep access. No invitations will be sent.</label>
<button class="primary">Import records</button></form></details>
@endsection
