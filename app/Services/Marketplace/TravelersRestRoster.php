<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/** The caller verifies TR access. Directory edits never approve sellers or change a dated booking. */
final class TravelersRestRoster
{
    public const CATEGORIES = ['Farm & garden', 'Handmade', 'Food & drink', 'Food trucks'];

    public function save(array $data, ?int $identityId = null, ?int $userId = null): void
    {
        abort_unless($identityId > 0 || $userId > 0, 403);
        $publicLink = static function ($attribute, $value, $fail) {
            if (! ShopImportWebsite::url($value, true)) {
                $fail('Enter a public HTTPS address.');
            }
        };
        $adding = ($data['action'] ?? null) === 'add';
        $plain = ['string', 'not_regex:/[<>]/'];
        $input = Validator::make($data, [
            'action' => 'required|in:add,edit,remove,restore',
            'maker_id' => [$adding ? 'nullable' : 'required', 'integer', 'min:1'],
            'name' => [$adding ? 'required_without:maker_id' : 'sometimes', 'nullable', ...$plain, 'max:160'],
            'sub' => ['nullable', ...$plain, 'max:100'],
            'detail' => ['nullable', ...$plain, 'max:1000'],
            'cat' => [$adding ? 'required' : 'sometimes', Rule::in(self::CATEGORIES)],
            'url' => ['bail', 'nullable', 'string', 'max:1000', $publicLink],
            'photo' => ['bail', 'nullable', 'string', 'max:1000', $publicLink],
            'confirmed' => 'accepted_if:action,remove',
            'invitation_email' => ['nullable', 'email:rfc', 'max:254'],
            'clear_invitation_email' => 'sometimes|boolean',
        ])->validate();

        DB::transaction(function () use ($input, $identityId, $userId, $adding) {
            $action = $input['action'];
            $maker = empty($input['maker_id']) ? $this->placeholder($input) : Maker::query()
                ->when($adding, fn ($query) => $query->where('status', 'approved'))
                ->lockForUpdate()->findOrFail($input['maker_id']);
            $entry = Operation::where('kind', TravelersRest::ENTRY)->where('subject_id', $maker->id)->lockForUpdate()->first();
            if ($adding) {
                if ($entry) {
                    throw ValidationException::withMessages(['maker_id' => $entry->status === 'removed'
                        ? 'Restore this maker from the removed list.' : 'This maker is already listed.']);
                }
                $entry = $this->newEntry($maker, $userId);
            } else {
                abort_unless($entry, 404);
                abort_unless($entry->status === ($action === 'restore' ? 'removed' : 'listed'), 409, 'Refresh the directory before continuing.');
            }

            if ($action === 'remove') {
                $this->guardClaim($maker);
                $entry->status = 'removed';
            } elseif ($action === 'restore') {
                abort_unless(in_array($maker->status, ['unclaimed', 'pending', 'approved'], true), 409);
                $this->checkDirectoryName($maker);
                $entry->status = 'listed';
            } else {
                $row = $entry->payload;
                if ($action === 'edit' && filled($input['name'] ?? null) && Str::squish($input['name']) !== $maker->name) {
                    abort_unless($maker->status === 'unclaimed' && ! $maker->tenant_id && ! $maker->connected_by
                        && str_starts_with($maker->slug, 'tr-') && ! $maker->memberships()->exists(), 403);
                    $this->guardClaim($maker);
                    $maker->update(['name' => $this->uniqueName($input['name'], $maker->id)]);
                }
                if (filled($input['invitation_email'] ?? null) || ! empty($input['clear_invitation_email'])) {
                    abort_unless($maker->status === 'unclaimed' && ! $maker->tenant_id && ! $maker->connected_by && ! $maker->memberships()->exists(), 403);
                    $this->guardClaim($maker);
                    $details = $maker->private_details ?? [];
                    unset($details['directory_invitation_email']);
                    if (empty($input['clear_invitation_email'])) {
                        $details['directory_invitation_email'] = strtolower(trim($input['invitation_email']));
                    }
                    $maker->forceFill(['private_details' => $details])->save();
                }
                $row['name'] = $maker->name;
                foreach (['sub', 'detail', 'cat', 'url'] as $field) {
                    if (array_key_exists($field, $input)) {
                        $row[$field] = trim($input[$field] ?? '');
                    }
                }
                if (filled($input['photo'] ?? null)) {
                    $row['photo'] = trim($input['photo']);
                }
                $entry->payload = $row;
            }
            $entry->save();
            Audit::create(['identity_id' => $identityId, 'actor_user_id' => $userId, 'subject_id' => $maker->id,
                'action' => 'tr.roster_'.$action, 'details' => ['entry' => $entry->id, 'status' => $entry->status]]);
        }, 3);
    }

