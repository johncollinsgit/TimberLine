<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Identity;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerProfileController extends Controller
{
    public function save(Request $request, MarketplaceAccess $access)
    {
        $identity = $access->identity($request);
        abort_unless($identity, 403);
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'town' => 'nullable|string|max:100',
            'bio' => 'nullable|string|max:320',
            'photo' => 'nullable|file|mimes:jpeg,jpg,png,webp|max:4096|dimensions:max_width=6000,max_height=6000',
            'remove_photo' => 'sometimes|boolean',
        ]);
        $fields = ['town' => $data['town'] ?? null, 'bio' => $data['bio'] ?? null];
        if ($request->hasFile('photo')) {
            $fields['photo'] = $this->portrait($request->file('photo'));
        } elseif ($request->boolean('remove_photo')) {
            $fields['photo'] = null;
        }
        DB::transaction(function () use ($identity, $data, $fields): void {
            $shopper = Identity::whereKey($identity->id)->where('active', true)->lockForUpdate()->firstOrFail();
            $shopper->update(['name' => $data['name']]);
            DB::table('marketplace_customer_profiles')->updateOrInsert(['identity_id' => $shopper->id], $fields);
        });

        return redirect()->to(route('marketplace.public.account').'#profile')->with('status', 'Your profile is saved.');
    }

    public function photo(Request $request, MarketplaceAccess $access)
    {
        $identity = $access->identity($request);
        abort_unless($identity, 403);
        $image = DB::table('marketplace_customer_profiles')->where('identity_id', $identity->id)->value('photo');
        abort_unless($image, 404);

        return response(base64_decode($image), 200, [
            'Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function portrait(UploadedFile $file): string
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
