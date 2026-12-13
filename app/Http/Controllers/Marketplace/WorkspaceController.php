<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\WorkspaceLink;
use App\Models\WebsiteProductVariant;
use App\Services\Marketplace\EverbranchShopCollection;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceCatalog;
use App\Services\Marketplace\MarketplaceShopify;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WorkspaceController extends Controller
{
    public function show(Request $request, string $token)
    {
        $link = $this->link($token);

        return view('marketplace.workspace-connect', ['token' => $token, 'maker' => Maker::query()->findOrFail($link->maker_id), 'tenants' => $request->user()->tenants()->wherePivot('membership_active', true)->wherePivotIn('role', ['owner', 'tenant_owner', 'admin'])->get()]);
    }

    public function connect(Request $request, string $token, MarketplaceAccess $access)
    {
        $data = $request->validate(['tenant_id' => 'required|integer', 'consent' => 'required|accepted']);
        $tenant = $access->assertWorkspaceManager($request->user(), $data['tenant_id']);
        $maker = DB::transaction(function () use ($token, $tenant, $request) {
            $link = $this->link($token, true);
            abort_unless(Membership::query()->where('maker_id', $link->maker_id)->where('identity_id', $link->identity_id)->where('active', true)->where('role', 'owner')->exists(), 403);
            $maker = Maker::query()->lockForUpdate()->findOrFail($link->maker_id);
            abort_unless(! $maker->tenant_id || (int) $maker->tenant_id === (int) $tenant->id, 409, 'This maker is already connected to another workspace.');
            $maker->forceFill(['tenant_id' => $tenant->id, 'connected_by' => $request->user()->id])->save();
            $link->forceFill(['consumed_at' => now()])->save();
            Audit::query()->create(['actor_user_id' => $request->user()->id, 'identity_id' => $link->identity_id, 'action' => 'maker.workspace_connected', 'subject_id' => $maker->id, 'details' => ['tenant_id' => $tenant->id]]);

            return $maker;
        });

        return redirect('/marketplace/workspaces/'.$maker->id);
    }

    public function catalog(Request $request, int $id, MarketplaceAccess $access, EverbranchShopCollection $shop)
    {
        $maker = Maker::query()->findOrFail($id);
        $tenant = $access->assertWorkspaceManager($request->user(), (int) $maker->tenant_id);

        $data = $request->validate(['collection' => 'sometimes|required|integer|min:1']);
        $sourceSite = $shop->publicSite($tenant);
        $collections = $sourceSite ? $shop->collections($sourceSite)->get(['id', 'title']) : collect();
        $selection = $shop->selection($maker);
        $selectedCollection = $sourceSite && ($selection['site_id'] ?? null) === $sourceSite->id
            ? $collections->find($selection['collection_id']) : null;
        $previewCollection = isset($data['collection']) ? $collections->firstWhere('id', (int) $data['collection']) : $selectedCollection;
        abort_if(isset($data['collection']) && ! $previewCollection, 404);
        $previewProducts = $previewCollection ? $shop->products($sourceSite, $previewCollection) : null;

        return view('marketplace.workspace-catalog', [...compact('sourceSite', 'collections', 'selection', 'selectedCollection', 'previewCollection', 'previewProducts'), 'maker' => $maker, 'tenant' => $tenant, 'videoInvited' => $maker->status === 'approved' && \App\Models\Marketplace\MakerVideo::invited($maker->id), 'videoSelections' => \App\Models\Marketplace\VideoCatalogSource::where('maker_id', $maker->id)->where('provider', 'everbranch')->get()->pluck('selections', 'reference')->all(), 'variants' => WebsiteProductVariant::query()->where('tenant_id', $tenant->id)->whereHas('product', fn ($q) => $q->where('tenant_id', $tenant->id)->whereIn('product_type', ['physical', 'quote']))->with('product')->paginate(30), 'listings' => $maker->listings()->with('levels')->get()]);
    }

    public function collection(Request $request, int $id, MarketplaceAccess $access, EverbranchShopCollection $shop)
    {
        $remove = $request->isMethod('delete');
        $data = $request->validate($remove ? [] : ['collection_id' => 'required|integer|min:1']);
        DB::transaction(function () use ($request, $id, $access, $shop, $remove, $data) {
            $maker = Maker::query()->lockForUpdate()->findOrFail($id);
            $tenant = $access->assertWorkspaceManager($request->user(), (int) $maker->tenant_id);
            $details = $maker->private_details ?? [];
            if ($remove) {
                unset($details['everbranch_shop_collection']);
            } else {
                $site = $shop->publicSite($tenant);
                abort_unless($site, 409, 'Publish your Everbranch website before sharing a collection.');
                $collection = $shop->collections($site)->findOrFail($data['collection_id']);
                $details['everbranch_shop_collection'] = ['tenant_id' => (int) $tenant->id, 'site_id' => $site->id, 'collection_id' => $collection->id];
            }
            $maker->update(['private_details' => $details]);
            Audit::create(['actor_user_id' => $request->user()->id, 'action' => $remove ? 'maker.collection_removed' : 'maker.collection_shared',
                'subject_id' => $maker->id, 'details' => ['tenant_id' => $tenant->id, 'collection_id' => $data['collection_id'] ?? null]]);
        });

        return redirect()->to(route('marketplace.workspace.catalog', $id).'#shop-collection')
            ->with('status', $remove ? 'Collection sharing stopped.' : 'Collection saved.');
    }

    public function import(Request $request, int $id, MarketplaceCatalog $catalog)
    {
        $data = $request->validate(['variant_id' => 'required|integer']);
        $catalog->importNative(Maker::query()->findOrFail($id), $request->user(), $data['variant_id']);

        return back()->with('status', 'A marketplace draft was created. Photos, fulfillment, terms, and approval are still required.');
    }

    public function allocate(Request $request, int $id, MarketplaceAccess $access, MarketplaceCatalog $catalog, MarketplaceShopify $shopify)
    {
        $maker = Maker::query()->findOrFail($id);
        $access->assertWorkspaceManager($request->user(), (int) $maker->tenant_id);
        $data = $request->validate(['listing_id' => 'required|integer', 'quantity' => 'required|integer|min:-100000|max:100000|not_in:0', 'location_gid' => 'required|string|max:100', 'uuid' => 'required|uuid']);
        $listing = $maker->listings()->findOrFail($data['listing_id']);
        $catalog->allocate($listing, $data['quantity'], $data['location_gid'], $data['uuid'], $request->user(), null);
        if (config('marketplace.checkout_provider') === 'shopify' && $listing->shopify_inventory_gid) {
            $shopify->syncInventory($listing);
        }

        return back()->with('status', 'Native inventory allocation saved.');
    }

    private function link(string $token, bool $lock = false): WorkspaceLink
    {
        $query = WorkspaceLink::query()->where('token_hash', hash('sha256', $token))->whereNull('consumed_at')->where('expires_at', '>', now());

        return ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
    }
}
