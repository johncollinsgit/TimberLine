<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>{{ $heading }}</title>
    <style>@media(max-width:480px){.receipt-inset{padding:20px!important}.receipt-button{display:block!important;text-align:center!important}}</style>
</head>
<body style="margin:0;background:#f5f5ee;color:#203e30;font:16px/1.5 Arial,Helvetica,sans-serif">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td align="center" style="padding:16px 8px">
<table role="presentation" width="574" cellspacing="0" cellpadding="0" style="width:100%;max-width:574px;background:#fffcf4;border:1px solid #d8dfd3;border-radius:8px;overflow:hidden">
    <tr><td style="background:#19382b">
        <img src="{{ $message->embed(public_path('images/marketplace/welcome/wordmark-email.png')) }}" alt="Markets &amp; Makers" width="572" style="display:block;width:100%;height:auto;border:0">
    </td></tr>
    <tr><td style="font-size:0"><img src="{{ $message->embed(public_path('images/marketplace/welcome/blue-ridge-email.jpg')) }}" alt="" width="572" style="display:block;width:100%;height:auto;border:0"></td></tr>
    <tr><td class="receipt-inset" style="padding:24px">
        <p style="margin:0 0 6px;color:#52634f;font-size:14px">{{ $receipt['number'] }}</p>
        <h1 style="margin:0 0 10px;font:normal 30px/1.15 Georgia,serif">{{ $heading }}</h1>
        <p style="margin:0 0 18px">{{ $summary }}</p>
        <table width="100%" cellspacing="0" cellpadding="0" style="margin:0 0 18px;border-collapse:collapse">
            @foreach($receipt['items'] as $item)
                <tr><td style="padding:9px 0;border-bottom:1px solid #dde4d7;overflow-wrap:anywhere;word-break:break-word">
                    @if($item['quantity'] > 0){{ $item['quantity'] }} × @endif{{ $item['title'] }}
                    @if($item['maker'])<br><span style="font-size:14px;color:#52634f">{{ $item['maker'] }}</span>@endif
                </td></tr>
            @endforeach
        </table>
        @if($receipt['amount_cents'] !== null)
            <p style="margin:0 0 18px;font-weight:bold">{{ $receipt['kind'] === 'refunded' ? 'Refund' : 'Total paid' }} &#36;{{ number_format($receipt['amount_cents'] / 100, 2) }} {{ $receipt['currency'] }}</p>
        @endif
        <a class="receipt-button" clicktracking="off" href="{{ $receipt['url'] }}" style="display:inline-block;box-sizing:border-box;padding:13px 20px;min-height:46px;border-radius:5px;background:#234332;color:#fff;font-weight:bold;text-decoration:none">{{ $receipt['maker'] ? 'Open Maker orders' : 'View your order' }}</a>
        <p style="margin:16px 0 0;color:#52634f;font-size:13px">{{ $receipt['maker'] ? 'Sign in with your maker account.' : 'Sign in with the email used for this order.' }}</p>
    </td></tr>
    <tr><td class="receipt-inset" style="padding:12px 24px;background:#eaf0e4;color:#52634f;font-size:13px">Markets &amp; Makers · {{ $receipt['host'] }}</td></tr>
</table>
</td></tr></table>
</body>
</html>
