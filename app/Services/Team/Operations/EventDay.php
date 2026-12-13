<?php

namespace App\Services\Team\Operations;

use App\Models\TeamOperationAttempt;
use App\Models\TeamOperationRecord;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Run-of-show notes and handoffs belong to Teams, even for connected events. */
class EventDay
{
    public function __construct(private OperationsAccess $access) {}

    private const STEPS = ['pickup', 'setup', 'packages', 'pack', 'return'];

    private const FIELDS = ['pickup', 'pickup_address', 'setup_time', 'booth_number', 'packages', 'package_address', 'loadout_time', 'return_deadline', 'return_address'];

    private function admit(Tenant $tenant, User $user, TeamOperationRecord $event, bool $write): void
    {
        abort_unless($event->kind === 'event' && (int) $event->tenant_id === $tenant->id, 404);
        abort_unless($this->access->area($tenant, $user, $event->area_id, $write)->profile === 'events', 404);
        $this->access->record($tenant, $user, $event);
        abort_if($write && $event->status === 'cancelled', 409, 'This event was cancelled.');
    }

    public function read(Tenant $tenant, User $user, TeamOperationRecord $event): array
    {
        $this->admit($tenant, $user, $event, false);

        return $this->state($tenant, $user, $event);
    }

    private function state(Tenant $tenant, User $user, TeamOperationRecord $event): array
    {
        $admin = $this->access->admin($this->access->actor($tenant, $user));
        $query = TeamOperationAttempt::where(['tenant_id' => $tenant->id, 'area_id' => $event->area_id,
            'record_id' => $event->id, 'kind' => 'event.day', 'status' => 'accepted']);
        $result = ['id' => $event->id, 'event_version' => (int) $event->version, 'revision' => 0,
            'can_write' => $event->status !== 'cancelled' && $this->access->mayWrite($tenant, $user, $event->area_id),
            'can_plan' => $admin && $event->status !== 'cancelled', 'steps' => [], 'plan' => [], 'feedback' => []];
        $feedback = [];
        foreach ($query->get(['user_id', 'payload']) as $row) {
            $p = $row->payload;
            $revision = $p['revision'];
            $result['revision'] = max($result['revision'], $revision);
            if ($p['action'] === 'feedback') {
                if ($revision > ($feedback[$row->user_id]['revision'] ?? 0)) {
                    $feedback[$row->user_id] = ['revision' => $revision, 'author' => $p['author'], 'at' => $p['at'],
                        'mine' => (int) $row->user_id === $user->id, 'text' => $p['text']];
                }
            } elseif ($p['action'] === 'plan') {
                if ($revision > ($planRevision ?? 0)) {
                    $planRevision = $revision;
                    $result['plan'] = $p['plan'];
                }
            } elseif ($revision > ($result['steps'][$p['step']]['revision'] ?? 0)) {
                $result['steps'][$p['step']] = ['revision' => $revision, 'done' => $p['done'], 'author' => $p['author'], 'at' => $p['at']];
            }
        }
        $result['feedback'] = collect($feedback)->sortByDesc('revision')->values()->all();

        return $result;
    }

    public function save(Tenant $tenant, User $user, TeamOperationRecord $event, array $request): array
    {
        $this->admit($tenant, $user, $event, true);
        $input = Validator::make($request, [
            'request_id' => 'required|uuid', 'event_version' => 'required|integer|min:1', 'revision' => 'required|integer|min:0',
            'action' => 'required|in:check,feedback,plan',
            'step' => 'exclude_unless:action,check|required|in:'.implode(',', self::STEPS),
            'done' => 'exclude_unless:action,check|required|boolean',
            'text' => 'exclude_unless:action,feedback|required|string|max:2000',
            'plan' => 'exclude_unless:action,plan|present|array:'.implode(',', self::FIELDS),
            'plan.*' => 'nullable|string|max:500',
        ])->validate();
        if ($input['action'] === 'plan') {
            $this->access->financial($tenant, $user);
            ksort($input['plan']);
        }
        $hash = hash('sha256', json_encode([$event->id, $event->area_id, $input], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($tenant, $user, $event, $input, $hash) {
            $current = TeamOperationRecord::where(['tenant_id' => $tenant->id, 'area_id' => $event->area_id, 'kind' => 'event'])
                ->lockForUpdate()->findOrFail($event->id);
            abort_unless((int) $current->version === (int) $event->version && $current->connection_id === $event->connection_id, 409, 'Reopen the updated event.');
            $this->access->area($tenant, $user, $current->area_id, true);
            $state = $this->state($tenant, $user, $current);
            abort_unless($state['can_write'] && ($input['action'] !== 'plan' || $state['can_plan']), 403);
            $prior = TeamOperationAttempt::where(['tenant_id' => $tenant->id, 'user_id' => $user->id, 'request_id' => $input['request_id']])->first();
            if ($prior) {
                abort_unless($prior->kind === 'event.day' && hash_equals($prior->input_hash, $hash), 409, 'This change was already used elsewhere.');

                return $state;
            }
            abort_unless($state['revision'] === (int) $input['revision'] && (int) $current->version === (int) $input['event_version'], 409, 'The event changed. Refresh and review it before saving.');
            $payload = ['revision' => $state['revision'] + 1, 'author' => $user->name, 'at' => now()->toIso8601String(), 'action' => $input['action']];
            $payload += match ($input['action']) {
                'feedback' => ['text' => trim($input['text'])],
                'plan' => ['plan' => array_filter($input['plan'], fn ($value) => is_string($value) && trim($value) !== '')],
                'check' => ['step' => $input['step'], 'done' => (bool) $input['done']],
            };
            TeamOperationAttempt::create(['id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'area_id' => $current->area_id,
                'user_id' => $user->id, 'record_id' => $current->id, 'kind' => 'event.day', 'status' => 'accepted',
                'request_id' => $input['request_id'], 'input_hash' => $hash, 'payload' => $payload]);

            return $this->state($tenant, $user, $current);
        });
    }
}
