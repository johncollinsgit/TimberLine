<?php

namespace App\Console\Commands;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketSource;
use App\Models\User;
use App\Services\Marketplace\MarketplaceAccess;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MarketplaceImportMarketEvents extends Command
{
    protected $signature = 'marketplace:import-market-events {--file= : Reviewed JSON manifest} {--apply : Publish verified occurrences} {--operator= : Verified marketplace operator user ID}';

    protected $description = 'Preview or import verified public market dates from an organizer calendar or reviewed Asana records';

    public function handle(MarketplaceAccess $access): int
    {
        $file = $this->option('file') ?: resource_path('data/marketplace/verified-events.json');
        $apply = (bool) $this->option('apply');
        $operator = $apply ? User::find((int) $this->option('operator')) : null;
        if ($apply && ! $access->operator($operator)) {
            $this->error('Supply an active verified marketplace operator to publish.');

            return self::FAILURE;
        }
        try {
            if (! is_file($file) || ! is_readable($file)) {
                throw new \RuntimeException('The manifest file could not be read.');
            }
            $manifest = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($manifest)) {
                throw new \RuntimeException('The manifest must contain an events array.');
            }
            $data = Validator::make($manifest, [
                'events' => 'required|array|list|min:1|max:2000',
                'events.*' => 'array:source_key,source_url,verified_on,name,kind,address,timezone,starts_at,ends_at,description,latitude,longitude,venue_slug,confirmed_makers',
                'events.*.source_key' => ['required', 'string', 'distinct:strict', 'max:160', 'regex:/^[a-z0-9-]+:[a-z0-9-]+$/D'],
                'events.*.source_url' => 'required|url:https|max:1000',
                'events.*.verified_on' => 'required|date_format:Y-m-d|before_or_equal:today',
                'events.*.name' => 'required|string|max:160', 'events.*.kind' => 'required|in:market,show,popup',
                'events.*.address' => 'required|string|max:3000', 'events.*.timezone' => 'required|timezone',
                'events.*.starts_at' => 'required|date_format:Y-m-d H:i',
                'events.*.ends_at' => 'required|date_format:Y-m-d H:i|after:events.*.starts_at',
                'events.*.description' => 'nullable|string|max:10000',
                'events.*.latitude' => 'nullable|required_with:events.*.longitude|numeric|between:-90,90',
                'events.*.longitude' => 'nullable|required_with:events.*.latitude|numeric|between:-180,180',
                'events.*.venue_slug' => ['nullable', 'string', Rule::in(array_keys(config('marketplace_venues')))],
                'events.*.confirmed_makers' => 'sometimes|array|list|max:300',
                'events.*.confirmed_makers.*' => 'array:maker_slug,booth,confirmation',
                'events.*.confirmed_makers.*.maker_slug' => ['required', 'max:160', 'regex:/^[a-z0-9-]+$/D'],
                'events.*.confirmed_makers.*.booth' => 'nullable|string|max:100',
                'events.*.confirmed_makers.*.confirmation' => 'required|in:organizer_roster,confirmed_booking',
            ])->validate();
            DB::transaction(function () use ($data, $apply, $operator): void {
                foreach ($data['events'] as $event) {
                    $this->import($event, $apply, $operator);
                }
            }, 3);
        } catch (ValidationException $e) {
            $this->error(implode("\n", $e->validator->errors()->all()));

            return self::FAILURE;
        } catch (\RuntimeException|\JsonException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info($apply ? 'Verified market import complete.' : 'Preview complete. Use --apply and --operator to publish.');

        return self::SUCCESS;
    }

    private function import(array $event, bool $apply, ?User $operator): void
    {
        $url = parse_url($event['source_url']);
        $host = strtolower(rtrim($url['host'], '.'));
        if (isset($url['user']) || isset($url['pass'])
            || $host === 'asana.com' || str_ends_with($host, '.asana.com') || str_ends_with($host, '.local')
            || ! str_contains($host, '.') || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP)) {
            throw new \RuntimeException('Use the published organizer or venue URL for '.$event['source_key'].'.');
        }
        $fields = ['name' => trim($event['name']), 'kind' => $event['kind'], 'address' => trim($event['address']),
            'timezone' => $event['timezone'], 'description' => $event['description'] ?? null];
        foreach (['starts_at', 'ends_at'] as $key) {
            $local = CarbonImmutable::createFromFormat('!Y-m-d H:i', $event[$key], $event['timezone']);
            if ($local->format('Y-m-d H:i') !== $event[$key]) {
                throw new \RuntimeException('The local event time is invalid for '.$event['source_key'].'.');
            }
            $fields[$key] = $local->utc()->toDateTimeString();
        }
        $source = MarketSource::where('source_key', $event['source_key'])->lockForUpdate()->first();
        if ($source && $event['verified_on'] < $source->verified_on) {
            $this->line('Retain newer verification · '.$event['name']);

            return;
        }
        $market = $source ? Market::lockForUpdate()->findOrFail($source->market_id) : new Market;
        if (! $source && Market::where('name', $fields['name'])->where('starts_at', $fields['starts_at'])->where('address', $fields['address'])->exists()) {
            throw new \RuntimeException('A market already matches '.$event['source_key'].'. Review the existing occurrence before importing a second source.');
        }
        $hash = hash('sha256', json_encode($fields, JSON_THROW_ON_ERROR));
        $revision = $source && $hash !== $source->content_hash;
        if ($revision) {
            $stored = array_map(fn ($key) => $market->getRawOriginal($key), array_keys($fields));
            $storedHash = hash('sha256', json_encode(array_combine(array_keys($fields), $stored), JSON_THROW_ON_ERROR));
            if (! hash_equals($source->content_hash, $storedHash) || $market->pickup_location_id || $market->status !== 'published') {
                throw new \RuntimeException('Review local market changes or pickup commitments before revising '.$event['source_key'].'.');
            }
        }
        $meta = ['source_url' => $event['source_url'], 'verified_on' => $event['verified_on'], 'venue_slug' => $event['venue_slug'] ?? null,
            'latitude' => isset($event['latitude']) ? number_format((float) $event['latitude'], 6, '.', '') : null,
            'longitude' => isset($event['longitude']) ? number_format((float) $event['longitude'], 6, '.', '') : null, 'content_hash' => $hash];
        $source ??= new MarketSource(['source_key' => $event['source_key']]);
        $source->fill($meta);
        $this->line(($market->exists ? ($revision || $source->isDirty() ? 'Update' : 'Retain') : 'Add').' · '.$event['name'].' · '.$event['starts_at']);
        if ($apply && (! $market->exists || $revision || $source->isDirty())) {
            if (! $market->exists) {
                $market->fill(['slug' => Str::limit(Str::slug($event['name']), 125, '').'-'.substr(hash('sha256', $event['source_key']), 0, 12),
                    'status' => 'published', 'created_by' => $operator->id]);
            }
            if (! $market->exists || $revision) {
                $market->fill($fields)->save();
            }
            $source->market_id = $market->id;
            $source->save();
            Audit::create(['actor_user_id' => $operator->id, 'action' => 'market.verified_import', 'subject_id' => $market->id,
                'details' => ['origin' => 'marketplace:import-market-events', 'verified_on' => $source->verified_on]]);
        }
        foreach ($event['confirmed_makers'] ?? [] as $appearance) {
            $maker = Maker::where('slug', $appearance['maker_slug'])->where('status', 'approved')->lockForUpdate()->first();
            if (! $maker) {
                $this->warn('No approved maker with slug '.$appearance['maker_slug'].'. Appearance omitted.');
            } elseif ($apply && $market->status === 'published' && ! $market->makers()->whereKey($maker->id)->exists()) {
                $market->makers()->attach($maker->id, ['status' => 'approved', 'approved_by' => $operator->id, 'booth' => $appearance['booth'] ?? null]);
                Audit::create(['actor_user_id' => $operator->id, 'action' => 'market.verified_appearance', 'subject_id' => $market->id,
                    'details' => ['origin' => 'marketplace:import-market-events', 'maker_id' => $maker->id, 'confirmation' => $appearance['confirmation']]]);
            }
        }
    }
}
