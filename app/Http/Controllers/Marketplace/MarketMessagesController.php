<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\VendorAccount;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Ramsey\Uuid\Uuid;

class MarketMessagesController extends Controller
{
    private const REACTIONS = ['Thanks', 'On it', 'Done'];

    public function __construct(private MarketplaceAccess $access) {}

    // Channels are resolved from current grants on each read, write and download. A public
    // booth listing or an old invitation URL alone never gives access to private messages.
    private function room(Request $request, int $marketId, bool $write = false): array
    {
        $identity = $this->access->identity($request);
        abort_unless($identity, 403);
        $team = MarketOrganizer::where('identity_id', $identity->id)->where('market_id', $marketId)->where('status', 'approved')
            ->when($write, fn ($q) => $q->lockForUpdate())->first();
        $market = Market::whereNull('superseded_by_market_id')->when($write, fn ($q) => $q->lockForUpdate())->findOrFail($marketId);
        $shops = VendorAccount::where('market_id', $marketId)->where('status', 'confirmed')->whereNotNull('maker_id')
            ->whereHas('maker', fn ($q) => $q->where('status', 'approved'))
            ->when(! $team, fn ($q) => $q->whereIn('maker_id', $identity->memberships()->where('role', 'owner')->where('active', true)->select('maker_id')))
            ->when($write, fn ($q) => $q->lockForUpdate())->orderBy('name')->get(['id', 'maker_id', 'name']);
        abort_unless($team || ($shops->isNotEmpty() && $market->status === 'published'), 403);
        $channels = $team ? ['team' => 'Team'] : [];
        $channels += ['vendors' => 'All vendors'];
        foreach ($shops as $vendor) {
            $channels['shop_'.$vendor->id] = $team ? $vendor->name : 'Organizers · '.$vendor->name;
        }
        $channel = $request->query('channel', array_key_first($channels));
        abort_unless(is_string($channel) && isset($channels[$channel]), 403);
        $name = $team ? ($identity->name ?: 'Organizer '.$identity->id) : $shops->first()->name;
        if (! $team && str_starts_with($channel, 'shop_')) {
            $name = $shops->firstWhere('id', (int) substr($channel, 5))->name;
        }
        $open = in_array($market->status, ['published', 'draft'], true) && $market->ends_at->isFuture();
        $team = (bool) $team;

        return compact('market', 'team', 'identity', 'channel', 'channels', 'name', 'open');
    }

    private function entries(array $room)
    {
        return Operation::query()->where('kind', 'mm_room_'.$room['channel'])->where('subject_id', $room['market']->id)->where('status', '!=', 'hidden');
    }

