<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Operation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

final class MarketBranding
{
    private const KIND = 'market_branding';

    private const HEX = '/^#[0-9a-fA-F]{6}$/D';

    private function uuid(string $key): string
    {
        abort_unless(preg_match('/^(market:[1-9][0-9]*|venue:[a-z0-9-]+)$/D', $key), 404);

        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'marketsandmakers.com/market-branding/'.$key)->toString();
    }

    /** Check the requested dates in batches without loading the encrypted logo data. */
    public function customDates(array $ids): array
    {
        $keys = [];
        foreach ($ids as $id) {
            if ((is_int($id) || is_string($id)) && filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
                $keys[$this->uuid('market:'.(int) $id)] = (int) $id;
            }
        }

        $result = [];
        foreach (array_chunk($keys, 500, true) as $batch) {
            $rows = Operation::where('kind', self::KIND)->where('status', 'saved')
                ->whereIn('uuid', array_keys($batch))->pluck('subject_id', 'uuid');
            foreach ($batch as $uuid => $id) {
                if ((int) $rows->get($uuid) === $id) {
                    $result[] = $id;
                }
            }
        }

        return $result;
    }

    public function get(string $key, string $defaultColor = '#14392e', ?string $defaultLogo = null): array
    {
        $row = Operation::where('uuid', $this->uuid($key))->where('kind', self::KIND)->where('status', 'saved')->first();
        $data = $row?->payload;
        if (($data['key'] ?? null) !== $key) {
            $data = null;
        }

        return [
            ...$this->palette($data['color'] ?? $defaultColor),
            'logo' => isset($data['logo']) ? 'data:image/png;base64,'.$data['logo'] : $defaultLogo,
            'fallback_logo' => $defaultLogo,
            'banners' => app(MarketBanners::class)->display($data['banners'] ?? []),
            'visit' => $data['visit'] ?? [],
            'display_name' => $data['display_name'] ?? '',
            'about' => $data['about'] ?? '',
            'has_logo' => isset($data['logo']),
            'custom' => $data !== null,
            'source_id' => $data ? (int) $row->subject_id : null,
            'revision' => $data['revision'] ?? '',
        ];
    }

    /** The controller derives the scope from the authorized market, never from submitted fields. */
    public function save(string $key, int $marketId, array $input, ?int $identityId = null, ?int $userId = null): void
    {
        abort_unless($marketId >= 0 && ($identityId > 0 || $userId > 0), 403);
        $uuid = $this->uuid($key);
        abort_if(str_starts_with($key, 'market:') && $key !== 'market:'.$marketId, 403);
        if (is_string($input['display_name'] ?? null)) {
            $input['display_name'] = Str::squish($input['display_name']);
        }
        $data = Validator::make($input, [
            'revision' => 'nullable|uuid',
            'reset' => 'sometimes|boolean',
            'color' => ['exclude_if:reset,1', 'sometimes', 'required', 'string', 'regex:'.self::HEX],
            'display_name' => ['exclude_if:reset,1', 'nullable', 'string', 'max:100', 'not_regex:/[<>[:cntrl:]]/'],
            'visit' => 'exclude_if:reset,1|sometimes|array:parking,access,restrooms,pets',
            'visit.*' => ['exclude_if:reset,1', 'nullable', 'string', 'max:200', 'not_regex:/[<>]/'],
            'about' => ['exclude_if:reset,1', 'nullable', 'string', 'max:600', 'not_regex:/<[^>]*>/'],
            'remove_logo' => 'exclude_if:reset,1|sometimes|boolean',
            'logo' => 'exclude_if:reset,1|bail|nullable|file|max:3072|mimes:jpg,jpeg,png,webp|extensions:jpg,jpeg,png,webp|prohibited_if:remove_logo,1',
        ], [
            'color.regex' => 'Use a color like #14392e.',
            'display_name.not_regex' => 'Use plain text for the display name.',
            'visit.*.max' => 'Keep each visitor note to 200 characters or fewer.',
            'visit.*.not_regex' => 'Use plain text for visitor notes.',
            'about.not_regex' => 'Use plain text in the welcome message.',
            'logo.prohibited_if' => 'Choose a new logo or remove the current one.',
            'logo.max' => 'Choose a logo up to 3 MB.',
        ])->validate();
        $logo = isset($data['logo']) ? $this->logo($data['logo']) : null;

        DB::transaction(function () use ($key, $marketId, $identityId, $userId, $uuid, $data, $logo, $input) {
            $row = Operation::where('uuid', $uuid)->lockForUpdate()->first();
            abort_if($row && $row->kind !== self::KIND, 409);
            $payload = $row?->payload ?? ['key' => $key];
            abort_if(($payload['key'] ?? null) !== $key, 409);
            if (array_key_exists('revision', $data) && (string) $data['revision'] !== ($payload['revision'] ?? '')) {
                throw ValidationException::withMessages(['revision' => 'This page has changed. Reload before saving your edits.']);
            }

            $reset = $data['reset'] ?? false;
            // A public cancellation also closes applications. Changing or clearing it needs the same authority.
            if ($identityId && ($reset || array_key_exists('notice_text', $input))) {
                $current = app(MarketNotices::class)->editable($key);
                if (($input['notice_type'] ?? null) === 'cancelled' || ($current['type'] ?? null) === 'cancelled') {
                    abort_unless($marketId && app(MarketSeries::class)->canCancel(Identity::findOrFail($identityId), Market::findOrFail($marketId)), 403,
                        'An administrator or a coordinator with cancellation access must update this closure.');
                }
            }
            $payload['banners'] = app(MarketBanners::class)->save($key, $marketId, $input, $payload['banners'] ?? [], (bool) $reset);
            app(MarketNotices::class)->save($key, $marketId, $input, (bool) $reset);
            if ($reset) {
                $row?->delete();
            } else {
                if (isset($data['visit'])) {
                    $payload['visit'] = array_replace($payload['visit'] ?? [], array_map(
                        fn ($value) => Str::squish((string) $value), $data['visit']
                    ));
                }
                if (isset($data['color'])) {
                    $payload['color'] = strtolower($data['color']);
                }
                if (array_key_exists('display_name', $data)) {
                    if (filled($data['display_name'])) {
                        $payload['display_name'] = $data['display_name'];
                    } else {
                        unset($payload['display_name']);
                    }
                }
                if (array_key_exists('about', $data)) {
                    $payload['about'] = trim((string) $data['about']);
                }
                if ($data['remove_logo'] ?? false) {
                    unset($payload['logo']);
                } elseif ($logo !== null) {
                    $payload['logo'] = $logo;
                }
                $payload['revision'] = (string) Str::uuid();
                $row ??= new Operation(['uuid' => $uuid, 'kind' => self::KIND]);
                $row->fill(['status' => 'saved', 'subject_id' => $marketId, 'actor_user_id' => $userId, 'payload' => $payload])->save();
            }

            Audit::create(['subject_id' => $marketId, 'actor_user_id' => $userId, 'identity_id' => $identityId,
                'action' => $reset ? 'market.branding_reset' : 'market.branding_saved',
                'details' => ['key' => $key, 'has_logo' => ! $reset && isset($payload['logo'])]]);
        }, 3);
    }

    /** Only re-encoded pixels enter the encrypted settings. Fit wide logos without cropping or upscaling. */
    private function logo(UploadedFile $upload): string
    {
        $bytes = $upload->get();
        [$width, $height, $type] = @getimagesizefromstring($bytes) ?: [0, 0, null];
        if (! in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
            || ! $width || ! $height || $width * $height > 12000000
            || ! function_exists('imagecreatefromstring') || ! ($source = @imagecreatefromstring($bytes))) {
            throw ValidationException::withMessages(['logo' => 'Choose a readable PNG, JPEG or WebP up to 12 megapixels.']);
        }

        $scale = min(1, 384 / max($width, $height));
        do {
            $w = max(1, (int) round($width * $scale));
            $h = max(1, (int) round($height * $scale));
            $target = imagecreatetruecolor($w, $h);
            imagealphablending($target, false);
            imagesavealpha($target, true);
            imagecopyresampled($target, $source, 0, 0, 0, 0, $w, $h, $width, $height);
            ob_start();
            try {
                imagepng($target);
                $png = ob_get_contents();
            } finally {
                ob_end_clean();
            }
            $scale *= 0.75;
        } while (strlen($png) > 160 * 1024);

        if (! $png) {
            throw ValidationException::withMessages(['logo' => 'The logo could not be saved. Try another file.']);
        }

        return base64_encode($png);
    }

    /** Derive accessible button text and a dark variant for links on white or the light wash. */
    public function palette(string $color): array
    {
        $color = preg_match(self::HEX, $color) ? strtolower($color) : '#14392e';
        $rgb = array_map('hexdec', str_split(substr($color, 1), 2));
        $onColor = $this->luminance($rgb) <= 0.18 ? '#ffffff' : '#000000';
        $tint = array_map(fn ($channel) => (int) round(255 * 0.92 + $channel * 0.08), $rgb);
        $ink = $rgb;
        while (($this->luminance($tint) + 0.05) / ($this->luminance($ink) + 0.05) < 4.5) {
            $ink = array_map(fn ($channel) => (int) floor($channel * 0.90), $ink);
        }

        return ['color' => $color, 'on_color' => $onColor, 'ink' => sprintf('#%02x%02x%02x', ...$ink), 'tint' => sprintf('#%02x%02x%02x', ...$tint)];
    }

    private function luminance(array $rgb): float
    {
        [$r, $g, $b] = array_map(function ($channel) {
            $v = $channel / 255;

            return $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, $rgb);

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }
}
