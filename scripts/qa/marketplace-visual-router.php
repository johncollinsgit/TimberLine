<?php

// Loopback-only rendered-fixture server. No Laravel bootstrap, DB or writes.
if (PHP_SAPI !== 'cli-server' || getenv('APP_ENV') !== 'testing'
    || ! in_array($_SERVER['HTTP_HOST'] ?? '', ['127.0.0.1:4178', 'localhost:4178'], true)) {
    http_response_code(404);
    exit;
}
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
// The Shorts test uses a real stereo clock. The timeline fixtures have a
// ten-second motion pattern. Native players issue their own byte ranges.
$welcomeMusic = '/audio/marketplace/between-saturdays-v1.mp3';
if (in_array($path, ['/qa/motion.mp4', '/qa/motion.webm', '/qa/clock.mp4', $welcomeMusic], true)
    && in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    $file = match ($path) {
        $welcomeMusic => dirname(__DIR__, 2).'/public'.$welcomeMusic,
        '/qa/clock.mp4' => dirname(__DIR__, 2).'/tests/Fixtures/marketplace-clock.mp4',
        default => dirname(__DIR__, 2).'/tests/e2e/marketplace/fixtures/'.basename($path),
    };
    $length = filesize($file);
    $start = 0;
    $end = $length - 1;
    header('Accept-Ranges: bytes');
    header('Content-Type: '.($path === $welcomeMusic ? 'audio/mpeg' : 'video/'.pathinfo($file, PATHINFO_EXTENSION)));
    if (preg_match('/^bytes=(\d+)-(\d*)$/D', $_SERVER['HTTP_RANGE'] ?? '', $range)) {
        $start = (int) $range[1];
        $end = $range[2] === '' ? $end : min($end, (int) $range[2]);
        if ($end < $start) {
            header('Content-Range: bytes */'.$length, true, 416);
            exit;
        }
        header("Content-Range: bytes $start-$end/$length", true, 206);
    }
    header('Content-Length: '.($end - $start + 1));
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        echo file_get_contents($file, false, null, $start, $end - $start + 1);
    }
    exit;
}
if (preg_match('#^/watch/\d+/play$#D', $path) && $_SERVER['REQUEST_METHOD'] === 'POST') {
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
$fixture = $_SERVER['HTTP_X_MARKETPLACE_VIDEO'] ?? '';
$moreShorts = $fixture === 'shorts' && $path === '/watch' && isset($_GET['cursor']);
if ($path === '/qa/guide' || $path === '/qa/video' || $moreShorts) {
    $name = match (true) {
        $path === '/qa/guide' => isset($_GET['clips']) ? 'video-clips' : 'video-player',
        $moreShorts => 'video-shorts-next',
        in_array($fixture, ['editor', 'player', 'youtube', 'navigation', 'inline', 'shorts'], true) => 'video-'.$fixture,
        default => null,
    };
    if (! $name) {
        http_response_code(404);
        exit;
    }
    $html = file_get_contents(dirname(__DIR__, 2).'/storage/framework/testing/marketplace-console/'.$name.'.html');
    $html = str_replace(['https://marketsandmakers.test', 'https://app.theeverbranch.test', 'http://localhost'], 'http://127.0.0.1:4178', $html);
    $format = ($_SERVER['HTTP_X_MARKETPLACE_CODEC'] ?? '') === 'webm' ? 'webm' : 'mp4';
    $movie = $fixture === 'shorts' ? '/qa/clock.mp4' : '/qa/motion.'.$format;
    $html = preg_replace('#/watch/\d+/film#', $movie, $html);
    header("Content-Security-Policy: default-src 'self' data: blob:; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; form-action 'none'");
    header('Content-Type: text/html; charset=utf-8');
    echo $html;
    exit;
}
if (preg_match('#^/watch/\d+/(captions\.vtt|poster\.jpg|shop)$#D', $path, $match)) {
    if ($match[1] === 'poster.jpg') {
        header('Content-Type: image/jpeg');
        readfile(dirname(__DIR__, 2).'/public/images/marketplace/studio.jpg');
    } elseif ($match[1] === 'captions.vtt') {
        header('Content-Type: text/vtt; charset=utf-8');
        echo "WEBVTT\n\n00:00.000 --> 00:03.000\nClay &amp; water.\n\n00:00:06.250 --> 00:00:09.000\nShape the\n&lt;rim&gt;.\n";
    } else {
        header('Content-Type: application/json');
        echo json_encode(['html' => '<div>Saturday booth</div>']);
    }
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
    $path === '/qa/market-design' => 'market-design',
    $path === '/qa/maker-invite' => 'maker-invite',
    $path === '/get-app' => 'get-app',
    default => null,
};
$file = dirname(__DIR__, 2).'/storage/framework/testing/marketplace-console/'.$name.'.html';
if (! $name || ! is_file($file)) {
    http_response_code(404);
    exit;
}
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
echo str_replace(['https://app.theeverbranch.test', 'https://marketsandmakers.test', 'http://localhost'], 'http://127.0.0.1:4178', file_get_contents($file));