    private function guardClaim(Maker $maker): void
    {
        if (Operation::where(['kind' => TravelersRest::CLAIM, 'subject_id' => $maker->id, 'status' => 'requested'])->lockForUpdate()->exists()) {
            throw ValidationException::withMessages(['maker_id' => 'A claim is under review. Finish that review before renaming or removing this maker.']);
        }
    }

    private function uniqueName(string $value, ?int $except = null): string
    {
        $name = Str::squish($value);
        if (! Str::slug($name) || Maker::whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($name)])
            ->when($except, fn ($q) => $q->whereKeyNot($except))->lockForUpdate()->exists()) {
            throw ValidationException::withMessages(['name' => 'Choose an existing maker or enter a unique business name.']);
        }

        return $name;
    }

    private function checkDirectoryName(Maker $maker): void
    {
        $listed = Operation::where('kind', TravelersRest::ENTRY)->select('subject_id');
        if (Maker::whereKeyNot($maker->id)->whereIn('id', $listed)
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($maker->name))])->lockForUpdate()->exists()) {
            throw ValidationException::withMessages(['maker_id' => 'A directory entry already uses this business name. Check the listed and removed makers.']);
        }
    }

    private function placeholder(array $input): Maker
    {
        $name = $this->uniqueName($input['name']);
        $slug = 'tr-'.substr(Str::slug($name), 0, 135).'-'.substr(hash('sha256', mb_strtolower($name)), 0, 12);
        if (Maker::where('slug', $slug)->lockForUpdate()->exists()) {
            throw ValidationException::withMessages(['name' => 'A listing already exists for this business.']);
        }

        return Maker::create(['slug' => $slug, 'name' => $name, 'city' => '', 'story' => $input['detail'] ?? '',
            'image_url' => $input['photo'] ?? null, 'status' => 'unclaimed']);
    }

    private function newEntry(Maker $maker, ?int $userId): Operation
    {
        $this->checkDirectoryName($maker);
        $photo = $maker->avatarUrl();
        $key = 'roster/'.$maker->id;
        $row = [
            'i' => 1000000 + $maker->id, 'name' => $maker->name, 'slug' => $maker->slug, 'cat' => '',
            'sub' => '', 'detail' => '', 'dates' => [], 'url' => '',
            'photo' => $photo && (str_starts_with($photo, '/images/') || ShopImportWebsite::url($photo, true)) ? $photo : '',
        ];

        // An organizer might list a legacy maker before the first import. Keep the original booth ID and seed key.
        $source = json_decode(file_get_contents(resource_path('data/marketplace/tr-directory.json')), true, flags: JSON_THROW_ON_ERROR);
        foreach ($source as $original) {
            if (strcasecmp($original['name'], $maker->name) !== 0 && ! in_array($maker->slug, [$original['slug'], 'tr-'.$original['slug']], true)) {
                continue;
            }
            if ($original['i'] === 64 && $maker->slug !== $original['slug']) {
                throw ValidationException::withMessages(['name' => 'Select the existing Modern Forestry maker.']);
            }
            $key = '2026/'.$original['slug'];
            $row = $original;
            break;
        }
        $uuid = Uuid::uuid5(Uuid::NAMESPACE_URL, 'marketsandmakers.com/Tr/'.$key)->toString();
        if (Operation::where('uuid', $uuid)->lockForUpdate()->exists()) {
            throw ValidationException::withMessages(['name' => 'This maker already has a directory entry. Check the listed and removed makers.']);
        }

        return new Operation(['kind' => TravelersRest::ENTRY, 'status' => 'listed', 'subject_id' => $maker->id,
            'uuid' => $uuid, 'actor_user_id' => $userId, 'payload' => $row]);
    }
}
