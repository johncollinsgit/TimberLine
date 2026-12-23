<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Operation;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class ConversationAlerts
{
    private const KIND = 'mm_chat_alert_preferences';

    public function muted(Identity $reader, bool $asMaker, int $maker, int $thread): bool
    {
        $preferences = $this->preferences($reader);

        return in_array($asMaker ? $thread : $maker, $preferences[$asMaker ? 'maker_chat' : 'shopper_chat'] ?? [], true);
    }

    public function setMuted(Identity $reader, bool $asMaker, int $maker, int $thread, bool $mute): void
    {
        $kind = $asMaker ? 'maker_chat' : 'shopper_chat';
        $subject = $asMaker ? $thread : $maker;
        DB::transaction(function () use ($reader, $kind, $subject, $mute): void {
            Identity::where('active', true)->lockForUpdate()->findOrFail($reader->id);
            $row = $this->operation($reader)->firstOrNew(['uuid' => $this->key($reader)]);
            $preferences = $row->payload ?? [];
            $subjects = $preferences[$kind] ?? [];
            $isMuted = in_array($subject, $subjects, true);
            if ($isMuted === $mute) {
                return;
            }

            $preferences[$kind] = $mute ? [...$subjects, $subject] : array_values(array_diff($subjects, [$subject]));
            $row->fill([
                'kind' => self::KIND, 'subject_id' => $reader->id, 'status' => 'active', 'payload' => $preferences,
            ])->save();
        }, 3);
    }

    /** Apply only to the alert surface. The inbox still uses these rows to show unread messages. */
    public function visible(Builder $query, array $preferences): Builder
    {
        foreach (['maker_chat', 'shopper_chat'] as $kind) {
            if ($subjects = $preferences[$kind] ?? []) {
                $query->where(fn ($q) => $q->where('kind', '!=', $kind)->orWhereIntegerNotInRaw('subject_id', $subjects));
            }
        }

        return $query;
    }

    public function preferences(Identity $reader): array
    {
        return array_filter($this->operation($reader)->first()?->payload ?? []);
    }

    private function operation(Identity $reader)
    {
        return Operation::where('uuid', $this->key($reader))->where('kind', self::KIND);
    }

    private function key(Identity $reader): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'marketsandmakers.com/chat-alerts/'.$reader->id)->toString();
    }
}
