<?php

use App\Models\User;
use App\Notifications\SelfServiceVerifyEmail;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Vite;

// Isolated local test host. No real customer, tenant, mailer or payment service.
$dir = realpath((string) getenv('STORE_FIXTURE_DIR'));
if (getenv('APP_ENV') !== 'testing' || ! $dir || dirname($dir) !== realpath(sys_get_temp_dir()) || ! str_starts_with(basename($dir), 'eb-trial-')
    || getenv('DB_CONNECTION') !== 'sqlite' || realpath((string) getenv('DB_DATABASE')) !== $dir.DIRECTORY_SEPARATOR.'merchant.sqlite') {
    http_response_code(404);
    exit(1);
}
define('LARAVEL_START', microtime(true));
require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
if (PHP_SAPI === 'cli') {
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    abort_unless(app()->environment('testing') && config('database.default') === 'sqlite'
        && realpath(config('database.connections.sqlite.database')) === $dir.DIRECTORY_SEPARATOR.'merchant.sqlite', 403);
    $db = $app['db']->connection('sqlite');
    if (($argv[1] ?? '') === 'prepare' && filesize(getenv('DB_DATABASE')) === 0) {
        $db->getPdo()->exec('PRAGMA journal_mode=MEMORY; PRAGMA synchronous=OFF;');
        exit(Illuminate\Support\Facades\Artisan::call('migrate', ['--database' => 'sqlite', '--no-interaction' => true]));
    }
    if (($argv[1] ?? '') === 'verify') {
        $stores = $db->table('website_products as p')
            ->join('tenant_sites as s', 's.id', '=', 'p.tenant_site_id')
            ->join('website_product_variants as v', 'v.website_product_id', '=', 'p.id')
            ->whereColumn('s.tenant_id', 'p.tenant_id')->whereColumn('v.tenant_id', 'p.tenant_id')
            ->where('p.status', 'draft')->where('p.description', 'Small batch fired clay.')
            ->where('v.price_cents', 2750)->where('s.public_enabled', false)
            ->whereNull('s.published_site_version_id')->whereNull('s.published_at')
            ->whereIn('p.title', ['Fictional stoneware 390 mug', 'Fictional stoneware 1280 mug'])
            ->distinct()->count('s.tenant_id');
        if ($stores !== 2 || $db->table('website_products')->count() !== 2
            || $db->table('users')->whereNotNull('email_verified_at')->where('email', 'like', 'merchant-%@example.test')->count() !== 2
            || $db->table('tenant_billing_receipts')->exists() || $db->table('website_orders')->exists()) {
            throw new RuntimeException('Expected two verified trial owners with one private draft each and no orders or billing receipts.');
        }
        exit(0);
    }
    exit(1);
}
if (PHP_SAPI !== 'cli-server' || ($_SERVER['REMOTE_ADDR'] ?? null) !== '127.0.0.1'
    || ! in_array($_SERVER['HTTP_HOST'] ?? '', ['theeverbranch.test', 'app.theeverbranch.test'], true)) {
    http_response_code(404);
    exit;
}
$_SERVER['HTTPS'] = 'on';
$_SERVER['SERVER_PORT'] = '443';
$kernel = $app->make(Kernel::class);
$request = Request::capture();
$app->instance('request', $request);
$kernel->bootstrap();
abort_unless(app()->environment('testing') && config('database.default') === 'sqlite'
    && realpath(config('database.connections.sqlite.database')) === $dir.DIRECTORY_SEPARATOR.'merchant.sqlite', 403);
config(['filesystems.disks.local.root' => $dir.'/uploads', 'session.files' => $dir.'/sessions']);
if ($build = getenv('EVERBRANCH_MERCHANT_TEST_BUILD')) {
    $prefix = '../'.$build;
    Vite::useBuildDirectory($prefix);
    Vite::createAssetPathsUsing(fn (string $path) => asset(str_replace($prefix.'/', 'build/', $path)));
}
Http::preventStrayRequests();
Mail::fake();
Notification::fake();
$response = $kernel->handle($request);
if ($request->isMethod('post') && $request->is('platform/signup')) {
    $user = User::query()->where('email', $request->input('email'))->first();
    if ($user && ($notice = Notification::sent($user, SelfServiceVerifyEmail::class)->first())) {
        file_put_contents($dir.'/notification.url', $notice->toMail($user)->actionUrl);
    }
}
$response->send();
$kernel->terminate($request, $response);
