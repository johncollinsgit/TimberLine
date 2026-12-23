<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Models\TenantSite;
use App\Models\User;
use App\Services\Marketplace\DirectShopifyCatalog;
use App\Services\Marketplace\EverbranchShopCollection;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\PilotReviews;
use App\Services\Marketplace\ShopImportFile;
use App\Services\Marketplace\ShopImportWebsite;
use App\Services\Marketplace\ShopIntake;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class BringShopController extends Controller
{
    public function __construct(
        private MarketplaceAccess $access,
        private EverbranchShopCollection $shops,
        private DirectShopifyCatalog $shopify,
        private ShopImportWebsite $web,
        private ShopImportFile $files,
        private ShopIntake $intake,
    ) {}

    private function owner(Request $request, int $id, bool $lock = false): Maker
    {
        $maker = $this->access->maker($request, $id);
        abort_unless($this->access->identity($request), 403);
        if ($lock) {
            $maker = Maker::lockForUpdate()->findOrFail($id);
        }
        abort_unless(in_array($maker->status, ['pending', 'approved'], true), 403);

        return $maker;
    }

    private function draft(Maker $maker): Operation
    {
        return $this->intake->draft($maker);
    }

    private function current(Request $request, Maker $maker): Operation
    {
        $draft = $this->draft($maker);
        $revision = $draft->result['revision'] ?? '';
        abort_unless(hash_equals($revision, (string) $request->string('revision')), 409, 'Your selection changed. Reload Bring your shop to continue.');

        return $draft;
    }

    private function site(Maker $maker): ?TenantSite
    {
        if (! $maker->tenant_id || ! $maker->connected_by) {
            return null;
        }
        try {
            $tenant = $this->access->assertWorkspaceManager(User::findOrFail($maker->connected_by), (int) $maker->tenant_id);
        } catch (HttpExceptionInterface|ModelNotFoundException) {
            return null;
        }

        return $this->shops->publicSite($tenant);
    }

    private function sharingScope(Maker $maker, array $source): ?array
    {
        if ($source['type'] === 'shopify') {
            $install = $this->shopify->connections($maker)->find($source['install_id']);
            if ($install && $install->payload['domain'] === $source['label']
                && ($install->payload['installed_at'] ?? null) === ($source['installed_at'] ?? null)) {
                return $this->shopify->selection($install);
            }
        }
        if ($source['type'] === 'everbranch' && ($selection = $this->shops->selection($maker))
            && ($selection['site_id'] ?? null) === $source['site_id'] && ($selection['collection_id'] ?? null) === $source['collection_id']) {
            // Older selections shared the full collection, including new entries.
            return $selection['scope'] ?? ['include' => [], 'exclude' => [], 'future' => true];
        }

        return null;
    }

    /** Count each product once in each collection, even when several options share it. */
    private function pickerGroups(?array $draft): array
    {
        $filters = [];
        $groups = [];
        foreach ($draft['items'] ?? [] as $item) {
            $labels = $item['collections'] ?? [];
            if (! $labels) {
                $labels = [$draft['type'] === 'shopify' ? 'No collection' : $item['category']];
            }
            foreach ($labels as $key => $label) {
                $id = is_string($key) && str_starts_with($key, 'shopify-') ? $key : 'group-'.hash('sha256', $label);
                $filters[$id] ??= ['title' => $label, 'products' => 0, 'options' => 0];
                $filters[$id]['photo'] = $item['collection_photos'][$id] ?? $filters[$id]['photo'] ?? $item['photo'] ?? null;
                if (! isset($groups[$item['product']][$id])) {
                    $groups[$item['product']][$id] = true;
                    $filters[$id]['products']++;
                }
                $filters[$id]['options']++;
            }
        }
        uasort($filters, fn ($a, $b) => strnatcasecmp($a['title'], $b['title']));

        return [$filters, $groups];
    }

    public function show(Request $request, int $id)
    {
        $maker = $this->owner($request, $id);
        $record = $this->draft($maker);
        $draft = $record->payload ?? null;
        [$pickerCollections,$pickerGroups] = $this->pickerGroups($draft);
        $selected = $record->result['selected'] ?? [];
        $future = $record->result['future'] ?? false;
        $revision = $record->result['revision'] ?? '';
        $review = $request->boolean('review') && $selected;
        $changes = null;
        if ($review && ($scope = $this->sharingScope($maker, $draft)) !== null) {
            $sharedKeys = $this->intake->sharedKeys($draft, $scope);
            $changes = ['added' => count(array_diff($selected, $sharedKeys)), 'hidden' => count(array_diff($sharedKeys, $selected))];
        }
        $site = $this->site($maker);
        $collections = $site ? $this->shops->collections($site)->get(['id', 'title']) : collect();
        $shared = $this->shops->selection($maker);
        $stores = $this->shopify->connections($maker)->get();
        $url = $draft['url'] ?? $maker->private_details['bring_website'] ?? '';
        $platform = $draft['platform'] ?? ($url ? $this->web->platform($url) : 'Website');

        return response()->view('marketplace.bring', compact('maker', 'draft', 'selected', 'future', 'revision', 'review', 'changes', 'site', 'collections', 'shared', 'stores', 'url', 'platform', 'pickerCollections', 'pickerGroups'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function template(Request $request, int $id)
    {
        $this->owner($request, $id);

        return response(ShopImportFile::TEMPLATE, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="market-products.csv"',
        ]);
    }

    private function everbranch(Maker $maker, int $collection): array
    {
        $site = $this->site($maker);
        abort_unless($site, 403);

        return $this->shops->preview($site, $collection ? $this->shops->collections($site)->findOrFail($collection) : null);
    }

    public function preview(Request $request, int $id)
    {
        $maker = $this->owner($request, $id);
        $request->validate([
            'source' => 'required|in:website,csv,everbranch,shopify',
            'website' => 'required_if:source,website|nullable|string|max:1800',
            'file' => 'required_if:source,csv|nullable|file|extensions:csv,txt|max:4096',
            'collection' => 'nullable|integer|min:0', 'store' => 'required_if:source,shopify|nullable|integer|min:1',
            'permission' => 'exclude_unless:source,website,csv|required|accepted',
        ]);
        try {
            $source = match ($request->input('source')) {
                'website' => $this->web->preview($request->input('website')),
                'csv' => $this->files->preview($request->file('file')),
                'everbranch' => $this->everbranch($maker, $request->integer('collection')),
                'shopify' => $this->shopify->preview($this->shopify->connections($maker)->findOrFail($request->integer('store'))),
            };
            if (! $source['items']) {
                throw ValidationException::withMessages(['source' => 'No current products found. Check which products you’ve published to this channel or try a product file.']);
            }
            if (strlen(json_encode($source, JSON_THROW_ON_ERROR)) > 4500000) {
                $this->files->tooMany();
            }
        } catch (ValidationException|\Illuminate\Http\Client\ConnectionException|HttpExceptionInterface $error) {
            // Record only the source type and category. Never retain website input, upload content or provider errors.
            if (! ($error instanceof HttpExceptionInterface) || $error->getStatusCode() >= 500) {
                Audit::create(['subject_id' => $id, 'action' => PilotReviews::IMPORT_FAILURE, 'details' => [
                    'source' => $request->input('source'), 'category' => $error instanceof ValidationException ? 'catalog' : 'connection',
                ]]);
            }
            throw $error;
        }
        DB::transaction(function () use ($id, $request, $source) {
            $maker = $this->owner($request, $id, true);
            $draft = $this->current($request, $maker);
            if ($draft->exists) {
                $request->validate(['replace' => 'required|accepted']);
            }
            $this->intake->stage($draft, $source, $maker, $this->sharingScope($maker, $source));
            Audit::create(['subject_id' => $id, 'action' => PilotReviews::IMPORT_SUCCESS, 'details' => ['source' => $request->input('source')]]);
        });

        return redirect()->route('marketplace.public.bring', $id);
    }

    public function save(Request $request, int $id)
    {
        $data = $request->validate(['revision' => 'required|uuid', 'selected' => 'sometimes|array|list|max:'.ShopImportFile::LIMIT,
            'selected.*' => 'string|max:64|distinct:strict', 'future' => 'nullable|boolean', 'next' => 'nullable|in:review,later']);
        $revision = DB::transaction(function () use ($request, $id, $data) {
            $draft = $this->current($request, $this->owner($request, $id, true));
            $selected = $data['selected'] ?? [];
            $keys = array_column($draft->payload['items'], 'key');
            $future = $request->boolean('future');
            abort_if(array_diff($selected, $keys), 422);
            abort_if($future && (! $selected || ! in_array($draft->payload['type'], ['shopify', 'everbranch'], true)), 422);
            $revision = (string) Str::uuid();
            $draft->update(['result' => compact('revision', 'selected', 'future')]);

            return $revision;
        });
        if ($request->expectsJson()) {
            return response()->json(compact('revision'))->header('Cache-Control', 'private, no-store');
        }
        if ($request->input('next') === 'later') {
            return redirect()->route('marketplace.public.maker.dashboard', $id)->with('status', 'Saved privately. Open Bring your shop to continue.');
        }
        if (empty($data['selected'])) {
            return redirect()->route('marketplace.public.bring', $id)->withErrors(['selected' => 'Choose at least one option before reviewing.']);
        }

        return redirect()->route('marketplace.public.bring', ['id' => $id, 'review' => 1]);
    }

    public function confirm(Request $request, int $id)
    {
        $request->validate(['revision' => 'required|uuid', 'confirm' => 'required|accepted']);
        $message = DB::transaction(function () use ($request, $id) {
            $maker = $this->owner($request, $id, true);
            $draft = $this->current($request, $maker);
            $source = $draft->payload;
            $selected = $draft->result['selected'];
            abort_unless($selected, 422);
            $scope = ['include' => $selected, 'future' => $draft->result['future'],
                'exclude' => array_values(array_diff(array_column($source['items'], 'key'), $selected))];
            if (in_array($source['type'], ['everbranch', 'shopify'], true)) {
                abort_unless($maker->status === 'approved', 403);
                if ($source['type'] === 'everbranch') {
                    $current = $this->everbranch($maker, $source['collection_id']);
                    $this->checkCatalog($source, $current);
                    $details = $maker->private_details ?? [];
                    $previous = $this->shops->selection($maker);
                    if (($previous['site_id'] ?? null) === $source['site_id']) {
                        $scope = $this->preserveExclusions($scope, $previous['scope'] ?? []);
                        if (($previous['collection_id'] ?? null) === $source['collection_id']) {
                            $scope = $this->preserveMissingPicks($scope, $previous['scope'] ?? [], $source);
                        }
                    }
                    $details['everbranch_shop_collection'] = [...Arr::only($source, ['tenant_id', 'site_id', 'collection_id']), 'scope' => $scope];
                    $maker->update(['private_details' => $details]);
                } else {
                    $install = $this->shopify->connections($maker)->lockForUpdate()->findOrFail($source['install_id']);
                    $this->checkCatalog($source, $this->shopify->preview($install));
                    $previous = $this->shopify->selection($install);
                    $scope = $this->preserveMissingPicks($scope, $previous, $source);
                    $this->shopify->share($install, $this->preserveExclusions($scope, $previous));
                }
                $message = 'Selection shared. Price and availability stay connected to your original shop.';
            } else {
                $added = $this->intake->createDrafts($maker, $source, $selected);
                $message = $added.' new product '.Str::plural('draft', $added).' saved. Existing listings stayed unchanged. Check your photos, stock and delivery options under Products.';
            }
            Audit::create(['identity_id' => $this->access->identity($request)->id, 'subject_id' => $id,
                'action' => 'maker.import_confirmed', 'details' => ['source' => $source['type'], 'count' => count($selected), 'future' => $scope['future']]]);
            $draft->delete();

            return $message;
        });

        return redirect()->route('marketplace.public.maker.dashboard', ['id' => $id, 'tab' => 'products'])
            ->with('status', $message)->with('shop_imported', $id);
    }

    private function preserveExclusions(array $scope, array $previous): array
    {
        // An explicitly excluded option may have been withdrawn by the source during this preview.
        $blocked = array_merge($scope['exclude'], $previous['exclude'] ?? []);
        $scope['exclude'] = array_values(array_diff(array_unique($blocked), $scope['include']));

        return $scope;
    }

    private function preserveMissingPicks(array $scope, array $previous, array $source): array
    {
        // Absence from the catalog preview is not an instruction to stop sharing an option.
        $missing = array_diff($previous['include'] ?? [], array_column($source['items'], 'key'), $scope['exclude']);
        $scope['include'] = array_values(array_unique([...$scope['include'], ...$missing]));

        return $scope;
    }

    private function checkCatalog(array $source, array $current): void
    {
        if ($source !== $current) {
            throw ValidationException::withMessages(['source' => 'The catalog changed. Refresh it to review the latest options.']);
        }
    }

    public function discard(Request $request, int $id)
    {
        $request->validate(['revision' => 'required|uuid', 'discard' => 'required|accepted']);
        DB::transaction(fn () => $this->current($request, $this->owner($request, $id, true))->delete());

        return redirect()->route('marketplace.public.bring', $id)->with('status', 'Private selection discarded. Your shop is unchanged.');
    }

    public function withdraw(Request $request, int $id)
    {
        $request->validate(['source' => 'required|in:everbranch,shopify', 'store' => 'required_if:source,shopify|nullable|integer', 'withdraw' => 'required|accepted']);
        DB::transaction(function () use ($request, $id) {
            $maker = $this->owner($request, $id, true);
            if ($request->input('source') === 'everbranch') {
                $maker->update(['private_details' => Arr::except($maker->private_details ?? [], 'everbranch_shop_collection')]);
            } else {
                $install = $this->shopify->connections($maker)->lockForUpdate()->findOrFail($request->integer('store'));
                $this->shopify->share($install, ['include' => [], 'exclude' => [], 'future' => false]);
            }
            $draft = $this->draft($maker);
            if ($draft->exists) {
                $draft->update(['result' => [...$draft->result, 'revision' => (string) Str::uuid()]]);
            }
            Audit::create(['identity_id' => $this->access->identity($request)->id, 'subject_id' => $id,
                'action' => 'maker.import_withdrawn', 'details' => ['source' => $request->input('source')]]);
        });

        return redirect()->route('marketplace.public.bring', $id)->with('status', 'Sharing stopped. Your original shop is unchanged.');
    }
}
