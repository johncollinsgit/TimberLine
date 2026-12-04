<?php

namespace App\Services\Tenancy;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Compatibility for forms and operations clients written before the shared workspace design. */
final class WorkspaceAppearance
{
    public const LEGACY_KEYS = ['forestry-green', 'sugar-and-spice', 'get-shit-done', 'steve-jobs'];

    public const INHERIT = 'inherit';

    public static function saveLegacyNavigation(User $user, string $choice): void
    {
        DB::transaction(function () use ($user, $choice): void {
            $record = User::query()->lockForUpdate()->findOrFail($user->id);
            $preferences = (array) $record->ui_preferences;
            $preferences['theme'] = $choice;
            $record->forceFill(['ui_preferences' => $preferences])->save();
        });
    }
}
