@php
    $basket = \App\Services\Marketplace\MarketplaceMailBrand::preview();
    $name = \App\Services\Marketplace\MarketplaceMailBrand::name();
    $tent = \App\Services\Marketplace\MarketplaceBrand::tent();
    $logo = $basket ? ($tent ? 'images/marketplace/tent/wordmark-mail.png' : 'images/marketplace/basket/basket-mail.png') : 'images/marketplace/welcome/wordmark-email.png';
    // SMTP letters embed the artwork. Direct alert templates use the verified marketplace host.
    $mailMessage = $message ?? null;
    $assetUrl = static function (string $path) use ($mailMessage): string {
        return $mailMessage instanceof \Illuminate\Mail\Message
            ? $mailMessage->embed(public_path($path))
            : 'https://'.config('marketplace.host').'/'.$path;
    };
    $source = $assetUrl($logo);
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>{{ $title }} · {{ $name }}</title>
    <style>
        .mail-body h2 { margin:16px 0 5px; font:normal 23px Georgia,serif; color:#19382b; }
        .mail-note a { color:#344c3b; text-underline-offset:2px; }
        @media (max-width:480px) {
            .mail-page { padding: 6px !important; }
            .mail-body { padding: 18px 16px !important; }
            .mail-tent { max-width: 166px !important; }
            .mail-landscape { max-height: 86px !important; }
            .mail-title { font-size: 27px !important; }
            .mail-brand { font-size: 23px !important; }
            .mail-note { padding: 14px 16px !important; }
        }
        @media (max-width:360px) {
            .mail-title { font-size: 23px !important; }
            .mail-credit { display: block; }
            .mail-dot { display: none; }
        }
    </style>
</head>
<body style="margin:0;background:#f3efe6;color:#292b26;font:16px/1.5 Arial,Helvetica,sans-serif">
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;mso-hide:all">{{ $preheader ?? $title }}</div>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#f3efe6">
        <tr><td class="mail-page" align="center" style="padding:22px 10px">
            <!--[if mso]><table role="presentation" width="574" cellpadding="0" cellspacing="0"><tr><td><![endif]-->
            <table role="presentation" cellpadding="0" cellspacing="0" width="100%" bgcolor="#fffefa" style="max-width:574px;table-layout:fixed;border:1px solid #ddd9cd;border-radius:18px">
                <tr><td bgcolor="{{ $basket ? '#faf7ef' : '#142f26' }}" align="center" style="border-radius:18px 18px 0 0;border-bottom:1px solid #ddd9cd;padding:12px">
                    @if($tent)
                        <img class="mail-tent" src="{{ $source }}" alt="{{ $name }}" width="184" style="display:block;width:100%;max-width:184px;height:auto;margin:auto;border:0;color:#263d30;font:bold 18px Georgia,serif">
                    @elseif($basket)
                        <table role="presentation" cellpadding="0" cellspacing="0"><tr>
                            <td><img src="{{ $source }}" alt="" width="55" height="55" style="display:block;border:0"></td>
                            <td class="mail-brand" style="padding-left:5px;color:#292b26;font:normal 29px Georgia,serif">Maker <span style="color:#a24f36">&amp;</span> Basket</td>
                        </tr></table>
                    @else
                        <img src="{{ $source }}" alt="{{ $name }}" width="300" style="display:block;width:100%;max-width:300px;height:auto;border:0;color:#fff">
                    @endif
                </td></tr>
                @if($tent || !$basket)
                    <tr><td bgcolor="#ece9db" style="padding:0;border-bottom:3px solid #ac583e;font-size:0;line-height:0">
                        <img class="mail-landscape" src="{{ $assetUrl('images/marketplace/welcome/blue-ridge-email.jpg') }}" alt="" width="572" style="display:block;width:100%;max-width:572px;height:auto;max-height:108px;object-fit:cover;object-position:50% 51%;border:0">
                    </td></tr>
                @endif
                <tr><td class="mail-body" align="left" style="padding:24px 28px;overflow-wrap:anywhere;word-break:break-word;color:#292b26;font:16px/1.5 Arial,Helvetica,sans-serif">
                    <p style="margin:0 0 6px;color:#9b482f;font:bold 13px/1.4 Arial,Helvetica,sans-serif;letter-spacing:.7px">{{ $eyebrow }}</p>
                    <h1 class="mail-title" style="font:normal 31px/1.15 Georgia,serif;margin:0 0 12px;color:#19382b">{{ $title }}</h1>
                    @yield('body')
                </td></tr>
                <tr><td align="center" class="mail-note" style="padding:15px 26px;border-top:1px solid #ddd9cd;border-radius:0 0 18px 18px;background:#faf7ef;color:#525c50;overflow-wrap:anywhere;font:14px/1.5 Arial,Helvetica,sans-serif">
                    @yield('note')
                    @if($basket)<div style="font-size:13px;margin-top:10px;color:#62655d">Evergrove Software LLC<span class="mail-dot"> · </span><span class="mail-credit" style="white-space:nowrap">Powered by Everbranch</span></div>@endif
                </td></tr>
            </table>
            <!--[if mso]></td></tr></table><![endif]-->
        </td></tr>
    </table>
</body>
</html>
