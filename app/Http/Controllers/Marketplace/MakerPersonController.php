<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Services\Marketplace\MakerCommunity;
use App\Services\Marketplace\MakerProfile;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplacePortrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MakerPersonController extends Controller
{
    public function save(Request $request, int $id, MarketplaceAccess $access, MakerProfile $profile, MarketplacePortrait $portrait)
    {
        $identity = $access->identity($request);
        abort_unless($identity, 403);
        $access->maker($request, $id);
        $data = $request->validate([
            'mode' => 'required|in:off,page,card', 'page_id' => 'exclude_unless:mode,page|required|integer',
            'public_name' => 'exclude_unless:mode,card|required|string|max:100', 'introduction' => 'exclude_unless:mode,card|nullable|string|max:320',
            'photo' => 'exclude_unless:mode,card|nullable|file|mimes:jpeg,jpg,png,webp|max:4096|dimensions:max_width=6000,max_height=6000',
            'remove_photo' => 'exclude_unless:mode,card|sometimes|boolean',
        ]);
        $newPhoto = isset($data['photo']) ? $portrait->croppedJpeg($data['photo']) : null;
        DB::transaction(function () use ($id, $identity, $profile, $data, $newPhoto) {
            $business = Maker::whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless(Membership::where(['maker_id' => $id, 'identity_id' => $identity->id, 'role' => 'owner', 'active' => true])
                ->whereHas('identity', fn ($q) => $q->where('active', true))->lockForUpdate()->first(), 403);
            $details = $business->private_details ?? [];
            $public = $details['public_profile'] ?? [];
            $last = $public['person_attachment'] ?? [];
            unset($public['person_attachment']);
            if ($data['mode'] === 'page') {
                $pageId = (int) $data['page_id'];
                if (! $profile->businessChoices($identity->id, $business)->contains('id', $pageId)) {
                    throw ValidationException::withMessages(['page_id' => 'Choose an approved public page you own.']);
                }
                $public['person_attachment'] = ['kind' => 'page', 'owner_id' => $identity->id, 'page_id' => $pageId];
            } elseif ($data['mode'] === 'card') {
                $ownCard = ($last['kind'] ?? null) === 'card' && ($last['owner_id'] ?? null) === $identity->id;
                $photo = $ownCard && empty($data['remove_photo']) ? ($last['photo'] ?? null) : null;
                $public['person_attachment'] = ['kind' => 'card', 'owner_id' => $identity->id, 'key' => $ownCard ? $last['key'] : (string) Str::uuid(),
                    'name' => $data['public_name'], 'introduction' => $data['introduction'] ?? null, 'photo' => $newPhoto ?? $photo];
            }
            $details['public_profile'] = $public;
            $business->update(['private_details' => $details]);
        }, 3);

        return redirect()->route('marketplace.public.maker.profile.edit', $id)->withFragment('person-profile')->with('status', 'Your person profile choice is saved.');
    }

    public function show(string $slug, string $key, MakerProfile $profile, MakerCommunity $community)
    {
        [$maker, $card, $viewer] = $this->publishedCard($slug, $key, $profile);
        $showProfile = $community->affiliatedPeople($maker, $viewer)->has($card['owner_id']);

        return response()->view('marketplace.person', compact('maker', 'card', 'showProfile'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function photo(string $slug, string $key, MakerProfile $profile)
    {
        [, $card] = $this->publishedCard($slug, $key, $profile);
        abort_unless(! empty($card['photo']), 404);

        return response(base64_decode($card['photo']), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function publishedCard(string $slug, string $key, MakerProfile $profile): array
    {
        $maker = Maker::where(['slug' => $slug, 'status' => 'approved'])->firstOrFail();
        $viewer = app(MarketplaceAccess::class)->identity(request());
        $card = $profile->personAttachment($maker, $viewer);
        abort_unless(($card['kind'] ?? null) === 'card' && $card['key'] === $key, 404);

        return [$maker, $card, $viewer];
    }
}
