@extends('emails.marketplace-letter', ['title' => $subject, 'eyebrow' => $market->name])
@section('body')
    <p style="margin:0 0 14px">{{ $market->dateLabel() }}</p>
    @if($items)
        <p><strong>Still needed</strong></p>
        <ul>@foreach($items as $item)<li>{{ $item }}</li>@endforeach</ul>
    @endif
    @if($due)<p><strong>Due {{ $due }}</strong></p>@endif
    @include('emails.partials.marketplace-action', ['target' => $url, 'label' => 'Review booth details'])
@endsection
@section('note')
    Keep this link private. @if($vendor->maker_id) Sign in with your shop owner account. You can also open the offer under Markets. @endif
@endsection
