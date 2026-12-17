<?php

namespace App\Services\ManagedWebsite;

use App\Models\TenantSite;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/** Version 1 is data only. Never extract paths from an archive or fetch URLs. */
class WebsiteThemeArchive
{
    private const LIMIT = 52428800;

    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/avif' => 'avif'];

    public function export(TenantSite $site, array $manifest): string
    {
        $path = tempnam(sys_get_temp_dir(), 'eb-theme');
        $zip = new ZipArchive;
        abort_unless($path && $zip->open($path, ZipArchive::OVERWRITE) === true, 503);
        try {
            $assets = [];
            $total = 0;
            app(WebsiteThemeLibrary::class)->assertCompatible($manifest);
            array_walk_recursive($manifest, function (&$value, $key) use ($site, $zip, &$assets, &$total) {
                if (! in_array($key, ['image_url', 'logo_url', 'social_image'], true) || ! is_string($value)) {
                    return;
                }
                $file = parse_url($value, PHP_URL_PATH);
                if (! is_string($file) || ! preg_match('#^/website-media/([1-9][0-9]*)$#D', $file, $match)) {
                    return;
                }
                $media = $site->media()->where('tenant_id', $site->tenant_id)->whereKey($match[1])->firstOrFail();
                $ext = self::TYPES[$media->mime_type] ?? null;
                $this->check($ext && $media->storage_disk === 'local', 'Replace the unsupported photo before downloading.');
                $name = 'assets/'.$media->checksum.'.'.$ext;
                if (! isset($assets[$name])) {
                    $total += $media->file_size;
                    $this->check($total <= self::LIMIT && count($assets) < 100, 'A package supports up to 100 images and 50 MiB.');
                    $bytes = Storage::disk('local')->get($media->storage_path);
                    $this->check(is_string($bytes) && hash('sha256', $bytes) === $media->checksum && $zip->addFromString($name, $bytes), 'A photo could not be packaged. Re-upload it and try again.');
                    $assets[$name] = true;
                }
                $value = 'asset:'.$name;
            });
            $json = json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $this->check(strlen($json) <= 2097152 && $total + strlen($json) <= self::LIMIT, 'Design exceeds the ZIP import limit.');
            abort_unless($zip->addFromString('theme.json', $json) && $zip->close(), 503);

            return $path;
        } catch (\Throwable $error) {
            unset($zip);
            if (is_file($path)) {
                unlink($path);
            }
            throw $error;
        }
    }

