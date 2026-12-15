<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $highlights === [] ? 'Confirm your Everbranch email' : 'Your Everbranch recap' }}</title>
</head>
<body style="margin:0;background:#f1f4ed;color:#18382c;font:16px/1.6 Arial,Helvetica,sans-serif;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f1f4ed;">
        <tr>
            <td align="center" style="padding:28px 14px;">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:640px;background:#fffdf7;border:1px solid #dce4d6;border-radius:20px;">
                    <tr>
                        <td style="padding:32px 28px 30px;background:#193f30;color:#fffdf7;border-radius:19px 19px 0 0;">
                            <p style="margin:0 0 20px;color:#dfcd9e;font-size:13px;font-weight:bold;letter-spacing:2px;">@include('partials.everbranch-email-logo', ['ivory' => true])</p>
                            <h1 style="margin:0;font:normal 36px/1.1 Georgia,'Times New Roman',serif;">{{ $highlights === [] ? 'Confirm your email' : 'Your conversation recap' }}</h1>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px;">
                            @if($highlights === [])
                                <p style="margin:0 0 22px;">You asked to receive a recap of your chat with Bud. Confirm this address and we’ll send the recap once the conversation ends.</p>
                            @else
                                <p style="margin:0 0 22px;color:#435d4e;">Here are the highlights from your chat with Bud.</p>
                                @foreach($highlights as $highlight)
                                    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:0 0 12px;">
                                        <tr>
                                            <td style="padding:16px 18px;background:#edf3e9;border:1px solid #dce6d7;border-radius:12px;">
                                                <h2 style="margin:0 0 6px;color:#193f30;font-size:17px;line-height:1.35;">{{ $highlight['question'] }}</h2>
                                                <p style="margin:0;color:#345244;">{{ $highlight['answer'] }}</p>
                                            </td>
                                        </tr>
                                    </table>
                                @endforeach
                                @if($nextStep)
                                    <h2 style="margin:23px 0 4px;color:#193f30;font:normal 22px Georgia,'Times New Roman',serif;">A next step</h2>
                                    <p style="margin:0 0 20px;">{{ $nextStep }}</p>
                                @endif
                            @endif
                            <table role="presentation" cellspacing="0" cellpadding="0" style="margin:24px 0 0;">
                                <tr>
                                    <td style="background:#193f30;border-radius:26px;">
                                        <a href="{{ $actionUrl }}" style="display:inline-block;padding:12px 22px;color:#fffdf7;font-weight:bold;text-decoration:none;">{{ $highlights === [] ? 'Confirm email address' : 'Visit Everbranch' }}</a>
                                    </td>
                                </tr>
                            </table>
                            @if($highlights === [])
                                <p style="margin:21px 0 0;color:#536758;font-size:13px;">If you didn’t request this recap, you can ignore this email. The link expires in 24 hours.</p>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:17px 28px;border-top:1px solid #dce4d6;color:#536758;font-size:12px;">Everbranch &nbsp;·&nbsp; Ask Bud</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
