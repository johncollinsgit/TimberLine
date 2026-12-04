<?php

namespace App\Services\Shipping;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;

final class PlatformRateAccount
{
    public function __construct(private readonly ?string $path = null) {}

    private function file(): string
    {
        return $this->path ?? storage_path('app/everbranch-system/easypost-packing.key');
    }

    /** Used exclusively by the packing rate lookup. Never bind this account to shipments. */
    public function credentials(): ?array
    {
        $file = $this->file();
        if (! is_readable($file)) {
            return null;
        }
        try {
            $key = Crypt::decryptString(File::get($file));
        } catch (DecryptException|\Illuminate\Contracts\Filesystem\FileNotFoundException) {
            return null;
        }

        return ['key' => $key, 'label' => 'Evergrove',
            'fingerprint' => hash_hmac('sha256', 'packing-rates:'.$key, config('app.key'))];
    }

    public function save(#[\SensitiveParameter] string $key): void
    {
        if (! preg_match('/^[A-Za-z0-9_-]{20,255}$/D', $key) || str_starts_with($key, 'EZTK')) {
            throw new InvalidArgumentException('Supply a production EasyPost credential for the platform account.');
        }
        $file = $this->file();
        File::ensureDirectoryExists(dirname($file), 0700);
        File::replace($file, Crypt::encryptString($key), 0600);
    }
}
