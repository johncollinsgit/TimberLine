<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\LoginLink;
use App\Models\Marketplace\Membership;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Follow a first-shop email for 24 hours. Only the short-lived cache knows which
 * anonymous row goes with a resend or a verified account. Never put IDs in links.
 */
final class NightWatchSignup
{
    public const ACTION = 'maker.signup_progress';

    private function key(string $email): string
    {
        return 'mm:start:'.hash_hmac('sha256', $email, config('app.key'));
    }

    public function sent(Request $request, LoginLink $link): void
    {
        if ($request->input('entry') !== 'signup' || $request->input('role') !== 'maker' || $request->filled('claim_maker')
            || ! NightWatchTraffic::eligible($request) || $request->session()->has('marketplace_identity')) {
            return;
        }
        $identity = Identity::where('email', $link->email)->first(['id', 'active']);
        if ($identity && (! $identity->active || (int) $identity->id === (int) config('marketplace_watch.member_id')
            || Membership::where('identity_id', $identity->id)->where('role', 'owner')->exists())) {
            return;
        }

        $key = $this->key($link->email);
        Cache::lock($key.':lock', 5)->get(function () use ($key, $link) {
            $id = Cache::remember($key, now()->addHours(24), fn () => Audit::create([
                'action' => self::ACTION, 'details' => [],
            ])->id);
            Cache::put('mm:maker-link:'.$link->id, $id, $link->expires_at);
        });
    }

    public function verified(Request $request, Identity $identity, LoginLink $link): void
    {
        if (! NightWatchTraffic::eligible($request) || $request->session()->get('marketplace_identity') !== $identity->id) {
            return;
        }
        $id = Cache::pull('mm:maker-link:'.$link->id);
        if ($id && $id === Cache::get($this->key($identity->email))) {
            Audit::whereKey($id)->where('action', self::ACTION)->whereNull('details->verified')
                ->update(['details' => ['verified' => now()->timestamp]]);
        }
    }

    public function submitted(Request $request, Identity $identity): void
    {
        if (! NightWatchTraffic::eligible($request) || $request->session()->get('marketplace_identity') !== $identity->id) {
            return;
        }
        $id = Cache::pull($this->key($identity->email));
        if ($id) {
            $start = Audit::whereKey($id)->where('action', self::ACTION)->first();
            if ($start && $start->created_at->timestamp + 86400 >= now()->timestamp) {
                // A successful authorized submission is sufficient evidence if the user
                // finished sign-in through a different device or second factor.
                $start->update(['details' => $start->details + ['submitted' => now()->timestamp]]);
            }
        }
    }

    public function measure(NightWatchWindow $window): array
    {
        $empty = ['started' => 0, 'verified' => 0, 'submitted' => 0, 'pending' => 0, 'abandoned' => 0, 'matured' => 0];
        $counts = ['current' => $empty, 'previous' => $empty];
        if (! config('marketplace_watch.measure')) {
            return $counts + ['enabled' => false];
        }
        $rows = Audit::where('action', self::ACTION)->whereBetween('created_at', $window->bounds())
            ->select(['created_at', 'details'])->cursor();
        foreach ($rows as $row) {
            $current = $row->created_at->gte($window->from);
            $until = ($current ? $window->to : $window->priorTo)->timestamp;
            $at = $row->created_at->timestamp;
            if ($at > $until) {
                continue;
            }
            $group = $current ? 'current' : 'previous';
            $done = ($row->details['submitted'] ?? PHP_INT_MAX) <= min($until, $at + 86400);
            $mature = $at + 86400 <= $until;
            $counts[$group]['started']++;
            $counts[$group]['verified'] += (int) ($done || ($row->details['verified'] ?? PHP_INT_MAX) <= $until);
            $counts[$group]['submitted'] += (int) $done;
            $counts[$group]['matured'] += (int) $mature;
            $counts[$group]['pending'] += (int) (! $mature && ! $done);
            $counts[$group]['abandoned'] += (int) ($mature && ! $done);
        }

        return $counts + ['enabled' => true];
    }
}
