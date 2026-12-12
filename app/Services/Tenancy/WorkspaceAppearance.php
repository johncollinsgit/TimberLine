<?php

namespace App\Services\Tenancy;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** A personal workspace design is independent of tenant branding and legacy navigation. */
final class WorkspaceAppearance
{
    public const THEMES = [
        'studio' => 'Studio',
        'evergreen' => 'Evergreen',
        'field-guide' => 'Field Guide',
        'workbench' => 'Workbench',
    ];

    public const LEGACY_KEYS = ['forestry-green', 'sugar-and-spice', 'get-shit-done', 'steve-jobs'];

    public const INHERIT = 'inherit';

    public static function theme(?User $user): string
    {
        $choice = $user?->ui_preferences['workspace_theme'] ?? null;

        return is_string($choice) && isset(self::THEMES[$choice]) ? $choice : 'studio';
    }

    public static function saveTheme(User $user, string $choice): void
    {
        self::savePreference($user, 'workspace_theme', $choice);
    }

    public static function saveLegacyNavigation(User $user, string $choice): void
    {
        self::savePreference($user, 'theme', $choice);
    }

    private static function savePreference(User $user, string $key, string $choice): void
    {
        DB::transaction(function () use ($user, $key, $choice): void {
            $record = User::query()->lockForUpdate()->findOrFail($user->id);
            $preferences = (array) $record->ui_preferences;
            $preferences[$key] = $choice;
            $record->forceFill(['ui_preferences' => $preferences])->save();
        });
    }
}
