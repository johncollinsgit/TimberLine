<?php

namespace App\Services\ManagedWebsite;

use App\Models\TenantSite;
use App\Models\WebsiteProduct;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WebsiteProductCsvService
{
    public function __construct(private readonly WebsiteCommerceService $commerce) {}

    public function export(TenantSite $site): StreamedResponse
    {
        $filename = Str::slug($site->tenant?->name ?: 'website').'-products-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($site): void {
            $output = fopen('php://output', 'wb');
            fputcsv($output, ['handle', 'title', 'product_type', 'description', 'status', 'retail_price', 'wholesale_price', 'sku', 'image_url', 'track_inventory', 'inventory_quantity', 'is_available', 'variant_id', 'variant_title', 'shipping_weight_ounces', 'shipping_length_inches', 'shipping_width_inches', 'shipping_height_inches', 'shipping_mode', 'original_quantity']);

            WebsiteProduct::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)->with('variants')->orderBy('title')->each(function (WebsiteProduct $product) use ($output): void {
                foreach ($product->variants->isEmpty() ? collect([null]) : $product->variants as $variant) {
                    fputcsv($output, [
                        $product->handle,
                        $product->title,
                        $product->product_type,
                        $product->description,
                        $product->status,
                        number_format(($variant?->price_cents ?? 0) / 100, 2, '.', ''),
                        $variant?->wholesale_price_cents === null ? '' : number_format($variant->wholesale_price_cents / 100, 2, '.', ''),
                        $variant?->sku,
                        data_get($product->media, '0', ''),
                        $product->track_inventory ? '1' : '0',
                        $variant?->inventory_quantity,
                        $variant?->is_available ? '1' : '0',
                        $variant?->id,
                        $variant?->title,
                        $variant?->shipping_weight_ounces,
                        $variant?->shipping_length_inches,
                        $variant?->shipping_width_inches,
                        $variant?->shipping_height_inches,
                        data_get($variant?->options, 'shipping_mode', 'parcel'),
                        $variant?->inventory_quantity,
                    ]);
                }
            });
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{created:int,updated:int,active?:int,rows?:int} */
    public function import(TenantSite $site, UploadedFile $file, bool $preview = false): array
    {
        $handle = fopen($file->getRealPath(), 'rb');
        if ($handle === false) {
            throw ValidationException::withMessages(['catalog' => 'The CSV file could not be read.']);
        }

        $header = fgetcsv($handle);
        $columns = collect(is_array($header) ? $header : [])->map(fn ($value): string => Str::snake(strtolower(trim((string) $value))))->all();
        foreach (['title', 'retail_price'] as $required) {
            if (! in_array($required, $columns, true)) {
                fclose($handle);
                throw ValidationException::withMessages(['catalog' => 'The CSV must include title and retail_price columns.']);
            }
        }

        try {
            return DB::transaction(function () use ($site, $handle, $columns, $preview): array {
                TenantSite::query()->forTenantId($site->tenant_id)->whereKey($site->id)->lockForUpdate()->firstOrFail();
                $createdIds = [];
                $updatedIds = [];
                $rowNumber = 1;
                $skus = [];
                $active = [];

                while (($values = fgetcsv($handle)) !== false) {
                    $rowNumber++;
                    if ($rowNumber > 1001) {
                        throw ValidationException::withMessages(['catalog' => 'Imports are limited to 1,000 variant rows at a time.']);
                    }
                    if (count(array_filter($values, fn ($value): bool => trim((string) $value) !== '')) === 0) {
                        continue;
                    }

                    $row = array_combine($columns, array_pad(array_slice($values, 0, count($columns)), count($columns), ''));
                    $title = trim((string) ($row['title'] ?? ''));
                    $retail = trim((string) ($row['retail_price'] ?? ''));
                    $type = trim((string) ($row['product_type'] ?? 'physical')) ?: 'physical';
                    $status = trim((string) ($row['status'] ?? 'draft')) ?: 'draft';
                    $slug = Str::slug(trim((string) ($row['handle'] ?? '')) ?: $title);
                    if ($title === '' || mb_strlen($title) > 190 || $slug === '' || strlen($slug) > 160
                        || ! preg_match('/^\d+(?:\.\d{1,2})?$/', $retail) || (float) $retail > 1000000 || ! in_array($type, ['physical', 'service', 'quote'], true) || ! in_array($status, ['draft', 'active', 'archived'], true)) {
                        throw ValidationException::withMessages(['catalog' => "Row {$rowNumber} has an invalid title, price, type, or status."]);
                    }

                    $product = WebsiteProduct::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)->where('handle', $slug)->first();
                    if (! $product) {
                        app(WebsiteCatalogRules::class)->aliases($site, new WebsiteProduct, $slug);
                    }
                    $status = $row['status'] ?? $product?->status ?? 'draft';
                    $status = trim($status) ?: $product?->status ?? 'draft';
                    if ($product?->status === 'active' || $status === 'active') {
                        $active[$slug] = true;
                        abort_unless(app(ManagedWebsiteService::class)->publishingEnabled(), 423, 'Publishing is paused. Active products cannot change right now.');
                    }
                    $variantId = trim((string) ($row['variant_id'] ?? ''));
                    $variantTitle = trim((string) ($row['variant_title'] ?? ''));
                    $sku = trim((string) ($row['sku'] ?? ''));
                    $variant = null;
                    if ($variantId !== '') {
                        if (! ctype_digit($variantId) || ! $product || ! ($variant = $product->variants()->forTenantId($site->tenant_id)->find((int) $variantId))) {
                            throw ValidationException::withMessages(['catalog' => "Row {$rowNumber} has a variant that does not belong to this product in this website."]);
                        }
                    } elseif ($product && $variantTitle !== '') {
                        $variant = $product->variants()->forTenantId($site->tenant_id)
                            ->where('title', $variantTitle)->when($sku !== '', fn ($query) => $query->where('sku', $sku))->first();
                    }
                    if (mb_strlen($sku) > 120 || mb_strlen($variantTitle) > 190) {
                        throw ValidationException::withMessages(['catalog' => "Row {$rowNumber} has a variant name or SKU that is too long."]);
                    }
                    if (! $variant && $product && $variantTitle === '' && $sku !== '') {
                        $variant = $product->variants()->forTenantId($site->tenant_id)->where('sku', $sku)->first();
                    }
                    if (! $variant && $product && $variantTitle === '') {
                        if ($product->variants()->count() > 1) {
                            throw ValidationException::withMessages(['catalog' => "Row {$rowNumber} needs a variant ID, variant title or matching SKU."]);
                        }
                        $variant = $product->variants()->first();
                    }
                    if ($sku !== '') {
                        $key = mb_strtolower($sku);
                        if (isset($skus[$slug][$key]) || ($product && $product->variants()->where('sku', $sku)
                            ->when($variant, fn ($q) => $q->whereKeyNot($variant->id))->exists())) {
                            throw ValidationException::withMessages(['catalog' => "Row {$rowNumber} repeats a SKU for the same product."]);
                        }
                        $skus[$slug][$key] = true;
                    }
                    if (filled($row['original_quantity'] ?? null) && ! ctype_digit(trim($row['original_quantity']))) {
                        throw ValidationException::withMessages(['catalog' => "Row {$rowNumber} has an invalid original quantity."]);
                    }
                    if (filled($row['inventory_quantity'] ?? null) && (! ctype_digit(trim($row['inventory_quantity'])) || (int) $row['inventory_quantity'] > 1000000)) {
                        throw ValidationException::withMessages(['catalog' => "Row {$rowNumber} has an invalid stock quantity."]);
                    }
                    $data = [
                        'handle' => $slug,
                        'title' => $title,
                        'product_type' => $type,
                        'description' => trim((string) ($row['description'] ?? '')),
                        'status' => $status,
                        'price' => $retail,
                        'wholesale_price' => $this->optionalMoney($row['wholesale_price'] ?? null, $rowNumber),
                        'sku' => $sku,
                        'media' => filled($row['image_url'] ?? null) ? [app(WebsiteMediaUrls::class)->validatedImage($site, $row['image_url'], 'catalog')] : [],
                        'track_inventory' => $this->boolean($row['track_inventory'] ?? false),
                        'inventory_quantity' => max(0, (int) ($row['inventory_quantity'] ?? 0)),
                        'is_available' => $this->boolean($row['is_available'] ?? true, true),
                    ];
                    if ($product) {
                        foreach (['product_type' => $product->product_type, 'description' => $product->description, 'sku' => $variant?->sku,
                            'track_inventory' => $product->track_inventory, 'inventory_quantity' => $variant?->inventory_quantity,
                            'is_available' => $variant?->is_available ?? true, 'wholesale_price' => $variant?->wholesale_price_cents === null ? null : $variant->wholesale_price_cents / 100] as $field => $savedValue) {
                            if (! array_key_exists($field, $row)) {
                                $data[$field] = $savedValue;
                            }
                        }
                        if (! array_key_exists('image_url', $row)) {
                            $data['media'] = $product->media ?? [];
                        }
                        $data['compare_at_price'] = $variant?->compare_at_price_cents === null ? null : $variant->compare_at_price_cents / 100;
                    }
                    if ($variant) {
                        $variant = $product->variants()->forTenantId($site->tenant_id)->lockForUpdate()->findOrFail($variant->id);
                        WebsiteCatalogInventory::checkStock($variant, $data['track_inventory'] ? (int) $data['inventory_quantity'] : null,
                            filled($row['original_quantity'] ?? null) ? (int) $row['original_quantity'] : null, 'catalog');
                    }
                    if ($product?->track_inventory && ! $data['track_inventory']) {
                        foreach ($product->variants()->forTenantId($site->tenant_id)->orderBy('id')->lockForUpdate()->get() as $option) {
                            WebsiteCatalogInventory::checkStock($option, null, null, 'catalog');
                        }
                    }
                    // The CSV's single cover image must not discard the rest
                    // of an existing gallery when the exported cover is unchanged.
                    if ($product && $data['media'] === array_slice((array) $product->media, 0, 1)) {
                        $data['media'] = $product->media;
                    }
                    if ($variant) {
                        $data['variant_id'] = $variant->id;
                    } elseif ($variantTitle !== '') {
                        $data['new_variant'] = true;
                    }
                    if ($variantTitle !== '') {
                        $data['variant_title'] = $variantTitle;
                    }
                    // Old files and blank cells must not erase measured weights
                    // or dimensions. Clear a measurement explicitly in the editor.
                    $measurements = [];
                    foreach (['shipping_weight_ounces', 'shipping_length_inches', 'shipping_width_inches', 'shipping_height_inches'] as $field) {
                        if (filled($row[$field] ?? null)) {
                            $measurements[$field] = $row[$field];
                        }
                    }
                    $validation = Validator::make($measurements, [
                        'shipping_weight_ounces' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
                        'shipping_length_inches' => ['sometimes', 'integer', 'min:1', 'max:1000'],
                        'shipping_width_inches' => ['sometimes', 'integer', 'min:1', 'max:1000'],
                        'shipping_height_inches' => ['sometimes', 'integer', 'min:1', 'max:1000'],
                    ]);
                    if ($validation->fails()) {
                        throw ValidationException::withMessages(['catalog' => "Row {$rowNumber}: ".$validation->errors()->first()]);
                    }
                    $data += $validation->validated();
                    if (filled($row['shipping_mode'] ?? null)) {
                        if (! in_array($row['shipping_mode'], ['parcel', 'ltl'], true)) {
                            throw ValidationException::withMessages(['catalog' => "Row {$rowNumber}: choose parcel or ltl shipping."]);
                        }
                        $data['shipping_mode'] = $row['shipping_mode'];
                    }
                    if ($product) {
                        $data['id'] = $product->id;
                    }
                    if ($preview) {
                        if ($product) {
                            $updatedIds[$slug] = true;
                        } else {
                            $createdIds[$slug] = true;
                        }

                        continue;
                    }
                    $saved = $this->commerce->saveProduct($site, $data);
                    // The legacy writer only keeps absolute URLs. These relative
                    // references have already passed the owned catalog validator.
                    if ($saved->media !== $data['media']) {
                        $saved->update(['media' => $data['media']]);
                    }
                    if ($product) {
                        $updatedIds[$saved->id] = true;
                    } else {
                        $createdIds[$saved->id] = true;
                    }
                }

                if ($preview) {
                    return ['created' => count($createdIds), 'updated' => count($updatedIds), 'active' => count($active), 'rows' => $rowNumber - 1];
                }

                return ['created' => count($createdIds), 'updated' => count(array_diff_key($updatedIds, $createdIds))];
            });
        } finally {
            fclose($handle);
        }
    }

    private function optionalMoney(mixed $value, int $rowNumber): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (! is_numeric($value) || (float) $value < 0) {
            throw ValidationException::withMessages(['catalog' => "Row {$rowNumber} has an invalid wholesale price."]);
        }

        return $value;
    }

    private function boolean(mixed $value, bool $default = false): bool
    {
        $value = strtolower(trim((string) $value));
        if ($value === '') {
            return $default;
        }

        return in_array($value, ['1', 'true', 'yes', 'y', 'on'], true);
    }
}
