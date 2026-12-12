<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use Illuminate\Support\Facades\DB;

class MakerPromise
{
    public const ACTION = 'maker.promise.2026-12';

    public const TEXT = 'I will describe who makes and sells my products honestly, honor orders and pickup terms, and keep this community welcoming and focused on local creative work. No political campaigning, harassment, spam or misleading listings.';

    public function signed(Identity $identity, Maker $maker): bool
    {
        return Audit::where('action', self::ACTION)->where('subject_id', $maker->id)->where('identity_id', $identity->id)->exists();
    }

    public function sign(Identity $identity, Maker $maker): void
    {
        DB::transaction(function () use ($identity, $maker) {
            $maker = Maker::lockForUpdate()->findOrFail($maker->id);
            abort_unless($identity->memberships()->where('maker_id', $maker->id)->where('role', 'owner')->where('active', true)->exists(), 403);
            if (! $this->signed($identity, $maker)) {
                Audit::create(['action' => self::ACTION, 'identity_id' => $identity->id, 'subject_id' => $maker->id, 'details' => ['text' => self::TEXT]]);
            }
        });
    }
}
