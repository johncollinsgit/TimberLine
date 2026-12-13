<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

class ShopIntake
{
    public function preview(Identity $owner, array $source): string
    {
        $token = (string) Str::uuid();
        $content = Crypt::encrypt($source);
        // Keep short-lived previews bounded even on cache backends with small value limits.
        if (strlen($content) > 800000) {
            $content = Crypt::encrypt([...$source, 'items' => []]);
        }
        Cache::put($this->key($owner, $token), $content, now()->addMinutes(20));

        return $token;
    }

    public function read(Identity $owner, mixed $token): ?array
    {
        if (! is_string($token) || ! Str::isUuid($token)) {
            return null;
        }
        $value = Cache::get($this->key($owner, $token));

        return $value ? Crypt::decrypt($value) : null;
    }

    public function forget(Identity $owner, string $token): void
    {
        Cache::forget($this->key($owner, $token));
    }

    private function key(Identity $owner, string $token): string
    {
        return 'mm-intake:'.$owner->id.':'.$token;
    }

    public function draft(Maker $maker): Operation
    {
        return Operation::firstOrNew(['uuid' => (string) Uuid::uuid5(Uuid::NAMESPACE_URL, 'markets-and-makers/bring/'.$maker->id),
            'subject_id' => $maker->id, 'kind' => 'mm_bring_draft']);
    }

    public function stage(Operation $draft, array $source, Maker $maker): void
    {
        $category = $maker->private_details['bring_category'] ?? null;
        if ($category && in_array($source['type'], ['website', 'csv'], true)) {
            foreach ($source['items'] as $index => $item) {
                if ($item['category'] === 'Locally made') {
                    $source['items'][$index]['category'] = $category;
                }
            }
        }
        $draft->fill(['status' => 'draft', 'payload' => $source, 'result' => [
            'revision' => (string) Str::uuid(), 'selected' => [], 'future' => false,
        ]])->save();
    }
}
