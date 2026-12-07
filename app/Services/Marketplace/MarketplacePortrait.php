<?php

namespace App\Services\Marketplace;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class MarketplacePortrait
{
    public function croppedJpeg(UploadedFile $file): string
    {
        $path = $file->getRealPath();
        [$width, $height] = getimagesize($path);
        if ($width * $height > 16000000 || ! function_exists('imagecreatefromstring')) {
            throw ValidationException::withMessages(['photo' => 'Choose a smaller JPEG, PNG or WebP photo.']);
        }
        $source = @imagecreatefromstring(file_get_contents($path));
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
