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
        $choices = $profile->businessChoices($access->identity($request)->id, $maker);

        return response()->view('marketplace.maker-profile-edit', [
            'maker' => $maker, 'bio' => $profile->biography($maker), 'choices' => $choices,
            'linked' => $profile->businesses($maker)->pluck('id')->all(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, int $id, MarketplaceAccess $access, MakerProfile $profile)
    {
        $access->maker($request, $id);
        $ownerId = $access->identity($request)->id;
        $data = $request->validate([
            'location' => 'nullable|string|max:120', 'experience' => 'nullable|string|max:160',
            'practice' => 'nullable|string|max:600', 'drive' => 'nullable|string|max:600', 'why' => 'nullable|string|max:600',
            'edit_businesses' => 'nullable|boolean', 'business_ids' => 'nullable|array|max:24', 'business_ids.*' => 'integer|distinct',
        ]);
        DB::transaction(function () use ($id, $data, $ownerId, $profile): void {
            $maker = Maker::whereKey($id)->lockForUpdate()->firstOrFail();
            $details = $maker->private_details ?? [];
            $public = $details['public_profile'] ?? [];
            $public = array_replace($public, Arr::only($data, array_keys(MakerProfile::FIELDS)));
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