    private function cursor(array $room, string $key): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm:read:'.$room['market']->id.':'.$key.':'.$room['identity']->id)->toString();
    }

    public function index(Request $request, int $marketId)
    {
        $room = $this->room($request, $marketId);
        $request->validate(['q' => 'nullable|string|max:100', 'before' => 'nullable|integer|min:1', 'reply' => 'nullable|integer|min:1']);
        $query = trim((string) $request->query('q', ''));
        $rows = $this->entries($room)->when($request->integer('before'), fn ($q, $id) => $q->where('id', '<', $id))->latest('id')->limit(41)->get();
        $older = $rows->count() > 40 ? $rows[39]->id : null;
        $rows = $rows->take(40);
        $latest = $rows->first()?->id;
        // Search encrypted messages in the authorized page only. Older pages retain the filter.
        if ($query !== '') {
            $rows = $rows->filter(fn ($entry) => Str::contains($entry->payload['body'].' '.$entry->payload['name'], $query, true));
        }
        $pins = $this->entries($room)->where('status', 'pinned')->latest('id')->limit(5)->get();
        $reply = $request->integer('reply') ? $this->entries($room)->findOrFail($request->integer('reply')) : null;
        $references = $this->entries($room)->whereIn('id', $rows->map(fn ($r) => $r->payload['reply'] ?? null)->filter())->get()->keyBy('id');
        $keys = collect(array_keys($room['channels']))->mapWithKeys(fn ($c) => [$c => $this->cursor($room, $c)]);
        $read = Operation::where('kind', 'mm_read')->whereIn('uuid', $keys->values())->get()->keyBy('uuid');
        $last = $read->get($keys[$room['channel']])?->payload['last'] ?? 0;
        $recent = Operation::where('subject_id', $marketId)->where('status', '!=', 'hidden')->whereIn('kind', $keys->keys()->map(fn ($c) => 'mm_room_'.$c))
            ->selectRaw('kind, max(id) as last_id')->groupBy('kind')->pluck('last_id', 'kind');
        $unread = $keys->filter(fn ($uuid, $c) => ($recent['mm_room_'.$c] ?? 0) > ($read->get($uuid)?->payload['last'] ?? 0));
        $reactions = self::REACTIONS;

        return response()->view('marketplace.market-messages', $room + compact('rows', 'reply', 'older', 'pins', 'references', 'unread', 'query', 'reactions', 'last', 'latest'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex');
    }

    public function send(Request $request, int $marketId)
    {
        $data = $request->validate([
            'action' => 'required|in:send,read,pin,react,report', 'entry' => 'required_unless:action,send|integer|min:1',
            'reply' => 'nullable|integer|min:1', 'reaction' => ['required_if:action,react', Rule::in(self::REACTIONS)],
            'body' => 'required_if:action,send|string|max:3000', 'nonce' => 'required_if:action,send|uuid',
            'attachment' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:4096',
        ]);
        $path = null;
        try {
            $channel = DB::transaction(function () use ($request, $data, $marketId, &$path) {
                $room = $this->room($request, $marketId, true);
                $author = $room['identity']->id;
                $channel = $room['channel'];
                $action = $data['action'];
                $target = $action === 'send' ? ($data['reply'] ?? null) : $data['entry'];
                $entry = $target ? $this->entries($room)->lockForUpdate()->findOrFail($target) : null;
                abort_unless($room['open'] || in_array($action, ['read', 'report'], true), 409, 'This event is closed.');
                $last = null;
                if ($action === 'send') {
                    $uuid = Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm:message:'.$marketId.':'.$channel.':'.$author.':'.$data['nonce'])->toString();
                    if ($this->entries($room)->where('uuid', $uuid)->exists()) {
                        return $channel;
                    }
                    $attachment = null;
                    if ($file = $request->file('attachment')) {
                        $extension = match ($file->getMimeType()) {
                            'image/jpeg' => 'jpg','image/png' => 'png','application/pdf' => 'pdf',default => abort(422)
                        };
                        $path = 'market-messages/'.$marketId.'/'.Str::uuid();
                        abort_unless(Storage::disk('local')->put($path, Crypt::encryptString($file->get())), 503);
                        $attachment = ['path' => $path, 'type' => $extension];
                    }
                    $item = Operation::create(['uuid' => $uuid, 'subject_id' => $marketId, 'kind' => 'mm_room_'.$channel, 'status' => 'sent', 'connection_id' => 0,
                        'payload' => ['name' => $room['name'], 'author' => $author, 'body' => $data['body'], 'reply' => $entry?->id, 'attachment' => $attachment, 'team' => $room['team']]]);
                    $last = $item->id;
                } elseif ($action === 'read') {
                    $last = $entry->id;
                } elseif ($action === 'report') {
                    Audit::firstOrCreate(['action' => 'market.message_reported', 'subject_id' => $entry->id, 'identity_id' => $author], ['details' => ['market' => $marketId]]);
                } elseif ($action === 'pin') {
                    abort_unless($room['team'], 403);
                    $entry->update(['status' => $entry->status === 'pinned' ? 'sent' : 'pinned']);
                } else {
                    $results = $entry->result ?? [];
                    if (($results[$author] ?? null) === $data['reaction']) {
                        unset($results[$author]);
                    } else {
                        $results[$author] = $data['reaction'];
                    }
                    $entry->update(['result' => $results]);
                }
                if ($last) {
                    $cursor = Operation::firstOrNew(['uuid' => $this->cursor($room, $channel), 'kind' => 'mm_read', 'subject_id' => $marketId]);
                    if (($cursor->payload['last'] ?? 0) < $last) {
                        $cursor->fill(['connection_id' => 0, 'status' => 'read', 'payload' => ['last' => $last, 'identity' => $author, 'channel' => $channel]])->save();
                    }
                }

                return $channel;
            });
        } catch (\Throwable $failure) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $failure;
        }

        return redirect()->route('marketplace.public.organizer.messages', ['marketId' => $marketId, 'channel' => $channel])
            ->with('status', $data['action'] === 'report' ? 'Report recorded for review.' : '');
    }

    public function review(Request $request, int $entry)
    {
        abort_unless($this->access->canConfirmOrganizer($request->user()), 403);
        $decision = $request->validate(['decision' => 'required|in:keep,hide'])['decision'];
        DB::transaction(function () use ($entry, $decision, $request) {
            $message = Operation::lockForUpdate()->findOrFail($entry);
            abort_unless(str_starts_with($message->kind, 'mm_room_'), 404);
            $flags = Audit::where('action', 'market.message_reported')->where('subject_id', $entry)->lockForUpdate()->get();
            abort_if($flags->isEmpty(), 409);
            if ($decision === 'hide') {
                $message->update(['status' => 'hidden']);
            }
            foreach ($flags as $report) {
                $report->update(['action' => 'market.message_resolved']);
            }
            Audit::create(['action' => 'market.message_review', 'actor_user_id' => $request->user()->id, 'subject_id' => $entry,
                'details' => ['decision' => $decision, 'reports' => $flags->pluck('id')->all()]]);
        });

        return redirect()->route('marketplace.operator.hq')->with('status', 'Message reviewed.');
    }

    public function file(Request $request, int $marketId, int $entry)
    {
        $item = $this->entries($this->room($request, $marketId))->findOrFail($entry);
        $file = $item->payload['attachment'] ?? null;
        abort_unless($file && Storage::disk('local')->exists($file['path']), 404);

        return response(Crypt::decryptString(Storage::disk('local')->get($file['path'])), 200, [
            'Content-Type' => 'application/octet-stream', 'Content-Disposition' => 'attachment; filename="market-'.$item->id.'.'.$file['type'].'"',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }
}
