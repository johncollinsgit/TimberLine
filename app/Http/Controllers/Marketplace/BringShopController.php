<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use App\Models\TenantSite;
use App\Models\User;
use App\Services\Marketplace\ChannelAgreement;
use App\Services\Marketplace\DirectShopifyCatalog;
use App\Services\Marketplace\EverbranchShopCollection;
use App\Services\Marketplace\HostedShopPay;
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
use Ramsey\Uuid\Uuid;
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

    // An older uninstall may have left a draft that no longer has a store.
    // Keep every existing source intact until the owner actually saves an edit.
    private function canOpenPicker(Operation $draft): bool
    {
        return ! $draft->exists || (($draft->payload['type'] ?? null) === 'shopify'
            && ! Operation::whereKey($draft->payload['install_id'])->exists());
    }

    private function firstPreview(Operation $draft, Operation $install): bool
    {
        if ($install->status === 'connected' && (! ChannelAgreement::current($install->payload)
            || (int) $install->payload['maker_id'] !== (int) $install->subject_id
            || ! Maker::whereKey($install->subject_id)->where('status', 'approved')->exists())) {
            return false;
        }
        $source = $this->shopify->preview($install);
        if (! $source['items']) {
            return false;
        }
        if (strlen(json_encode($source, JSON_THROW_ON_ERROR)) > 4500000) {
            $this->files->tooMany();
        }
        $scope = $this->shopify->selection($install);
        $draft->fill(['status' => 'draft', 'payload' => $source, 'result' => [
            'revision' => (string) Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm/picker/'.HostedShopPay::binding($install).'/'.($draft->result['revision'] ?? '')),
            'selected' => $this->intake->sharedKeys($source, $scope), 'future' => $scope['future'] ?? false,
        ]]);

        return true;
    }

    private function current(Request $request, Maker $maker, bool $saving = false): Operation
    {
        $draft = $this->draft($maker);
        if ($saving && $request->integer('initial_store') && $this->canOpenPicker($draft)) {
            $install = $this->shopify->connections($maker, $this->access->identity($request)->id)
                ->lockForUpdate()->findOrFail($request->integer('initial_store'));
            abort_unless($this->firstPreview($draft, $install), 409);
        }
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

    private function sharingScope(Request $request, Maker $maker, array $source): ?array
    {
        if ($source['type'] === 'shopify') {
            $install = $this->shopify->connections($maker, $this->access->identity($request)->id)->find($source['install_id']);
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
                $cover = $draft['galleries'][$item['product']][0] ?? null;
                $filters[$id]['photo'] = $item['collection_photos'][$id] ?? $filters[$id]['photo']
                    ?? ($cover ? \App\Services\Marketplace\SquarespaceWebsiteCatalog::thumbnail($cover, true) : $item['photo'] ?? null);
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
        if ($request->boolean('review') && $request->isMethod('GET') && ! $request->expectsJson() && ! $request->prefetch()
            && ! $request->attributes->has('studio_maker')) {
            // Never look up a private selection or disclose whether it exists to a visitor.
            $viewer = $this->access->identity($request);
            $public = Maker::where('status', 'approved')->find($id);
            if ($public && ! $this->access->canPlanMarketDates($request, $public)
                && \App\Services\Marketplace\MakerFeatures::visible($public, $viewer)) {
                return redirect()->route('marketplace.public.maker', ['slug' => $public->slug, 'section' => 'products'])
                    ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
            }
            if (! $viewer) {
                $request->session()->put('mm_import_review', ['maker' => $id, 'expires' => now()->addMinutes(15)->timestamp]);

                return redirect()->route('marketplace.public.account', ['role' => 'maker'])
                    ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
            }
        }
        // Shopify opens the picker in a new tab, which may have no maker session.
        $store = filter_var($request->query('store'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($store && ! $request->expectsJson() && ! $request->attributes->has('studio_maker') && ! $this->access->identity($request)) {
            $request->session()->put('mm_shopify_picker', ['maker' => $id, 'store' => $store, 'expires' => now()->addMinutes(15)->timestamp]);

            return redirect()->route('marketplace.public.account', ['role' => 'maker'])
                ->with('status', 'Sign in to choose products from your Shopify store.')->header('Cache-Control', 'private, no-store');
        }
        $maker = $this->owner($request, $id);
        $record = $this->draft($maker);
        $stores = $this->shopify->connections($maker, $this->access->identity($request)->id)->get();
        $sourceRevision = $record->result['revision'] ?? '';
        $firstStore = $stores->find($request->integer('store'));
        // A Shopify launch names a specific installation. Do not open a different
        // saved selection, or replace it just because a link was followed.
        abort_if($store && ! $firstStore, 404);
        if ($firstStore && ($record->payload['type'] ?? null) === 'shopify'
            && (int) $record->payload['install_id'] !== $firstStore->id && ! $this->canOpenPicker($record)) {
            $preview = clone $record;
            $products = $this->firstPreview($preview, $firstStore)
                ? collect($preview->payload['items'])->unique('product')->values()
                : collect();

            return response()->view('marketplace.bring-switch', [
                'maker' => $maker, 'store' => $firstStore, 'products' => $products,
                'sourceRevision' => $sourceRevision, 'selected' => $record->result['selected'] ?? [],
            ])->header('Cache-Control', 'private, no-store');
        }
        $initialStore = $firstStore && $this->canOpenPicker($record) && $this->firstPreview($record, $firstStore)
            ? $firstStore->id : null;
        $draft = $record->payload ?? null;
        $staleShopify = false;
        if (! $initialStore && $record->exists && ($draft['type'] ?? null) === 'shopify') {
            // A stored selection alone never grants access after a disconnect or owner change.
            $install = $stores->find($draft['install_id']);
            $current = $install ? $this->shopify->preview($install) : null;
            if (! $current || $current['label'] !== $draft['label'] || $current['installed_at'] !== ($draft['installed_at'] ?? null)
                || ! $current['items']) {
                $staleShopify = true;
                $draft = null;
            } else {
                $draft = $current;
            }
        }
        [$pickerCollections,$pickerGroups] = $this->pickerGroups($draft);
        $selected = array_values(array_intersect($record->result['selected'] ?? [], array_column($draft['items'] ?? [], 'key')));
        $future = $record->result['future'] ?? false;
        $revision = $record->result['revision'] ?? '';
        $review = ! $initialStore && $request->boolean('review') && $selected;
        $changes = null;
        if ($review && ($scope = $this->sharingScope($request, $maker, $draft)) !== null) {
            $sharedKeys = $this->intake->sharedKeys($draft, $scope);
            $changes = ['added' => count(array_diff($selected, $sharedKeys)), 'hidden' => count(array_diff($sharedKeys, $selected))];
        }
        $site = $this->site($maker);
        $collections = $site ? $this->shops->collections($site)->get(['id', 'title']) : collect();
        $shared = $this->shops->selection($maker);
        $url = $draft['url'] ?? $maker->private_details['bring_website'] ?? '';
        $platform = $draft['platform'] ?? ($url ? $this->web->platform($url) : 'Website');

        $reviewedCopy = \App\Services\Marketplace\MakerStudioKit::forOwner($request, $maker)?->copy ?? [];

        return response()->view('marketplace.bring', compact('maker', 'draft', 'selected', 'future', 'revision', 'sourceRevision', 'review', 'changes', 'site', 'collections', 'shared', 'stores', 'initialStore', 'staleShopify', 'url', 'platform', 'pickerCollections', 'pickerGroups', 'reviewedCopy'))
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
            'reviewed' => 'sometimes|array|max:20', 'reviewed.*' => 'string|size:64',
        ]);
        try {
            $source = match ($request->input('source')) {
                'website' => $this->web->preview($request->input('website')),
                'csv' => $this->files->preview($request->file('file')),
                'everbranch' => $this->everbranch($maker, $request->integer('collection')),
                'shopify' => $this->shopify->preview($this->shopify->connections($maker, $this->access->identity($request)->id)->findOrFail($request->integer('store'))),
            };
            if ($request->filled('reviewed') && $request->input('source') === 'website') {
                $source = \App\Services\Marketplace\MakerStudioKit::forOwner($request, $maker)
                    ?->reviewed($source, $request->input('reviewed')) ?? $source;
            }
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
                if ($source['type'] === 'shopify' && ($draft->payload['type'] ?? null) === 'shopify'
                    && $draft->payload['install_id'] !== $source['install_id']) {
                    $install = $this->shopify->connections($maker, $this->access->identity($request)->id)
                        ->lockForUpdate()->findOrFail($source['install_id']);
                    $fresh = clone $draft;
                    abort_unless($this->firstPreview($fresh, $install)
                        && $source['label'] === $fresh->payload['label']
                        && $source['installed_at'] === $fresh->payload['installed_at'], 409);
                    $source = $fresh->payload;
                }
            }
            $this->intake->stage($draft, $source, $maker, $this->sharingScope($request, $maker, $source));
            Audit::create(['subject_id' => $id, 'action' => PilotReviews::IMPORT_SUCCESS, 'details' => ['source' => $request->input('source')]]);
        });

        return redirect()->route('marketplace.public.bring', $id);
    }

    public function save(Request $request, int $id)
    {
        $data = $request->validate(['revision' => 'required|uuid', 'selected' => 'sometimes|array|list|max:'.ShopImportFile::LIMIT,
            'selected.*' => 'string|max:64|distinct:strict', 'future' => 'nullable|boolean', 'next' => 'nullable|in:review,later']);
        $revision = DB::transaction(function () use ($request, $id, $data) {
            $maker = $this->owner($request, $id, true);
            $draft = $this->current($request, $maker, true);
            if ($draft->payload['type'] === 'shopify') {
                $install = $this->shopify->connections($maker, $this->access->identity($request)->id)
                    ->lockForUpdate()->findOrFail($draft->payload['install_id']);
                $current = $this->shopify->preview($install);
                abort_unless($current['installed_at'] === ($draft->payload['installed_at'] ?? null)
                    && $current['label'] === $draft->payload['label'], 409);
                abort_if($request->boolean('future') && $maker->status !== 'approved', 403);
                $draft->payload = $current;
            }
            $selected = $data['selected'] ?? [];
            $keys = array_column($draft->payload['items'], 'key');
            $future = $request->boolean('future');
            abort_if(array_diff($selected, $keys), 422);
            abort_if($future && (! $selected || ! in_array($draft->payload['type'], ['shopify', 'everbranch'], true)), 422);
            $revision = (string) Str::uuid();
            if (! $draft->exists) {
                Audit::create(['subject_id' => $id, 'action' => PilotReviews::IMPORT_SUCCESS, 'details' => ['source' => 'shopify']]);
            }
            $draft->fill(['result' => compact('revision', 'selected', 'future')])->save();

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
                    $owner = $this->access->identity($request)->id;
                    $install = $this->shopify->connections($maker, $owner)->lockForUpdate()->findOrFail($source['install_id']);
                    $this->checkCatalog($source, $this->shopify->preview($install));
                    $previous = $this->shopify->selection($install);
                    $scope = $this->preserveMissingPicks($scope, $previous, $source);
                    $this->shopify->share($install, $this->preserveExclusions($scope, $previous), $owner);
                }
                $message = 'Selection shared. Price and availability stay connected to your original shop.';
            } else {
                $added = $this->intake->createDrafts($maker, $source, $selected);
                if (! empty($source['galleries'])) {
                    $products = collect($source['items'])->whereInStrict('key', $selected)->pluck('product')->unique()->count();
                    $message = match (true) {
                        $added === 0 => 'Already in Products. No changes.',
                        $added < count($selected) => $added.' new '.Str::plural('option', $added).' saved privately. Existing listings stayed unchanged.',
                        default => 'Saved privately · '.$products.' '.Str::plural('product', $products).' · '.$added.' '.Str::plural('option', $added),
                    };
                } else {
                    $message = $added.' new product '.Str::plural('draft', $added).' saved. Existing listings stayed unchanged. Check your photos, stock and delivery options under Products.';
                }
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
        if ($source['type'] === 'shopify') {
            // A successful refresh may update timestamps without changing any product.
            $stable = static fn (array $item) => Arr::except($item, 'checked_at');
            $source['items'] = array_map($stable, $source['items']);
            $current['items'] = array_map($stable, $current['items']);
        }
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
                $install = $this->shopify->connections($maker, $this->access->identity($request)->id)->where('status', 'connected')->lockForUpdate()->findOrFail($request->integer('store'));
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
