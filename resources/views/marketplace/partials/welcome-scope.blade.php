<meta name="mm-welcome" content="{{ substr(hash_hmac('sha256', 'outro|'.session('marketplace_identity'), config('app.key')), 0, 24) }}">
