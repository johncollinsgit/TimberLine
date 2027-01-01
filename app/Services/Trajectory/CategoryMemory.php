<?php

namespace App\Services\Trajectory;

use App\Models\Trajectory\Event;
use App\Models\Trajectory\Space;
use App\Models\Trajectory\Transaction;
use App\Models\User;
use Illuminate\Support\Str;

/** Only explicit answers can teach the next purchase. Never train on imports or suggestions. */
class CategoryMemory
{
    public static function enabled(Space $space): bool
    {
        return $space->kind === 'household' && $space->owner_user_id && ($space->settings['smart_review_owner'] ?? null) === $space->owner_user_id;
    }

    public static function group(): string
    {
        return (string) Str::uuid();
    }

    public static function key(Transaction $tx): ?string
    {
        $name = ClassificationService::merchant($tx->merchant);
        if ($tx->amount_cents >= 0 || $tx->flow !== 'expense' || $name === '' ||
            PaymentPatternService::identity($name) === null || ClassificationService::possibleTransfer($name)
            || preg_match('/\b(check|atm|cash|autopay|deposit|pmt|billpay|debit card|purchase|xfer|ach|icpayment|card payment|withdrawal|transfer|unattended)\b/i', $name)) {
            return null;
        }

        return $tx->account_id.'|debit|'.$name;
    }

    public function record(User $user, Space $space, Transaction $tx, string $action, ?string $group = null, array $evidence = []): void
    {
        if (! self::enabled($space)) {
            return;
        }
        $key = self::key($tx);
        if ($action === 'choice' && ($user->id !== $space->owner_user_id || ! $key || $tx->pending || $tx->removed ||
            $tx->face_punched || in_array($tx->category, ['uncategorized', 'income', 'taxes', 'tax_penalties', 'tax_fees'], true))) {
            $action = 'skip';
        }
        Event::create(['space_id' => $space->id, 'actor_id' => $user->id, 'action' => 'review_decision', 'record_id' => $tx->id,
            'after' => ['action' => $action, 'version' => $tx->version, 'category' => $tx->category, 'key' => $key,
                'group' => $group, 'evidence' => $evidence]]);
    }

    /** Most recent state of each distinct purchase. A bulk approval contributes only one vote. */
    public function patterns(Space $space): array
    {
        $latest = Event::whereSpaceId($space->id)->where('action', 'review_decision')->orderByDesc('id')->get()->unique('record_id');
        $choices = $latest->filter(fn ($e) => $e->after['action'] === 'choice' && $e->actor_id === $space->owner_user_id);
        $current = Transaction::whereSpaceId($space->id)->where('pending', false)->where('removed', false)->where('reviewed', true)
            ->whereIntegerInRaw('id', $choices->pluck('record_id'))->get()->keyBy('id');
        $patterns = [];
        foreach ($choices as $event) {
            $tx = $current->get($event->record_id);
            $data = $event->after;
            if (! $tx || $tx->version !== $data['version'] || $tx->category !== $data['category'] ||
                ! $data['group'] || ! $data['key'] || self::key($tx) !== $data['key']) {
                continue;
            }
            $key = $data['key'];
            $patterns[$key] ??= ['category' => $data['category'], 'votes' => [], 'conflict' => false];
            if ($patterns[$key]['category'] !== $data['category']) {
                $patterns[$key]['conflict'] = true;
            }
            if (! $patterns[$key]['conflict']) {
                $patterns[$key]['votes'][$data['group']] = $tx->id;
            }
        }

        return $patterns;
    }
}
