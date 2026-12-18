<?php

namespace App\Services\Marketing;

use App\Models\MarketingProfile;
use App\Models\Tenant;
use App\Support\Marketing\MarketingIdentityNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Contacts only. Never infer marketing consent, rewards or verified shopper identity. */
final class StoreContacts
{
    private const FIELDS = ['first_name', 'last_name', 'email', 'phone', 'notes'];

    public function __construct(private MarketingIdentityNormalizer $normalizer) {}

    public function contact(array $values): array
    {
        $data = Validator::make($values, [
            'first_name' => 'nullable|string|max:120',
            'last_name' => 'nullable|string|max:120',
            'email' => 'nullable|string|email|max:255|required_without:phone',
            'phone' => 'nullable|string|max:40|required_without:email',
            'notes' => 'nullable|string|max:4000',
        ], ['required_without' => 'Enter an email address or a phone number.'])->validate();

        $email = $this->normalizer->normalizeEmail($data['email'] ?? null);
        $phone = $this->normalizer->normalizePhone($data['phone'] ?? null);
        if (filled($data['email'] ?? null) && ! $email) {
            throw ValidationException::withMessages(['email' => 'Check the email address.']);
        }
        if (filled($data['phone'] ?? null) && ! $phone) {
            throw ValidationException::withMessages(['phone' => 'Enter a 10-digit phone number, with an optional +1.']);
        }

        return array_replace(array_fill_keys(self::FIELDS, null), $data, ['normalized_email' => $email, 'normalized_phone' => $phone]);
    }

    public function matches(int $tenantId, array $contact, ?int $except = null): Collection
    {
        $email = $contact['normalized_email'];
        $phone = $contact['normalized_phone'];
        if (! $email && ! $phone) {
            return collect();
        }

        return MarketingProfile::query()->forTenantId($tenantId)
            ->when($except, fn ($q) => $q->whereKeyNot($except))
            ->where(function ($query) use ($email, $phone) {
                if ($email) {
                    $query->where('normalized_email', $email)->orWhereRaw('LOWER(TRIM(email)) = ?', [$email]);
                }
                if ($phone) {
                    $variants = $this->normalizer->phoneMatchCandidates($phone);
                    $query->orWhereIn('normalized_phone', $variants)->orWhereIn('phone', $variants);
                }
            })->orderBy('id')->limit(5)->get(['id', 'first_name', 'last_name', 'email', 'phone', 'archived_at']);
    }

    private function key(int $tenantId, int $actorId, string $token): string
    {
        return "store_contacts:{$tenantId}:{$actorId}:{$token}";
    }

    public function preview(UploadedFile $file, int $tenantId, int $actorId): array
    {
        $handle = fopen($file->getRealPath(), 'rb');
        try {
            $head = fgetcsv($handle, null, ',', '"', '');
            $columns = array_map(fn ($header) => Str::slug(trim((string) $header, "\xEF\xBB\xBF \t"), '_'), $head ?: []);
            $columns = array_map(fn ($field) => match ($field) {
                'note' => 'notes', 'phone_number' => 'phone', 'email_address' => 'email', default => $field,
            }, $columns);
            $recognized = array_intersect($columns, self::FIELDS);
            if (! array_intersect(['email', 'phone'], $recognized) || count($recognized) !== count(array_unique($recognized))) {
                throw ValidationException::withMessages(['file' => 'Include an Email or Phone column and use each heading once.']);
            }
            $rows = $ready = $seen = [];
            $line = 1;
            while (($record = fgetcsv($handle, null, ',', '"', '')) !== false) {
                $line++;
                if ($record === [null]) {
                    continue;
                }
                if (count($rows) >= 500) {
                    throw ValidationException::withMessages(['file' => 'Split your file into batches of up to 500 customers.']);
                }
                $values = [];
                foreach ($recognized as $index => $key) {
                    $value = trim((string) ($record[$index] ?? ''));
                    // Reverse our spreadsheet-safe prefix only on a potentially active cell.
                    $values[$key] = $value === '' ? null : preg_replace("/^'(?=[=+@-])/", '', $value);
                }
                $reason = null;
                $existing = null;
                if (count($record) !== count($columns) || ! mb_check_encoding($record, 'UTF-8')) {
                    $reason = 'Check the column count and UTF-8 encoding.';
                    $values = [];
                } else {
                    try {
                        $contact = $this->contact($values);
                        $keys = array_filter([$contact['normalized_email'], $contact['normalized_phone']]);
                        $duplicate = array_intersect_key($seen, array_flip($keys));
                        if ($duplicate) {
                            $reason = 'Matches row '.reset($duplicate).'.';
                        } elseif ($existing = $this->matches($tenantId, $contact)->first()) {
                            $reason = $existing->archived_at ? 'Archived customer' : 'Existing customer';
                        } else {
                            $ready[] = $contact;
                            foreach ($keys as $key) {
                                $seen[$key] = $line;
                            }
                        }
                    } catch (ValidationException $error) {
                        $reason = collect($error->errors())->flatten()->first();
                    }
                }
                $rows[] = compact('line', 'values', 'reason', 'existing');
            }
        } finally {
            fclose($handle);
        }
        if (! $rows) {
            throw ValidationException::withMessages(['file' => 'Add at least one customer below the heading row.']);
        }
        $token = (string) Str::uuid();
        if ($ready && ! Cache::put($this->key($tenantId, $actorId, $token), Crypt::encrypt($ready), now()->addMinutes(15))) {
            throw ValidationException::withMessages(['file' => 'Unable to save this preview. Try a smaller file.']);
        }

        return ['rows' => $rows, 'count' => count($ready), 'token' => $token,
            'ignored' => array_values(array_diff($columns, self::FIELDS))];
    }

    public function commit(int $tenantId, int $actorId, string $token, callable $create): int
    {
        $key = $this->key($tenantId, $actorId, $token);
        $count = DB::transaction(function () use ($tenantId, $key, $create) {
            Tenant::query()->lockForUpdate()->findOrFail($tenantId);
            $preview = Cache::get($key);
            if (! $preview) {
                throw ValidationException::withMessages(['file' => 'This preview expired or was already used. Upload your file again.']);
            }
            $contacts = Crypt::decrypt($preview);
            foreach ($contacts as $contact) {
                if ($this->matches($tenantId, $contact)->isNotEmpty()) {
                    throw ValidationException::withMessages(['file' => 'A customer now matches a saved contact. Nothing was added. Review the file again.']);
                }
                $create($contact);
            }

            return count($contacts);
        });
        Cache::forget($key);

        return $count;
    }

    public function export(Builder $query): StreamedResponse
    {
        return response()->streamDownload(function () use ($query) {
            $stream = fopen('php://output', 'wb');
            fputcsv($stream, ['First Name', 'Last Name', 'Email', 'Phone', 'Notes'], ',', '"', '');
            foreach ($query->reorder()->lazyById(500) as $profile) {
                $values = array_map(function ($field) use ($profile) {
                    $value = (string) $profile->$field;

                    return preg_match('/^[\s\x00-\x1f]*[=+@-]/u', $value) ? "'".ltrim($value) : $value;
                }, self::FIELDS);
                fputcsv($stream, $values, ',', '"', '');
            }
            fclose($stream);
        }, 'customers.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
