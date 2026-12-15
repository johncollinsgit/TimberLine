<?php

namespace App\Services\Marketplace;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class MarketplacePortrait
{
    public function croppedJpeg(UploadedFile $file): string
    {
        return $this->crop($file->get());
    }

    public static function facebookUrl(mixed $value): ?string
    {
        if (! is_string($value) || strlen($value) > 2048 || ! preg_match('~^https://[a-z0-9.-]+\.(?:fbcdn\.net|fbsbx\.com)/~i', $value)) {
            return null;
        }

        return filter_var($value, FILTER_VALIDATE_URL) ?: null;
    }

    public function importFacebook(int $identityId, string $url): void
    {
        $profile = DB::table('marketplace_customer_profiles')->where('identity_id', $identityId);
        if (! self::facebookUrl($url) || (clone $profile)->whereNotNull('photo')->exists()) {
            return;
        }
        try {
            $response = Http::withoutRedirecting()->timeout(3)->withOptions(['stream' => true])->get($url);
            if (! $response->ok()) {
                return;
            }
            $stream = $response->toPsrResponse()->getBody();
            $bytes = \GuzzleHttp\Psr7\Utils::copyToString($stream, 1048577);
            if (strlen($bytes) > 1048576) {
                return;
            }
            $photo = $this->crop($bytes);
        } catch (\Throwable) {
            // A missing or expired optional photo must never prevent sign-in.
            return;
        }

        DB::table('marketplace_customer_profiles')->insertOrIgnore(['identity_id' => $identityId]);
        $profile->whereNull('photo')->update(['photo' => $photo]);
    }

    private function crop(string $bytes): string
    {
        [$width, $height] = @getimagesizefromstring($bytes) ?: [0, 0];
        if (! $width || ! $height || $width * $height > 16000000 || ! function_exists('imagecreatefromstring')) {
            throw ValidationException::withMessages(['photo' => 'Choose a smaller JPEG, PNG or WebP photo.']);
        }
        $source = @imagecreatefromstring($bytes);
        if (! $source) {
            throw ValidationException::withMessages(['photo' => 'This picture could not be opened. Try a JPEG, PNG or WebP photo.']);
        }
        $side = min($width, $height);
        $thumb = imagecreatetruecolor(256, 256);
        imagefilledrectangle($thumb, 0, 0, 255, 255, imagecolorallocate($thumb, 255, 255, 255));
        imagecopyresampled($thumb, $source, 0, 0, intdiv($width - $side, 2), intdiv($height - $side, 2), 256, 256, $side, $side);
        ob_start();
        imagejpeg($thumb, null, 85);

        return base64_encode(ob_get_clean());
    }
}
