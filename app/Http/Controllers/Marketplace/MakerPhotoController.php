<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Maker;
use App\Services\Marketplace\MakerProfile;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MakerPhotoController extends Controller
{
    public function show(string $slug, string $photo, MakerProfile $profile)
    {
        $maker = Maker::where(['slug' => $slug, 'status' => 'approved'])->firstOrFail();

        return $this->image($maker, $photo, $profile, 'no-cache');
    }

    public function preview(Request $request, int $id, string $photo, MarketplaceAccess $access, MakerProfile $profile)
    {
        return $this->image($access->maker($request, $id), $photo, $profile, 'private, no-store');
    }

    private function image(Maker $maker, string $photo, MakerProfile $profile, string $cache)
    {
        abort_unless(isset($profile->photos($maker)[$photo]), 404);
        $disk = Storage::disk('local');
        $path = $this->path($maker->id, $photo);
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, ['Content-Type' => 'image/jpeg', 'Cache-Control' => $cache, 'X-Content-Type-Options' => 'nosniff']);
    }

    public function store(Request $request, int $id, MarketplaceAccess $access)
    {
        $access->maker($request, $id);
        $data = $request->validate(['caption' => 'required|string|max:180',
            'photo' => 'required|file|mimes:jpeg,jpg,png,webp|max:6144|dimensions:max_width=7000,max_height=7000']);
        $path = $request->file('photo')->getRealPath();
        [$width, $height] = getimagesize($path);
        if ($width * $height > 16000000 || ! function_exists('imagecreatefromstring') || ! ($original = @imagecreatefromstring(file_get_contents($path)))) {
            throw ValidationException::withMessages(['photo' => 'Choose a JPEG, PNG or WebP photo under 16 megapixels.']);
        }
        $scale = min(1, 1440 / max($width, $height));
        $w = max(1, (int) round($width * $scale));
        $h = max(1, (int) round($height * $scale));
        $image = imagecreatetruecolor($w, $h);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagecopyresampled($image, $original, 0, 0, 0, 0, $w, $h, $width, $height);
        ob_start();
        imagejpeg($image, null, 85);
        $bytes = ob_get_clean();
        $photo = (string) Str::uuid();
        $disk = Storage::disk('local');
        $target = $this->path($id, $photo);
        abort_unless($disk->put($target, $bytes), 503, 'Your photo could not be saved. Try again.');
        try {
            DB::transaction(function () use ($id, $photo, $data): void {
                $maker = Maker::whereKey($id)->lockForUpdate()->firstOrFail();
                $details = $maker->private_details ?? [];
                $photos = $details['public_profile']['photos'] ?? [];
                if (count($photos) >= 12) {
                    throw ValidationException::withMessages(['photo' => 'Your gallery holds 12 photos. Remove one to add another.']);
                }
                $details['public_profile']['photos'] = [$photo => $data['caption']] + $photos;
                $maker->update(['private_details' => $details]);
            });
        } catch (\Throwable $error) {
            $disk->delete($target);
            throw $error;
        }

        return redirect()->to(route('marketplace.public.maker.profile.edit', $id).'#gallery')->with('status', 'Photo added to your maker page.');
    }

    public function destroy(Request $request, int $id, string $photo, MarketplaceAccess $access)
    {
        $access->maker($request, $id);
        DB::transaction(function () use ($id, $photo): void {
            $maker = Maker::whereKey($id)->lockForUpdate()->firstOrFail();
            $details = $maker->private_details ?? [];
            abort_unless(isset($details['public_profile']['photos'][$photo]), 404);
            unset($details['public_profile']['photos'][$photo]);
            $maker->update(['private_details' => $details]);
        });
        Storage::disk('local')->delete($this->path($id, $photo));

        return redirect()->to(route('marketplace.public.maker.profile.edit', $id).'#gallery')->with('status', 'Photo removed.');
    }

    private function path(int $id, string $photo): string
    {
        return 'marketplace/profile-photos/'.$id.'/'.$photo.'.jpg';
    }
}
