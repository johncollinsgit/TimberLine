<?php

namespace App\Services\Marketplace;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class CommunityPhotos
{
    public function jpeg(UploadedFile $file): string
    {
        $path = $file->getRealPath();
        [$width, $height] = getimagesize($path);
        if ($width * $height > 16000000 || ! function_exists('imagecreatefromstring')) {
            throw ValidationException::withMessages(['photo' => 'Choose a smaller JPEG, PNG, or WebP photo.']);
        }
        $source = @imagecreatefromstring(file_get_contents($path));
        if (! $source) {
            throw ValidationException::withMessages(['photo' => 'This picture could not be opened.']);
        }

        // Only the resized JPEG pixels and the author's description leave this process.
        $scale = min(1, 1280 / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));
        $target = imagecreatetruecolor($targetWidth, $targetHeight);
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
        ob_start();
        imagejpeg($target, null, 82);

        return base64_encode(ob_get_clean());
    }
}
