<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrganizerInvites
{
    public const LINK = ['role' => 'market', 'via' => 'invite'];

    public const OPENED = 'organizer_invite.opened';

    public const JOINED = 'organizer_invite.joined';

    private const VISIT = 'mm_organizer_invite';

    public static function opened(Request $request): void
    {
        if (! $request->isMethod('GET') || $request->session()->has(self::VISIT)) {
            return;
        }

        $visit = Audit::create(['action' => self::OPENED, 'details' => []]);
        $request->session()->put(self::VISIT, $visit->id);
    }

    public static function verified(Request $request, Identity $member, string $role): void
    {
        $visit = $request->session()->pull(self::VISIT);
        if (! $visit || $role !== 'market' || ! $member->active) {
            return;
        }

        // Only the opening bound to this browser can convert. A concurrent tab
        // or repeated verification cannot reuse the same opening.
        DB::transaction(function () use ($visit, $member) {
            $opened = Audit::where('action', self::OPENED)->whereBetween('created_at', [now()->subDay(), now()])
                ->lockForUpdate()->find($visit);
            if (! $opened || Audit::where('action', self::JOINED)->where('subject_id', $visit)->exists()) {
                return;
            }
            Audit::create(['action' => self::JOINED, 'subject_id' => $visit, 'identity_id' => $member->id, 'details' => []]);
        });
    }
}
