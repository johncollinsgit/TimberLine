<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Identity;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplacePortrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerProfileController extends Controller
{
    public function save(Request $request, MarketplaceAccess $access)
    {
        $identity = $access->identity($request);
        abort_unless($identity, 403);
        $editingInterests = $request->boolean('interest_picker') || $request->has('interests');
        $available = $editingInterests ? app(\App\Services\Marketplace\MarketplaceShopCategories::class)->menu($identity)->keys()->all() : [];
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'town' => 'nullable|string|max:100',
            'bio' => 'nullable|string|max:320',
            'photo' => 'nullable|file|mimes:jpeg,jpg,png,webp|max:4096|dimensions:max_width=6000,max_height=6000',
            'interest_picker' => 'sometimes|boolean',
            'interests' => 'sometimes|array|max:24',
            'interests.*' => ['string', 'distinct', \Illuminate\Validation\Rule::in($available)],
            'remove_photo' => 'sometimes|boolean',
        ]);
        $fields = ['town' => $data['town'] ?? null, 'bio' => $data['bio'] ?? null];
        if ($request->hasFile('photo')) {
            $fields['photo'] = app(MarketplacePortrait::class)->croppedJpeg($request->file('photo'));
        } elseif ($request->boolean('remove_photo')) {
            $fields['photo'] = null;
        }
        DB::transaction(function () use ($identity, $data, $fields, $editingInterests, $available): void {
            $shopper = Identity::whereKey($identity->id)->where('active', true)->lockForUpdate()->firstOrFail();
            if ($editingInterests) {
                // An empty collection can return. Keep preferences the shopper could not see.
                $saved = DB::table('marketplace_customer_profiles')->where('identity_id', $shopper->id)->value('interests');
                $hidden = array_diff(json_decode($saved ?? '[]', true) ?? [], $available);
                $fields['interests'] = json_encode(array_slice(array_merge($data['interests'] ?? [], $hidden), 0, 24), JSON_THROW_ON_ERROR);
            }
            $shopper->update(['name' => $data['name']]);
            DB::table('marketplace_customer_profiles')->updateOrInsert(['identity_id' => $shopper->id], $fields);
        });

        return redirect()->to(route('marketplace.public.account').'#profile')->with('status', 'Your profile is saved.');
    }

    public function saveTown(Request $request, MarketplaceAccess $access)
    {
        $identity = $access->identity($request);
        abort_unless($identity, 403);
        $destination = route('marketplace.public.stories', ['feed' => 'following', 'find' => 1]).'#local-town';
        $legacy = $request->routeIs('marketplace.public.account.profile.town');
        if ($legacy) {
            $request->merge(['action' => 'save']);
        }
        try {
            $data = $request->validateWithBag($legacy ? 'nearby' : 'followingTown', [
                'action' => 'required|in:save,clear',
                'town' => 'exclude_unless:action,save|required|string|max:100',
            ]);
        } catch (ValidationException $error) {
            throw $legacy ? $error : $error->redirectTo($destination);
        }

        DB::transaction(function () use ($identity, $data): void {
            $shopper = Identity::whereKey($identity->id)->where('active', true)->lockForUpdate()->firstOrFail();
            DB::table('marketplace_customer_profiles')->updateOrInsert(
                ['identity_id' => $shopper->id],
                ['town' => $data['action'] === 'save' ? trim($data['town']) : null],
            );
        });

        if ($legacy) {
            return redirect()->route('marketplace.public.stories', ['feed' => 'following', 'find' => 1])
                ->withFragment('feed')->with('status', 'Town saved.');
        }

        return redirect()->to($destination)->with('status', $data['action'] === 'save' ? 'Town saved for suggestions.' : 'Town cleared.');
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
}
