<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Operation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class MarketBanners
{
    public const KIND = 'market_banner_photo';

    public const LIMIT = 5;

    /** Called inside the authorized branding transaction, after its revision check. */
    public function save(string $key, int $marketId, array $input, array $current, bool $reset): array
    {
        if (! $reset && ! array_key_exists('banner_count', $input)) {
            return $current;
        }
        $rows = [];
        if (! $reset) {
            $data = Validator::make($input, [
                'banner_count' => 'required|integer|min:0|max:'.self::LIMIT,
                'banners' => 'sometimes|array|list|max:'.self::LIMIT,
                'banners.*' => 'array:id,alt,x,y,file',
                'banners.*.id' => 'nullable|uuid',
                'banners.*.alt' => ['nullable', 'string', 'max:160', 'not_regex:/<[^>]*>/'],
                'banners.*.x' => 'required|integer|between:0,100',
                'banners.*.y' => 'required|integer|between:0,100',
                'banners.*.file' => 'bail|nullable|file|max:5120|mimes:jpeg,jpg,png,webp|extensions:jpeg,jpg,png,webp',
            ], [
                'banners.*.file.*' => 'Choose a PNG, JPG or WebP up to 5 MB.',
                'banners.*.alt.*' => 'Describe each photo in up to 160 characters of plain text.',
            ])->validate();
            $rows = $data['banners'] ?? [];
            if (count($rows) !== (int) $data['banner_count']) {
                throw ValidationException::withMessages(['banners' => 'A photo is missing. Select your photos again before saving.']);
            }
        }

        $remaining = array_column($current, null, 'id');
        $result = [];
        foreach ($rows as $row) {
            $id = $row['id'] ?? null;
            $file = $row['file'] ?? null;
            if ($id && ! $file && isset($remaining[$id])) {
                // Existing photos may be referenced exactly once, only by their original design.
                unset($remaining[$id]);
            } elseif (! $id && $file) {
                $id = (string) Str::uuid();
                Operation::create(['kind' => self::KIND, 'uuid' => $id, 'subject_id' => $marketId, 'status' => 'saved',
                    'payload' => ['key' => $key, 'jpeg' => base64_encode($this->reencode($file))]]);
            } else {
                throw ValidationException::withMessages(['banners' => 'Refresh this design and choose your photos again.']);
            }
            $result[] = ['id' => $id, 'alt' => Str::squish($row['alt'] ?? ''), 'x' => (int) $row['x'], 'y' => (int) $row['y']];
        }

        if ($remaining) {
            Operation::where('kind', self::KIND)->where('subject_id', $marketId)->whereIn('uuid', array_keys($remaining))->delete();
        }

        return $result;
    }

    public function display(array $rows): array
    {
        $route = request()->routeIs('marketplace.operator.*') ? 'marketplace.operator.banner' : 'marketplace.public.banner';

        return array_map(fn ($row) => [...$row, 'src' => route($route, $row['id'])], $rows);
    }

    /** Discard source metadata and original bytes. The display crop remains adjustable after saving. */
    private function reencode(UploadedFile $file): string
    {
        $bytes = $file->get();
        [$width, $height, $type] = @getimagesizefromstring($bytes) ?: [0, 0, null];
        if (! in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
            || ! $width || ! $height || $width * $height > 16000000 || max($width, $height) > 12000
            || ! function_exists('imagecreatefromstring') || ! ($source = @imagecreatefromstring($bytes))) {
            throw ValidationException::withMessages(['banners' => 'Choose a readable PNG, JPG or WebP up to 16 megapixels.']);
        }

        $scale = min(1, 1600 / $width, 1200 / $height);
        do {
            $w = max(1, (int) round($width * $scale));
            $h = max(1, (int) round($height * $scale));
            $target = imagecreatetruecolor($w, $h);
            imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
            imagecopyresampled($target, $source, 0, 0, 0, 0, $w, $h, $width, $height);
            ob_start();
            try {
                imagejpeg($target, null, 85);
                $jpeg = ob_get_contents();
            } finally {
                ob_end_clean();
            }
            $scale *= 0.8;
        } while (strlen($jpeg) > 480 * 1024);

        if (! $jpeg) {
            throw ValidationException::withMessages(['banners' => 'This photo could not be saved. Choose another image.']);
        }

        return $jpeg;
    }
}
