<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Your Markets &amp; Makers sign-in link</title>
    <style>
        @media (max-width: 480px) {
            .mail-page { padding: 16px 8px !important; }
            .mail-inset { padding-left: 24px !important; padding-right: 24px !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;background:#f2f2e9;color:#203e30;font-family:Arial,Helvetica,sans-serif">
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;mso-hide:all">Confirm your sign-in to Markets &amp; Makers. Your link works once and expires in 15 minutes.</div>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f2f2e9">
        <tr><td class="mail-page" align="center" style="padding:32px 12px">
            <!--[if mso]><table role="presentation" width="574" cellpadding="0" cellspacing="0"><tr><td><![endif]-->
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;max-width:574px;border:1px solid #d6d9c9;background:#fffcf4">
                <tr><td align="center" bgcolor="#19382b" style="padding:0;background-color:#19382b">
                    <img src="{{ $message->embed(public_path('images/marketplace/welcome/wordmark-email.png')) }}" alt="Markets &amp; Makers" width="572" height="100" style="display:block;width:100%;height:auto;border:0;color:#ffffff;font:bold 22px Georgia,serif">
                </td></tr>
                <tr><td style="padding:0;background:#e9ebdb;font-size:0;line-height:0">
                    <img src="{{ $message->embed(public_path('images/marketplace/welcome/blue-ridge-email.jpg')) }}" alt="" width="574" style="display:block;width:100%;height:auto;border:0">
                </td></tr>
                <tr><td class="mail-inset" style="padding:29px 32px 28px">
                    <h1 style="margin:0 0 12px;color:#203e30;font:normal 36px/1.12 Georgia,'Times New Roman',serif">{{ ($passwordSetup ?? false) ? 'Set your password' : 'Your sign-in link' }}</h1>
                    <p style="margin:0 0 22px;color:#293f31;font:16px/1.55 Arial,Helvetica,sans-serif">{{ ($passwordSetup ?? false) ? 'Confirm your email address to choose a new Markets & Makers password.' : 'Open the link below, then confirm your sign-in on Markets & Makers.' }}</p>
                    <table role="presentation" cellpadding="0" cellspacing="0">
                        <tr><td bgcolor="#234332" style="border-radius:5px;mso-padding-alt:15px 22px">
                            <a clicktracking="off" href="{{ $signInUrl }}" style="display:inline-block;padding:15px 22px;border-radius:5px;background:#234332;color:#ffffff;font:bold 16px/20px Arial,Helvetica,sans-serif;text-decoration:none">{{ ($passwordSetup ?? false) ? 'Choose a password' : 'Sign in to Markets & Makers' }}</a>
                        </td></tr>
                    </table>
                    <p style="margin:19px 0 0;color:#475b48;font:14px/1.55 Arial,Helvetica,sans-serif">This link works once and expires in 15 minutes. If you didn’t request it, you can ignore this email.</p>
                </td></tr>
                <tr><td class="mail-inset" style="padding:15px 32px;background:#eaf0e4;color:#3f5343;font:13px/1.5 Arial,Helvetica,sans-serif">Markets &amp; Makers &nbsp;·&nbsp; marketsandmakers.com</td></tr>
            </table>
            <!--[if mso]></td></tr></table><![endif]-->
        </td></tr>
    </table>
</body>
</html>
