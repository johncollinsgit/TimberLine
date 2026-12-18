<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Your invitation to join Markets &amp; Makers</title>
</head>
<body style="margin:0;background:#f6f3ea;font-family:Arial,Helvetica,sans-serif;color:#17382d">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;mso-hide:all">A member invited {{ $business }} to claim its Travelers Rest maker profile.</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:20px 12px">
<!--[if mso]><table role="presentation" width="574" cellpadding="0" cellspacing="0"><tr><td><![endif]-->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:574px;background:#fffcf4;border-radius:16px">
<tr><td align="center" bgcolor="#19382b" style="padding:0;background:#19382b;border-radius:16px 16px 0 0">
    <img src="{{ $message->embed(public_path('images/marketplace/welcome/wordmark-email.png')) }}" width="574" alt="Markets &amp; Makers" style="display:block;width:100%;height:auto;border:0;border-radius:16px 16px 0 0;color:white;font:bold 22px Georgia,serif">
</td></tr>
<tr><td style="padding:0;background:#e9ebdb;line-height:0;font-size:0">
    <img src="{{ $message->embed(public_path('images/marketplace/welcome/blue-ridge-email.jpg')) }}" alt="" width="574" style="display:block;width:100%;height:auto;border:0">
</td></tr>
<tr><td style="padding:26px">
    <p style="color:#59684f;font-size:12px;font-weight:bold;letter-spacing:1px;margin:0">TRAVELERS REST FARMERS MARKET</p>
    <h1 style="font:normal 32px/1.12 Georgia,'Times New Roman',serif;margin:12px 0 16px;color:#19382b;overflow-wrap:anywhere">An invitation for {{ $business }}</h1>
    <p style="font-size:16px;line-height:1.5;margin:0">A Markets &amp; Makers member invited you to claim your listing in the Travelers Rest directory. Add photos, share your work and help shoppers find your booth.</p>
    <p style="margin:22px 0"><a clicktracking="off" href="{{ $claimUrl }}" style="display:inline-block;border-radius:9px;padding:15px 22px;background:#184b39;color:white;font-weight:bold;text-decoration:none">Review your profile</a></p>
    <p style="font-size:14px;line-height:1.5;margin:0">Sign in with your business account and request a review. We verify ownership before granting access.</p>
    <p style="border-top:1px solid #d9dfd2;padding-top:14px;margin:16px 0 0;font-size:13px;line-height:1.5;color:#526b5f">This one-time invitation went to your listed business contact. No account or subscription was created. If the listing is incorrect, <a style="color:#184b39" href="{{ route('marketplace.public.help') }}">contact our team</a>.</p>
</td></tr></table>
<!--[if mso]></td></tr></table><![endif]-->
</td></tr></table></body></html>
