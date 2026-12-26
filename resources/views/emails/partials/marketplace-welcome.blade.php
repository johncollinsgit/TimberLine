@if(!empty($welcomeUrl))
    <a href="{{ $welcomeUrl }}" clicktracking="off" style="display:block;margin:20px 0 0;background:#f5f2e8;border:1px solid #d8dfd0;border-radius:12px;color:#213e30;text-decoration:none;text-align:center">
        <img src="{{ $message->embed(public_path('images/marketplace/tent/john-welcome.jpg')) }}" alt="John and Sarah Collins" width="486" style="display:block;width:100%;max-width:100%;height:auto;border:0;border-radius:11px 11px 0 0">
        <strong style="display:block;padding:14px 6px;font:600 16px/1.25 Arial,sans-serif">Watch John’s welcome · 0:47</strong>
    </a>
@endif
