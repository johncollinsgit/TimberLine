<?php

// Loopback-only rendered-fixture server. No Laravel bootstrap, DB or writes.
if (PHP_SAPI !== 'cli-server' || getenv('APP_ENV') !== 'testing'
    || ! in_array($_SERVER['HTTP_HOST'] ?? '', ['127.0.0.1:4178', 'localhost:4178'], true)) {
    http_response_code(404);
    exit;
}
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
// Use a real HTTP media response, including range seeks and HEAD. WebKit's
// media process can request the bytes outside Playwright's routing layer.
if (preg_match('~^/watch/[0-9]+/film(?:\.webm)?$~D', $path) && in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    $format = str_ends_with($path, '.webm') ? 'webm' : 'mp4';
    $file = dirname(__DIR__, 2).'/tests/Fixtures/marketplace-clock.'.$format;
    $size = filesize($file);
    $start = 0;
    $end = $size - 1;
    header('Content-Type: video/'.$format);
    header('Accept-Ranges: bytes');
    if (preg_match('/^bytes=(\d+)-(\d*)$/D', $_SERVER['HTTP_RANGE'] ?? '', $range)) {
        $start = (int) $range[1];
        $end = $range[2] === '' ? $end : min($end, (int) $range[2]);
        if ($start > $end) {
            header("Content-Range: bytes */$size", true, 416);
            exit;
        }
        header("Content-Range: bytes $start-$end/$size", true, 206);
    }
    header('Content-Length: '.($end - $start + 1));
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        echo file_get_contents($file, false, null, $start, $end - $start + 1);
    }
    exit;
}
if (preg_match('~^/watch/[0-9]+/play$~D', $path) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    http_response_code(204);
    exit;
}
// Explicit browser-test redirect: consumes no fields and persists nothing.
// Real mutations never reach Laravel through this fixture server.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $path === '/maker/1/details'
    && ($_SERVER['HTTP_X_MARKETPLACE_FIXTURE_REDIRECT'] ?? '') === '1') {
    header('Location: /maker/1', true, 303);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    http_response_code(405);
    exit;
}
if (preg_match('~^/watch/[0-9]+/poster\.jpg$~D', $path)) {
    header('Content-Type: image/jpeg');
    readfile(dirname(__DIR__, 2).'/public/images/marketplace/studio.jpg');
    exit;
}
if (preg_match('~^/watch/[0-9]+/captions\.vtt$~D', $path)) {
    header('Content-Type: text/vtt');
    echo "WEBVTT\n\n00:00.000 --> 00:04.000\nCenter the clay.\n";
    exit;
}
if ($path === '/qa/marketplace-health') {
    echo 'Rendered fixtures only';
    exit;
}
if (str_starts_with($path, '/build/') || str_starts_with($path, '/images/') || str_starts_with($path, '/brand/')
    || preg_match('~^/fonts/marketplace/[a-z0-9-]+\.woff2$~D', $path)) {
    return false;
}
$tab = $_GET['tab'] ?? 'overview';
if (! is_string($tab) || ! in_array($tab, ['overview', 'makers', 'listings', 'orders', 'customers', 'discounts', 'markets', 'pickups', 'rates', 'statements', 'payments', 'connections', 'activity'], true)) {
    http_response_code(404);
    exit;
}
$name = match (true) {
    $path === '/marketplace/preview' => 'preview-'.$tab,
    $path === '/marketplace/operations' => 'operator-'.$tab,
    (bool) preg_match('~^/maker/\d+$~', $path) => isset($_GET['page']) && in_array($_GET['page'], ['1', '2'], true) ? 'maker-orders-page-'.$_GET['page'] : 'maker',
    (bool) preg_match('~^/marketplace/operations/makers/\d+$~', $path) => 'operator-maker',
    $path === '/qa/shopper' => 'shopper',
    $path === '/qa/video' => 'video-shorts',
    $path === '/qa/inline' => 'video-inline',
    $path === '/watch' && isset($_GET['cursor']) => 'video-shorts-next',
    default => null,
};
$file = dirname(__DIR__, 2).'/storage/framework/testing/marketplace-console/'.$name.'.html';
if (! $name || ! is_file($file)) {
    http_response_code(404);
    exit;
}
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
$html = file_get_contents($file);
if (in_array($name, ['video-shorts', 'video-shorts-next', 'video-inline'], true)
    && ($_SERVER['HTTP_X_MARKETPLACE_CLOCK'] ?? '') === 'webm') {
    $html = preg_replace('~(/watch/[0-9]+/film)"~', '$1.webm"', $html);
    $html = str_replace('type="video/mp4"', 'type="video/webm"', $html);
}
echo str_replace(['https://app.theeverbranch.test', 'https://marketsandmakers.test', 'http://localhost'], 'http://127.0.0.1:4178', $html);