    /** Caller locks site, checks editor permission and cleans up newly written uploads on rollback. */
    public function import(TenantSite $site, User $actor, string $path, array &$written): array
    {
        $zip = new ZipArchive;
        $this->check($zip->open($path, ZipArchive::RDONLY) === true, 'Choose a valid theme ZIP.');
        try {
            $this->check($zip->numFiles > 0 && $zip->numFiles <= 2048, 'The archive has too many files or is empty.');
            $files = [];
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = $stat['name'] ?? '';
                $total += $stat['size'] ?? 0;
                $this->check($name !== '' && ! preg_match('#(^/|//|(^|/)\.{1,2}(/|$)|[\\\\:\x00-\x1F])#', $name)
                    && ! isset($files[$name]) && $total <= self::LIMIT && ($stat['encryption_method'] ?? 0) === 0,
                    'Choose a ZIP with unique, relative paths, unencrypted files and at most 50 MiB unpacked.');
                $files[$name] = $stat['size'];
            }
            // Finder and Explorer often zip the enclosing folder. Resolve exactly one
            // common root without extracting a path or merging unrelated designs.
            $files = array_filter($files, static fn ($name) => ! str_starts_with($name, '__MACOSX/')
                && basename($name) !== '.DS_Store', ARRAY_FILTER_USE_KEY);
            $prefix = '';
            $first = (string) array_key_first($files);
            if (str_contains($first, '/')) {
                $candidate = explode('/', $first, 2)[0].'/';
                if (! array_filter(array_keys($files), fn ($name) => ! str_starts_with($name, $candidate))
                    && (isset($files[$candidate.'theme.json']) || array_filter(array_keys($files), fn ($name) => str_starts_with($name, $candidate.'templates/')))) {
                    $prefix = $candidate;
                    $relative = [];
                    foreach ($files as $name => $size) {
                        if ($name !== $prefix) {
                            $relative[substr($name, strlen($prefix))] = $size;
                        }
                    }
                    $files = $relative;
                }
            }
            $read = function (string $name) use ($zip, $files, $prefix): array {
                $this->check(isset($files[$name]) && $files[$name] <= 2097152, 'Missing or oversized '.$name.'.');
                $input = (string) $zip->getFromName($prefix.$name, 2097153);
                $json = json_decode(preg_replace('#^(?:\xEF\xBB\xBF)?\s*(?:/\*.*?\*/)?#s', '', $input), true, 24);
                $this->check(is_array($json) && count($json, COUNT_RECURSIVE) <= 30000, 'Check the JSON or reduce the number of settings in '.$name.'.');

                return $json;
            };
            $native = isset($files['theme.json']);
            if ($native) {
                foreach ($files as $file => $size) {
                    $this->check(in_array($file, ['theme.json', 'assets/'], true) || preg_match('#^assets/[a-zA-Z0-9_.-]+\.(?:jpe?g|png|webp|avif)$#iD', $file), 'Native themes can only contain theme.json and raster images in assets/.');
                }
                $manifest = $read('theme.json');
            } else {
                $manifest = app(ShopifyThemeConversion::class)->convert($site, $files, $read);
            }
            app(WebsiteThemeLibrary::class)->assertCompatible($manifest);
            $resolved = [];
            array_walk_recursive($manifest, function (&$value, $key) use ($site, $actor, $files, $zip, $prefix, &$written, &$resolved) {
                if (! in_array($key, ['image_url', 'logo_url', 'social_image'], true) || $value === '') {
                    return;
                }
                $this->check(is_string($value), 'Invalid photo reference.');
                if (preg_match('#^/images/[a-zA-Z0-9_./-]+$#D', $value) && ! str_contains($value, '..')) {
                    $this->check(is_file(public_path(ltrim($value, '/'))), 'A starter image is missing. Replace '.$value.' or include the photo in assets/.');

                    return;
                }
                $name = substr($value, 6);
                $this->check(str_starts_with($value, 'asset:assets/') && isset($files[$name]) && $files[$name] > 0
                    && $files[$name] <= (int) config('managed_website.media_max_bytes'), 'Use a packaged photo such as asset:assets/cover.jpg or an included starter image.');
                if (! isset($resolved[$name])) {
                    $bytes = $zip->getFromName($prefix.$name, $files[$name] + 1);
                    $this->check(is_string($bytes) && strlen($bytes) === $files[$name], 'The image is incomplete.');
                    $info = @getimagesizefromstring($bytes);
                    $mime = $info['mime'] ?? '';
                    $this->check(isset(self::TYPES[$mime]) && $info[0] * $info[1] <= 40000000 && count($resolved) < 100, 'Use up to 100 JPG, PNG, WebP or AVIF photos, each under 40 megapixels.');
                    $hash = hash('sha256', $bytes);
                    $media = $site->media()->where('tenant_id', $site->tenant_id)->where('checksum', $hash)->first();
                    if (! $media) {
                        app(ManagedWebsiteService::class)->assertTrialMediaCapacity($site, strlen($bytes));
                        abort_unless(config('filesystems.disks.local.driver') === 'local', 503);
                        $path = 'tenant-site-media/'.$site->tenant_id.'/'.Str::uuid().'.'.self::TYPES[$mime];
                        $written[] = $path;
                        abort_unless(Storage::disk('local')->put($path, $bytes), 503);
                        $media = $site->media()->create(['tenant_id' => $site->tenant_id, 'uploaded_by_user_id' => $actor->id,
                            'storage_disk' => 'local', 'storage_path' => $path, 'file_name' => mb_substr(basename($name), 0, 160),
                            'mime_type' => $mime, 'file_size' => strlen($bytes), 'checksum' => $hash, 'kind' => 'image', 'source' => 'upload']);
                    }
                    $resolved[$name] = '/website-media/'.$media->id;
                }
                $value = $resolved[$name];
            });

            return $manifest;
        } finally {
            $zip->close();
        }
    }

    private function check(bool $passed, string $message): void
    {
        if (! $passed) {
            throw ValidationException::withMessages(['theme' => $message]);
        }
    }
}
