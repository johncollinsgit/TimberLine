<?php

namespace App\Services\Navigation;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Personal navigation only. Never creates an entitlement or a billing change. */
class BranchMenuPreferences
{
    private const ITEMS = [
        'managed_website' => ['branch-website', 'branch-website-products', 'branch-website-collections', 'branch-website-customers', 'branch-website-orders', 'branch-website-inbox'],
        'customers' => ['branch-store-customers', 'customers'], 'field_service' => ['field-service'], 'fleet_tracking' => ['field-service-fleet-tracker'],
        'class_scheduling' => ['class-scheduling'], 'plant_inventory' => ['plant-inventory'],
        'accounting_command_center' => ['accounting-command-center'], 'workflow_automations' => ['branch-workflow-automations'],
        'subscriptions' => ['branch-subscriptions'], 'email' => ['branch-mail', 'branch-mail-setup'],
        'messaging' => ['messages'], 'birthdays' => ['birthdays'], 'campaigns' => ['campaigns'],
        'rewards' => ['candle-cash'], 'reviews' => ['reviews'], 'wishlist' => ['wishlist'],
    ];

    public function hidden(User $actor, Tenant $tenant): array
    {
        return array_values(array_intersect(array_keys(self::ITEMS), (array) data_get($actor->ui_preferences, 'hidden_branches.'.$tenant->id, [])));
    }

    public function destinations(array $items): array
    {
        $links = [];
        foreach ($items as $item) {
            foreach ([$item, ...($item['children'] ?? [])] as $entry) {
                if (filled($entry['href'] ?? null)) {
                    $links[$entry['key']] = $entry['href'];
                }
            }
        }
        // Dedicated consoles without the Branch directory must retain their own navigation.
        if (! isset($links['branches-browse'])) {
            return [];
        }
        $destinations = [];
        foreach (self::ITEMS as $module => $keys) {
            foreach ($keys as $key) {
                if (isset($links[$key])) {
                    $destinations[$module] = $links[$key];
                    break;
                }
            }
        }

        return $destinations;
    }

    public function visible(array $items, User $actor, Tenant $tenant): array
    {
        $hidden = $this->hidden($actor, $tenant);
        if ($hidden === [] || ! $this->destinations($items)) {
            return $items;
        }
        $keys = array_merge(...array_values(array_intersect_key(self::ITEMS, array_flip($hidden))));
        $visible = fn ($item) => ! in_array($item['key'], $keys, true);

        return array_values(array_map(function ($item) use ($visible) {
            if (isset($item['children'])) {
                $item['children'] = array_values(array_filter($item['children'], $visible));
            }

            return $item;
        }, array_filter($items, $visible)));
    }

    public function setHidden(User $actor, Tenant $tenant, string $module, bool $hide): void
    {
        abort_unless(isset(self::ITEMS[$module]), 404);
        DB::transaction(function () use ($actor, $tenant, $module, $hide) {
            $current = User::query()->where('is_active', true)->lockForUpdate()->findOrFail($actor->id);
            abort_unless($current->tenants()->whereKey($tenant->id)->wherePivot('membership_active', true)->exists(), 403);
            $prefs = (array) $current->ui_preferences;
            $keys = array_diff($this->hidden($current, $tenant), [$module]);
            if ($hide) {
                $keys[] = $module;
            }
            $prefs['hidden_branches'][$tenant->id] = array_values($keys);
            $current->forceFill(['ui_preferences' => $prefs])->save();
            $actor->setAttribute('ui_preferences', $prefs);
            $actor->syncOriginalAttribute('ui_preferences');
        }, 3);
    }
}
