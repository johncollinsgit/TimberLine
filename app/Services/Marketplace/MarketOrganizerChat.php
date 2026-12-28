<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Operation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

final class MarketOrganizerChat
{
    private const THREAD = 'mmInquiry:';

    private const LINE = 'mm_inquiry_message';

    /** Leave contact identities out of the operator activity log. */
    private static function shopperKey(Identity $reader): string
    {
        return self::THREAD.substr(hash('sha256', 'mm-contact:'.$reader->id), 0, 36);
    }

    public function contactDate(Collection $dates, ?Identity $planner): ?Market
    {
        if ($dates->isEmpty()) {
            return null;
        }

        return self::dates()->whereIn('id', $dates->pluck('id'))
            ->where('ends_at', '>', now())
            ->whereHas('organizers', fn ($q) => $q->where('status', 'approved')->whereHas('identity', fn ($q) => $q->where('active', true)))
            ->withExists(['organizers as organizes' => fn ($q) => $q->where('identity_id', $planner?->id)->where('status', 'approved')])
            ->orderBy('starts_at')->first();
    }

    /** A question belongs to one shopper and one date. New organizers never inherit old mail. */
    private static function visible(Identity $reader): Builder
    {
        return Operation::where('kind', 'like', self::THREAD.'%')
            ->whereIn('subject_id', self::dates()->select('id'))
            ->where(fn ($q) => $q->where('kind', self::shopperKey($reader))
                ->orWhere(fn ($q) => $q->whereIn('subject_id', self::grants($reader)->select('market_id'))
                    ->whereIn('id', DB::table('marketplace_customer_notifications')->where('identity_id', $reader->id)
                        ->where('kind', 'market_question')->select('subject_id'))));
    }

    private static function dates(): Builder
    {
        return Market::where('status', 'published')->whereNull('superseded_by_market_id');
    }

    private static function grants(Identity $reader): Builder
    {
        return MarketOrganizer::where('identity_id', $reader->id)->where('status', 'approved');
    }

    /** This filter is also applied to notification updates. Avoid a self-select on MySQL. */
    public static function noticeThreads(Identity $reader): Builder
    {
        return Operation::whereColumn('marketplace_operations.id', 'marketplace_customer_notifications.subject_id')
            ->where('kind', 'like', self::THREAD.'%')
            ->whereIn('subject_id', self::dates()->select('id'))
            ->where(fn ($q) => $q->where('kind', self::shopperKey($reader))
                ->orWhereIn('subject_id', self::grants($reader)->select('market_id')))
            ->select('id');
    }

    /** Count only questions still addressed to this reader. Never read message bodies or mark mail as seen. */
    public function unreadForOrganizer(Identity $reader, Collection $dateIds): Collection
    {
        $unread = DB::table('marketplace_customer_notifications')->where('identity_id', $reader->id)
            ->where('kind', 'market_question')->whereNull('read_at')->groupBy('subject_id')
            ->selectRaw('subject_id as thread_id, count(*) as unread_count');

        return self::visible($reader)->whereIn('subject_id', $dateIds)->where('kind', '!=', self::shopperKey($reader))
            ->joinSub($unread, 'mail', 'mail.thread_id', '=', 'marketplace_operations.id')
            ->get(['id', 'subject_id', 'payload', 'mail.unread_count'])
            ->filter(fn ($thread) => in_array($reader->id, $thread->payload['team'] ?? [], true))
            ->groupBy('subject_id')->map(fn ($threads) => $threads->sum('unread_count'));
    }

    public function inbox(Identity $reader, ?int $date = null): array
    {
        $filter = $date ? self::dates()->whereIn('id', self::grants($reader)->select('market_id'))->findOrFail($date) : null;
        $unread = DB::table('marketplace_customer_notifications')->where('identity_id', $reader->id)
            ->whereIn('kind', ['market_question', 'market_answer'])->whereNull('read_at');
        $latest = DB::table('marketplace_operations as lines')->where('lines.kind', self::LINE)
            ->groupBy('lines.subject_id')->selectRaw('lines.subject_id as thread_id, MAX(lines.id) as latest_id');
        $inquiries = self::visible($reader)->when($filter, fn ($q) => $q->where('subject_id', $filter->id)
            ->where('kind', '!=', self::shopperKey($reader)))
            ->select(['id', 'kind', 'subject_id', 'updated_at', 'status'])
            ->joinSub($latest, 'latest', 'latest.thread_id', '=', 'marketplace_operations.id')
            ->selectSub($unread->whereColumn('subject_id', 'marketplace_operations.id')->selectRaw('COUNT(*)'), 'unread_count')
            ->orderByDesc('latest.latest_id')->paginate(10, ['*'], 'questions')->withPath(route('marketplace.public.account.messages'))
            ->appends($date ? ['inquiries' => $date] : [])->fragment('organizer-inbox');
        $events = collect();
        if ($inquiries->isNotEmpty()) {
            $events = $filter ? collect([$filter->id => $filter]) : Market::whereKey($inquiries->pluck('subject_id'))->get()->keyBy('id');
        }
        foreach ($inquiries as $entry) {
            $entry->asTeam = $entry->kind !== self::shopperKey($reader);
            $entry->market = $events->get($entry->subject_id);
        }

        return compact('filter', 'inquiries');
    }

