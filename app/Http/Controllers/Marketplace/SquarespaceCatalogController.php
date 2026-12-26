<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\SquarespaceStore;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\SquarespaceCatalog;
use App\Services\Marketplace\SquarespaceConnection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SquarespaceCatalogController extends Controller
{
    public function __construct(
        private MarketplaceAccess $access,
        private SquarespaceConnection $connection,
        private SquarespaceCatalog $catalog,
    ) {}

    private function owner(Request $request, int $id): Maker
    {
        abort_if($request->attributes->has('studio_maker'), 403);
        $maker = $this->access->maker($request, $id);
        abort_unless(in_array($maker->status, ['pending', 'approved'], true), 403);
        abort_unless($this->connection->ready(), 404);

        return $maker;
    }

    public function show(Request $request, int $id): Response|RedirectResponse
    {
        $maker = $this->owner($request, $id);
        $store = SquarespaceStore::where('maker_id', $maker->id)->where('status', 'connected')->first();
        if (! $store) {
            return redirect()->route('marketplace.public.bring', $id)->withErrors(['squarespace' => 'Connect your Squarespace shop first.']);
        }
        $catalogError = null;
        try {
            [$rows, $skipped] = $this->catalog->preview($store);
        } catch (ValidationException $error) {
            $rows = [];
            $skipped = 0;
            $catalogError = $error->getMessage();
        }
        // The maker or their access may have changed while the catalog loaded.
        $maker = $this->owner($request, $id);

        return response()->view('marketplace.squarespace-catalog', compact('maker', 'store', 'rows', 'skipped', 'catalogError'))
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function import(Request $request, int $id): RedirectResponse
    {
        $maker = $this->owner($request, $id);
        $data = $request->validate([
            'revision' => 'required|integer|min:1',
            'mode' => 'required|in:all,selected',
            'variants' => 'required_if:mode,selected|prohibited_if:mode,all|array|list|min:1',
            'variants.*' => 'required|string|max:160|distinct:strict|regex:/^[A-Za-z0-9_-]+$/D',
        ], ['variants.required_if' => 'Choose at least one option to import.']);
        $store = SquarespaceStore::where('maker_id', $maker->id)->where('status', 'connected')->first();
        abort_unless($store && $store->revision === (int) $data['revision'], 409, 'Reopen the Squarespace catalog before importing.');
        $owner = $this->access->identity($request);
        abort_unless($owner, 403);
        $result = $this->catalog->import($maker, $owner, $store, $data['variants'] ?? null);
        $added = $result['added'];
        $message = $added ? $added.' private '.Str::plural('draft', $added).' saved. Open each draft to review its details and choose delivery.' : 'No new drafts saved.';
        if ($result['existing']) {
            $message .= ' '.$result['existing'].' existing '.Str::plural('listing', $result['existing']).' stayed unchanged.';
        }
        if ($data['mode'] === 'all' && $result['skipped']) {
            $message .= ' '.$result['skipped'].' unsupported '.Str::plural('option', $result['skipped']).' skipped.';
        }

        return redirect()->route('marketplace.public.maker.dashboard', ['id' => $id, 'tab' => 'products'])->with('status', $message);
    }
}
