@extends('marketplace.layout')
@section('title', 'Monthly advertising report')
@section('content')
<section class="panel" style="max-width:42rem;margin-inline:auto;padding:1.1rem">
    <a class="button secondary" href="{{ route('marketplace.public.maker.monthly-ads', $maker->id) }}">Monthly ads</a>
    <h1>Monthly ad report</h1>
    <p><strong>{{ $report['product'] }}</strong><br>{{ $report['shop'] }} · {{ $report['placement'] }}<br>{{ $report['starts'] }} to {{ $report['through'] }}</p>
    @include('marketplace.advertising.monthly-report-metrics')
</section>
@endsection