    public function room(Identity $reader, ?int $marketId, ?int $threadId, bool $write = false): array
    {
        if ($threadId) {
            $marketId = self::visible($reader)->findOrFail($threadId, ['subject_id'])->subject_id;
        }
        $market = self::dates()->when($write, fn ($q) => $q->lockForUpdate())->findOrFail($marketId);
        $team = $market->organizers()->where('status', 'approved')->whereHas('identity', fn ($q) => $q->where('active', true))
            ->when($write, fn ($q) => $q->lockForUpdate())->orderBy('identity_id')->pluck('identity_id')->unique()->values()->map(fn ($id) => (int) $id)->all();
        $uuid = Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm:inquiry:'.$market->id.':'.$reader->id.':'.implode(',', $team))->toString();
        $query = Operation::where('kind', 'like', self::THREAD.'%')->where('subject_id', $market->id)
            ->when($write, fn ($q) => $q->lockForUpdate());
        if ($threadId) {
            $thread = $query->findOrFail($threadId);
        } else {
            abort_unless($team && ! in_array($reader->id, $team, true) && $market->ends_at->isFuture(), 404);
            $thread = $query->where('uuid', $uuid)->first();
        }
        $shopper = $thread?->payload['shopper'] ?? $reader->id;
        $asTeam = $reader->id !== $shopper;
        if ($thread) {
            $team = array_intersect($team, $thread->payload['team']);
            abort_if($asTeam && ! in_array($reader->id, $team, true), 404);
        }
        $canSend = $market->ends_at->isFuture() && $thread?->status !== 'closed' && $team
            && ! in_array($shopper, $team, true)
            && (! $asTeam || Identity::whereKey($shopper)->where('active', true)->exists());

        return compact('market', 'thread', 'uuid', 'shopper', 'team', 'asTeam', 'canSend');
    }

    public function messages(Identity $reader, Operation $thread, bool $asTeam)
    {
        $messages = Operation::where('kind', self::LINE)->where('subject_id', $thread->id)->latest('id')->simplePaginate(25);
        app(MarketplaceNotifications::class)->readOrganizerChat($reader, $asTeam, $thread->id,
            $messages->filter(fn ($line) => $line->payload['team'] !== $asTeam)->pluck('id')->all());

        return $messages;
    }

    public function send(Identity $reader, ?int $marketId, ?int $threadId, array $data): int
    {
        return DB::transaction(function () use ($reader, $marketId, $threadId, $data) {
            $room = $this->room($reader, $marketId, $threadId, true);
            $thread = $room['thread'];
            if (($data['action'] ?? '') === 'close') {
                abort_unless($thread, 404);
                $thread->update(['status' => 'closed']);

                return $thread->id;
            }
            abort_unless($room['canSend'], 409);
            $thread ??= Operation::create([
                'uuid' => $room['uuid'], 'kind' => self::shopperKey($reader), 'status' => 'open',
                'subject_id' => $room['market']->id, 'payload' => ['shopper' => $reader->id, 'team' => $room['team']],
            ]);
            $token = Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm:inquiry-line:'.$thread->id.':'.$reader->id.':'.$data['request_id'])->toString();
            if (Operation::where('uuid', $token)->exists()) {
                return $thread->id;
            }
            $line = Operation::create([
                'kind' => self::LINE, 'subject_id' => $thread->id, 'uuid' => $token, 'status' => 'sent',
                'payload' => ['team' => $room['asTeam'], 'sender' => $reader->id, 'body' => $data['body']],
            ]);
            $thread->touch();
            $recipients = $room['asTeam'] ? [$room['shopper']] : $room['team'];
            foreach ($recipients as $recipient) {
                app(MarketplaceNotifications::class)->organizerChat($recipient, $room['asTeam'], $thread->id, $line->id);
            }

            return $thread->id;
        }, 3);
    }
}
