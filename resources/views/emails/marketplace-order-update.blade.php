<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>{{ $heading }} · {{ $receipt['number'] }}</title>
    <style>
        @media (max-width: 480px) {
            .receipt-page { padding: 8px 5px !important; }
            .receipt-inset { padding: 18px 16px !important; }
            .receipt-title { font-size: 28px !important; }
            .receipt-footer { padding: 12px 16px !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;background:#f2f2e9;color:#19382b;font:16px/1.45 Arial,Helvetica,sans-serif">
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;mso-hide:all">{{ $receipt['number'] }} · {{ $summary }}</div>
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" bgcolor="#f2f2e9">
        <tr><td class="receipt-page" align="center" style="padding:20px 10px">
            <!--[if mso]><table role="presentation" width="574" cellpadding="0" cellspacing="0"><tr><td><![endif]-->
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" bgcolor="#fffcf4" style="width:100%;max-width:574px;table-layout:fixed;background:#fffcf4;border:1px solid #d7dece;border-radius:12px;overflow:hidden">
                @include('emails.partials.marketplace-masthead')
                <tr><td class="receipt-inset" style="padding:22px 28px;overflow-wrap:anywhere;word-break:break-word">
                    <p style="margin:0 0 5px;color:#596948;font:bold 13px/1.35 Arial,Helvetica,sans-serif;letter-spacing:.6px">{{ $receipt['number'] }}</p>
                    <h1 class="receipt-title" style="margin:0 0 6px;color:#19382b;font:normal 32px/1.15 Georgia,'Times New Roman',serif">{{ $heading }}</h1>
                    <p style="margin:0 0 16px;color:#384f40;font:16px/1.4 Arial,Helvetica,sans-serif">{{ $summary }}</p>
                    @include('emails.partials.marketplace-pickup-place')
                    @include('emails.partials.marketplace-order-items', ['items' => $receipt['items']])
                    @if($amount !== null)
                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="width:100%;border-top:1px solid #c7d1bf">
                            @foreach($charges as $label => $value)
                                <tr>
                                    <td style="padding-top:8px;color:#435b4b;font:14px/1.25 Arial,Helvetica,sans-serif">{{ $label }}</td>
                                    <td align="right" style="padding-top:8px;color:#435b4b;font:14px/1.25 Arial,Helvetica,sans-serif">{{ $value }}</td>
                                </tr>
                            @endforeach
                            <tr>
                                <td style="padding:13px 0 16px;color:#19382b;font:bold 16px/1.35 Arial,Helvetica,sans-serif">{{ $amountLabel }}</td>
                                <td align="right" style="padding:13px 0 16px;color:#19382b;font:bold 17px/1.35 Arial,Helvetica,sans-serif">{{ $amount }}</td>
                            </tr>
                        </table>
                    @endif
                    <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
                        <tr><td align="center" bgcolor="#234332" style="border-radius:8px;mso-padding-alt:15px 12px">
                            <a class="receipt-button" clicktracking="off" href="{{ $receipt['url'] }}" style="display:block;padding:15px 12px;background:#234332;color:#fff;border-radius:8px;text-align:center;font:bold 16px/20px Arial,Helvetica,sans-serif;text-decoration:none">{{ $action }}</a>
                        </td></tr>
                    </table>
                </td></tr>
                <tr><td class="receipt-footer" align="center" bgcolor="#eaf0e4" style="padding:14px 22px;color:#415542;font:14px/1.5 Arial,Helvetica,sans-serif;overflow-wrap:anywhere;word-break:break-word">
                    Questions? Reply to this email or contact
                    <a clicktracking="off" href="mailto:{{ $receipt['reply_to'] }}" style="color:#234332;font-weight:bold;text-decoration:underline">{{ $receipt['reply_to'] }}</a>
                </td></tr>
            </table>
            <!--[if mso]></td></tr></table><![endif]-->
        </td></tr>
    </table>
</body>
</html>
