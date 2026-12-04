<?php

namespace App\Http\Controllers\Shipping;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\WebsiteOrder;
use App\Services\ManagedWebsite\WebsiteEasyPostService;
use App\Services\ManagedWebsite\WebsiteLabelPdf;
use App\Services\ManagedWebsite\WebsiteShippingAccessService;
use App\Services\OperationsDisplay\DisplayAccess;
use App\Services\Shipping\ModernForestryVessel;
use App\Services\Shipping\NativePackingOrder;
use App\Services\Shipping\PackingRateComparison;
use App\Services\Shipping\RecordedPackingRates;
use App\Services\Shipping\ShopifyPackingOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

class CompactOrderController extends Controller
{
    public function __invoke(Request $request, string $source, int $order, DisplayAccess $access): Response
    {
        $tenant = $access->tenant($request, manage: true);
        [$data, $record] = $this->packingOrder($request, $tenant, $source, $order);
        $index = $source === 'native' ? 'managed-website.orders.index' : 'shipping.orders';
        $data['shipping']['test_url'] = route('operations-orders.print-test', ['tenant' => $tenant->id]);
        $data = app(ModernForestryVessel::class)->applyToOrder($tenant, $data, $source === 'native' ? $record->tenant_site_id : null);
        $data['team'] = $tenant->name;
        $data['index_url'] = route($index, ['tenant' => $tenant->slug]);

        $searchContext = [
            'endpoint' => $request->user()->can('use-global-search') ? route('app.search', ['tenant' => $tenant->id]) : null,
            'user' => $request->user()->id,
            'tenant' => $tenant->id,
            'slug' => $tenant->slug,
        ];

        $rateBoard = null;
        if ($this->isParcelOrder($data)) {
            $rateBoard = app(PackingRateComparison::class)->board($tenant, $source.':'.$order);
            if ($source === 'shopify') {
                $rateBoard = app(RecordedPackingRates::class)->overlay($rateBoard, $tenant, $record, $data['source_shop']);
            }
            if (! $rateBoard['easy_ready'] && app(WebsiteEasyPostService::class)->canConfigure($tenant, $request->user())) {
                $rateBoard['setup_url'] = route('workspace-settings.easypost', ['tenant' => $tenant->slug]);
            }
            $rateBoard['form_key'] = $tenant->id.':'.$source.':'.$order;
            $rateBoard['submit_url'] = route('operations-orders.rates', ['tenant' => $tenant->id, 'source' => $source, 'order' => $order]);
        }

        return response()->view('operations-orders.show', ['order' => $data, 'searchContext' => $searchContext, 'rateBoard' => $rateBoard])
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    private function packingOrder(Request $request, Tenant $tenant, string $source, int $order): array
    {
        if ($source === 'native') {
            app(WebsiteShippingAccessService::class)->assertCanView($tenant, $request->user());
            $record = WebsiteOrder::forTenant($tenant)->withoutPosSimulation()->findOrFail($order);
            $data = app(NativePackingOrder::class)->read($tenant, $request->user(), $record);
        } else {
            $record = Order::query()->where(fn ($query) => $query->where('tenant_id', $tenant->id)->orWhereNull('tenant_id'))->whereIn('source', ['shopify', 'shopify_retail', 'shopify_wholesale'])
                ->whereNotNull('shopify_order_id')->findOrFail($order);
            $data = app(ShopifyPackingOrder::class)->read($tenant, $record);
        }

        return [$data, $record];
    }

    private function isParcelOrder(array $data): bool
    {
        return ($data['shipping']['mode'] ?? '') === 'parcel'
            && collect($data['lines'] ?? [])->contains(fn ($line) => ($line['requires_shipping'] ?? true) !== false);
    }

    public function rates(Request $request, string $source, int $order, DisplayAccess $access, PackingRateComparison $comparison): RedirectResponse
    {
        $tenant = $access->tenant($request, manage: true);
        [$data] = $this->packingOrder($request, $tenant, $source, $order);
        abort_unless($this->isParcelOrder($data), 422, 'This order needs its original fulfillment workflow. Parcel quotes are unavailable.');

        $rules = [
            'from_zip' => ['required', 'regex:/^[0-9]{5}$/D'],
            'to_zip' => ['required', 'regex:/^[0-9]{5}$/D'],
            'length' => ['required', 'numeric', 'decimal:0,2', 'between:0.01,150'],
            'width' => ['required', 'numeric', 'decimal:0,2', 'between:0.01,150'],
            'height' => ['required', 'numeric', 'decimal:0,2', 'between:0.01,150'],
            'weight_lb' => ['required', 'numeric', 'decimal:0,3', 'between:0.001,150'],
            'ship_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'delivery_type' => ['required', 'in:residential,business,unspecified'],
            'provider' => ['required', 'in:easypost,shopify,pirate_ship'],
            'rates' => ['exclude_if:provider,easypost', 'required', 'array', 'list', 'min:1', 'max:12'],
            'rates.*' => ['array:service,postage,fees,days'],
            'rates.*.service' => ['required', 'string', 'max:90'],
            'rates.*.postage' => ['required', 'numeric', 'decimal:0,2', 'between:0,99999.99'],
            'rates.*.fees' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,99999.99'],
            'rates.*.days' => ['nullable', 'integer', 'between:1,120'],
        ];
        $input = $request->only(array_filter(array_keys($rules), fn ($name) => ! str_contains($name, '.')));
        $validator = Validator::make($input, $rules);
        $target = redirect()->route('operations-orders.show', ['tenant' => $tenant->id, 'source' => $source, 'order' => $order])->withFragment('postage');
        $formKey = $tenant->id.':'.$source.':'.$order;
        if ($validator->fails()) {
            return $target->withErrors($validator, 'postage')->with('postage_form', ['key' => $formKey, 'input' => $input]);
        }
        $comparison->update($tenant, $source.':'.$order, $validator->validated());

        return $target->with('show_postage', $formKey);
    }

    public function calibration(Request $request, DisplayAccess $access, WebsiteLabelPdf $pdf): Response
    {
        $access->tenant($request, manage: true);

        return response($pdf->render($pdf->testPng(), 'thermal_4x6', 'portrait'), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="everbranch-no-postage-test.pdf"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
