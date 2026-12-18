<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\ManagedWebsite\WebsiteWishlist;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class WebsiteWishlistController extends Controller
{
    public function __construct(private ManagedWebsiteService $websites, private WebsiteWishlist $wishlist) {}

    public function save(Request $request, int $product): RedirectResponse
    {
        return $this->change($request, $product, true);
    }

    public function remove(Request $request, int $product): RedirectResponse
    {
        return $this->change($request, $product, false);
    }

    private function change(Request $request, int $id, bool $save): RedirectResponse
    {
        $tenant = $request->attributes->get('host_tenant');
        abort_unless($tenant instanceof Tenant, 404);
        $site = $this->websites->publicPage($tenant, '')['site'] ?? null;
        abort_unless($site && $this->websites->publicHostAllowed($site, $request->getHost()), 404);
        $data = $request->validate(['from' => ['nullable', 'in:account,product'], 'variant' => ['nullable', 'integer', 'min:1']]);
        $product = $this->wishlist->change($request, $site, $id, $save);
        if (($data['from'] ?? '') === 'account' || $product->status !== 'active') {
            return redirect()->to(route('managed-website.store.account', [], false).'#wishlist')
                ->with('wishlist_status', $save ? 'Saved to your wishlist.' : 'Removed from your wishlist.');
        }
        $params = ['handle' => $product->handle];
        if (isset($data['variant']) && $product->variants()->where('tenant_id', $tenant->id)->whereKey($data['variant'])->exists()) {
            $params['variant'] = $data['variant'];
        }

        return redirect()->to(route('managed-website.store.products.show', $params, false).'#wishlist')
            ->with('wishlist_status', $save ? 'Saved to your wishlist.' : 'Removed from your wishlist.');
    }
}
