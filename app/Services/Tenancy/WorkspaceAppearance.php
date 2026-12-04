<?php

namespace App\Services\Tenancy;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class WorkspaceAppearance
{
    public const INHERIT = 'inherit';

    public static function personal(array $prefs): string
    {
        $key = $prefs['appearance_theme'] ?? $prefs['theme'] ?? null;

        return self::known($key);
    }

    public static function known(mixed $key): string
    {
        return is_string($key) && array_key_exists($key, config('workspace_appearance')) ? $key : self::INHERIT;
    }

    public static function variables(string $key): string
    {
        $palette = config('workspace_appearance.'.$key) ?? config('workspace_appearance.forestry-green');
        $style = '';
        foreach (['light', 'dark'] as $mode) {
            foreach ($palette[$mode] as $token => $color) {
                $style .= '--ws-'.$mode.'-'.str_replace('_', '-', $token).':'.$color.';';
            }
        }

        return $style;
    }

    public static function savePersonal(User $user, string $theme, bool $appearanceOnly): void
    {
        DB::transaction(function () use ($user, $theme, $appearanceOnly): void {
            $record = User::query()->lockForUpdate()->findOrFail($user->id);
            $prefs = (array) $record->ui_preferences;
            if (! $appearanceOnly) {
                // Existing API callers rely on the legacy theme for navigation density.
                $prefs['theme'] = $theme;
            }
            $prefs['appearance_theme'] = $theme;
            $record->forceFill(['ui_preferences' => $prefs])->save();
            $user->setAttribute('ui_preferences', $prefs)->syncOriginalAttribute('ui_preferences');
        });
    }

    public static function hasSavedDefault(Tenant $tenant): bool
    {
        $metadata = (array) $tenant->brandProfile?->metadata;

        return filled($metadata['workspace_appearance_confirmed_at'] ?? null)
            || self::known($metadata['workspace_appearance'] ?? null) !== self::INHERIT;
    }

    public static function saveDefault(Tenant $tenant, User $user, string $theme, bool $confirmSetup = false): void
    {
        DB::transaction(function () use ($tenant, $user, $theme, $confirmSetup): void {
            $workspace = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $brand = app(TenantBrandProfileService::class)->ensureForTenant($workspace, $user);
            $brand = $workspace->brandProfile()->lockForUpdate()->findOrFail($brand->id);
            $metadata = (array) $brand->metadata;
            if ($theme === self::INHERIT) {
                unset($metadata['workspace_appearance']);
            } else {
                $metadata['workspace_appearance'] = $theme;
            }
            if ($confirmSetup) {
                $metadata['workspace_appearance_confirmed_at'] = now()->toIso8601String();
            }
            $brand->forceFill(['metadata' => $metadata, 'updated_by_user_id' => $user->id])->save();
        });
    }
}
