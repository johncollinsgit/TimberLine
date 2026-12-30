<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\FieldServiceJob;
use App\Models\Tenant;
use App\Models\User;
use App\Services\FieldService\FieldMaterialHandoffService;
use App\Services\FieldService\FieldServiceAccessService;
use App\Services\Mobile\FieldWebPush;
use App\Services\Tenancy\TenantModuleAccessResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FieldWebController extends Controller
{
    public function pushStatus(Request $request, FieldWebPush $push)
    {
        [$tenant, $user] = $this->context($request);
        $data = $request->validate(['endpoint' => ['nullable', 'string', 'max:4096']]);

        return response()->json(['public_key' => $push->publicKey(),
            'registered' => $push->registered($tenant, $user, $data['endpoint'] ?? '')]);
    }

    public function setPush(Request $request, FieldWebPush $push)
    {
        [$tenant, $user] = $this->context($request);
        $data = $request->validate(['subscription' => ['required', 'array']]);
        $push->register($tenant, $user, $data['subscription']);

        return response()->json(['ok' => true]);
    }

    public function disablePush(Request $request, FieldWebPush $push)
    {
        [$tenant, $user] = $this->context($request);
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:4096']]);
        $push->deactivate($tenant, $user, $data['endpoint']);

        return response()->json(['ok' => true]);
    }

    public function testPush(Request $request, FieldWebPush $push)
    {
        [$tenant, $user] = $this->context($request);
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:4096']]);
        abort_unless($push->registered($tenant, $user, $data['endpoint']), 409, 'Connect this device first.');
        $accepted = $push->test($tenant, $user, $data['endpoint']);

        return response()->json(['accepted' => $accepted]);
    }

    public function materials(Request $request, FieldServiceAccessService $access, FieldMaterialHandoffService $handoffs)
    {
        [$tenant, $user] = $this->context($request);
        abort_unless(in_array($access->role($user, $tenant), ['admin', 'owner', 'tenant_owner'], true), 403);
        $data = $request->validate(['before_id' => ['nullable', 'integer', 'min:1']]);
        $jobs = $access->scopeVisibleJobs(FieldServiceJob::where('tenant_id', $tenant->id)->notGeneratedQuickBooksInvoice(), $user, $tenant);
        $query = $handoffs->outstanding($tenant->id, $jobs);
        $total = (clone $query)->count();
        $rows = $query->when($data['before_id'] ?? null, fn ($q, $id) => $q->where('id', '<', $id))
            ->latest('id')->limit(51)->get();
        $more = $rows->count() > 50;
        $rows = $rows->take(50);
        $photos = \App\Models\WorkspaceAsset::where('tenant_id', $tenant->id)->where('visibility', 'team')->where('mime_type', 'like', 'image/%')
            ->whereIn('metadata->field_service_material_id', $rows->pluck('id'))->whereHas('jobs', fn ($q) => $q->whereIn('field_service_jobs.id', $rows->pluck('field_service_job_id')))
            ->with('jobs:id')->latest('id')->get();

        return response()->json(['total' => $total, 'next_cursor' => $more ? (int) $rows->last()->id : null,
            'materials' => $rows->map(function ($material) use ($photos, $handoffs, $user): array {
                $photo = $photos->first(fn ($asset) => (int) data_get($asset->metadata, 'field_service_material_id') === (int) $material->id
                    && $asset->jobs->contains('id', $material->field_service_job_id));

                return ['id' => (int) $material->id, 'name' => $material->name, 'quantity' => (float) $material->quantity, 'unit' => $material->unit,
                    'status' => $material->status, 'notes' => $material->notes, 'created_at' => $material->created_at?->toIso8601String(),
                    'handoff' => $handoffs->payload($material, $user, true),
                    'requester' => $material->requestedBy ? ['id' => $material->requestedBy->id, 'name' => $material->requestedBy->name] : null,
                    'job' => ['id' => $material->job->id, 'title' => $material->job->title],
                    'photo' => $photo ? ['id' => $photo->id, 'name' => $photo->file_name, 'mime_type' => $photo->mime_type, 'url' => ''] : null];
            })->values()])->header('Cache-Control', 'no-store, private');
    }

    public function order(Request $request)
    {
        [$tenant, $user] = $this->context($request);

        return response()->json(['job_order' => (array) data_get($user->ui_preferences, 'field_job_order.'.$tenant->id, [])]);
    }

    public function saveOrder(Request $request, FieldServiceAccessService $access)
    {
        [$tenant, $user] = $this->context($request);
        $data = $request->validate(['job_ids' => ['present', 'array', 'max:2000'], 'job_ids.*' => ['integer', 'min:1', 'distinct']]);
        $ids = $data['job_ids'];
        $visible = $access->scopeVisibleJobs(FieldServiceJob::query()->where('tenant_id', $tenant->id), $user, $tenant)
            ->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (int) $id)->all();
        abort_unless(count($visible) === count($ids), 403);
        DB::transaction(function () use ($user, $tenant, $ids): void {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $preferences = (array) $locked->ui_preferences;
            $preferences['field_job_order'][(string) $tenant->id] = $ids;
            $locked->forceFill(['ui_preferences' => $preferences])->save();
        });

        return response()->json(['job_order' => $ids]);
    }

    public function linkPhoto(Request $request, FieldServiceAccessService $access)
    {
        [$tenant, $user] = $this->context($request);
        $data = $request->validate(['asset_id' => ['required', 'integer'], 'job_id' => ['required', 'integer'],
            'task_id' => ['required_without:material_id', 'prohibits:material_id', 'integer'],
            'material_id' => ['required_without:task_id', 'prohibits:task_id', 'integer']]);
        $job = FieldServiceJob::where('tenant_id', $tenant->id)->findOrFail($data['job_id']);
        abort_unless($access->canUpdateProgress($user, $tenant, $job), 403);
        if (isset($data['task_id'])) {
            $target = \App\Models\FieldServiceTask::where('tenant_id', $tenant->id)->where('field_service_job_id', $job->id)->findOrFail($data['task_id']);
            abort_unless($access->canUpdateTask($user, $tenant, $job, $target), 403);
            $key = 'field_service_task_id';
        } else {
            $target = \App\Models\FieldServiceMaterial::where('tenant_id', $tenant->id)->where('field_service_job_id', $job->id)->findOrFail($data['material_id']);
            $key = 'field_service_material_id';
        }
        DB::transaction(function () use ($data, $tenant, $user, $job, $target, $key): void {
            $asset = \App\Models\WorkspaceAsset::where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($data['asset_id']);
            abort_unless((int) $asset->uploaded_by_user_id === (int) $user->id && $asset->visibility === 'team' && str_starts_with($asset->mime_type, 'image/')
                && $asset->jobs()->whereKey($job->id)->exists(), 403);
            $metadata = (array) $asset->metadata;
            abort_if(($key !== 'field_service_task_id' && isset($metadata['field_service_task_id']))
                || ($key !== 'field_service_material_id' && isset($metadata['field_service_material_id'])), 409);
            abort_if(isset($metadata[$key]) && (int) $metadata[$key] !== $target->id, 409);
            $metadata[$key] = $target->id;
            $asset->forceFill(['metadata' => $metadata])->save();
            app(\App\Services\FieldService\WorkspaceAssetAuditService::class)->record($tenant, $asset, $user, 'linked_to_work', ['job_id' => $job->id, $key => $target->id]);
        });

        return response()->json(['ok' => true]);
    }

    public function assistant(Request $request, \App\Services\FieldService\FieldCrewAssistant $assistant)
    {
        [$tenant, $user] = $this->context($request);
        $data = $request->validate(['question' => ['required', 'string', 'max:3000'], 'request_id' => ['required', 'uuid'],
            'history' => ['sometimes', 'array', 'max:8'], 'history.*.role' => ['required', 'in:user,assistant'],
            'history.*.text' => ['required', 'string', 'max:4000'], 'context_job_id' => ['nullable', 'integer', 'min:1'],
            'review_mode' => ['sometimes', 'boolean']]);

        if (! ($data['review_mode'] ?? false)) {
            $hours = app(\App\Services\FieldService\FieldCrewHours::class)->answer($tenant, $user, $data['question'], $data['history'] ?? []);
            if ($hours !== null) {
                return response()->json($hours)->header('Cache-Control', 'no-store, private');
            }

            $navigation = app(\App\Services\FieldService\FieldCrewNavigation::class)->resolve($tenant, $user, $data['question'], $data['context_job_id'] ?? null);
            if ($navigation !== null) {
                return response()->json($navigation)->header('Cache-Control', 'no-store, private');
            }
        }

        abort_unless(! ($data['review_mode'] ?? false) || isset($data['context_job_id']), 422, 'Choose a job before reviewing its messages.');

        return response()->json($assistant->ask($tenant, $user, $data['question'], $data['request_id'], $data['history'] ?? [], $data['context_job_id'] ?? null, (bool) ($data['review_mode'] ?? false)))
            ->header('Cache-Control', 'no-store, private');
    }

    public function invoiceDraftAssistant(Request $request, \App\Services\FieldService\FieldServiceInvoiceDraftAssistant $assistant, \App\Services\Tenancy\TenantFinancialAccess $financialAccess)
    {
        [$tenant, $user] = $this->context($request);
        abort_unless($financialAccess->allows($user, $tenant), 403, 'Invoice preparation is limited to workspace financial admins.');
        $data = $request->validate([
            'question' => ['required', 'string', 'max:3000'], 'request_id' => ['required', 'uuid'],
            'history' => ['sometimes', 'array', 'max:8'], 'history.*.role' => ['required', 'in:user,assistant'],
            'history.*.text' => ['required', 'string', 'max:3000'],
            'current_draft' => ['required', 'array'],
            'current_draft.customer_name' => ['nullable', 'string', 'max:160'],
            'current_draft.customer_email' => ['nullable', 'email', 'max:254'],
            'current_draft.invoice_provider' => ['required', 'in:everbranch_pay,quickbooks'],
            'current_draft.due_date' => ['nullable', 'date_format:Y-m-d'], 'current_draft.memo' => ['nullable', 'string', 'max:2000'],
            'current_draft.line_items' => ['present', 'array', 'max:20'],
            'current_draft.line_items.*.description' => ['required', 'string', 'max:500'],
            'current_draft.line_items.*.quantity' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'current_draft.line_items.*.unit_amount_cents' => ['nullable', 'integer', 'min:0', 'max:999999999'],
        ]);

        return response()->json($assistant->prepare($tenant, $user, $data['question'], $data['request_id'], $data['history'] ?? [], $data['current_draft']))
            ->header('Cache-Control', 'no-store, private');
    }

    public function liveAssistant(Request $request, \App\Services\FieldService\FieldCrewLiveVoice $voice)
    {
        [$tenant, $user] = $this->context($request);
        $data = $request->validate(['sdp' => ['required', 'string', 'max:180000', static function (string $attribute, mixed $value, \Closure $fail): void {
            if (! is_string($value) || ! str_starts_with($value, "v=0\r\n") || ! str_ends_with($value, "\r\n")) {
                $fail('A complete WebRTC offer is required.');
            }
        }]]);

        return response()->json($voice->start($tenant, $user, $data['sdp']))->header('Cache-Control', 'no-store, private');
    }

    public function liveInvoiceDraftAssistant(Request $request, \App\Services\FieldService\FieldCrewLiveVoice $voice, \App\Services\Tenancy\TenantFinancialAccess $financialAccess)
    {
        [$tenant, $user] = $this->context($request);
        abort_unless($financialAccess->allows($user, $tenant), 403, 'Invoice preparation is limited to workspace financial admins.');
        $data = $request->validate(['sdp' => ['required', 'string', 'max:180000', static function (string $attribute, mixed $value, \Closure $fail): void {
            if (! is_string($value) || ! str_starts_with($value, "v=0\r\n")
                || ! str_contains($value, "\r\nt=") || preg_match('/\r\nm=[^\r\n]+(?:\r\n|$)/', $value) !== 1) {
                $fail('A complete WebRTC offer is required.');
            }
        }]]);

        // Laravel trims terminal CRLF from JSON strings globally; restore the SDP line ending before forwarding.
        $sdp = str_ends_with($data['sdp'], "\r\n") ? $data['sdp'] : $data['sdp']."\r\n";

        return response()->json($voice->start($tenant, $user, $sdp, invoiceDraft: true))->header('Cache-Control', 'no-store, private');
    }

    public function closeLiveAssistant(Request $request, \App\Services\FieldService\FieldCrewLiveVoice $voice)
    {
        [$tenant, $user] = $this->context($request);
        $data = $request->validate(['reservation_id' => ['required', 'uuid'], 'seconds' => ['required', 'numeric', 'min:0', 'max:600']]);
        $voice->close($tenant, $user, $data['reservation_id'], (float) $data['seconds']);

        return response()->json(['ok' => true])->header('Cache-Control', 'no-store, private');
    }

    private function context(Request $request): array
    {
        $tenant = $request->attributes->get('current_tenant');
        $user = $request->user();
        abort_unless($tenant instanceof Tenant && $user instanceof User, 403);
        $user->refresh();
        abort_unless($user->is_active, 403);
        abort_unless(app(FieldServiceAccessService::class)->role($user, $tenant) !== ''
            && app(TenantModuleAccessResolver::class)->canAccess($tenant->id, 'field_service'), 403);

        return [$tenant, $user];
    }
}
