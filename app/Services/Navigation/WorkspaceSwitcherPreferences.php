<?php

namespace App\Services\Navigation;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WorkspaceSwitcherPreferences
{
    public const MAX_PINNED = 5;

    public const MAX_RECENT = 5;

    /** @return list<int> */
    public function pinnedIds(User $user): array
    {
        return data_get($user->ui_preferences, 'workspace_switcher.pinned', []);
    }

    /** @return list<int> */
    public function recentIds(User $user): array
    {
        $history = data_get($user->ui_preferences, 'workspace_switcher.recent', []);

        return array_slice(array_values(array_diff($history, $this->pinnedIds($user))), 0, self::MAX_RECENT);
    }

    public function setPinned(User $user, Tenant $tenant, bool $pinned): void
    {
        DB::transaction(function () use ($user, $tenant, $pinned): void {
            $record = User::query()->lockForUpdate()->findOrFail($user->id);
            $tenantId = (int) $tenant->id;
            $pins = $this->pinnedIds($record);
            $active = $record->tenants()->wherePivot('membership_active', true)
                ->whereIntegerInRaw('tenants.id', [...$pins, $tenantId])->pluck('tenants.id')->all();

            abort_unless(in_array($tenantId, $active), 403);

            // A removed membership should never take up one of the operator's pin slots.
            $pins = array_values(array_intersect($pins, $active));
            if ($pinned && ! in_array($tenantId, $pins, true)) {
                if (count($pins) >= self::MAX_PINNED) {
                    throw ValidationException::withMessages(['pin' => 'Unpin a workspace before adding another. You can pin up to '.self::MAX_PINNED.'.']);
                }
                $pins[] = $tenantId;
            } elseif (! $pinned) {
                $pins = array_values(array_diff($pins, [$tenantId]));
            }

            $this->saveIds($record, $user, 'pinned', $pins);
        }, 3);
    }

    public function recordVisit(User $user, Tenant $tenant): void
    {
        $tenantId = (int) $tenant->id;
        if (data_get($user->ui_preferences, 'workspace_switcher.recent.0') === $tenantId) {
            return;
        }

        DB::transaction(function () use ($user, $tenantId): void {
            $record = User::query()->lockForUpdate()->findOrFail($user->id);
            if (! $record->tenants()->wherePivot('membership_active', true)->whereKey($tenantId)->exists()) {
                return;
            }

            $recent = data_get($record->ui_preferences, 'workspace_switcher.recent', []);
            $recent = [$tenantId, ...array_diff($recent, [$tenantId])];
            // Retain enough visits to show five distinct recent entries even when all pins were visited.
            $this->saveIds($record, $user, 'recent', array_slice($recent, 0, self::MAX_PINNED + self::MAX_RECENT));
        }, 3);
    }

    /** @param list<int> $ids */
    private function saveIds(User $record, User $user, string $key, array $ids): void
    {
        $preferences = (array) $record->ui_preferences;
        $preferences['workspace_switcher'][$key] = $ids;
        $record->forceFill(['ui_preferences' => $preferences]);
        if ($record->isDirty('ui_preferences')) {
            $record->save();
        }

        // Keep subsequent reads on the authenticated user in sync with the locked record.
        $user->setAttribute('ui_preferences', $preferences);
        $user->syncOriginalAttribute('ui_preferences');
    }
}
