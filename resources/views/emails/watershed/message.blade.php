<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body style="margin:0;background:#edf4f2;color:#173e3b;font-family:Arial,sans-serif">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#edf4f2">
        <tr>
            <td align="center" style="padding:32px 16px">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background:#fff;border:1px solid #d7e4df;border-radius:18px">
                    <tr>
                        <td align="center" style="padding:24px 20px;background:#fff;border-radius:18px 18px 0 0;border-bottom:3px solid #577455">
                            <img src="https://watershedfellowship.com/watershed-mark.png" width="240" alt="The Watershed" style="display:block;width:100%;max-width:240px;height:auto;margin:0 auto">
                            <p style="margin:8px 0 0;color:#4f683d;font-size:13px;letter-spacing:1px">Faith. Learning. Belonging.</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px">
                            <h1 style="margin:0 0 16px;color:#173e3b;font-size:28px;line-height:1.2;font-weight:normal;font-family:Georgia,serif">{{ $heading }}</h1>
                            <p style="margin:0 0 20px;font-size:16px;line-height:1.65;white-space:pre-line">{{ $messageText }}</p>
                            @if ($placementNotice)
                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#edf4f2;border-left:4px solid #577455;border-radius:8px">
                                    <tr>
                                        <td style="padding:16px 18px;color:#173e3b">
                                            <p style="margin:0 0 6px;font-size:15px;font-weight:bold">Class placement</p>
                                            <p style="margin:0;font-size:15px;line-height:1.6">{{ $placementNotice }}</p>
                                        </td>
                                    </tr>
                                </table>
                            @endif
                            @if ($code)
                                <p style="margin:22px 0;font-size:32px;letter-spacing:8px;text-align:center;background:#edf4f2;padding:16px;border-radius:12px">{{ $code }}</p>
                            @else
                                <p style="margin:22px 0"><a href="{{ $link }}" style="display:inline-block;background:#173e3b;color:#fff;padding:13px 19px;border-radius:8px;text-decoration:none;font-weight:bold">View your Watershed account</a></p>
                            @endif
                            <p style="margin:0;font-size:14px;line-height:1.6">With care,<br>The Watershed leadership team</p>
                        </td>
                    </tr>
                </table>
                <p style="margin:18px 0 0;font-size:13px;line-height:1.6;color:#496763">Watershed Fellowship Upstate LLC · Easley, South Carolina<br><a href="https://watershedfellowship.com" style="color:#173e3b">watershedfellowship.com</a></p>
            </td>
        </tr>
    </table>
</body>
</html>
