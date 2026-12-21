<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\PickupLocation;
use App\Models\Marketplace\StockReservation;
use App\Models\WebsiteProductVariant;
use App\Services\Marketplace\EventPickupPolicy;
use App\Services\Marketplace\FedExParcelMap;
use App\Services\Marketplace\MakerShippingSetup;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceCarrier;
use App\Services\Marketplace\MarketplaceCatalog;
use App\Services\Marketplace\MarketplaceMarkets;
use App\Services\Marketplace\ShopifyLocationStock;
use App\Services\Marketplace\StudioPickup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MakerDeliveryController extends Controller
{
    public function __construct(private MarketplaceAccess $access, private MarketplaceCatalog $catalog) {}

    private function owner(Request $request, int $id, bool $lock = false): Maker
    {
        $maker = $this->access->maker($request, $id);
        if ($lock) {
            $maker = Maker::lockForUpdate()->findOrFail($id);
        }
        abort_unless($this->access->canPlanMarketDates($request, $maker), 403);
        if ($lock) {
            abort_unless($maker->memberships()->where('identity_id', $this->access->identity($request)->id)
                ->where('role', 'owner')->where('active', true)->lockForUpdate()->first(), 403);
        }

        return $maker;
    }

    public function show(Request $request, int $id)
    {
        $maker = $this->owner($request, $id);
        $step = (string) $request->string('step', 'methods');
        $setup = MakerShippingSetup::forMaker($maker, suggestPrepDays: false);
        $policy = EventPickupPolicy::forMaker($maker);
        $revision = MakerShippingSetup::revision($maker);
        $steps = ['methods' => 'Delivery'];
        if ($setup['shipping']) {
            $steps += ['origin' => 'Addresses', 'boxes' => 'Boxes'];
        }
        $steps += ['items' => 'Products', 'review' => 'Review'];
        abort_unless(isset($steps[$step]), 404);
        $listings = $locations = $connected = collect();
        $item = null;
        $values = [];
        if (in_array($step, ['items', 'review'], true)) {
            $listings = $maker->listings()->with('levels')->orderBy('title')->orderBy('id')->get();
            if ($step === 'items' && $request->filled('listing')) {
                $item = $listings->firstWhere('id', $request->integer('listing'));
                abort_unless($item, 404);
                $values = $setup['items'][$item->id] ?? MakerShippingSetup::suggestions($maker, $item);
                if (! $values && $maker->tenant_id && $item->source_variant_id) {
                    $source = WebsiteProductVariant::where('tenant_id', $maker->tenant_id)->find($item->source_variant_id);
                    foreach (['weight' => 'ounces', 'length' => 'inches', 'width' => 'inches', 'height' => 'inches'] as $key => $unit) {
                        $values[$key] = $source?->getAttribute("shipping_{$key}_{$unit}");
                    }
                }
                if ($setup['pickup']) {
                    $locations = PickupLocation::where('active', true)->get()->filter(
                        fn ($place) => app(MarketplaceMarkets::class)->pickupAvailable($maker, $place->id, $item->id)
                    );
                }
            } elseif ($step === 'items' && config('marketplace.checkout_provider') === 'everbranch') {
                $connected = $this->channels($maker)->orderBy('title')->orderBy('id')->paginate(18);
            }
        }

        $sourceGroups = $item ? [] : $this->sourceGroups($maker, $listings);
        $shopifyBoundIds = ShopifyLocationStock::boundIds($item ? [$item] : $listings);
        $carrier = MarketplaceCarrier::forMaker($maker);
        $studio = $setup['pickup'] ? app(StudioPickup::class)->deliveryLocation($maker, $item?->id) : null;

        return response()->view('marketplace.maker-delivery', compact('sourceGroups', 'maker', 'setup', 'steps', 'step', 'revision', 'policy', 'item', 'listings', 'values', 'locations', 'connected', 'shopifyBoundIds', 'studio', 'carrier'))
            ->header('Cache-Control', 'private, no-store');
    }

    private function channels(Maker $maker)
    {
        return ChannelVariant::publiclyVisible()->where('maker_id', $maker->id)->whereNotNull('snapshot');
    }

    public function save(Request $request, int $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $maker = $this->owner($request, $id, true);
            $owner = $this->access->identity($request);
            $data = $request->validate([
                'action' => 'required|in:methods,origin,box,remove,variant,copy,stock,pack,plan',
                'revision' => 'required|string|size:64',
            ]);
            if (! hash_equals(MakerShippingSetup::revision($maker), $data['revision'])) {
                throw ValidationException::withMessages(['revision' => 'Delivery settings changed. Refresh this page before saving.']);
            }
            $setup = MakerShippingSetup::forMaker($maker, suggestPrepDays: false);
            $next = ['step' => 'items'];
            $message = 'Delivery settings saved.';
            switch ($data['action']) {
                case 'plan':
                    $planned = $this->plan($request, $maker, $setup);
                    $message = 'Private plan updated for '.count($planned).' '.Str::plural('option', count($planned)).'. Stock and checkout are unchanged.';
                    break;
                case 'methods':
                    $options = $request->validate([
                        'method' => 'required|in:pickup,shipping,both',
                        'processing_days' => 'required|integer|between:0,90',
                        'version' => 'required|integer|min:1',
                        'hours' => ['required', 'integer', Rule::in(EventPickupPolicy::HOURS)],
                        'alternative' => 'sometimes|boolean', 'missed_shipping' => 'sometimes|boolean',
                    ]);
                    $setup['pickup'] = $options['method'] !== 'shipping';
                    $setup['shipping'] = $options['method'] !== 'pickup';
                    $setup['processing_days'] = (int) $options['processing_days'];
                    if ($setup['pickup']) {
                        app(EventPickupPolicy::class)->update($maker, $owner, [
                            'hours' => $options['hours'], 'version' => $options['version'],
                            'alternative' => $request->boolean('alternative'), 'shipping' => $request->boolean('missed_shipping'),
                            ...$request->only(EventPickupPolicy::CUTOFF_FIELDS),
                        ], true);
                        $maker->refresh();
                    }
                    $next['step'] = $setup['shipping'] ? 'origin' : 'items';
                    break;
                case 'origin':
                    abort_unless($setup['shipping'], 422);
                    $setup['origin'] = $this->address($request, 'origin');
                    $setup['return'] = $request->boolean('use_return') ? $this->address($request, 'return') : $setup['origin'];
                    $next['step'] = 'boxes';
                    break;
                case 'box':
                case 'remove':
                    abort_unless($setup['shipping'], 422);
                    $key = (string) $request->string('package');
                    abort_if($key !== '' && ! isset($setup['packages'][$key]), 404);
                    if ($data['action'] === 'remove') {
                        abort_unless(isset($setup['packages'][$key]), 404);
                        if (in_array($key, array_column($setup['items'], 'package'), true)) {
                            throw ValidationException::withMessages(['package' => 'Move each assigned option to another box before removing this one.']);
                        }
                        unset($setup['packages'][$key]);
                    } else {
                        $carrier = MarketplaceCarrier::forMaker($maker);
                        $box = $this->measure($request, true, $carrier);
                        if (! MakerShippingSetup::validParcel($box, $carrier)) {
                            throw ValidationException::withMessages(['length' => 'Check the box size and weight. '.$carrier->value.' allows '.$carrier->maxGirth().' inches for length plus girth.']);
                        }
                        foreach ($setup['items'] as $used) {
                            if ($used['package'] === $key) {
                                MakerShippingSetup::checkFit($used, $box, $carrier);
                            }
                        }
                        $setup['packages'][$key ?: (string) Str::uuid()] = $box;
                    }
                    $next['step'] = 'boxes';
                    break;
                case 'pack':
                    $count = $this->pack($request, $maker, $setup);
                    $message = 'Box updated for '.$count.' '.Str::plural('option', $count).'. Weights and stock stayed the same.';
                    break;
                case 'variant':
                    $item = $this->listing($maker, $request);
                    $this->variant($request, $maker, $item, $setup);
                    $message = 'Option saved. Check stock before selling.';
                    $next['listing'] = $item->id;
                    break;
                case 'copy':
                    abort_unless(config('marketplace.checkout_provider') === 'everbranch', 403);
                    $request->validate(['independent' => 'accepted', 'variant' => 'required|integer|min:1']);
                    $row = $this->channels($maker)->lockForUpdate()->findOrFail($request->integer('variant'));
                    $snapshot = $row->snapshot;
                    abort_if(($snapshot['physical'] ?? true) === false || ($snapshot['price_cents'] ?? 0) < 1, 422, 'Choose a physical option with a price.');
                    $item = $maker->listings()->firstOrCreate(['slug' => 'independent-'.hash('sha256', $maker->id.'|'.$row->shop_domain.'|'.$row->variant_id)], [
                        'title' => mb_substr($row->title, 0, 160), 'price_cents' => $snapshot['price_cents'], 'category' => 'Locally made',
                        'variant_label' => ($snapshot['option'] ?? null) === 'Default Title' ? null : mb_substr($snapshot['option'] ?? '', 0, 160),
                        'description' => '', 'images' => ! empty($snapshot['photo']) ? [$snapshot['photo']] : [],
                        'status' => 'pending', 'shipping' => false,
                    ]);
                    if ($item->wasRecentlyCreated) {
                        $details = $maker->private_details ?? [];
                        $details['import_references'][$item->id] = $row->sourceReference($maker);
                        if (! empty($snapshot['weight_oz'])) {
                            $details['import_measures'][$item->id] = ['weight' => $snapshot['weight_oz']];
                        }
                        $maker->private_details = $details;
                    }
                    $next['listing'] = $item->id;
                    $message = 'Independent draft. Add a description, confirm delivery and set aside separate stock. Shopify stays connected.';
                    break;
                case 'stock':
                    $item = $this->listing($maker, $request);
                    abort_unless(config('marketplace.checkout_provider') === 'everbranch' && ! $item->source_variant_id, 403);
                    $stock = $request->validate(['quantity' => 'required|integer|between:-100000,100000|not_in:0', 'location' => 'required|string|max:80', 'uuid' => 'required|uuid', 'dedicated' => 'accepted']);
                    if ($stock['quantity'] > 0) {
                        if ($stock['location'] === 'eb:shipping:'.$maker->id) {
                            abort_unless($setup['shipping'] && isset($setup['items'][$item->id]), 422);
                        } else {
                            abort_unless($setup['pickup'] && app(MarketplaceMarkets::class)->pickupAvailable($maker, (int) Str::after($stock['location'], 'eb:pickup:'), $item->id), 422);
                        }
                    }
                    try {
                        $this->catalog->allocate($item, (int) $stock['quantity'], $stock['location'], $stock['uuid'], null, $owner);
                    } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception) {
                        if ($exception->getStatusCode() !== 422) {
                            throw $exception;
                        }
                        throw ValidationException::withMessages(['quantity' => $exception->getMessage() ?: 'Review the quantity and stock location.']);
                    }

                    return redirect()->route('marketplace.public.maker.delivery', ['id' => $id, 'step' => 'items', 'listing' => $item->id])->with('status', 'Stock updated for this option.');
            }
            $maker->update(['private_details' => [...($maker->private_details ?? []), 'delivery' => $setup]]);
            Audit::create(['identity_id' => $owner->id, 'subject_id' => $id, 'action' => 'maker.delivery_'.$data['action'],
                'details' => ['listing' => $item->id ?? null, 'planned' => $planned ?? [], 'shipping' => $setup['shipping'], 'pickup' => $setup['pickup']]]);

            return redirect()->route('marketplace.public.maker.delivery', ['id' => $id, ...$next])->with('status', $message);
        }, 3);
    }

    /** Collection names stay in the owner's workspace and are never copied to a public listing. */
    private function sourceGroups(Maker $maker, $listings): array
    {
        if (! $maker->tenant_id) {
            return [];
        }
        $ids = $listings->pluck('source_variant_id')->filter();
        if ($ids->isEmpty()) {
            return [];
        }
        $tenant = $maker->tenant_id;

        return DB::table('website_product_variants as v')
            ->join('website_products as p', 'p.id', '=', 'v.website_product_id')
            ->join('website_collection_products as link', 'link.website_product_id', '=', 'p.id')
            ->join('website_collections as c', 'c.id', '=', 'link.website_collection_id')
            ->whereIn('v.id', $ids)->where('v.tenant_id', $tenant)->where('p.tenant_id', $tenant)
            ->where('link.tenant_id', $tenant)->where('c.tenant_id', $tenant)
            ->whereColumn('p.tenant_site_id', 'c.tenant_site_id')->where('c.status', 'active')
            ->get(['v.id', 'c.title'])->groupBy('id')->map(fn ($rows) => $rows->pluck('title')->unique()->values()->all())->all();
    }

    private function plan(Request $request, Maker $maker, array &$setup): array
    {
        $data = $request->validate([
            'plan' => 'required|in:shipping,pickup,both,clear',
            'choices' => 'required|array|min:1|max:800', 'choices.*' => 'required|integer|min:1',
        ], ['choices.required' => 'Check one or more options to plan their delivery.']);
        $method = $data['plan'];
        $ids = array_keys($data['choices']);
        abort_unless(collect($ids)->every(fn ($id) => is_int($id) && $id > 0), 422);
        if (($method !== 'clear') && (($method !== 'pickup' && ! $setup['shipping']) || ($method !== 'shipping' && ! $setup['pickup']))) {
            throw ValidationException::withMessages(['plan' => 'Turn on this delivery method in shop settings first.']);
        }
        $listings = $maker->listings()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
        abort_unless($listings->count() === count($ids), 422);
        foreach ($listings as $listing) {
            if (! MakerShippingSetup::plannable($listing, $setup) || $listing->revision !== (int) $data['choices'][$listing->id]) {
                throw ValidationException::withMessages(['choices' => 'One of the drafts changed. Refresh to review your selection.']);
            }
            if ($method === 'clear') {
                unset($setup['plans'][$listing->id]);
            } else {
                $setup['plans'][$listing->id] = ['method' => $method, 'revision' => $listing->revision];
            }
        }

        return $ids;
    }

    /** Reassign a box only for already measured shipping options. Never enable shipping implicitly. */
    private function pack(Request $request, Maker $maker, array &$setup): int
    {
        abort_unless($setup['shipping'] && config('marketplace.checkout_provider') === 'everbranch', 403);
        $data = $request->validate([
            'package' => ['required', 'string', Rule::in(array_keys($setup['packages']))],
            'targets' => 'required|array|min:1|max:40', 'targets.*' => 'required|integer|min:1',
        ]);
        $targets = $data['targets'];
        $ids = array_keys($targets);
        if (array_diff($ids, array_keys($setup['items']))) {
            throw ValidationException::withMessages(['targets' => 'Choose measured options from this shop.']);
        }
        $selected = $maker->listings()->whereIn('id', $ids)->where('shipping', true)->whereNull('shopify_product_gid')
            ->orderBy('id')->lockForUpdate()->get(['id', 'revision']);
        if ($selected->count() !== count($ids) || $selected->contains(fn ($listing) => $listing->revision !== (int) $targets[$listing->id])) {
            throw ValidationException::withMessages(['targets' => 'An option changed. Refresh and check your selection.']);
        }
        foreach ($ids as $id) {
            MakerShippingSetup::checkFit($setup['items'][$id], $setup['packages'][$data['package']], MarketplaceCarrier::forMaker($maker));
            $setup['items'][$id]['package'] = $data['package'];
        }

        return count($ids);
    }

    private function listing(Maker $maker, Request $request): Listing
    {
        $request->validate(['listing' => 'required|integer|min:1', 'listing_revision' => 'required|integer|min:0']);
        $item = $maker->listings()->lockForUpdate()->findOrFail($request->integer('listing'));
        abort_unless($item->revision === $request->integer('listing_revision'), 409, 'This option changed. Refresh and review it again.');

        return $item;
    }

    private function variant(Request $request, Maker $maker, Listing $item, array &$setup): void
    {
        $data = $request->validate([
            'ship' => 'sometimes|boolean', 'pickup_ids' => 'nullable|array|max:10', 'pickup_ids.*' => 'integer|distinct',
            'processing_days' => 'nullable|integer|between:0,90',
        ]);
        if (array_key_exists('processing_days', $data)) {
            if ($data['processing_days'] === null) {
                unset($setup['processing_days_by_listing'][$item->id]);
            } else {
                $setup['processing_days_by_listing'][$item->id] = (int) $data['processing_days'];
            }
        }
        unset($setup['plans'][$item->id]);
        $ship = $request->boolean('ship');
        $pickup = array_map('intval', $data['pickup_ids'] ?? []);
        abort_if(($ship && ! $setup['shipping']) || ($pickup && ! $setup['pickup']), 422);
        if ($ship) {
            $request->validate(['package' => 'required|string|max:36', 'separate' => 'sometimes|boolean', 'fragile' => 'sometimes|boolean']);
            $box = (string) $request->string('package');
            if (! isset($setup['packages'][$box])) {
                throw ValidationException::withMessages(['package' => 'Choose a measured box from your shop.']);
            }
            $carrier = MarketplaceCarrier::forMaker($maker);
            $measure = $this->measure($request, false, $carrier);
            MakerShippingSetup::checkFit($measure, $setup['packages'][$box], $carrier);
            $setup['items'][$item->id] = [...$measure, 'package' => $box, 'fragile' => $request->boolean('fragile'),
                'separate' => $request->boolean('separate') || $request->boolean('fragile')];
        } else {
            unset($setup['items'][$item->id]);
        }
        $locations = array_map(fn ($id) => 'eb:pickup:'.$id, $pickup);
        if ($ship) {
            $locations[] = 'eb:shipping:'.$maker->id;
        }
        if ($item->levels()->where('quantity', '>', 0)->whereNotIn('shopify_location_gid', $locations)->exists()) {
            throw ValidationException::withMessages(['pickup_ids' => 'Withdraw available stock from the previous location before removing it.']);
        }
        if (StockReservation::where('listing_id', $item->id)->whereNull('committed_at')->whereNull('released_at')->whereNotIn('location_key', $locations)->exists()) {
            throw ValidationException::withMessages(['pickup_ids' => 'An order still has stock on hold at this location. Wait for the hold to clear before removing it.']);
        }
        // Keep existing approval, roster and cutoff checks for all delivery changes.
        if ($item->shipping !== $ship || array_map('intval', $item->pickup_location_ids ?? []) !== $pickup) {
            abort_unless(config('marketplace.checkout_provider') === 'everbranch' && ! $item->shopify_product_gid, 422, 'Edit connected delivery in the original store.');
            $this->catalog->save($maker, ['shipping' => $ship, 'pickup_location_ids' => $pickup], $item);
        } elseif (! $ship && ! $pickup) {
            throw ValidationException::withMessages(['pickup_ids' => 'Select shipping or an eligible pickup location.']);
        }
    }

    private function address(Request $request, string $key): array
    {
        $data = $request->validate([
            "$key.name" => 'required|string|min:3|max:80', "$key.company" => 'nullable|string|max:80',
            "$key.street1" => ['required', 'string', 'max:100', 'not_regex:'.FedExParcelMap::PO_BOX],
            "$key.street2" => ['nullable', 'string', 'max:60', 'not_regex:'.FedExParcelMap::PO_BOX],
            "$key.city" => 'required|string|max:70', "$key.state" => 'required|string|size:2|alpha:ascii',
            "$key.zip" => ['required', 'string', 'regex:/^[0-9]{5}(-[0-9]{4})?$/D'],
            "$key.phone" => ['required', 'string', 'max:24', 'regex:/^[+0-9 ().-]+$/D'],
        ], ["$key.*.not_regex" => 'Enter a physical US street address for your shop.'])[$key];
        $states = explode(' ', 'AL AK AZ AR CA CO CT DE DC FL GA HI ID IL IN IA KS KY LA ME MD MA MI MN MS MO MT NE NV NH NJ NM NY NC ND OH OK OR PA RI SC SD TN TX UT VT VA WA WV WI WY');
        if (! in_array(strtoupper($data['state']), $states, true)) {
            throw ValidationException::withMessages([$key.'.state' => 'Enter a two-letter US state abbreviation, such as SC.']);
        }
        $phone = preg_replace('/\D/', '', $data['phone']);
        if (strlen($phone) === 11 && str_starts_with($phone, '1')) {
            $phone = substr($phone, 1);
        }
        if (strlen($phone) !== 10) {
            throw ValidationException::withMessages([$key.'.phone' => 'Enter a US phone number with area code.']);
        }

        return [...$data, 'street2' => $data['street2'] ?? '', 'company' => $data['company'] ?? '', 'phone' => $phone, 'state' => strtoupper($data['state']), 'country' => 'US'];
    }

    private function measure(Request $request, bool $box, MarketplaceCarrier $carrier): array
    {
        $rules = ['weight' => 'required|numeric|min:0.001|max:'.$carrier->maxOunces()];
        foreach (['length', 'width', 'height'] as $axis) {
            $rules[$axis] = 'required|numeric|min:0.01|max:'.$carrier->maxLength();
        }
        if ($box) {
            $rules += ['name' => 'required|string|max:60', 'capacity' => 'required|integer|between:1,100'];
        }
        $data = $request->validate($rules);
        $measures = array_map('floatval', array_intersect_key($data, array_flip(['length', 'width', 'height', 'weight'])));

        return $box ? [...$measures, 'name' => $data['name'], 'capacity' => (int) $data['capacity']] : $measures;
    }
}
