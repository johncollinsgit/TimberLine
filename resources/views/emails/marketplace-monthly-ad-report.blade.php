@extends('emails.marketplace-letter', ['title' => 'Your monthly ad report', 'eyebrow' => 'Monthly advertising', 'preheader' => $report['shop'].' · '.$report['placement']])
@section('body')
    <p style="margin:0 0 16px"><strong>{{ $report['product'] }}</strong><br>{{ $report['shop'] }} · {{ $report['placement'] }}<br>{{ $report['starts'] }} to {{ $report['through'] }}</p>
    @include('marketplace.advertising.monthly-report-metrics')
    @include('emails.partials.marketplace-action', ['target' => $url, 'label' => 'Open private report'])
@endsection
@section('note')
    {{ \App\Services\Marketplace\MonthlyAdPilot::sandbox() ? 'Sandbox report · ' : '' }}Markets &amp; Makers
@endsection
