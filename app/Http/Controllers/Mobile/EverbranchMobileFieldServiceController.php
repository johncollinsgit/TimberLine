<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\FieldServiceFinancialDocument;
use App\Models\FieldServiceJob;
use App\Models\FieldServiceJobNote;
use App\Models\FieldServiceJobNotification;
use App\Models\FieldServiceMaterial;
use App\Models\FieldServiceTask;
use App\Models\FieldServiceTaskEvent;
use App\Models\FieldServiceVehicle;
use App\Models\MarketingProfile;
use App\Models\Tenant;
use App\Models\TenantMemberPreference;
use App\Models\User;
use App\Models\WorkspaceAsset;
use App\Services\FieldService\CollinsClientAccessService;
use App\Services\FieldService\FieldMaterialHandoffService;
use App\Services\FieldService\FieldServiceAccessService;
use App\Services\FieldService\FieldServiceJobLifecycleService;
use App\Services\FieldService\FieldServiceJobNotificationService;
use App\Services\FieldService\FieldServiceJobReadinessService;
use App\Services\FieldService\FieldServiceJobTransitionService;
use App\Services\FieldService\FieldServiceMyDayService;
use App\Services\FieldService\FieldServiceTaskAssignmentService;
use App\Services\FieldService\FieldServiceWorkCandidateService;
use App\Services\FieldService\FieldServiceWorkProfileService;
use App\Services\FieldService\TeamCommunicationService;
use App\Services\FieldService\WorkspaceAssetAuditService;
use App\Services\FieldService\WorkspaceAssetService;
use App\Services\Mobile\TenantMobileModuleRegistry;
use App\Services\Tenancy\LandlordOperatorActionAuditService;
use App\Services\Tenancy\TenantFinancialAccess;
use App\Support\Marketing\MarketingIdentityNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class EverbranchMobileFieldServiceController extends Controller
{
    public function __construct(protected TenantMobileModuleRegistry $modules, private FieldMaterialHandoffService $handoffs) {}

    public function index(Request $request, FieldServiceAccessService $access, FieldServiceWorkProfileService $profiles, FieldServiceJobReadinessService $readiness, TenantFinancialAccess $financialAccess, FieldServiceWorkCandidateService $candidates): JsonResponse
    {
        $tenant = $this->tenant($request);
        $user = $this->user($request);
        $validated = $request->validate([
            'view' => ['nullable', 'in:calendar,list'],
            'filter' => ['nullable', 'in:mine,active,quotes,history'],
            'bucket' => ['nullable', 'in:current,generators,potential,past'],
            'queue' => ['nullable', 'in:field,imports'],
            'month' => ['nullable', 'date_format:Y-m'],
            'q' => ['nullable', 'string', 'max:160'],
            'sort' => ['nullable', 'in:status,scheduled_for,priority,customer,title,hours,updated_at'],
            'direction' => ['nullable', 'in:asc,desc'],
            'cursor' => ['nullable', 'string', 'max:1000'],
            'limit' => ['nullable', 'integer', 'min:10', 'max:50'],
        ]);
        $bucket = (string) ($validated['bucket'] ?? match ($validated['filter'] ?? null) {
            'history' => 'past', 'quotes' => 'potential', default => 'current'
        });
        $view = (string) ($validated['view'] ?? (array_key_exists('bucket', $validated) ? 'list' : 'calendar'));
        $filter = (string) ($validated['filter'] ?? ($access->canViewAllJobs($user, $tenant) ? 'active' : 'mine'));
        $owner = $financialAccess->allows($user, $tenant);
        if ($bucket === 'potential') {
            abort_unless($owner, 403);

            return response()->json([
                'contract_version' => 7, 'bucket' => 'potential', 'view' => 'list',
                'viewer' => ['role' => $access->role($user, $tenant), 'capabilities' => [...$access->capabilities($user, $tenant), 'manage_job_drafts' => $owner]],
                'job_drafts' => $candidates->pending($tenant)->map(fn ($candidate): array => [
                    'id' => (int) $candidate->id, 'title' => $candidate->title,
                    'customer' => ['name' => $candidate->customer_name, 'email' => $candidate->customer_email, 'phone' => $candidate->customer_phone],
                    'description' => $candidate->description,
                    'address' => ['line_1' => $candidate->service_address_line_1, 'line_2' => $candidate->service_address_line_2, 'city' => $candidate->service_city, 'state' => $candidate->service_state, 'postal_code' => $candidate->service_postal_code, 'country' => $candidate->service_country],
                    'updated_at' => $candidate->updated_at?->toIso8601String(),
                ])->values(),
                'counts' => $this->counts($tenant, $user, $access),
            ]);
        }
        $month = Carbon::createFromFormat('Y-m', (string) ($validated['month'] ?? now()->format('Y-m')))->startOfMonth();
        $query = FieldServiceJob::query()->forTenantId((int) $tenant->id)
            ->notGeneratedQuickBooksInvoice()
            ->with([
                'assignedUser:id,name', 'participants:id,name', 'vehicles:id,tenant_id,name,identifier,status',
                'tenant:id,slug',
                'assets' => fn ($assets) => $assets->where('visibility', 'team')->where('mime_type', 'like', 'image/%')->latest('id')->limit(1),
                'equipment:id,tenant_id,equipment_type,name,manufacturer,model_number,installed_at,last_serviced_at,next_service_due_at,maintenance_interval_days,status',
                'materials:id,tenant_id,field_service_job_id,requested_by_user_id,field_material_catalog_item_id,external_source,quantity,pulled_quantity,loaded_quantity,used_quantity,status',
                ...$this->handoffs->relations($tenant->id, 'materials.', summary: true),
                'timeSessions' => fn ($sessions) => $sessions->whereIn('status', ['running', 'paused'])->select(['id', 'tenant_id', 'field_service_job_id', 'user_id', 'status', 'clocked_in_at', 'break_seconds']),
            ])
            ->withCount([
                'tasks', 'notes',
                'timeSessions as running_timers_count' => fn ($sessions) => $sessions->whereIn('status', ['running', 'paused']),
                'assets as photos_count' => fn ($assets) => $assets->where('mime_type', 'like', 'image/%'),
                'assets as documents_count' => fn ($assets) => $assets->where('mime_type', 'not like', 'image/%'),
            ])
            ->withSum(['timeEntries as manual_minutes' => fn ($entries) => $entries->whereIn('status', ['submitted', 'approved'])], 'duration_minutes')
            ->withSum(['timeSessions as timer_seconds' => fn ($sessions) => $sessions->whereIn('status', ['submitted', 'approved'])], 'duration_seconds');
        if ($owner) {
            $query->withSum('financialDocuments as financial_total', 'total_amount')
                ->withSum('financialDocuments as financial_balance', 'balance');
        }
        $access->scopeVisibleJobs($query, $user, $tenant);
        if ($bucket === 'past') {
            $query->whereIn('operational_status', ['complete', 'canceled', 'history']);
        } elseif ($bucket === 'generators') {
            $query->where(function (Builder $generatorJobs): void {
                $generatorJobs->where(function (Builder $active): void {
                    $active->whereNull('archived_at')
                        ->whereIn('operational_status', ['active', 'scheduled', 'needs_details', 'blocked']);
                })->orWhere('operational_status', 'complete');
            });
            $this->scopeGeneratorJobs($query);
        } else {
            $query->whereNull('archived_at');
            $this->applyFilter($query, $filter, $user);

            if ($bucket === 'current') {
                $this->excludeGeneratorJobs($query);
            }
        }
        $search = trim((string) ($validated['q'] ?? ''));
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(fn (Builder $jobs) => $jobs->where('title', 'like', $like)
                ->orWhere('customer_name', 'like', $like)->orWhere('service_address_line_1', 'like', $like)
                ->orWhere('service_city', 'like', $like)->orWhereHas('notes', fn (Builder $notes) => $notes->where('body', 'like', $like)));
        }

        if ($view === 'calendar') {
            $scheduled = (clone $query)->whereBetween('scheduled_for', [$month, $month->copy()->endOfMonth()])
                ->orderBy('scheduled_for')->limit(200)->get();
            $unscheduled = (clone $query)->whereNull('scheduled_for')
                ->whereIn('operational_status', ['active', 'needs_details', 'blocked'])
                ->orderByDesc('last_financial_activity_at')->orderByDesc('updated_at')->limit(50)->get();

            return response()->json([
                'contract_version' => 7, 'profile' => $profiles->forTenant($tenant),
                'viewer' => ['role' => $access->role($user, $tenant), 'capabilities' => [...$access->capabilities($user, $tenant), 'manage_job_drafts' => $owner]],
                'view' => 'calendar', 'filter' => $filter, 'month' => $month->format('Y-m'),
                'days' => $scheduled->groupBy(fn (FieldServiceJob $job): string => $job->scheduled_for?->toDateString() ?? '')
                    ->map(fn ($jobs) => $jobs->map(fn (FieldServiceJob $job): array => $this->summary($job, $readiness, $owner, $access->canManageJobs($user, $tenant)))->values())->all(),
                'unscheduled' => $unscheduled->map(fn (FieldServiceJob $job): array => $this->summary($job, $readiness, $owner, $access->canManageJobs($user, $tenant)))->values(),
                'counts' => $this->counts($tenant, $user, $access),
            ]);
        }

        // Only the opt-in Field list separates unscheduled imports. Keep active,
        // assigned and scheduled work visible, including jobs originating in accounting.
        $queueCounts = [];
        if ($bucket === 'current' && isset($validated['queue'])) {
            $imports = static fn (Builder $jobs) => $jobs
                ->whereIn('external_source', ['quickbooks_reviewed', 'quickbooks'])
                ->whereNotNull('operational_status')->where('operational_status', 'needs_details')
                ->whereNull('scheduled_for')->whereNull('assigned_user_id')->whereNull('started_at')
                ->whereDoesntHave('participants');
            $queueCounts['imports'] = (clone $query)->where($imports)->count();
            if ($validated['queue'] === 'imports') {
                $query->where($imports);
            } else {
                // NOT (NULL IN (...)) is UNKNOWN. Keep manually created rows explicitly.
                $query->where(fn (Builder $rows) => $rows->whereNull('external_source')->orWhereNot($imports));
            }
            $queueCounts['active'] = (clone $query)->count();
        }

        $sort = (string) ($validated['sort'] ?? 'status');
        $direction = (string) ($validated['direction'] ?? 'asc');
        $this->applySort($query, $sort, $direction);
        $page = $query->cursorPaginate((int) ($validated['limit'] ?? 30), ['*'], 'cursor', $validated['cursor'] ?? null);
        $jobs = $page->getCollection();

        return response()->json([
            'contract_version' => 7, 'profile' => $profiles->forTenant($tenant), 'bucket' => $bucket,
            'viewer' => ['role' => $access->role($user, $tenant), 'capabilities' => [...$access->capabilities($user, $tenant), 'manage_job_drafts' => $owner]],
            'view' => 'list', 'filter' => $filter,
            'jobs' => $jobs->map(fn (FieldServiceJob $job): array => $this->summary($job, $readiness, $owner, $access->canManageJobs($user, $tenant)))->values(),
            'next_cursor' => $page->nextCursor()?->encode(),
            'counts' => $queueCounts + $this->counts($tenant, $user, $access),
        ]);
    }

    public function show(Request $request, string $tenant, FieldServiceJob $job, FieldServiceAccessService $access, TenantFinancialAccess $financialAccess, FieldServiceJobReadinessService $readiness, FieldServiceWorkProfileService $profiles, FieldServiceTaskAssignmentService $assignments): JsonResponse
    {
        $tenantModel = $this->tenant($request);
        $user = $this->user($request);
        abort_unless($access->canAccessJob($user, $tenantModel, $job), 404);
        $owner = $financialAccess->allows($user, $tenantModel);
        $job->load([
            'assignedUser:id,name,email', 'participants:id,name,email', 'tasks.assignedUser:id,name', 'tasks.assignees:id,name,email', 'tasks.events.actor:id,name', 'tasks.createdBy:id,name', 'tasks.completedBy:id,name',
            'vehicles:id,tenant_id,name,identifier,status', 'equipment:id,tenant_id,equipment_type,name,manufacturer,model_number,installed_at,last_serviced_at,next_service_due_at,maintenance_interval_days,status', 'materials:id,tenant_id,field_service_job_id,requested_by_user_id,field_material_catalog_item_id,name,quantity,pulled_quantity,loaded_quantity,used_quantity,status,unit,external_source,notes,created_at',
            'materials.requestedBy:id,name',
            ...$this->handoffs->relations($tenantModel->id, 'materials.'),
            'timeSessions' => fn ($sessions) => $sessions->whereIn('status', ['running', 'paused'])->select(['id', 'tenant_id', 'field_service_job_id', 'user_id', 'status', 'clocked_in_at', 'break_seconds']),
            'assets' => fn ($assets) => $assets->when(! $owner, fn ($query) => $query->where('visibility', 'team'))->latest('captured_at')->latest('id'),
            'notes' => fn ($notes) => $notes->when(! $owner, fn ($query) => $query->where(fn ($visibility) => $visibility->whereNull('metadata->visibility')->orWhere('metadata->visibility', '!=', 'owner')))->latest('noted_at'),
            'notes.createdBy:id,name', 'notes.mentions:id,name',
            'financialDocuments' => fn ($documents) => $documents->when(! $owner, fn ($query) => $query->whereRaw('1 = 0'))->orderByDesc('transaction_date'),
        ]);
        $job->loadCount(['tasks', 'notes', 'timeSessions as running_timers_count' => fn ($sessions) => $sessions->whereIn('status', ['running', 'paused'])]);
        $job->loadSum(['timeEntries as manual_minutes' => fn ($entries) => $entries->whereIn('status', ['submitted', 'approved'])], 'duration_minutes');
        $job->loadSum(['timeSessions as timer_seconds' => fn ($sessions) => $sessions->whereIn('status', ['submitted', 'approved'])], 'duration_seconds');
        if ($owner) {
            $job->loadSum('financialDocuments as financial_total', 'total_amount');
            $job->loadSum('financialDocuments as financial_balance', 'balance');
        }

        $canManage = $access->canManageJobs($user, $tenantModel);
        $canUpdate = $access->canUpdateProgress($user, $tenantModel, $job);

        return response()->json(['job' => [
            ...$this->summary($job, $readiness, $owner, $canManage),
            'material_handoffs_enabled' => $this->handoffs->enabled($tenantModel->id),
            'description' => $job->description,
            'customer_email' => $access->canViewCustomerContact($user, $tenantModel) ? $job->customer_email : null,
            'customer_phone' => $access->canViewCustomerContact($user, $tenantModel) ? $job->customer_phone : null,
            'can_view_customer_contact' => $access->canViewCustomerContact($user, $tenantModel),
            'lock_box_code' => $job->lock_box_code,
            'address' => $this->addressPayload($job),
            'project_manager' => $this->projectManagerPayload($job),
            'lead' => $job->assignedUser ? ['id' => (int) $job->assignedUser->id, 'name' => (string) $job->assignedUser->name] : null,
            'participants' => $job->participants->map(fn (User $member): array => ['id' => (int) $member->id, 'name' => (string) $member->name, 'role' => (string) $member->pivot->role])->values(),
            'scheduled_end_at' => $job->scheduled_end_at?->toIso8601String(),
            'started_at' => $job->started_at?->toIso8601String(),
            'completed_at' => $job->completed_at?->toIso8601String(),
            'canceled_at' => $job->canceled_at?->toIso8601String(),
            'blocked_reason' => $job->blocked_reason,
            'materials' => $job->materials->map(fn (FieldServiceMaterial $material): array => [
                ...$this->materialPayload($material, $user, $canManage, $canUpdate),
                'comments' => $job->notes
                    ->filter(fn (FieldServiceJobNote $note): bool => (int) data_get($note->metadata, 'field_service_material_id', 0) === (int) $material->id
                        && data_get($note->metadata, 'source') === 'material_comment')
                    ->sortBy('id')
                    ->map(fn (FieldServiceJobNote $note): array => [
                        'id' => (int) $note->id,
                        'body' => (string) $note->body,
                        'created_by' => $note->createdBy?->name ?: 'Team member',
                        'created_at' => $note->created_at?->toIso8601String(),
                    ])->values(),
                'photos' => $job->assets
                    ->filter(fn (WorkspaceAsset $asset): bool => (int) data_get($asset->metadata, 'field_service_material_id', 0) === (int) $material->id
                        && str_starts_with((string) $asset->mime_type, 'image/'))
                    ->map(fn (WorkspaceAsset $asset): array => $this->assetPayload($asset, $tenantModel))->values(),
            ])->values(),
            'tasks' => $job->tasks->sortBy(['sort_order', 'due_at'])->map(fn (FieldServiceTask $task): array => [
                ...$assignments->payload($task),
                'can_update' => $access->canUpdateTask($user, $tenantModel, $job, $task),
                'photos' => $job->assets->filter(fn (WorkspaceAsset $asset): bool => (int) data_get($asset->metadata, 'field_service_task_id', 0) === (int) $task->id && str_starts_with((string) $asset->mime_type, 'image/'))->map(fn (WorkspaceAsset $asset): array => $this->assetPayload($asset, $tenantModel))->values(),
                'created_by' => $task->createdBy?->name, 'completed_by' => $task->completedBy?->name,
                'events' => $task->events->sortByDesc('id')->take(20)->map(fn ($event): array => [
                    'id' => (int) $event->id, 'type' => $event->event_type, 'from_status' => $event->from_status,
                    'to_status' => $event->to_status, 'note' => $event->note, 'actor' => $event->actor?->name,
                    'created_at' => $event->created_at?->toIso8601String(),
                ])->values(),
            ])->values(),
            'photos' => $job->assets->filter(fn (WorkspaceAsset $asset): bool => str_starts_with((string) $asset->mime_type, 'image/'))->map(fn (WorkspaceAsset $asset): array => $this->assetPayload($asset, $tenantModel))->values(),
            'plans' => $job->assets->filter(fn (WorkspaceAsset $asset): bool => in_array('job-plan', (array) $asset->tags, true))->map(fn (WorkspaceAsset $asset): array => $this->assetPayload($asset, $tenantModel))->values(),
            'documents' => $job->assets->reject(fn (WorkspaceAsset $asset): bool => str_starts_with((string) $asset->mime_type, 'image/') || in_array('job-plan', (array) $asset->tags, true))->map(fn (WorkspaceAsset $asset): array => $this->assetPayload($asset, $tenantModel))->values(),
            'activity' => $job->notes->map(fn (FieldServiceJobNote $note): array => ['id' => (int) $note->id, 'body' => $note->body, 'status_update' => $note->status_update, 'noted_at' => $note->noted_at?->toIso8601String(), 'created_by' => $note->createdBy?->name ?: 'QuickBooks', 'source' => data_get($note->metadata, 'source', 'everbranch'), 'mentions' => $note->mentions->map(fn (User $mentioned): array => ['id' => (int) $mentioned->id, 'name' => $mentioned->name])->values(), 'attachments' => $job->assets->filter(fn (WorkspaceAsset $asset): bool => (int) data_get($asset->metadata, 'field_service_job_note_id', 0) === (int) $note->id)->map(fn (WorkspaceAsset $asset): array => $this->assetPayload($asset, $tenantModel))->values(), 'can_delete' => $access->canManageJobs($user, $tenantModel)])->values(),
            'financials' => $owner ? $job->financialDocuments->map(fn ($document): array => ['id' => (int) $document->id, 'type' => $document->document_type, 'number' => $document->document_number, 'status' => $document->status, 'transaction_date' => $document->transaction_date?->toDateString(), 'total' => (float) $document->total_amount, 'balance' => (float) $document->balance])->values() : [],
            'can_manage' => $canManage,
            'can_edit' => $access->canCreateJobs($user, $tenantModel),
            'can_edit_customer' => $access->canManageJobs($user, $tenantModel)
                && app(CollinsClientAccessService::class)->allows($user, $tenantModel),
            'can_update_progress' => $canUpdate,
            'can_clock' => $access->canClockJob($user, $tenantModel, $job) && in_array((string) $job->operational_status, ['active', 'scheduled', 'needs_details', 'blocked'], true),
            'viewer' => ['role' => $access->role($user, $tenantModel), 'capabilities' => $access->capabilities($user, $tenantModel)],
            'profile' => $profiles->forTenant($tenantModel),
        ]]);
    }

    public function myDay(Request $request, FieldServiceMyDayService $myDay): JsonResponse
    {
        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'period' => ['nullable', 'in:today,week,month'],
        ]);

        return response()->json($myDay->build(
            $this->tenant($request),
            $this->user($request),
            $validated['date'] ?? null,
            (string) ($validated['period'] ?? 'month'),
        ));
    }

    public function tasks(Request $request, FieldServiceAccessService $access, FieldServiceTaskAssignmentService $assignments): JsonResponse
    {
        $tenant = $this->tenant($request);
        $user = $this->user($request);
        $validated = $request->validate([
            'scope' => ['nullable', 'in:assigned_to_me'],
            'status' => ['nullable', 'in:open,in_progress,waiting,done,all'],
            'cursor' => ['nullable', 'string', 'max:1000'],
            'limit' => ['nullable', 'integer', 'min:10', 'max:50'],
        ]);
        $status = (string) ($validated['status'] ?? 'open');
        $now = now();
        $query = FieldServiceTask::query()->forTenantId((int) $tenant->id)
            ->select('field_service_tasks.*')
            ->selectRaw('case when due_at is not null and due_at < ? then 0 else 1 end as overdue_rank', [$now])
            ->selectRaw("case when priority = 'urgent' then 0 else 1 end as urgent_rank")
            ->selectRaw('case when due_at is null then 1 else 0 end as no_due_rank')
            ->with(['job:id,tenant_id,title,operational_status,scheduled_for', 'assignedUser:id,name,email', 'assignees:id,name,email'])
            ->whereHas('job', function (Builder $jobs) use ($access, $user, $tenant): void {
                $access->scopeVisibleJobs($jobs, $user, $tenant);
            })
            ->where(fn (Builder $assigned) => $assigned->where('assigned_user_id', (int) $user->id)
                ->orWhereHas('assignees', fn (Builder $assignees) => $assignees->whereKey((int) $user->id)));
        if ($status === 'open') {
            $query->where('status', '!=', 'done');
        } elseif ($status !== 'all') {
            $query->where('status', $status);
        }
        $page = $query->orderBy('overdue_rank')->orderBy('urgent_rank')
            ->orderBy('no_due_rank')->orderBy('due_at')->orderBy('id')
            ->cursorPaginate((int) ($validated['limit'] ?? 30), ['*'], 'cursor', $validated['cursor'] ?? null);

        return response()->json([
            'contract_version' => 7,
            'scope' => 'assigned_to_me',
            'tasks' => $page->getCollection()->map(fn (FieldServiceTask $task): array => [
                ...$assignments->payload($task),
                'job_title' => $task->job?->title,
                'destination' => ['kind' => 'field_service_job', 'id' => (int) $task->field_service_job_id, 'tab' => 'tasks'],
            ])->values(),
            'next_cursor' => $page->nextCursor()?->encode(),
        ]);
    }

    public function storeJob(Request $request, FieldServiceAccessService $access, FieldServiceJobReadinessService $readiness, FieldServiceJobNotificationService $notifications, MarketingIdentityNormalizer $identityNormalizer): JsonResponse
    {
        $tenant = $this->tenant($request);
        $user = $this->user($request);
        abort_unless($access->canCreateJobs($user, $tenant), 403);
        $canManage = $access->canManageJobs($user, $tenant);
        $validated = $request->validate([
            'customer_id' => ['nullable', 'integer'], 'customer_name' => ['nullable', 'string', 'max:255'],
            'customer_email' => ['nullable', 'email', 'max:255'], 'customer_phone' => ['nullable', 'string', 'max:80'],
            'project_manager_name' => ['nullable', 'string', 'max:255'], 'project_manager_company' => ['nullable', 'string', 'max:255'],
            'project_manager_phone' => ['nullable', 'string', 'max:80'], 'project_manager_email' => ['nullable', 'email', 'max:255'],
            'title' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:5000'],
            'priority' => ['nullable', 'in:low,normal,high,urgent'], 'scheduled_for' => ['nullable', 'date'], 'scheduled_end_at' => ['nullable', 'date', 'after_or_equal:scheduled_for'],
            'service_address_line_1' => ['nullable', 'string', 'max:255'], 'service_address_line_2' => ['nullable', 'string', 'max:255'],
            'service_city' => ['nullable', 'string', 'max:120'], 'service_state' => ['nullable', 'string', 'max:80'],
            'service_postal_code' => ['nullable', 'string', 'max:40'], 'service_country' => ['nullable', 'string', 'max:80'],
            'lock_box_code' => ['nullable', 'string', 'max:120'], 'assigned_user_id' => ['nullable', 'integer'],
            'participant_user_ids' => ['nullable', 'array', 'max:50'], 'participant_user_ids.*' => ['integer'],
            'vehicle_ids' => ['nullable', 'array', 'max:20'], 'vehicle_ids.*' => ['integer'],
            'invoice_ids' => ['nullable', 'array', 'max:20'], 'invoice_ids.*' => ['integer'],
            'first_task' => ['nullable', 'string', 'max:255'],
        ]);
        if (! ($canManage && app(CollinsClientAccessService::class)->allows($user, $tenant))) {
            abort_if(collect(['customer_id', 'customer_name', 'customer_email', 'customer_phone'])
                ->contains(fn (string $key): bool => filled($validated[$key] ?? null)), 403, 'Only the client owner can set the customer.');
            abort_if(filled($validated['invoice_ids'] ?? []), 403);
        }
        $profile = null;
        if (is_numeric($validated['customer_id'] ?? null)) {
            $profile = MarketingProfile::query()->forTenantId((int) $tenant->id)->find((int) $validated['customer_id']);
            abort_unless($profile, 422, 'Choose a customer from this workspace.');
        }
        if (! $profile && filled($validated['customer_name'] ?? null)) {
            $name = trim((string) $validated['customer_name']);
            [$first, $last] = array_pad(preg_split('/\s+/', $name, 2) ?: [], 2, null);
            $email = Str::lower(trim((string) ($validated['customer_email'] ?? '')));
            $phone = trim((string) ($validated['customer_phone'] ?? ''));
            $normalizedPhone = $phone !== '' ? $identityNormalizer->normalizePhone($phone) : null;
            $profile = ($email !== '' || $normalizedPhone !== null)
                ? MarketingProfile::query()->forTenantId((int) $tenant->id)
                    ->where(function (Builder $profiles) use ($email, $normalizedPhone): void {
                        if ($email !== '') {
                            $profiles->where('normalized_email', $email);
                        }
                        if ($normalizedPhone !== null) {
                            $email !== '' ? $profiles->orWhere('normalized_phone', $normalizedPhone) : $profiles->where('normalized_phone', $normalizedPhone);
                        }
                    })->first()
                : null;
            $profile ??= MarketingProfile::query()->create([
                'tenant_id' => (int) $tenant->id, 'first_name' => $first, 'last_name' => $last,
                'email' => $email ?: null, 'normalized_email' => $email ?: null, 'phone' => $phone ?: null, 'normalized_phone' => $normalizedPhone,
                'address_line_1' => $validated['service_address_line_1'] ?? null,
                'address_line_2' => $validated['service_address_line_2'] ?? null,
                'city' => $validated['service_city'] ?? null,
                'state' => $validated['service_state'] ?? null,
                'postal_code' => $validated['service_postal_code'] ?? null,
                'country' => $validated['service_country'] ?? null,
                'source_channels' => ['field_service'],
            ]);
            if ($profile->exists) {
                $profile->fill([
                    'phone' => $profile->phone ?: ($phone ?: null),
                    'normalized_phone' => $profile->normalized_phone ?: $normalizedPhone,
                    'address_line_1' => $profile->address_line_1 ?: ($validated['service_address_line_1'] ?? null),
                    'address_line_2' => $profile->address_line_2 ?: ($validated['service_address_line_2'] ?? null),
                    'city' => $profile->city ?: ($validated['service_city'] ?? null),
                    'state' => $profile->state ?: ($validated['service_state'] ?? null),
                    'postal_code' => $profile->postal_code ?: ($validated['service_postal_code'] ?? null),
                    'country' => $profile->country ?: ($validated['service_country'] ?? null),
                    'source_channels' => array_values(array_unique([...((array) $profile->source_channels), 'field_service'])),
                ]);
                if ($profile->isDirty()) {
                    $profile->save();
                }
            }
        }
        $assigned = null;
        $invoiceIds = collect((array) ($validated['invoice_ids'] ?? []))->filter(fn ($id): bool => is_numeric($id))->map(fn ($id): int => (int) $id)->unique()->values();
        if ($invoiceIds->isNotEmpty()) {
            $matching = FieldServiceFinancialDocument::query()->forTenantId((int) $tenant->id)
                ->where('document_type', 'invoice')->whereIn('id', $invoiceIds)->count();
            abort_unless($matching === $invoiceIds->count(), 422, 'Choose invoices from this workspace.');
        }
        $job = FieldServiceJob::query()->create([
            'tenant_id' => (int) $tenant->id, 'marketing_profile_id' => $profile ? (int) $profile->id : null, 'assigned_user_id' => null,
            'title' => $validated['title'], 'status' => 'open', 'status_source' => 'system', 'priority' => $validated['priority'] ?? 'normal',
            'customer_name' => $profile ? (trim(implode(' ', array_filter([$profile->first_name, $profile->last_name]))) ?: ($validated['customer_name'] ?? null)) : null,
            'customer_email' => $profile ? ($validated['customer_email'] ?? $profile->email) : null,
            'customer_phone' => $profile ? ($validated['customer_phone'] ?? $profile->phone) : null,
            'project_manager_name' => $validated['project_manager_name'] ?? null, 'project_manager_company' => $validated['project_manager_company'] ?? null,
            'project_manager_phone' => $validated['project_manager_phone'] ?? null, 'project_manager_email' => $validated['project_manager_email'] ?? null,
            'description' => $validated['description'] ?? null, 'lock_box_code' => $validated['lock_box_code'] ?? null,
            'service_address_line_1' => $validated['service_address_line_1'] ?? null, 'service_address_line_2' => $validated['service_address_line_2'] ?? null,
            'service_city' => $validated['service_city'] ?? null, 'service_state' => $validated['service_state'] ?? null,
            'service_postal_code' => $validated['service_postal_code'] ?? null, 'service_country' => $validated['service_country'] ?? null,
            'scheduled_for' => $validated['scheduled_for'] ?? null, 'scheduled_end_at' => $validated['scheduled_end_at'] ?? null,
        ]);
        $ids = $tenant->users()->wherePivot('membership_active', true)->where('users.is_active', true)
            ->whereIn('users.id', (array) ($validated['participant_user_ids'] ?? []))
            ->pluck('users.id')->map(fn ($id): int => (int) $id);
        if ($ids->isEmpty()) {
            $ids = collect([(int) $user->id]);
        }
        $job->participants()->sync($ids->mapWithKeys(fn (int $id): array => [$id => ['tenant_id' => (int) $tenant->id, 'role' => 'member', 'following' => true]])->all());
        $vehicleIds = \App\Models\FieldServiceVehicle::query()->forTenantId((int) $tenant->id)->whereIn('id', (array) ($validated['vehicle_ids'] ?? []))->pluck('id')->map(fn ($id): int => (int) $id);
        $job->vehicles()->sync($vehicleIds->mapWithKeys(fn (int $id): array => [$id => ['tenant_id' => (int) $tenant->id, 'assigned_by_user_id' => (int) $user->id]])->all());
        if ($invoiceIds->isNotEmpty()) {
            FieldServiceFinancialDocument::query()->forTenantId((int) $tenant->id)
                ->where('document_type', 'invoice')->whereIn('id', $invoiceIds)
                ->update(['field_service_job_id' => (int) $job->id, 'updated_at' => now()]);
        }
        if (filled($validated['first_task'] ?? null)) {
            $task = FieldServiceTask::query()->create([
                'tenant_id' => (int) $tenant->id,
                'field_service_job_id' => (int) $job->id,
                'assigned_user_id' => $assigned,
                'created_by_user_id' => (int) $user->id,
                'title' => trim((string) $validated['first_task']),
                'status' => 'open',
                'priority' => $validated['priority'] ?? 'normal',
            ]);
            if ($assigned) {
                app(FieldServiceTaskAssignmentService::class)->sync($task, $tenant, $user, [$assigned]);
            }
        }
        $job->load('participants');
        $job->forceFill(['operational_status' => $readiness->forJob($job)['ready'] ? 'scheduled' : 'needs_details'])->save();
        $notifications->notifyJobEvent($job, $user, 'schedule_changed', 'New job: '.$job->title.'.', 'job-created:'.$job->id, $ids->all());

        return response()->json(['ok' => true, 'job_id' => (int) $job->id, 'destination' => ['kind' => 'field_service_job', 'id' => (int) $job->id]], 201);
    }

    public function transitionJob(Request $request, string $tenant, FieldServiceJob $job, FieldServiceAccessService $access, FieldServiceJobTransitionService $transitions): JsonResponse
    {
        $tenantModel = $this->tenant($request);
        $user = $this->user($request);
        abort_unless((int) $job->tenant_id === (int) $tenantModel->id, 404);
        $validated = $request->validate(['action' => ['required', 'in:start,complete,cancel,archive,reopen'], 'reason' => ['nullable', 'string', 'max:500'], 'completed_at' => ['nullable', 'date_format:Y-m-d']]);
        $managerAction = in_array($validated['action'], ['cancel', 'archive', 'reopen'], true);
        abort_unless($managerAction ? $access->canManageJobs($user, $tenantModel) : $access->canUpdateProgress($user, $tenantModel, $job), 403);
        $result = $transitions->transition($tenantModel, $job, $user, $validated['action'], $validated['reason'] ?? null, $validated['completed_at'] ?? null);

        return response()->json(['ok' => true, 'status' => $result['job']->operational_status, 'delivery' => $result['delivery']]);
    }

    public function comment(Request $request, string $tenant, FieldServiceJob $job, FieldServiceAccessService $access, FieldServiceJobLifecycleService $lifecycle, FieldServiceJobNotificationService $notifications, WorkspaceAssetService $assets, TeamCommunicationService $team): JsonResponse
    {
        $tenantModel = $this->tenant($request);
        $user = $this->user($request);
        abort_unless($access->canAccessJob($user, $tenantModel, $job), 404);
        $validated = $request->validate([
            'body' => ['nullable', 'string', 'max:5000', 'required_without_all:attachments,attachment_asset_ids'],
            'mention_user_ids' => ['nullable', 'array', 'max:30'],
            'mention_user_ids.*' => ['integer'],
            'status_update' => ['nullable', 'in:active,blocked,complete,quote'],
            'attachments' => ['nullable', 'array', 'max:20'],
            'attachments.*' => ['required', 'file', 'max:25600'],
            'attachment_asset_ids' => ['nullable', 'array', 'max:20'],
            'attachment_asset_ids.*' => ['required', 'integer', 'distinct', 'min:1'],
        ]);
        if (filled($validated['status_update'] ?? null)) {
            abort_unless($access->canManageJobs($user, $tenantModel), 403);
        }
        $mentionIds = $tenantModel->users()->whereIn('users.id', (array) ($validated['mention_user_ids'] ?? []))->pluck('users.id')->map(fn ($id): int => (int) $id)->all();
        $linkedIds = collect($validated['attachment_asset_ids'] ?? [])->map(fn ($id): int => (int) $id)->all();
        // Field web uploads photos and PDFs in chunks first. Claim each asset for one note only.
        [$note, $linkedAssets] = DB::transaction(function () use ($tenantModel, $user, $job, $validated, $linkedIds): array {
            $linkedAssets = WorkspaceAsset::query()->forTenantId((int) $tenantModel->id)
                ->whereIn('id', $linkedIds)->where('uploaded_by_user_id', (int) $user->id)
                ->where('visibility', 'team')->whereIn('mime_type', ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                ->whereHas('jobs', fn ($query) => $query->whereKey((int) $job->id))
                ->orderBy('id')->lockForUpdate()->get();
            abort_unless($linkedAssets->count() === count($linkedIds) && $linkedAssets->every(fn (WorkspaceAsset $asset): bool => ! data_get($asset->metadata, 'field_service_job_note_id')), 422, 'A selected attachment is unavailable for this job note.');
            $note = FieldServiceJobNote::query()->create([
                'tenant_id' => (int) $tenantModel->id, 'field_service_job_id' => (int) $job->id,
                'created_by_user_id' => (int) $user->id, 'body' => trim((string) ($validated['body'] ?? '')) ?: 'Added attachments.',
                'status_update' => $validated['status_update'] ?? null, 'noted_at' => now(),
                'metadata' => ['source' => 'everbranch_mobile'],
            ]);
            foreach ($linkedAssets as $linkedAsset) {
                $linkedAsset->forceFill(['metadata' => [...($linkedAsset->metadata ?: []), 'field_service_job_note_id' => (int) $note->id]])->save();
            }

            return [$note, $linkedAssets];
        });
        // Store each attachment once with its note relationship. This is the shared
        // record read by both the website's Updates panel and the mobile app.
        $attachments = collect($request->file('attachments', []))->map(fn (UploadedFile $file) => $assets->storeUpload(
            $tenantModel,
            $user,
            $file,
            [(int) $job->id],
            'team',
            null,
            ['job-update'],
            ['field_service_job_note_id' => (int) $note->id],
        ));
        $allAttachments = $attachments->concat($linkedAssets);
        if ($allAttachments->isNotEmpty()) {
            $note->forceFill(['metadata' => ['source' => 'everbranch_mobile', 'attachment_asset_ids' => $allAttachments->pluck('id')->map(fn ($id): int => (int) $id)->all()]])->save();
        }
        if ($mentionIds !== []) {
            $note->mentions()->sync(collect($mentionIds)->mapWithKeys(fn (int $id): array => [$id => ['tenant_id' => (int) $tenantModel->id]])->all());
        }
        if (filled($validated['status_update'] ?? null)) {
            $lifecycle->setManualStatus($job, (string) $validated['status_update']);
        }
        $delivery = $notifications->notifyComment($job, $note, $user, $mentionIds);
        foreach ($mentionIds as $mentionedId) {
            if ($mentionedId === (int) $user->id) {
                continue;
            }
            $recipient = $tenantModel->users()->whereKey($mentionedId)->wherePivot('membership_active', true)->where('users.is_active', true)->first();
            if ($recipient) {
                $channel = $team->directChannel($tenantModel, $user, $recipient);
                $team->post($tenantModel, $user, $channel,
                    $user->name.' mentioned you in '.$job->title."\n[[job:".$job->id.']]',
                    'job-note-mention-'.$note->id.'-'.$mentionedId);
            }
        }

        return response()->json(['ok' => true, 'comment_id' => (int) $note->id, 'attachments' => $allAttachments->map(fn (WorkspaceAsset $asset): array => $this->assetPayload($asset, $tenantModel))->values(), 'delivery' => $delivery], 201);
    }

    public function destroyComment(Request $request, string $tenant, FieldServiceJob $job, FieldServiceJobNote $note, FieldServiceAccessService $access): JsonResponse
    {
        $tenantModel = $this->tenant($request);
        $user = $this->user($request);
        abort_unless($access->canAccessJob($user, $tenantModel, $job), 404);
        abort_unless($access->canManageJobs($user, $tenantModel), 403);
        abort_unless((int) $note->tenant_id === (int) $tenantModel->id && (int) $note->field_service_job_id === (int) $job->id, 404);
        $note->delete();

        return response()->json(['ok' => true]);
    }

    public function uploadPhotos(Request $request, string $tenant, FieldServiceJob $job, FieldServiceAccessService $access, WorkspaceAssetService $assets): JsonResponse
    {
        $tenantModel = $this->tenant($request);
        $user = $this->user($request);
        abort_unless((int) $job->tenant_id === (int) $tenantModel->id, 404);
        abort_unless($access->canUpdateProgress($user, $tenantModel, $job), 403);
        $request->validate(['photos' => ['required', 'array', 'min:1', 'max:20'], 'photos.*' => ['required', 'image', 'max:25600'], 'caption' => ['nullable', 'string', 'max:255']]);
        $result = $this->idempotentPhotoUpload($request, $tenantModel, $user, $job, fn (): array => collect($request->file('photos', []))
            ->map(fn ($photo): array => $this->assetPayload($assets->storeUpload($tenantModel, $user, $photo, [(int) $job->id], 'team', $request->string('caption')->toString(), ['job-photo']), $tenantModel))
            ->values()->all());
        $response = ['ok' => true, 'photos' => $result['photos']];
        if ($result['replayed'] !== null) {
            $response['replayed'] = $result['replayed'];
        }

        return response()->json($response, $result['replayed'] === true ? 200 : 201);
    }

    /**
     * Accepts a phone-sized photo through JSON when an iOS WebView cannot send
     * a native multipart file. The app attempts the standard endpoint first.
     */
    public function uploadPhotoPayload(Request $request, string $tenant, FieldServiceJob $job, FieldServiceAccessService $access, WorkspaceAssetService $assets): JsonResponse
    {
        $tenantModel = $this->tenant($request);
        $user = $this->user($request);
        abort_unless((int) $job->tenant_id === (int) $tenantModel->id, 404);
        abort_unless($access->canUpdateProgress($user, $tenantModel, $job), 403);
        $singlePayload = ! $request->has('photos');
        $validated = $singlePayload
            ? ['photos' => [$request->validate([
                'file_name' => ['required', 'string', 'max:255'],
                'mime_type' => ['required', 'in:image/jpeg,image/png,image/webp'],
                'contents_base64' => ['required', 'string', 'max:1500000'],
                'caption' => ['nullable', 'string', 'max:255'],
            ])]]
            : $request->validate([
                'photos' => ['required', 'array', 'min:1', 'max:20'],
                'photos.*.file_name' => ['required', 'string', 'max:255'],
                'photos.*.mime_type' => ['required', 'in:image/jpeg,image/png,image/webp'],
                'photos.*.contents_base64' => ['required', 'string', 'max:1500000'],
                'photos.*.caption' => ['nullable', 'string', 'max:255'],
            ]);

        $result = $this->idempotentPhotoUpload($request, $tenantModel, $user, $job, fn (): array => collect($validated['photos'])->map(function (array $payload) use ($assets, $job, $tenantModel, $user): array {
            $contents = base64_decode((string) $payload['contents_base64'], true);
            abort_if(! is_string($contents) || $contents === '' || strlen($contents) > 1024 * 1024, 422, 'The phone photo payload is invalid or too large.');
            $detectedMime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents);
            abort_unless(in_array($detectedMime, ['image/jpeg', 'image/png', 'image/webp'], true), 422, 'The phone photo is not a supported image.');

            $path = tempnam(storage_path('framework/cache'), 'everbranch-phone-photo-');
            abort_unless(is_string($path), 500, 'Everbranch could not prepare this phone photo.');
            file_put_contents($path, $contents);

            try {
                $photo = new UploadedFile($path, basename((string) $payload['file_name']), $detectedMime, null, true);

                return $this->assetPayload($assets->storeUpload($tenantModel, $user, $photo, [(int) $job->id], 'team', $payload['caption'] ?? null, ['job-photo', 'ios-payload-fallback']), $tenantModel);
            } finally {
                @unlink($path);
            }
        })->values()->all());
        $response = [
            'ok' => true,
            'photo' => $singlePayload ? ($result['photos'][0] ?? null) : null,
            'photos' => $result['photos'],
        ];
        if ($result['replayed'] !== null) {
            $response['replayed'] = $result['replayed'];
        }

        return response()->json($response, $result['replayed'] === true ? 200 : 201);
    }

    public function uploadFiles(Request $request, string $tenant, FieldServiceJob $job, FieldServiceAccessService $access, WorkspaceAssetService $assets): JsonResponse
    {
        $tenantModel = $this->tenant($request);
        $user = $this->user($request);
        abort_unless($access->canUpdateProgress($user, $tenantModel, $job), 403);
        $request->validate(['files' => ['required', 'array', 'size:1'], 'files.*' => ['required', 'file', 'mimetypes:application/pdf', 'max:'.(int) ($assets->legacyPdfUploadBytes() / 1024)], 'caption' => ['nullable', 'string', 'max:255']]);
        $created = collect($request->file('files', []))->map(fn ($file) => $assets->storeUpload($tenantModel, $user, $file, [(int) $job->id], 'team', $request->string('caption')->toString(), ['drawing', 'pdf']));

        return response()->json(['ok' => true, 'files' => $created->map(fn (WorkspaceAsset $asset): array => $this->assetPayload($asset, $tenantModel))->values()], 201);
    }

    public function uploadFilePayload(Request $request, string $tenant, FieldServiceJob $job, FieldServiceAccessService $access, WorkspaceAssetService $assets): JsonResponse
    {
        $tenantModel = $this->tenant($request);
        $user = $this->user($request);
        abort_unless($access->canUpdateProgress($user, $tenantModel, $job), 403);
        $maximumBytes = $assets->legacyPdfUploadBytes();
        $validated = $request->validate([
            'file_name' => ['required', 'string', 'max:255'],
            'mime_type' => ['required', 'in:application/pdf'],
            'contents_base64' => ['required', 'string', 'max:'.(4 * (int) ceil($maximumBytes / 3))],
        ]);
        $bytes = base64_decode((string) $validated['contents_base64'], true);
        abort_unless($bytes !== false && $bytes !== '', 422, 'The PDF contents could not be read.');
        abort_if(strlen($bytes) > $maximumBytes, 422, 'The PDF is larger than the workspace upload limit.');
        $path = tempnam(sys_get_temp_dir(), 'everbranch-pdf-');
        abort_unless($path !== false && file_put_contents($path, $bytes) !== false, 503, 'The PDF could not be prepared for upload.');

        try {
            $file = new UploadedFile($path, (string) $validated['file_name'], 'application/pdf', null, true);
            $asset = $assets->storeUpload($tenantModel, $user, $file, [(int) $job->id], 'team', null, ['drawing', 'pdf']);
        } finally {
            @unlink($path);
        }

        return response()->json(['ok' => true, 'files' => [$this->assetPayload($asset, $tenantModel)]], 201);
    }

    public function destroyJobAsset(Request $request, string $tenant, FieldServiceJob $job, int $asset, FieldServiceAccessService $access, WorkspaceAssetAuditService $audit): JsonResponse
    {
        $tenantModel = $this->tenant($request);
        $user = $this->user($request);
        abort_unless($access->canAccessJob($user, $tenantModel, $job), 404);
        abort_unless($access->canManageJobs($user, $tenantModel), 403);
        $assetModel = $job->assets()
            ->where('workspace_assets.tenant_id', $tenantModel->id)
            ->whereKey($asset)
            ->first();

        // A file can disappear between the selection screen and the delete
        // request (or a double tap can repeat it). Deletion is safe to retry.
        if (! $assetModel instanceof WorkspaceAsset) {
            return response()->json(['ok' => true, 'already_deleted' => true]);
        }

        $this->deleteAssetRecord($tenantModel, $assetModel, $user, $audit);

        return response()->json(['ok' => true]);
    }

    public function destroyJobAssets(Request $request, string $tenant, FieldServiceJob $job, FieldServiceAccessService $access, WorkspaceAssetAuditService $audit): JsonResponse
    {
        $tenantModel = $this->tenant($request);
        $user = $this->user($request);
        abort_unless($access->canAccessJob($user, $tenantModel, $job), 404);
        abort_unless($access->canManageJobs($user, $tenantModel), 403);
        $validated = $request->validate([
            'asset_ids' => ['required', 'array', 'min:1', 'max:50'],
            'asset_ids.*' => ['required', 'integer', 'distinct', 'min:1'],
        ]);
        $requestedIds = collect($validated['asset_ids'])->map(fn (mixed $id): int => (int) $id)->values();
        $assets = $job->assets()
            ->where('workspace_assets.tenant_id', $tenantModel->id)
            ->whereIn('workspace_assets.id', $requestedIds)
            ->get()
            ->keyBy(fn (WorkspaceAsset $asset): int => (int) $asset->id);
        $deletedIds = [];
        $failedIds = [];

        foreach ($requestedIds as $assetId) {
            $assetModel = $assets->get($assetId);
            // Treat an absent link as success. A prior request may have removed
            // it before its response reached the phone.
            if (! $assetModel instanceof WorkspaceAsset) {
                $deletedIds[] = $assetId;

                continue;
            }

            try {
                $this->deleteAssetRecord($tenantModel, $assetModel, $user, $audit);
                $deletedIds[] = $assetId;
            } catch (Throwable $exception) {
                report($exception);
                $failedIds[] = $assetId;
            }
        }

        return response()->json([
            'ok' => $failedIds === [],
            'deleted_ids' => $deletedIds,
            'failed_ids' => $failedIds,
            'deleted_count' => count($deletedIds),
            'failed_count' => count($failedIds),
        ]);
    }

    public function uploadPlans(Request $request, string $tenant, FieldServiceJob $job, FieldServiceAccessService $access, WorkspaceAssetService $assets): JsonResponse
    {
        $tenantModel = $this->tenant($request);
        $user = $this->user($request);
        abort_unless($access->canAccessJob($user, $tenantModel, $job), 404);
        $request->validate(['plans' => ['required', 'array', 'size:1'], 'plans.*' => ['required', 'file', 'max:'.(int) ($assets->legacyPdfUploadBytes() / 1024)], 'caption' => ['nullable', 'string', 'max:255']]);
        $created = collect($request->file('plans', []))->map(fn ($plan) => $assets->storeUpload($tenantModel, $user, $plan, [(int) $job->id], 'team', $request->string('caption')->toString(), ['job-plan']));

        return response()->json(['ok' => true, 'plans' => $created->map(fn (WorkspaceAsset $asset): array => $this->assetPayload($asset, $tenantModel))->values()], 201);
    }

    public function storeTask(Request $request, string $tenant, FieldServiceJob $job, FieldServiceAccessService $access, FieldServiceJobNotificationService $notifications, FieldServiceTaskAssignmentService $assignments): JsonResponse
    {
        $tenantModel = $this->tenant($request);
        $user = $this->user($request);
        abort_unless($access->canCreateTask($user, $tenantModel, $job), 403);
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:2000'],
            'assigned_user_id' => ['nullable', 'integer'], 'assignee_ids' => ['nullable', 'array', 'max:50'],
            'assignee_ids.*' => ['integer'], 'due_at' => ['nullable', 'date'], 'priority' => ['nullable', 'in:low,normal,high,urgent'],
        ]);
        $requestedIds = array_key_exists('assignee_ids', $validated)
            ? (array) $validated['assignee_ids']
            : array_filter([$validated['assigned_user_id'] ?? null]);
        $assignedIds = $assignments->tenantUserIds($tenantModel, $requestedIds);
        if (! $access->canManageJobs($user, $tenantModel)) {
            $officeIds = $this->officeRecipients($tenantModel)->pluck('id')->map(fn ($id): int => (int) $id);
            abort_if($assignedIds->contains(fn (int $id): bool => $id !== (int) $user->id && ! $officeIds->contains($id)), 403, 'Team members can create tasks for themselves or send them to the office.');
        }
        $task = FieldServiceTask::query()->create([
            'tenant_id' => (int) $tenantModel->id, 'field_service_job_id' => (int) $job->id,
            'assigned_user_id' => $assignedIds->first(), 'created_by_user_id' => (int) $user->id,
            'title' => $validated['title'], 'description' => $validated['description'] ?? null,
            'status' => 'open', 'priority' => $validated['priority'] ?? 'normal', 'due_at' => $validated['due_at'] ?? null,
        ]);
        $assignments->sync($task, $tenantModel, $user, $assignedIds->all());
        $notifyIds = $assignedIds->reject(fn (int $id): bool => $id === (int) $user->id)->all();
        if ($notifyIds !== []) {
            $notifications->notifyJobEvent($job, $user, 'task_assigned', 'New task: '.$task->title, 'task-created:'.$task->id, $notifyIds);
        }

        return response()->json(['ok' => true, 'task_id' => (int) $task->id, 'task' => $assignments->payload($task)], 201);
    }

    public function updateTask(Request $request, string $tenant, FieldServiceJob $job, FieldServiceTask $task, FieldServiceAccessService $access, FieldServiceJobNotificationService $notifications, FieldServiceTaskAssignmentService $assignments): JsonResponse
    {
        $tenantModel = $this->tenant($request);
        $user = $this->user($request);
        abort_unless((int) $job->tenant_id === (int) $tenantModel->id
            && (int) $task->tenant_id === (int) $tenantModel->id
            && (int) $task->field_service_job_id === (int) $job->id
            && $access->canUpdateTask($user, $tenantModel, $job, $task), 403);
        $validated = $request->validate([
            'status' => ['sometimes', 'in:open,in_progress,waiting,blocked,done'], 'title' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'], 'priority' => ['sometimes', 'in:low,normal,high,urgent'],
            'due_at' => ['sometimes', 'nullable', 'date'], 'assigned_user_id' => ['sometimes', 'nullable', 'integer'],
            'assignee_ids' => ['sometimes', 'array', 'max:50'], 'assignee_ids.*' => ['integer'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);
        if (($validated['status'] ?? null) === 'blocked') {
            $validated['status'] = 'waiting';
        }
        if (! $access->canManageJobs($user, $tenantModel)) {
            $validated = array_intersect_key($validated, ['status' => true, 'description' => true]);
        }
        $previousAssignees = $task->assignees()->pluck('users.id')->map(fn ($id): int => (int) $id);
        $requestedIds = null;
        if ($access->canManageJobs($user, $tenantModel) && array_key_exists('assignee_ids', $validated)) {
            $requestedIds = (array) $validated['assignee_ids'];
        } elseif ($access->canManageJobs($user, $tenantModel) && array_key_exists('assigned_user_id', $validated)) {
            $requestedIds = array_filter([$validated['assigned_user_id']]);
        }
        unset($validated['assignee_ids'], $validated['assigned_user_id']);
        $status = $validated['status'] ?? $task->status;
        $task->forceFill($validated + [
            'completed_at' => $status === 'done' ? ($task->completed_at ?? now()) : null,
            'completed_by_user_id' => $status === 'done' ? (int) $user->id : null,
        ])->save();
        if ($requestedIds !== null) {
            $assignments->sync($task, $tenantModel, $user, $requestedIds);
            $newIds = $task->assignees->pluck('id')->map(fn ($id): int => (int) $id);
            $notifyIds = $newIds->diff($previousAssignees)->reject(fn (int $id): bool => $id === (int) $user->id)->all();
            if ($notifyIds !== []) {
                $notifications->notifyJobEvent($job, $user, 'task_assigned', 'Task assigned: '.$task->title, 'task-assigned:'.$task->id.':'.$task->updated_at?->timestamp, $notifyIds);
            }
        }

        return response()->json(['ok' => true, 'task' => $assignments->payload($task)]);
    }

    public function uploadTaskPhotos(Request $request, string $tenant, FieldServiceJob $job, FieldServiceTask $task, FieldServiceAccessService $access, WorkspaceAssetService $assets): JsonResponse
    {
        $tenantModel = $this->tenant($request);
        $user = $this->user($request);
        abort_unless((int) $task->tenant_id === (int) $tenantModel->id
            && (int) $task->field_service_job_id === (int) $job->id
            && $access->canUpdateTask($user, $tenantModel, $job, $task), 403);
        $request->validate(['photos' => ['required', 'array', 'min:1', 'max:20'], 'photos.*' => ['required', 'image', 'max:25600'], 'caption' => ['nullable', 'string', 'max:255']]);
        $created = collect($request->file('photos', []))->map(fn ($photo) => $assets->storeUpload($tenantModel, $user, $photo, [(int) $job->id], 'team', $request->string('caption')->toString(), ['job-photo', 'task-photo'], ['field_service_task_id' => (int) $task->id]));

        return response()->json(['ok' => true, 'photos' => $created->map(fn (WorkspaceAsset $asset): array => $this->assetPayload($asset, $tenantModel))->values()], 201);
    }

    public function uploadTaskPhotoPayload(Request $request, string $tenant, FieldServiceJob $job, FieldServiceTask $task, FieldServiceAccessService $access, WorkspaceAssetService $assets): JsonResponse
    {
        $tenantModel = $this->tenant($request);
        $user = $this->user($request);
        abort_unless((int) $task->tenant_id === (int) $tenantModel->id
            && (int) $task->field_service_job_id === (int) $job->id
            && $access->canUpdateTask($user, $tenantModel, $job, $task), 403);
        $validated = $request->validate([
            'photos' => ['required', 'array', 'min:1', 'max:20'],
            'photos.*.file_name' => ['required', 'string', 'max:255'],
            'photos.*.mime_type' => ['required', 'in:image/jpeg,image/png,image/webp'],
            'photos.*.contents_base64' => ['required', 'string', 'max:1500000'],
            'photos.*.caption' => ['nullable', 'string', 'max:255'],
        ]);
        $created = collect($validated['photos'])->map(function (array $payload) use ($assets, $job, $task, $tenantModel, $user): WorkspaceAsset {
            $contents = base64_decode((string) $payload['contents_base64'], true);
            abort_if(! is_string($contents) || $contents === '' || strlen($contents) > 1024 * 1024, 422, 'The phone photo payload is invalid or too large.');
            $detectedMime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents);
            abort_unless(in_array($detectedMime, ['image/jpeg', 'image/png', 'image/webp'], true), 422, 'The phone photo is not a supported image.');
            $path = tempnam(storage_path('framework/cache'), 'everbranch-task-photo-');
            abort_unless(is_string($path), 500, 'Everbranch could not prepare this phone photo.');
            file_put_contents($path, $contents);
            try {
                $photo = new UploadedFile($path, basename((string) $payload['file_name']), $detectedMime, null, true);

                return $assets->storeUpload($tenantModel, $user, $photo, [(int) $job->id], 'team', $payload['caption'] ?? null, ['job-photo', 'task-photo', 'ios-payload-fallback'], ['field_service_task_id' => (int) $task->id]);
            } finally {
                @unlink($path);
            }
        });

        return response()->json(['ok' => true, 'photos' => $created->map(fn (WorkspaceAsset $asset): array => $this->assetPayload($asset, $tenantModel))->values()], 201);
    }

    public function handoffTask(Request $request, string $tenant, FieldServiceJob $job, FieldServiceTask $task, FieldServiceAccessService $access, FieldServiceJobNotificationService $notifications, FieldServiceTaskAssignmentService $assignments): JsonResponse
    {
        $tenantModel = $this->tenant($request);
        $user = $this->user($request);
        abort_unless((int) $job->tenant_id === (int) $tenantModel->id
            && (int) $task->tenant_id === (int) $tenantModel->id
            && (int) $task->field_service_job_id === (int) $job->id, 404);
        $validated = $request->validate([
            'assignee_ids' => ['required', 'array', 'min:1', 'max:50'],
            'assignee_ids.*' => ['integer'],
            'note' => ['nullable', 'string', 'max:2000'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
        ]);
        $idempotencyKey = trim((string) ($request->header('Idempotency-Key') ?: ($validated['idempotency_key'] ?? '')));
        abort_if($idempotencyKey === '', 422, 'An Idempotency-Key header is required.');
        $existing = FieldServiceTaskEvent::query()->forTenantId((int) $tenantModel->id)
            ->where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            abort_unless((int) $existing->field_service_task_id === (int) $task->id
                && (int) $existing->actor_user_id === (int) $user->id, 403);

            return response()->json([
                'ok' => true,
                'replayed' => true,
                'task' => $assignments->payload($task->fresh()),
                'event_id' => (int) $existing->id,
            ]);
        }
        abort_unless($access->canUpdateTask($user, $tenantModel, $job, $task), 403);
        $recipientIds = $assignments->tenantUserIds($tenantModel, (array) $validated['assignee_ids']);
        abort_if($recipientIds->count() !== count(array_unique(array_map('intval', (array) $validated['assignee_ids']))), 422, 'Every recipient must be an active workspace member.');

        if (! $access->canManageJobs($user, $tenantModel)) {
            $allowed = $job->participants()->pluck('users.id')->map(fn ($id): int => (int) $id);
            if ($job->assigned_user_id) {
                $allowed->push((int) $job->assigned_user_id);
            }
            $managers = $tenantModel->users()->wherePivot('membership_active', true)->get()
                ->filter(fn (User $member): bool => in_array(strtolower((string) $member->pivot?->role), ['owner', 'tenant_owner', 'admin', 'manager'], true))
                ->pluck('id')->map(fn ($id): int => (int) $id);
            $allowed = $allowed->merge($managers)->unique();
            abort_if($recipientIds->diff($allowed)->isNotEmpty(), 403, 'Hand off only to this job’s crew, lead, or a manager.');
        }

        $result = $assignments->handoff(
            $task,
            $job,
            $tenantModel,
            $user,
            $recipientIds->all(),
            $validated['note'] ?? null,
            $idempotencyKey,
        );
        $notifyIds = $recipientIds->reject(fn (int $id): bool => $id === (int) $user->id)->all();
        if (! $result['replayed'] && $notifyIds !== []) {
            $notifications->notifyJobEvent($job, $user, 'task_handoff', 'Waiting on you: '.$task->title, 'task-handoff:'.$result['event']->id, $notifyIds);
        }

        return response()->json([
            'ok' => true,
            'replayed' => (bool) $result['replayed'],
            'task' => $assignments->payload($result['task']),
            'event_id' => (int) $result['event']->id,
        ]);
    }

    public function sendTaskToOffice(Request $request, string $tenant, FieldServiceJob $job, FieldServiceTask $task, FieldServiceAccessService $access, FieldServiceJobNotificationService $notifications, FieldServiceTaskAssignmentService $assignments): JsonResponse
    {
        $tenantModel = $this->tenant($request);
        $user = $this->user($request);
        abort_unless((int) $job->tenant_id === (int) $tenantModel->id && (int) $task->tenant_id === (int) $tenantModel->id && (int) $task->field_service_job_id === (int) $job->id, 404);
        $validated = $request->validate(['office_user_id' => ['required', 'integer'], 'note' => ['nullable', 'string', 'max:2000'], 'idempotency_key' => ['nullable', 'string', 'max:120']]);
        $idempotencyKey = trim((string) ($request->header('Idempotency-Key') ?: ($validated['idempotency_key'] ?? '')));
        abort_if($idempotencyKey === '', 422, 'An Idempotency-Key header is required.');
        $officeIds = $this->officeRecipients($tenantModel)->pluck('id')->map(fn ($id): int => (int) $id);
        abort_unless($officeIds->contains((int) $validated['office_user_id']), 422, 'Choose an active owner, admin, or manager.');
        $existing = FieldServiceTaskEvent::query()->forTenantId((int) $tenantModel->id)->where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            abort_unless((int) $existing->field_service_task_id === (int) $task->id && (int) $existing->actor_user_id === (int) $user->id, 403);

            return response()->json(['ok' => true, 'replayed' => true, 'task' => $assignments->payload($task->fresh()), 'event_id' => (int) $existing->id]);
        }
        abort_unless($access->canUpdateTask($user, $tenantModel, $job, $task), 403);
        $result = $assignments->handoff($task, $job, $tenantModel, $user, [(int) $validated['office_user_id']], $validated['note'] ?? null, $idempotencyKey);
        if (! $result['replayed']) {
            $notifications->notifyJobEvent($job, $user, 'task_handoff', 'Sent to office: '.$task->title, 'task-office:'.$result['event']->id, [(int) $validated['office_user_id']]);
        }

        return response()->json(['ok' => true, 'replayed' => (bool) $result['replayed'], 'task' => $assignments->payload($result['task']), 'event_id' => (int) $result['event']->id]);
    }

    public function updateJob(Request $request, string $tenant, FieldServiceJob $job, FieldServiceAccessService $access, FieldServiceJobLifecycleService $lifecycle, FieldServiceJobReadinessService $readiness, FieldServiceJobNotificationService $notifications, LandlordOperatorActionAuditService $audit): JsonResponse
    {
        $tenantModel = $this->tenant($request);
        $user = $this->user($request);
        abort_unless((int) $job->tenant_id === (int) $tenantModel->id, 404);
        abort_unless($access->canAccessJob($user, $tenantModel, $job)
            && $access->canCreateJobs($user, $tenantModel), 403);
        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'max:255'], 'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'customer_name' => ['sometimes', 'nullable', 'string', 'max:255'], 'customer_email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'customer_phone' => ['sometimes', 'nullable', 'string', 'max:80'], 'lock_box_code' => ['sometimes', 'nullable', 'string', 'max:120'],
            'project_manager_name' => ['sometimes', 'nullable', 'string', 'max:255'], 'project_manager_company' => ['sometimes', 'nullable', 'string', 'max:255'],
            'project_manager_phone' => ['sometimes', 'nullable', 'string', 'max:80'], 'project_manager_email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'service_address_line_1' => ['sometimes', 'nullable', 'string', 'max:255'], 'service_address_line_2' => ['sometimes', 'nullable', 'string', 'max:255'],
            'service_city' => ['sometimes', 'nullable', 'string', 'max:120'], 'service_state' => ['sometimes', 'nullable', 'string', 'max:80'],
            'service_postal_code' => ['sometimes', 'nullable', 'string', 'max:40'], 'service_country' => ['sometimes', 'nullable', 'string', 'max:80'],
            'priority' => ['sometimes', 'in:low,normal,high,urgent'], 'scheduled_for' => ['sometimes', 'nullable', 'date'],
            'scheduled_end_at' => ['sometimes', 'nullable', 'date'], 'assigned_user_id' => ['sometimes', 'nullable', 'integer'],
            'participant_user_ids' => ['sometimes', 'array', 'max:50'], 'participant_user_ids.*' => ['integer'],
            'vehicle_ids' => ['sometimes', 'array', 'max:20'], 'vehicle_ids.*' => ['integer'],
            'operational_status' => ['sometimes', 'in:active,scheduled,complete,quote,canceled,history'],
        ]);
        if (! ($access->canManageJobs($user, $tenantModel)
            && app(CollinsClientAccessService::class)->allows($user, $tenantModel))) {
            abort_if(collect(['customer_name', 'customer_email', 'customer_phone'])
                ->contains(fn (string $key): bool => array_key_exists($key, $validated)), 403, 'Only the client owner can edit the customer.');
        }
        // Assignment is obsolete. Accept the old field without applying it.
        unset($validated['assigned_user_id']);
        $participantIds = collect((array) ($validated['participant_user_ids'] ?? []))->map(fn ($id): int => (int) $id)->unique()->values();
        if (array_key_exists('participant_user_ids', $validated)) {
            $matchingParticipants = $tenantModel->users()->wherePivot('membership_active', true)->where('users.is_active', true)->whereIn('users.id', $participantIds)->pluck('users.id')->map(fn ($id): int => (int) $id)->values();
            abort_unless($matchingParticipants->count() === $participantIds->count(), 422, 'Choose active participants from this workspace.');
            $participantIds = $matchingParticipants;
        }
        $vehicleIds = collect((array) ($validated['vehicle_ids'] ?? []))->map(fn ($id): int => (int) $id)->unique()->values();
        if (array_key_exists('vehicle_ids', $validated)) {
            $matchingVehicles = FieldServiceVehicle::query()->forTenantId((int) $tenantModel->id)->whereIn('id', $vehicleIds)->pluck('id')->map(fn ($id): int => (int) $id)->values();
            abort_unless($matchingVehicles->count() === $vehicleIds->count(), 422, 'Choose vehicles from this workspace.');
            $vehicleIds = $matchingVehicles;
        }
        $beforeSchedule = $job->only(['scheduled_for', 'scheduled_end_at', 'assigned_user_id']);
        $updatedJob = DB::transaction(function () use ($tenantModel, $user, $job, $validated, $participantIds, $vehicleIds, $lifecycle, $readiness, $audit): FieldServiceJob {
            $locked = FieldServiceJob::query()->forTenantId((int) $tenantModel->id)->whereKey($job->id)->lockForUpdate()->firstOrFail();
            $locked->load(['participants:id', 'vehicles:id']);
            $scheduledFor = array_key_exists('scheduled_for', $validated) ? $validated['scheduled_for'] : $locked->scheduled_for;
            $scheduledEndAt = array_key_exists('scheduled_end_at', $validated) ? $validated['scheduled_end_at'] : $locked->scheduled_end_at;
            abort_if($scheduledFor !== null && $scheduledEndAt !== null
                && Carbon::parse($scheduledEndAt)->lessThanOrEqualTo(Carbon::parse($scheduledFor)), 422, 'Scheduled end must be after scheduled start.');
            $before = $this->jobAuditState($locked);
            $lockBoxChanged = array_key_exists('lock_box_code', $validated) && (string) $locked->lock_box_code !== (string) ($validated['lock_box_code'] ?? '');
            $locked->fill(collect($validated)->except(['assigned_user_id', 'participant_user_ids', 'vehicle_ids', 'operational_status'])->all());
            $locked->save();
            if (array_key_exists('participant_user_ids', $validated)) {
                $locked->participants()->sync($participantIds->mapWithKeys(fn (int $id): array => [$id => ['tenant_id' => (int) $tenantModel->id, 'role' => 'member', 'following' => true]])->all());
            }
            if (array_key_exists('vehicle_ids', $validated)) {
                $locked->vehicles()->sync($vehicleIds->mapWithKeys(fn (int $id): array => [$id => ['tenant_id' => (int) $tenantModel->id, 'assigned_by_user_id' => (int) $user->id]])->all());
            }
            if (filled($validated['operational_status'] ?? null)) {
                $lifecycle->setManualStatus($locked, (string) $validated['operational_status']);
            } elseif ($locked->status_source !== 'manual' && in_array($locked->operational_status, ['active', 'scheduled', 'needs_details'], true)) {
                $locked->load('participants');
                $locked->forceFill(['operational_status' => $readiness->forJob($locked)['ready'] ? ($locked->started_at ? 'active' : 'scheduled') : 'needs_details'])->save();
            }
            $locked->refresh()->load(['participants:id', 'vehicles:id']);
            $audit->record(
                (int) $tenantModel->id,
                (int) $user->id,
                'field_service.job.updated',
                targetType: 'field_service_job',
                targetId: $locked->id,
                context: ['surface' => 'everbranch_mobile', 'lock_box_code_changed' => $lockBoxChanged],
                beforeState: $before,
                afterState: $this->jobAuditState($locked),
            );

            return $locked;
        });

        $changed = collect(['scheduled_for', 'scheduled_end_at', 'assigned_user_id'])->contains(fn (string $key): bool => (string) ($beforeSchedule[$key] ?? '') !== (string) $updatedJob->{$key});
        if ($changed || array_key_exists('participant_user_ids', $validated) || array_key_exists('vehicle_ids', $validated)) {
            $notifications->notifyJobEvent($updatedJob, $user, 'schedule_changed', 'Schedule or team assignment changed for '.$updatedJob->title.'.', 'job-updated:'.$updatedJob->id.':'.$updatedJob->updated_at?->timestamp);
        }

        return response()->json(['ok' => true]);
    }

    public function archiveJob(Request $request, string $tenant, FieldServiceJob $job, FieldServiceAccessService $access): JsonResponse
    {
        $tenantModel = $this->tenant($request);
        $user = $this->user($request);
        abort_unless($access->canAccessJob($user, $tenantModel, $job)
            && $access->canCreateJobs($user, $tenantModel), 403);

        $job->forceFill([
            'archived_at' => now(),
            'metadata' => [
                ...($job->metadata ?: []),
                'recycled_at' => now()->toIso8601String(),
                'recycled_by_user_id' => (int) $user->id,
                'recycle_previous_archived_at' => $job->archived_at?->toIso8601String(),
            ],
        ])->save();

        return response()->json(['ok' => true]);
    }

    public function recycleBin(Request $request, FieldServiceAccessService $access): JsonResponse
    {
        $tenant = $this->tenant($request);
        abort_unless($access->canManageJobs($this->user($request), $tenant), 403);

        return response()->json(['jobs' => FieldServiceJob::query()->forTenantId((int) $tenant->id)
            ->whereNotNull('metadata->recycled_at')->latest('archived_at')->limit(200)
            ->get(['id', 'title', 'customer_name', 'archived_at'])
            ->map(fn (FieldServiceJob $job): array => [
                'id' => (int) $job->id,
                'title' => (string) $job->title,
                'customer_name' => $job->customer_name,
                'recycled_at' => $job->archived_at?->toIso8601String(),
            ])->values()]);
    }

    public function restoreJob(Request $request, string $tenant, FieldServiceJob $job, FieldServiceAccessService $access): JsonResponse
    {
        $tenantModel = $this->tenant($request);
        abort_unless((int) $job->tenant_id === (int) $tenantModel->id, 404);
        abort_unless($access->canManageJobs($this->user($request), $tenantModel), 403);
        abort_unless(data_get($job->metadata, 'recycled_at'), 404);

        $metadata = $job->metadata ?: [];
        $previousArchivedAt = $metadata['recycle_previous_archived_at'] ?? null;
        unset($metadata['recycled_at'], $metadata['recycled_by_user_id'], $metadata['recycle_previous_archived_at']);
        $job->forceFill(['metadata' => $metadata, 'archived_at' => $previousArchivedAt])->save();

        return response()->json(['ok' => true]);
    }

    public function storeMaterialRequest(Request $request, string $tenant, FieldServiceJob $job, FieldServiceAccessService $access): JsonResponse
    {
        $tenantModel = $this->tenant($request);
        $user = $this->user($request);
        abort_unless($access->canAccessJob($user, $tenantModel, $job) && $access->canUpdateProgress($user, $tenantModel, $job), 403);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'quantity' => ['required_with:client_uuid,review_source_token', 'numeric', 'min:0.01', 'max:999999'],
            'unit' => ['sometimes', 'nullable', 'string', 'max:40'],
            'client_uuid' => ['required_with:review_source_token', 'uuid'], 'review_source_token' => ['required_with:client_uuid', 'string', 'max:12000'],
            'request_uuid' => ['sometimes', 'uuid', 'prohibits:client_uuid,review_source_token'],
        ]);
        $canManage = $access->canManageJobs($user, $tenantModel);
        $reviewKey = $validated['client_uuid'] ?? null;
        $reviewName = trim((string) $validated['name']);
        $reviewQuantity = (float) ($validated['quantity'] ?? 1);
        $reviewUnit = filled($validated['unit'] ?? null) ? trim((string) $validated['unit']) : null;
        if ($reviewKey !== null || isset($validated['request_uuid'])) {
            abort_unless(preg_match('/^\d+(?:\.\d{1,2})?$/', (string) ($validated['quantity'] ?? 1)) === 1,
                422, 'Use at most two decimal places for the quantity.');
        }
        if ($reviewKey !== null) {
            abort_unless(isset($validated['quantity']), 422, 'Enter a quantity before adding this material.');
            $existing = FieldServiceMaterial::query()->where('tenant_id', $tenantModel->id)
                ->where('requested_by_user_id', $user->id)->where('review_client_uuid', $reviewKey)->first();
            if ($existing) {
                abort_unless((int) $existing->field_service_job_id === (int) $job->id
                    && trim((string) $existing->name) === $reviewName
                    && (float) $existing->quantity === $reviewQuantity
                    && ($existing->unit ?: null) === $reviewUnit, 409,
                    'This review key was already used for a different material request.');

                return response()->json(['ok' => true, 'material' => $this->materialPayload($existing, $user, $canManage)], 200);
            }
        }
        if (isset($validated['client_uuid'])) {
            app(\App\Services\FieldService\FieldCrewAssistant::class)->assertReviewSourceToken(
                (string) $validated['review_source_token'], $tenantModel, $user, (int) $job->id, (int) \App\Models\TeamChannel::query()
                    ->where('tenant_id', $tenantModel->id)->where('field_service_job_id', $job->id)->where('kind', 'job')->whereNull('archived_at')->value('id')
            );
        }
        $attributes = [
            'tenant_id' => (int) $tenantModel->id,
            'field_service_job_id' => (int) $job->id,
            'requested_by_user_id' => (int) $user->id,
            'name' => $reviewName,
            'quantity' => $reviewQuantity,
            'unit' => $reviewUnit,
            'status' => 'needed',
        ];
        $material = isset($validated['client_uuid'])
            ? FieldServiceMaterial::query()->firstOrCreate([
                'tenant_id' => (int) $tenantModel->id, 'requested_by_user_id' => (int) $user->id,
                'review_client_uuid' => $validated['client_uuid'],
            ], $attributes)
            : $this->handoffs->request($job, $user, $attributes, $validated['request_uuid'] ?? null, $this->officeRecipients($tenantModel)->pluck('id')->all());
        if (isset($validated['client_uuid'])) {
            abort_unless((int) $material->field_service_job_id === (int) $job->id
                && trim((string) $material->name) === $attributes['name']
                && (float) $material->quantity === $attributes['quantity']
                && ($material->unit ?: null) === $attributes['unit'], 409, 'This review key was already used for a different material request.');
        }

        return response()->json(['ok' => true, 'material' => $this->materialPayload($material, $user, $canManage)], $material->wasRecentlyCreated ? 201 : 200);
    }

    public function updateMaterial(Request $request, string $tenant, FieldServiceJob $job, FieldServiceMaterial $material, FieldServiceAccessService $access): JsonResponse
    {
        $tenantModel = $this->tenant($request);
        $user = $this->user($request);
        abort_unless((int) $job->tenant_id === (int) $tenantModel->id
            && (int) $material->tenant_id === (int) $tenantModel->id && (int) $material->field_service_job_id === (int) $job->id, 404);
        abort_unless($access->canAccessJob($user, $tenantModel, $job) && $access->canUpdateProgress($user, $tenantModel, $job), 403);
        $validated = $request->validate([
            'action' => ['sometimes', 'in:claim,receive', 'prohibits:status,notes,pulled_quantity,loaded_quantity,used_quantity'],
            'quantity_received' => ['required_if:action,receive', 'prohibited_unless:action,receive', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999'],
            'receipt_uuid' => ['required_if:action,receive', 'prohibited_unless:action,receive', 'uuid'],
            'status' => ['sometimes', 'in:needed,purchased,pulled,loaded,used'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'pulled_quantity' => ['sometimes', 'numeric', 'min:0', 'max:999999'],
            'loaded_quantity' => ['sometimes', 'numeric', 'min:0', 'max:999999'],
            'used_quantity' => ['sometimes', 'numeric', 'min:0', 'max:999999'],
        ]);
        $canManage = $access->canManageJobs($user, $tenantModel);
        $material = $this->handoffs->update($job, $material, $user, $validated, $canManage);

        return response()->json(['ok' => true, 'material' => $this->materialPayload($material, $user, $canManage)]);
    }

    public function destroyMaterial(Request $request, string $tenant, FieldServiceJob $job, FieldServiceMaterial $material, FieldServiceAccessService $access, LandlordOperatorActionAuditService $audit): JsonResponse
    {
        $tenantModel = $this->tenant($request);
        $user = $this->user($request);
        abort_unless((int) $job->tenant_id === (int) $tenantModel->id
            && (int) $material->tenant_id === (int) $tenantModel->id
            && (int) $material->field_service_job_id === (int) $job->id, 404);
        abort_unless($access->canManageJobs($user, $tenantModel), 403);
        abort_unless($material->isFieldRequest(), 422, 'Only field material requests can be deleted here.');

        $before = $this->materialAuditState($material);
        DB::transaction(function () use ($tenantModel, $user, $material, $audit, $before): void {
            $material->delete();
            $audit->record(
                (int) $tenantModel->id,
                (int) $user->id,
                'field_service.material_request.deleted',
                targetType: 'field_service_material',
                targetId: $material->id,
                context: ['surface' => 'everbranch_mobile'],
                beforeState: $before,
            );
        });

        return response()->json(status: 204);
    }

    public function team(Request $request, FieldServiceAccessService $access): JsonResponse
    {
        $tenant = $this->tenant($request);
        $canManage = $access->canManageJobs($this->user($request), $tenant);

        return response()->json([
            'members' => $tenant->users()->wherePivot('membership_active', true)->where('users.is_active', true)->orderBy('name')->get(['users.id', 'users.name', 'users.email'])->map(function (User $user): array {
                $role = strtolower((string) $user->pivot?->role);

                return ['id' => (int) $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $role, 'office_handoff_recipient' => in_array($role, ['owner', 'tenant_owner', 'admin', 'manager'], true)];
            })->values(),
            'vehicles' => FieldServiceVehicle::query()->forTenantId((int) $tenant->id)->where('status', 'active')->orderBy('name')->orderBy('id')->get(['id', 'name', 'identifier', 'status'])->map(fn (FieldServiceVehicle $vehicle): array => [
                'id' => (int) $vehicle->id,
                'name' => (string) $vehicle->name,
                'identifier' => $vehicle->identifier,
                'status' => (string) $vehicle->status,
            ])->values(),
        ]);
    }

    public function preferences(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $preference = TenantMemberPreference::query()->firstOrCreate(['tenant_id' => (int) $tenant->id, 'user_id' => (int) $this->user($request)->id]);

        return response()->json(['preferences' => $this->preference($preference)]);
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $validated = $request->validate(['phone' => ['sometimes', 'nullable', 'string', 'max:40'], 'push_enabled' => ['sometimes', 'boolean'], 'operational_sms_enabled' => ['sometimes', 'boolean'], 'job_comment_notifications' => ['sometimes', 'in:participating,mentions,none'], 'upcoming_job_notifications' => ['sometimes', 'boolean'], 'team_message_notifications' => ['sometimes', 'boolean']]);
        $preference = TenantMemberPreference::query()->firstOrCreate(['tenant_id' => (int) $tenant->id, 'user_id' => (int) $this->user($request)->id]);
        if (array_key_exists('phone', $validated) && $validated['phone'] !== $preference->phone) {
            $preference->phone_verified_at = null;
        }
        if (($validated['operational_sms_enabled'] ?? false) && (blank($validated['phone'] ?? $preference->phone) || ! $preference->phone_verified_at)) {
            abort(422, 'Verify a mobile number before enabling operational text messages.');
        }
        $preference->forceFill($validated + [
            'operational_sms_opted_in_at' => ($validated['operational_sms_enabled'] ?? $preference->operational_sms_enabled) ? ($preference->operational_sms_opted_in_at ?? now()) : null,
        ])->save();

        return response()->json(['preferences' => $this->preference($preference)]);
    }

    public function notifications(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $user = $this->user($request);
        $input = $request->validate([
            'alert_id' => ['nullable', 'integer', 'min:1'],
            'before_id' => ['nullable', 'integer', 'min:1'],
            'unread_only' => ['nullable', 'boolean'],
        ]);
        $query = FieldServiceJobNotification::query()->forTenantId((int) $tenant->id)
            ->where('user_id', (int) $user->id)->where('channel', 'in_app');
        $unread = (clone $query)->whereNull('read_at')->count();
        $rows = $query->when($input['alert_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->when($input['before_id'] ?? null, fn ($q, $id) => $q->where('id', '<', $id))
            ->when($request->boolean('unread_only'), fn ($q) => $q->whereNull('read_at'))
            ->with('job:id,tenant_id,title')->orderByDesc('id')->limit(101)->get();

        return response()->json([
            'unread' => $unread,
            'next_cursor' => $rows->count() > 100 ? (int) $rows[99]->id : null,
            'notifications' => $rows->take(100)->map(fn (FieldServiceJobNotification $row): array => [
                'id' => (int) $row->id, 'event_type' => $row->event_type, 'read' => (bool) $row->read_at,
                'title' => (string) data_get($row->metadata, 'title', $row->job?->title ?: 'Job update'),
                'body' => (string) data_get($row->metadata, 'body', 'A job was updated.'),
                'created_at' => $row->created_at?->toIso8601String(),
                'destination' => $row->mobileDestination(),
            ])->values(),
        ]);
    }

    public function readNotification(Request $request, string $tenant, FieldServiceJobNotification $notification): JsonResponse
    {
        $tenantModel = $this->tenant($request);
        abort_unless((int) $notification->tenant_id === (int) $tenantModel->id && (int) $notification->user_id === (int) $this->user($request)->id && $notification->channel === 'in_app', 404);
        $notification->forceFill(['read_at' => $notification->read_at ?? now()])->save();

        return response()->json(['ok' => true]);
    }

    public function readAllNotifications(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        FieldServiceJobNotification::query()->forTenantId((int) $tenant->id)
            ->where('user_id', (int) $this->user($request)->id)->where('channel', 'in_app')->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function downloadAsset(Request $request, string $tenant, WorkspaceAsset $asset, FieldServiceAccessService $access, TenantFinancialAccess $financialAccess, WorkspaceAssetAuditService $audit, WorkspaceAssetService $assets): StreamedResponse
    {
        $tenantModel = $this->tenant($request);
        $user = $this->user($request);
        $this->authorizeAssetViewer($asset, $tenantModel, $user, $access, $financialAccess);
        $thumbnail = $request->boolean('thumbnail') ? $assets->thumbnailLocation($asset) : null;
        $disk = $thumbnail['disk'] ?? $assets->readableDisk($asset);
        abort_unless($disk, 404);
        $path = $thumbnail['path'] ?? $asset->storage_path;
        $fileName = $thumbnail ? pathinfo($asset->file_name, PATHINFO_FILENAME).'-thumbnail.jpg' : $asset->file_name;
        if (! $thumbnail) {
            $audit->record($tenantModel, $asset, $user, 'downloaded', ['surface' => 'everbranch_mobile']);
        }

        if (! $thumbnail && $asset->mime_type === 'application/pdf') {
            return $this->pdfAssetResponse($request, $disk, $path, $fileName, (string) $asset->checksum);
        }

        return Storage::disk($disk)->response($path, $fileName, [
            'Cache-Control' => $thumbnail ? 'private, max-age=604800, immutable' : 'private, max-age=300',
            'Content-Type' => $thumbnail ? 'image/jpeg' : $asset->mime_type,
        ]);
    }

    public function previewAssetUrl(Request $request, string $tenant, WorkspaceAsset $asset, FieldServiceAccessService $access, TenantFinancialAccess $financialAccess, WorkspaceAssetAuditService $audit, WorkspaceAssetService $assets): JsonResponse
    {
        $tenantModel = $this->tenant($request);
        $user = $this->user($request);
        $this->authorizeAssetViewer($asset, $tenantModel, $user, $access, $financialAccess);
        abort_unless($asset->mime_type === 'application/pdf', 404);
        $disk = $assets->readableDisk($asset);
        abort_unless($disk === 'local' && config('filesystems.disks.'.$disk.'.driver') === 'local', 404);
        $expiresAt = now()->addMinutes(5);
        $audit->record($tenantModel, $asset, $user, 'downloaded', ['surface' => 'everbranch_mobile_pdf_preview_url']);

        return response()->json([
            'url' => URL::temporarySignedRoute('mobile.v1.asset-previews.show', $expiresAt, [
                'tenant' => $tenantModel->slug,
                'asset' => (int) $asset->id,
            ]),
            'expires_at' => $expiresAt->toIso8601String(),
        ]);
    }

    public function signedAssetPreview(Request $request, string $tenant, int $asset, WorkspaceAssetService $assets): StreamedResponse
    {
        $tenantModel = Tenant::query()->where('slug', $tenant)->firstOrFail();
        $assetModel = WorkspaceAsset::query()->forTenantId((int) $tenantModel->id)->findOrFail($asset);
        abort_unless($assetModel->mime_type === 'application/pdf', 404);
        $disk = $assets->readableDisk($assetModel);
        abort_unless($disk === 'local' && config('filesystems.disks.'.$disk.'.driver') === 'local', 404);

        return $this->pdfAssetResponse($request, $disk, $assetModel->storage_path, $assetModel->file_name, (string) $assetModel->checksum);
    }

    protected function authorizeAssetViewer(WorkspaceAsset $asset, Tenant $tenant, User $user, FieldServiceAccessService $access, TenantFinancialAccess $financialAccess): void
    {
        abort_unless((int) $asset->tenant_id === (int) $tenant->id, 404);
        if ($asset->visibility === 'owner') {
            abort_unless($financialAccess->allows($user, $tenant), 403);
        } elseif ($asset->jobs()->exists()) {
            abort_unless($asset->jobs()->get()->contains(fn (FieldServiceJob $job): bool => $access->canAccessJob($user, $tenant, $job)), 403);
        }
    }

    protected function pdfAssetResponse(Request $request, string $disk, string $path, string $fileName, string $checksum): StreamedResponse
    {
        $storage = Storage::disk($disk);
        $size = (int) $storage->size($path);
        $fileName = preg_replace('/[\x00-\x1F\x7F]/u', '_', str_replace(['/', '\\'], '_', $fileName)) ?: 'document.pdf';
        $fallbackName = preg_replace('/[^A-Za-z0-9._ -]/', '_', Str::ascii($fileName)) ?: 'document.pdf';
        $etag = preg_match('/^[a-f0-9]{64}$/i', $checksum) ? '"'.strtolower($checksum).'"' : null;
        $headers = [
            'Accept-Ranges' => config('filesystems.disks.'.$disk.'.driver') === 'local' ? 'bytes' : 'none',
            'Cache-Control' => 'private, max-age=300',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, $fileName, $fallbackName),
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if ($etag) {
            $headers['ETag'] = $etag;
        }

        if (config('filesystems.disks.'.$disk.'.driver') !== 'local') {
            return $storage->response($path, $fileName, [...$headers, 'Content-Length' => (string) $size], HeaderUtils::DISPOSITION_INLINE);
        }

        $rangeHeader = trim((string) $request->header('Range'));
        $ifRange = trim((string) $request->header('If-Range'));
        $honorRange = $rangeHeader !== '' && ($ifRange === '' || ($etag !== null && hash_equals($etag, $ifRange)));
        $range = $honorRange ? $this->parseByteRange($rangeHeader, $size) : null;
        if ($honorRange && $range === false) {
            return new StreamedResponse(static fn () => null, 416, [
                ...$headers,
                'Content-Length' => '0',
                'Content-Range' => 'bytes */'.$size,
            ]);
        }

        [$start, $end] = is_array($range) ? $range : [0, max(0, $size - 1)];
        $length = $size === 0 ? 0 : $end - $start + 1;
        $status = is_array($range) ? 206 : 200;
        $responseHeaders = [...$headers, 'Content-Length' => (string) $length];
        if ($status === 206) {
            $responseHeaders['Content-Range'] = 'bytes '.$start.'-'.$end.'/'.$size;
        }
        $absolutePath = $storage->path($path);

        return new StreamedResponse(function () use ($absolutePath, $start, $length): void {
            $stream = fopen($absolutePath, 'rb');
            if (! is_resource($stream)) {
                return;
            }
            try {
                if ($start > 0 && fseek($stream, $start) !== 0) {
                    return;
                }
                $remaining = $length;
                while ($remaining > 0 && ! feof($stream)) {
                    $chunk = fread($stream, min(1024 * 1024, $remaining));
                    if (! is_string($chunk) || $chunk === '') {
                        break;
                    }
                    echo $chunk;
                    $remaining -= strlen($chunk);
                }
            } finally {
                fclose($stream);
            }
        }, $status, $responseHeaders);
    }

    /** @return array{0:int,1:int}|false */
    protected function parseByteRange(string $header, int $size): array|false
    {
        if ($size < 1 || preg_match('/^bytes=(\d*)-(\d*)$/', $header, $matches) !== 1 || ($matches[1] === '' && $matches[2] === '')) {
            return false;
        }
        if ($matches[1] === '') {
            $suffixLength = (int) $matches[2];
            if ($suffixLength < 1) {
                return false;
            }

            return [max(0, $size - $suffixLength), $size - 1];
        }

        $start = (int) $matches[1];
        if ($start >= $size) {
            return false;
        }
        $end = $matches[2] === '' ? $size - 1 : min((int) $matches[2], $size - 1);

        return $end < $start ? false : [$start, $end];
    }

    protected function applyFilter(Builder $query, string $filter, User $user): void
    {
        match ($filter) {
            'mine' => app(FieldServiceAccessService::class)->scopeAssignedJobs($query, $user),
            'quotes' => $query->where('operational_status', 'quote'),
            'history' => $query->whereIn('operational_status', ['complete', 'canceled', 'history']),
            default => $query->whereIn('operational_status', ['active', 'scheduled', 'needs_details', 'blocked']),
        };
    }

    /**
     * Generator work belongs in its own operational queue. Maintenance jobs are
     * explicitly identified by their source; installation and repair jobs are
     * also included when their field-facing work title or description identifies
     * the generator equipment. This keeps ordinary current work focused without
     * hiding generator jobs from the team.
     */
    protected function scopeGeneratorJobs(Builder $query): void
    {
        $query->where(function (Builder $generator): void {
            $generator->where('external_source', 'equipment_maintenance')
                ->orWhereNotNull('customer_equipment_id')
                ->orWhereRaw('lower(title) like ?', ['%generator%'])
                ->orWhereRaw('lower(title) like ?', ['%generac%'])
                ->orWhereRaw('lower(title) like ?', ['%duromax%'])
                ->orWhereRaw('lower(description) like ?', ['%generator%'])
                ->orWhereRaw('lower(description) like ?', ['%generac%'])
                ->orWhereRaw('lower(description) like ?', ['%duromax%']);
        });
    }

    protected function excludeGeneratorJobs(Builder $query): void
    {
        $query->where(function (Builder $general): void {
            $general->where(function (Builder $source): void {
                $source->whereNull('external_source')
                    ->orWhere('external_source', '!=', 'equipment_maintenance');
            })
                ->whereNull('customer_equipment_id')
                ->whereRaw("lower(coalesce(title, '')) not like ?", ['%generator%'])
                ->whereRaw("lower(coalesce(title, '')) not like ?", ['%generac%'])
                ->whereRaw("lower(coalesce(title, '')) not like ?", ['%duromax%'])
                ->whereRaw("lower(coalesce(description, '')) not like ?", ['%generator%'])
                ->whereRaw("lower(coalesce(description, '')) not like ?", ['%generac%'])
                ->whereRaw("lower(coalesce(description, '')) not like ?", ['%duromax%']);
        });
    }

    protected function applySort(Builder $query, string $sort, string $direction): void
    {
        if ($sort === 'status') {
            $query->orderByRaw("case operational_status when 'blocked' then 0 when 'active' then 1 when 'scheduled' then 2 when 'needs_details' then 3 else 4 end ".($direction === 'desc' ? 'desc' : 'asc'))
                ->orderByRaw('scheduled_for is null')->orderBy('scheduled_for')->orderByDesc('updated_at');
        } else {
            $column = match ($sort) {
                'scheduled_for' => 'scheduled_for', 'priority' => 'priority', 'customer' => 'customer_name',
                'title' => 'title', 'hours' => 'timer_seconds', default => 'updated_at',
            };
            $query->orderBy($column, $direction);
            if ($sort === 'hours') {
                $query->orderBy('manual_minutes', $direction);
            }
        }
        $query->orderBy('id');
    }

    /** @return array<string,int> */
    protected function counts(Tenant $tenant, User $user, FieldServiceAccessService $access): array
    {
        $query = FieldServiceJob::query()->forTenantId((int) $tenant->id)
            ->notGeneratedQuickBooksInvoice()
            ->whereNull('archived_at');
        $access->scopeVisibleJobs($query, $user, $tenant);

        $current = (clone $query)->whereIn('operational_status', ['active', 'scheduled', 'needs_details', 'blocked']);
        $generators = clone $current;
        $this->scopeGeneratorJobs($generators);
        $this->excludeGeneratorJobs($current);

        return [
            'active' => $current->count(),
            'generators' => $generators->count(),
            'quotes' => (clone $query)->where('operational_status', 'quote')->count(),
            'history' => (clone $query)->whereIn('operational_status', ['complete', 'canceled', 'history'])->count(),
            'unscheduled' => (clone $query)->whereIn('operational_status', ['active', 'needs_details'])->whereNull('scheduled_for')->count(),
        ];
    }

    /** @return array<string,mixed> */
    protected function summary(FieldServiceJob $job, FieldServiceJobReadinessService $readiness, bool $owner = false, bool $canSeeCrewHours = false): array
    {
        $activeSessions = $job->relationLoaded('timeSessions') ? $job->timeSessions : collect();
        $liveSeconds = $activeSessions->sum(fn ($session): int => max(0, (int) $session->clocked_in_at?->diffInSeconds(now()) - (int) $session->break_seconds));
        $allSeconds = ((int) ($job->manual_minutes ?? 0) * 60) + (int) ($job->timer_seconds ?? 0) + $liveSeconds;
        $materials = $job->relationLoaded('materials') ? $job->materials : collect();
        $equipment = $job->relationLoaded('equipment') ? $job->equipment : null;
        $anniversary = $equipment?->installed_at?->copy()->setYear(today()->year);
        if ($anniversary?->lt(today())) {
            $anniversary->addYear();
        }
        $dueDate = $equipment?->next_service_due_at ?: $anniversary;
        $maintenanceState = $job->operational_status === 'complete'
            ? 'complete'
            : ($dueDate?->isPast() ? 'due' : ($dueDate?->lte(today()->addDays(90)) ? 'upcoming' : 'scheduled'));

        return [
            'id' => (int) $job->id, 'title' => (string) $job->title, 'customer' => (string) $job->customer_name,
            'cover_photo' => $job->relationLoaded('assets') && $job->assets->first() ? $this->assetPayload($job->assets->first(), $job->tenant) : null,
            'status' => (string) ($job->operational_status ?: $job->status), 'priority' => (string) ($job->priority ?: 'normal'),
            'scheduled_for' => $job->scheduled_for?->toIso8601String(), 'scheduled_end_at' => $job->scheduled_end_at?->toIso8601String(),
            'last_activity_at' => $job->last_financial_activity_at?->toIso8601String() ?: $job->updated_at?->toIso8601String(),
            'address' => $this->addressPayload($job),
            'project_manager' => $this->projectManagerPayload($job),
            'lead' => $job->assignedUser?->name, 'participants' => $job->participants->pluck('name')->values(),
            'vehicles' => $job->relationLoaded('vehicles') ? $job->vehicles->map(fn ($vehicle): array => ['id' => (int) $vehicle->id, 'name' => $vehicle->name, 'identifier' => $vehicle->identifier])->values() : [],
            ...($canSeeCrewHours ? ['hours' => ['total' => round($allSeconds / 3600, 2), 'running' => round($liveSeconds / 3600, 2), 'running_timer_count' => (int) ($job->running_timers_count ?? 0)]] : []),
            'material_readiness' => [
                'total' => $materials->count(),
                'needed' => $this->handoffs->tracksReceipts($job->tenant_id)
                    ? $materials->filter(fn ($material): bool => $material->awaitingMaterials())->count()
                    : $materials->where('status', 'needed')->count(),
                'requests' => $materials->filter(fn ($material): bool => $material->isFieldRequest() && $material->awaitingMaterials())->count(),
                'ready' => $materials->filter(fn ($material): bool => $material->isReady($this->handoffs->tracksReceipts($job->tenant_id)))->count(),
            ],
            'source' => $job->external_source ?: 'everbranch',
            'maintenance' => $equipment ? ['equipment_name' => $equipment->name, 'installed_at' => $equipment->installed_at?->toDateString(), 'anniversary_at' => $anniversary?->toDateString(), 'last_serviced_at' => $equipment->last_serviced_at?->toDateString(), 'next_service_due_at' => $dueDate?->toDateString(), 'interval_days' => (int) $equipment->maintenance_interval_days, 'state' => $maintenanceState] : null,
            'financial' => $owner ? ['total' => (float) ($job->financial_total ?? 0), 'balance' => (float) ($job->financial_balance ?? 0)] : null,
            'readiness' => $readiness->forJob($job),
            'blocked_reason' => $job->blocked_reason,
            'counts' => ['tasks' => (int) ($job->tasks_count ?? 0), 'photos' => (int) ($job->photos_count ?? 0), 'documents' => (int) ($job->documents_count ?? 0), 'updates' => (int) ($job->notes_count ?? 0)],
            'destination' => ['kind' => 'field_service_job', 'id' => (int) $job->id],
        ];
    }

    /**
     * @param  callable():array<int,array<string,mixed>>  $upload
     * @return array{photos:array<int,array<string,mixed>>,replayed:?bool}
     */
    protected function idempotentPhotoUpload(Request $request, Tenant $tenant, User $user, FieldServiceJob $job, callable $upload): array
    {
        $idempotencyKey = trim((string) $request->header('Idempotency-Key'));
        if ($idempotencyKey === '') {
            return ['photos' => $upload(), 'replayed' => null];
        }
        abort_if(mb_strlen($idempotencyKey) > 200, 422, 'The Idempotency-Key header may not be greater than 200 characters.');

        $cacheKey = 'everbranch:mobile:job-photo:'.hash('sha256', implode('|', [
            (int) $tenant->id,
            (int) $user->id,
            (int) $job->id,
            $idempotencyKey,
        ]));
        if (is_array($cached = Cache::get($cacheKey))) {
            return ['photos' => $cached, 'replayed' => true];
        }

        return Cache::lock($cacheKey.':lock', 300)->block(30, function () use ($cacheKey, $upload): array {
            if (is_array($cached = Cache::get($cacheKey))) {
                return ['photos' => $cached, 'replayed' => true];
            }

            $photos = $upload();
            Cache::put($cacheKey, $photos, now()->addDay());

            return ['photos' => $photos, 'replayed' => false];
        });
    }

    /** @return array<string,mixed> */
    protected function assetPayload(WorkspaceAsset $asset, Tenant $tenant): array
    {
        return ['id' => (int) $asset->id, 'name' => $asset->file_name, 'mime_type' => $asset->mime_type, 'caption' => $asset->caption, 'tags' => $asset->tags ?: [], 'captured_at' => $asset->captured_at?->toIso8601String(), 'url' => route('mobile.v1.workspace.field-service.assets.show', ['tenant' => $tenant->slug, 'asset' => $asset->id], false)];
    }

    /** @return array<string,?string> */
    protected function addressPayload(FieldServiceJob $job): array
    {
        $formatted = trim(implode(', ', array_filter([$job->service_address_line_1, $job->service_address_line_2, $job->service_city, $job->service_state, $job->service_postal_code, $job->service_country])));

        return ['line_1' => $job->service_address_line_1, 'line_2' => $job->service_address_line_2, 'city' => $job->service_city, 'state' => $job->service_state, 'postal_code' => $job->service_postal_code, 'country' => $job->service_country, 'formatted' => $formatted];
    }

    /** @return array<string,?string> */
    protected function projectManagerPayload(FieldServiceJob $job): array
    {
        return ['name' => $job->project_manager_name, 'company' => $job->project_manager_company, 'phone' => $job->project_manager_phone, 'email' => $job->project_manager_email];
    }

    /** @return array<string,mixed> */
    protected function materialPayload(FieldServiceMaterial $material, User $user, bool $canManage, bool $canUpdate = true): array
    {
        $isRequest = $material->isFieldRequest();

        return [
            'id' => (int) $material->id,
            'name' => (string) $material->name,
            'quantity' => (float) $material->quantity,
            'unit' => $material->unit,
            'status' => (string) $material->status,
            'notes' => $material->notes,
            'is_request' => $isRequest,
            // Older clients combine the item's eligibility with the job permission.
            // New Field clients also receive an actor-specific check here.
            'can_delete' => $isRequest && (! $this->handoffs->tracksReceipts($material->tenant_id) || ($canManage && $user->tokenCan('mobile:write'))),
            'handoff' => $this->handoffs->payload($material, $user, $canManage, $canUpdate),
            'requester' => $material->requestedBy ? ['id' => (int) $material->requestedBy->id, 'name' => (string) $material->requestedBy->name] : null,
            'created_at' => $material->created_at?->toIso8601String(),
            'pulled_quantity' => (float) $material->pulled_quantity,
            'loaded_quantity' => (float) $material->loaded_quantity,
            'used_quantity' => (float) $material->used_quantity,
        ];
    }

    /** @return array<string,mixed> */
    protected function materialAuditState(FieldServiceMaterial $material): array
    {
        return [
            'id' => (int) $material->id,
            'job_id' => (int) $material->field_service_job_id,
            'requested_by_user_id' => $material->requested_by_user_id === null ? null : (int) $material->requested_by_user_id,
            'name' => (string) $material->name,
            'quantity' => (float) $material->quantity,
            'unit' => $material->unit,
            'status' => (string) $material->status,
            'notes' => $material->notes,
            'created_at' => $material->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string,mixed> */
    protected function jobAuditState(FieldServiceJob $job): array
    {
        return [
            'id' => (int) $job->id,
            'title' => $job->title,
            'description' => $job->description,
            'customer_name' => $job->customer_name,
            'customer_email' => $job->customer_email,
            'customer_phone' => $job->customer_phone,
            'project_manager_name' => $job->project_manager_name,
            'project_manager_company' => $job->project_manager_company,
            'project_manager_phone' => $job->project_manager_phone,
            'project_manager_email' => $job->project_manager_email,
            'service_address_line_1' => $job->service_address_line_1,
            'service_address_line_2' => $job->service_address_line_2,
            'service_city' => $job->service_city,
            'service_state' => $job->service_state,
            'service_postal_code' => $job->service_postal_code,
            'service_country' => $job->service_country,
            'priority' => $job->priority,
            'scheduled_for' => $job->scheduled_for?->toIso8601String(),
            'scheduled_end_at' => $job->scheduled_end_at?->toIso8601String(),
            'assigned_user_id' => $job->assigned_user_id === null ? null : (int) $job->assigned_user_id,
            'participant_user_ids' => $job->participants()->pluck('users.id')->map(fn ($id): int => (int) $id)->sort()->values()->all(),
            'vehicle_ids' => $job->vehicles()->pluck('field_service_vehicles.id')->map(fn ($id): int => (int) $id)->sort()->values()->all(),
            'operational_status' => $job->operational_status,
            'lock_box_code_present' => filled($job->lock_box_code),
        ];
    }

    protected function deleteAssetRecord(Tenant $tenant, WorkspaceAsset $asset, User $user, WorkspaceAssetAuditService $audit): void
    {
        $locations = collect([
            ['disk' => (string) $asset->storage_disk, 'path' => (string) $asset->storage_path],
            ['disk' => (string) $asset->thumbnail_disk, 'path' => (string) $asset->thumbnail_path],
        ])->filter(fn (array $location): bool => $location['disk'] !== '' && $location['path'] !== '')
            ->unique(fn (array $location): string => $location['disk'].'|'.$location['path']);

        foreach ($locations as $location) {
            $disk = Storage::disk($location['disk']);
            if (! $disk->exists($location['path'])) {
                continue;
            }
            if (! $disk->delete($location['path']) || $disk->exists($location['path'])) {
                throw new \RuntimeException('Workspace asset storage deletion failed.');
            }
        }

        $audit->record($tenant, $asset, $user, 'deleted', [
            'checksum' => $asset->checksum,
            'file_name' => $asset->file_name,
            'surface' => 'everbranch_mobile',
        ]);
        $asset->delete();
    }

    protected function officeRecipients(Tenant $tenant): \Illuminate\Support\Collection
    {
        return $tenant->users()->wherePivot('membership_active', true)->where('users.is_active', true)->get(['users.id', 'users.name', 'users.email'])
            ->filter(fn (User $member): bool => in_array(strtolower((string) $member->pivot?->role), ['owner', 'tenant_owner', 'admin', 'manager'], true))->values();
    }

    /** @return array<string,mixed> */
    protected function preference(TenantMemberPreference $preference): array
    {
        // A new model lacks the database defaults until it has been read back.
        if ($preference->wasRecentlyCreated) {
            $preference->refresh();
        }

        return ['phone' => $preference->phone, 'phone_verified' => (bool) $preference->phone_verified_at, 'push_enabled' => $preference->push_enabled, 'operational_sms_enabled' => $preference->operational_sms_enabled, 'operational_sms_opted_in_at' => $preference->operational_sms_opted_in_at?->toIso8601String(), 'job_comment_notifications' => $preference->job_comment_notifications, 'upcoming_job_notifications' => $preference->upcoming_job_notifications, 'team_message_notifications' => (bool) $preference->team_message_notifications];
    }

    protected function tenantUserId(Tenant $tenant, mixed $candidate): ?int
    {
        if (! is_numeric($candidate)) {
            return null;
        }

        return $tenant->users()->whereKey((int) $candidate)->value('users.id');
    }

    protected function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->is_active !== false, 401);

        return $user;
    }

    protected function tenant(Request $request): Tenant
    {
        $tenant = $request->attributes->get('current_tenant');
        abort_unless($tenant instanceof Tenant, 403);
        abort_unless(collect($this->modules->manifest((int) $tenant->id))->contains('module_key', 'field_service'), 404);

        return $tenant;
    }
}
