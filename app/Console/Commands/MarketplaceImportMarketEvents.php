<?php

namespace App\Console\Commands;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketSource;
use App\Models\User;
use App\Services\Marketplace\MarketCovers;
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
    protected $signature = 'marketplace:import-market-events {--photo-coverage : Report photo coverage for upcoming published markets} {--file= : Reviewed JSON manifest} {--apply : Publish verified occurrences} {--operator= : Verified marketplace operator user ID}';

    protected $description = 'Preview or import verified public market dates from an organizer calendar or reviewed Asana records';

    public function handle(MarketplaceAccess $access): int
    {
        if ($this->option('photo-coverage')) {
            if ($this->option('apply') || $this->option('file')) {
                $this->error('Run the photo coverage report separately from a manifest import.');

                return self::FAILURE;
            }

            return $this->photoCoverage(app(MarketCovers::class));
        }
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
                'events.*' => 'array:source_key,source_url,verified_on,name,kind,address,timezone,starts_at,ends_at,description,latitude,longitude,venue_slug,confirmed_makers,supersedes',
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
                'events.*.supersedes' => 'sometimes|array|list|max:100',
                'events.*.supersedes.*' => ['string', 'distinct:strict', 'max:160', 'regex:/^[a-z0-9-]+:[a-z0-9-]+$/D'],
                'events.*.confirmed_makers' => 'sometimes|array|list|max:300',
                'events.*.confirmed_makers.*' => 'array:maker_slug,booth,confirmation',
                'events.*.confirmed_makers.*.maker_slug' => ['required', 'max:160', 'regex:/^[a-z0-9-]+$/D'],
                'events.*.confirmed_makers.*.booth' => 'nullable|string|max:100',
                'events.*.confirmed_makers.*.confirmation' => 'required|in:organizer_roster,confirmed_booking',
            ])->validate();
            $currentKeys = array_column($data['events'], 'source_key');
            foreach ($data['events'] as $event) {
                if (array_intersect($currentKeys, $event['supersedes'] ?? [])) {
                    throw new \RuntimeException('A retired occurrence cannot also be an active occurrence in this manifest.');
                }
            }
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

    private function photoCoverage(MarketCovers $covers): int
    {
        $photos = $instagram = $count = 0;
        Market::where('status', 'published')->whereNull('superseded_by_market_id')->where('ends_at', '>=', now())
            ->with('source')->chunkById(100, function ($events) use ($covers, &$photos, &$instagram, &$count): void {
                $covers->attach($events);
                foreach ($events as $event) {
                    $photo = $covers->display($event, 'card')['scope'] !== 'artwork';
                    $post = $covers->instagram($event);
                    $photos += (int) $photo;
                    $instagram += (int) (bool) $post;
                    $count++;
                    $this->line(implode(' · ', [$event->source?->source_key ?? $event->slug, $event->name,
                        $photo ? 'Photo on card' : 'Illustrated card', $post ? 'Instagram @'.$post['handle'] : 'No Instagram post']));
                }
            });
        $this->info("$count upcoming dates, $photos photographic covers, $instagram Instagram posts available across those dates.");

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
        if ($market->superseded_by_market_id) {
            $this->line('Retain retired occurrence · '.$event['source_key']);

            return;
        }
        $retired = Market::whereHas('source', fn ($q) => $q->whereIn('source_key', $event['supersedes'] ?? []))
            ->orderBy('id')->lockForUpdate()->get();
        foreach ($retired as $day) {
            if ($day->name !== $fields['name'] || $day->address !== $fields['address'] || $day->timezone !== $fields['timezone']
                || $day->getRawOriginal('starts_at') < $fields['starts_at'] || $day->getRawOriginal('ends_at') > $fields['ends_at']
                || $day->pickup_location_id || ($day->superseded_by_market_id && $day->superseded_by_market_id != $market->id)) {
                throw new \RuntimeException('Review the dates, venue, or pickup commitments for '.$day->slug.' before consolidating.');
            }
        }
        if (! $source && Market::whereNotIn('id', $retired->modelKeys())->where('name', $fields['name'])->where('address', $fields['address'])
            ->where(fn ($query) => $query->where('starts_at', $fields['starts_at'])
                ->orWhere(fn ($range) => $range->where('starts_at', '<', $fields['starts_at'])->where('ends_at', '>=', $fields['ends_at'])))->exists()) {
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
        // Never move a reviewed local pin back to a feed's coordinates on replay.
        if ($source->exists && Audit::where('subject_id', $market->id)->where('action', 'market.pin_changed')->exists()) {
            if ($revision && $market->address !== $fields['address']) {
                throw new \RuntimeException('Review the local map location before moving '.$event['source_key'].'.');
            }
            unset($meta['latitude'], $meta['longitude'], $meta['venue_slug']);
        }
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
        foreach ($retired as $day) {
            if ($day->superseded_by_market_id && $day->status === 'draft') {
                continue;
            }
            $this->line('Consolidate · '.$day->slug.' into '.$event['source_key']);
            if ($apply) {
                $day->update(['status' => 'draft', 'superseded_by_market_id' => $market->id]);
                Audit::create(['actor_user_id' => $operator->id, 'action' => 'market.occurrence_consolidated', 'subject_id' => $day->id,
                    'details' => ['canonical_market_id' => $market->id, 'source_key' => $event['source_key']]]);
            }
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
