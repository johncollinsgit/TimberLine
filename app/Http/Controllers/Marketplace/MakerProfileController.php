<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Maker;
use App\Services\Marketplace\MakerProfile;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MakerProfileController extends Controller
{
    public function edit(Request $request, int $id, MarketplaceAccess $access, MakerProfile $profile)
    {
        $maker = $access->maker($request, $id);
        $viewerId = $access->identity($request)->id;
        $choices = $profile->businessChoices($viewerId, $maker);
        $attachment = $maker->private_details['public_profile']['person_attachment'] ?? null;
        if ($attachment && $attachment['owner_id'] !== $viewerId) {
            $attachment = Arr::only($attachment, ['kind', 'owner_id']);
        }

        return response()->view('marketplace.maker-profile-edit', [
            'maker' => $maker, 'bio' => $profile->biography($maker), 'choices' => $choices,
            'linked' => $profile->featuredBusinesses($maker)->pluck('id')->all(),
            'attachment' => $attachment, 'viewerId' => $viewerId,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, int $id, MarketplaceAccess $access, MakerProfile $profile)
    {
        $access->maker($request, $id);
        $ownerId = $access->identity($request)->id;
        $data = $request->validate([
            'location' => 'nullable|string|max:120', 'experience' => 'nullable|string|max:160',
            'practice' => 'nullable|string|max:600', 'drive' => 'nullable|string|max:600', 'why' => 'nullable|string|max:600',
            'banner' => 'sometimes|required|array:side,focus,height,line,photo',
            'banner.photo' => 'nullable|uuid',
            'banner.side' => 'required_with:banner|in:left,right',
            'banner.focus' => 'required_with:banner|integer|min:0|max:100',
            'banner.height' => 'required_with:banner|integer|min:0|max:100',
            'banner.line' => 'nullable|string|max:76',
            'edit_businesses' => 'nullable|boolean', 'business_ids' => 'nullable|array|max:24', 'business_ids.*' => 'integer|distinct',
        ]);
        DB::transaction(function () use ($id, $data, $ownerId, $profile): void {
            $maker = Maker::whereKey($id)->lockForUpdate()->firstOrFail();
            $details = $maker->private_details ?? [];
            $public = $details['public_profile'] ?? [];
            $public = array_replace($public, Arr::only($data, array_keys(MakerProfile::FIELDS)));
            if (isset($data['banner'])) {
                $photo = $data['banner']['photo'] ?? null;
                if ($photo && ! isset($profile->photos($maker)[$photo])) {
                    throw ValidationException::withMessages(['banner.photo' => 'Choose a photo from your gallery.']);
                }
                $public['banner'] = $data['banner'];
                $public['banner']['line'] ??= '';
            }
            if (! empty($data['edit_businesses'])) {
                $selection = array_map('intval', $data['business_ids'] ?? []);
                if (array_diff($selection, $profile->businessChoices($ownerId, $maker)->modelKeys())) {
                    throw ValidationException::withMessages(['business_ids' => 'Choose an approved business you own.']);
                }
                $public['linked_by'] = $ownerId;
                $public['business_ids'] = $selection;
            }
            $details['public_profile'] = $public;
            $maker->update(['private_details' => $details]);
        });

        return redirect()->route('marketplace.public.maker.profile.edit', $id)->with('status', 'Your maker profile is saved.');
    }
}
