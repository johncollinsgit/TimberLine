<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\WorkspaceAsset;
use App\Services\FieldService\FieldServiceAccessService;
use App\Services\FieldService\WorkspaceAssetAuditService;
use App\Services\FieldService\WorkspaceAssetService;
use App\Services\Tenancy\TenantFinancialAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WorkspaceDocumentsController extends Controller
{
    public function index(Request $request, Tenant $tenant, TenantFinancialAccess $financialAccess, FieldServiceAccessService $fieldServiceAccess): View
    {
        $this->authorizeWorkspace($request, $tenant);
        $owner = $financialAccess->allows($request->user(), $tenant);
        $query = trim((string) $request->query('q'));
        $assets = WorkspaceAsset::query()->forTenantId((int) $tenant->id)
            ->with('jobs:id,title')
            ->when(! $owner, fn ($builder) => $builder->where('visibility', 'team'))
            ->when($query !== '', fn ($builder) => $builder->where(function ($search) use ($query): void {
                $like = '%'.$query.'%';
                $search->where('file_name', 'like', $like)->orWhere('caption', 'like', $like)
                    ->orWhere('search_text', 'like', $like)
                    ->orWhereHas('jobs', fn ($jobs) => $jobs->where('title', 'like', $like));
            }))
            ->latest()->paginate(30)->withQueryString();

        return view('documents.index', [
            'tenant' => $tenant,
            'assets' => $assets,
            'jobs' => $tenant->fieldServiceJobs()->latest()->limit(100)->get(['id', 'title']),
            'canViewOwner' => $owner,
            'canManageJobs' => $fieldServiceAccess->canManageJobs($request->user(), $tenant),
            'query' => $query,
        ]);
    }

    public function store(Request $request, Tenant $tenant, WorkspaceAssetService $assets, TenantFinancialAccess $financialAccess): RedirectResponse
    {
        $this->authorizeWorkspace($request, $tenant);
        $validated = $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:20'],
            'files.*' => ['required', 'file', 'max:25600'],
            'job_ids' => ['nullable', 'array'],
            'job_ids.*' => ['integer', Rule::exists('field_service_jobs', 'id')->where('tenant_id', $tenant->id)],
            'caption' => ['nullable', 'string', 'max:255'],
            'tags' => ['nullable', 'string', 'max:1000'],
            'visibility' => ['nullable', 'in:team,owner'],
        ]);
        $visibility = (string) ($validated['visibility'] ?? 'team');
        if ($visibility === 'owner') {
            abort_unless($financialAccess->allows($request->user(), $tenant), 403);
        }
        $files = $request->file('files', []);
        foreach ($files as $file) {
            $assets->validateUpload($file);
        }
        // A retry must never duplicate files saved before a later attachment failed.
        $created = [];
        try {
            DB::transaction(function () use ($files, $tenant, $request, $assets, $validated, $visibility, &$created): void {
                foreach ($files as $file) {
                    $created[] = $assets->storeUpload(
                        $tenant,
                        $request->user(),
                        $file,
                        (array) ($validated['job_ids'] ?? []),
                        $visibility,
                        $validated['caption'] ?? null,
                        preg_split('/[,\n]+/', (string) ($validated['tags'] ?? '')) ?: [],
                    );
                }
            });
        } catch (\Throwable $exception) {
            foreach ($created as $asset) {
                Storage::disk($asset->storage_disk)->delete($asset->storage_path);
                if ($asset->thumbnail_disk && $asset->thumbnail_path) {
                    Storage::disk($asset->thumbnail_disk)->delete($asset->thumbnail_path);
                }
            }
            throw $exception;
        }

        return back()->with('status', 'Documents uploaded.');
    }

    public function download(Request $request, Tenant $tenant, WorkspaceAsset $asset, TenantFinancialAccess $financialAccess, WorkspaceAssetAuditService $audit, WorkspaceAssetService $assets): StreamedResponse
    {
        $this->authorizeAsset($request, $tenant, $asset, $financialAccess);
        $disk = $assets->readableDisk($asset);
        abort_unless($disk, 404);
        $audit->record($tenant, $asset, $request->user(), 'downloaded');

        return Storage::disk($disk)->download($asset->storage_path, $asset->file_name, [
            'Content-Type' => $asset->mime_type ?: 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function preview(Request $request, Tenant $tenant, WorkspaceAsset $asset, TenantFinancialAccess $financialAccess, WorkspaceAssetAuditService $audit, WorkspaceAssetService $assets): StreamedResponse
    {
        $this->authorizeAsset($request, $tenant, $asset, $financialAccess);
        abort_unless(str_starts_with((string) $asset->mime_type, 'image/'), 404);
        $disk = $assets->readableDisk($asset);
        abort_unless($disk, 404);
        $audit->record($tenant, $asset, $request->user(), 'previewed');

        return Storage::disk($disk)->response($asset->storage_path, $asset->file_name, [
            'Content-Type' => $asset->mime_type,
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function updateLinks(Request $request, Tenant $tenant, WorkspaceAsset $asset, TenantFinancialAccess $financialAccess, WorkspaceAssetAuditService $audit, FieldServiceAccessService $fieldServiceAccess): RedirectResponse
    {
        $this->authorizeAsset($request, $tenant, $asset, $financialAccess);
        $validated = $request->validate([
            'job_ids' => ['nullable', 'array'],
            'job_ids.*' => ['integer', Rule::exists('field_service_jobs', 'id')->where('tenant_id', $tenant->id)],
        ]);
        $ids = $tenant->fieldServiceJobs()->whereIn('id', (array) ($validated['job_ids'] ?? []))->pluck('id')->map(fn ($id): int => (int) $id);
        // Removing the last job link must not turn a protected attachment into a deletable personal upload.
        $manage = $fieldServiceAccess->canManageJobs($request->user(), $tenant);
        $linked = $asset->jobs()->pluck('field_service_jobs.id');
        abort_if(! $manage && $linked->diff($ids)->isNotEmpty(), 403);
        $asset->jobs()->sync($ids->mapWithKeys(fn (int $id): array => [$id => $linked->contains($id) ? [] : [
            'tenant_id' => (int) $tenant->id,
            'linked_by_user_id' => (int) $request->user()->id,
        ]])->all(), $manage);
        $audit->record($tenant, $asset, $request->user(), 'job_links_updated', ['job_ids' => $ids->all()]);

        return back()->with('status', 'Document job links updated.');
    }

    public function destroy(Request $request, Tenant $tenant, WorkspaceAsset $asset, TenantFinancialAccess $financialAccess, WorkspaceAssetAuditService $audit, FieldServiceAccessService $fieldServiceAccess): RedirectResponse
    {
        $this->authorizeAsset($request, $tenant, $asset, $financialAccess);
        $owner = $financialAccess->allows($request->user(), $tenant);
        $isJobAsset = $asset->jobs()->exists();
        abort_unless($isJobAsset ? $fieldServiceAccess->canManageJobs($request->user(), $tenant) : ($owner || (int) $asset->uploaded_by_user_id === (int) $request->user()->id), 403);
        $audit->record($tenant, $asset, $request->user(), 'deleted', ['checksum' => $asset->checksum, 'file_name' => $asset->file_name]);
        Storage::disk($asset->storage_disk)->delete($asset->storage_path);
        if ($asset->thumbnail_disk && $asset->thumbnail_path) {
            Storage::disk($asset->thumbnail_disk)->delete($asset->thumbnail_path);
        }
        $asset->delete();

        return back()->with('status', 'Document deleted.');
    }

    protected function authorizeAsset(Request $request, Tenant $tenant, WorkspaceAsset $asset, TenantFinancialAccess $access): void
    {
        abort_unless((int) $asset->tenant_id === (int) $tenant->id, 404);
        $this->authorizeWorkspace($request, $tenant);
        abort_if($asset->visibility === 'owner' && ! $access->allows($request->user(), $tenant), 403);
    }

    private function authorizeWorkspace(Request $request, Tenant $tenant): void
    {
        // The URL binds a workspace slug separately from the active workspace
        // whose Documents entitlement and trial limits the middleware checked.
        abort_unless((int) $request->attributes->get('current_tenant_id') === (int) $tenant->id
            && $request->user()?->tenants()->whereKey($tenant->id)->wherePivot('membership_active', true)->exists(), 403);
    }
}
