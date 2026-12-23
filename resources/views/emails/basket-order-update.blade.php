@extends('emails.marketplace-letter', ['title' => $heading, 'eyebrow' => 'Order '.$receipt['number'], 'preheader' => $receipt['number'].' · '.$summary])
@section('body')
    @if($receipt['kind'] === 'pickup_reminder')
        <p style="margin:0 0 14px"><strong>{{ $receipt['pickup']['name'] }}</strong><br>{{ $receipt['pickup']['when'] }}<br>{{ $receipt['pickup']['address'] }}</p>
    @else
        <p style="margin:0 0 14px">{{ $summary }}</p>
    @endif
    @include('emails.partials.marketplace-pickup-place')
    @include('emails.partials.marketplace-order-items', ['items' => $receipt['items']])
    @if($amount !== null)
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="width:100%;border-top:1px solid #ddd9cd">
            @foreach($charges as $label => $value)
                <tr>
                    <td style="padding-top:8px;color:#435b4b;font:14px/1.25 Arial,Helvetica,sans-serif">{{ $label }}</td>
                    <td align="right" style="padding-top:8px;color:#435b4b;font:14px/1.25 Arial,Helvetica,sans-serif">{{ $value }}</td>
                </tr>
            @endforeach
            <tr>
                <td style="padding:13px 0 16px;color:#292b26;font:bold 16px/1.35 Arial,Helvetica,sans-serif">{{ $amountLabel }}</td>
                <td align="right" style="padding:13px 0 16px;color:#292b26;font:bold 17px/1.35 Arial,Helvetica,sans-serif">{{ $amount }}</td>
            </tr>
        </table>
    @endif
    @include('emails.partials.marketplace-action', ['target' => $receipt['url'], 'label' => $action])
@endsection
@section('note')
    Questions? Reply to this email or contact
    <a clicktracking="off" style="color:#344c3b" href="mailto:{{ $receipt['reply_to'] }}">{{ $receipt['reply_to'] }}</a>
@endsection
