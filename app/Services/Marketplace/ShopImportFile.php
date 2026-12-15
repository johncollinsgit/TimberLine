<?php

namespace App\Services\Marketplace;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/** Product exports only. Never persist the file or any extra columns. */
class ShopImportFile
{
    public const LIMIT = 800;

    public const TEMPLATE = "Title,Variant,Price,Collection,Image URL,Description,SKU,Weight (oz),Length (in),Width (in),Height (in),Product ID,Variant ID,Available Quantity\r\n";

    public function preview(UploadedFile $file): array
    {
        $stream = fopen($file->getRealPath(), 'rb');
        try {
            $header = fgetcsv($stream, escape: '');
            if ($header && isset($header[0])) {
                $header[0] = ltrim($header[0], "\xEF\xBB\xBF");
            }
            if (! $header || count($header) > 400) {
                $this->invalid();
            }
            $columns = [];
            foreach ($header as $index => $label) {
                $name = preg_replace('/[^a-z0-9]+/', '', strtolower((string) $label));
                if (in_array($name, ['orderid', 'customeremail', 'billingaddress', 'shippingaddress', 'ordernumber', 'customerid'], true)) {
                    throw ValidationException::withMessages(['file' => 'Use a product export. Customer and order files are private.']);
                }
                $columns[$name] ??= $index;
            }
            $items = [];
            $products = [];
            $skipped = 0;
            $handle = '';
            $line = 0;
            while (($row = fgetcsv($stream, escape: '')) !== false) {
                if (++$line > 6000) {
                    $this->tooMany();
                }
                $read = function (string ...$aliases) use ($columns, $row): string {
                    foreach ($aliases as $label) {
                        if (isset($columns[$label]) && trim((string) ($row[$columns[$label]] ?? '')) !== '') {
                            return trim((string) $row[$columns[$label]]);
                        }
                    }

                    return '';
                };
                $type = strtolower($read('fieldtype', 'type', 'producttype'));
                $title = $read('title', 'productname', 'name', 'itemname', 'listingtitle');
                $id = $read('handle', 'urlhandle', 'handleid', 'productid', 'producturl', 'itemid');
                // Wix and Squarespace exports may put variation details below a parent row.
                if (! $id && ! $title && ($type === 'variant' || $read('variantid', 'variantidoptional') !== '')) {
                    $id = $handle;
                }
                $handle = $id;
                $base = $id !== '' ? ($products[$id] ?? []) : [];
                $category = $read('collection', 'collections', 'categories', 'category', 'productcategory', 'categoryname');
                $description = $read('description', 'bodyhtml', 'descriptionhtml', 'itemdescription', 'shortdescription');
                $image = $read('variantimage', 'variantimageurl', 'imagesrc', 'imageurl', 'productimageurl', 'productimageurl1', 'productimage', 'image', 'image1', 'images', 'hostedimageurls', 'media');
                $image = preg_split('/[,;\s]+(?=https:\/\/)/i', $image, 2)[0];
                if (isset($columns['productimageurl']) && preg_match('/^[a-zA-Z0-9_~-]+\.(?:jpg|jpeg|png|webp)$/iD', $image)) {
                    $image = 'https://static.wixstatic.com/media/'.$image;
                }
                $price = $read('variantprice', 'price', 'regularprice', 'retailprice', 'unitprice');
                $sku = $read('variantsku', 'sku');
                $option = $read('variant', 'varianttitle', 'variationname', 'variantname', 'option');
                if ($option === '') {
                    $values = [];
                    for ($i = 1; $i <= 6; $i++) {
                        $values[] = $read('option'.$i.'value', 'optionvalue'.$i, 'productoptiondescription'.$i, 'attribute'.$i.'values');
                    }
                    $option = implode(' · ', array_filter($values, 'strlen'));
                }
                // Keep unpublished products and explicitly foreign prices out of the USD preview.
                $currency = strtoupper($read('currencycode', 'currency', 'pricecurrency'));
                $hidden = ($currency !== '' && $currency !== 'USD')
                    || in_array(strtolower($read('status')), ['archived', 'draft', 'inactive', 'hidden', 'private'], true)
                    || in_array(strtolower($read('published', 'publishedononlinestore', 'visible', 'enabled', 'visibilityincatalog')), ['0', '-1', 'no', 'false', 'hidden'], true);
                if ($id !== '' && $title !== '' && $type !== 'variant') {
                    $productId = $read('productid', 'itemid', 'handle', 'urlhandle', 'handleid');
                    $base = $products[$id] = compact('title', 'category', 'description', 'image', 'price', 'hidden', 'productId');
                }
                if ($hidden || ($base['hidden'] ?? false) || in_array($type, ['variable', 'grouped', 'external'], true)) {
                    $skipped++;

                    continue;
                }
                if ($type === 'product' && $option !== '' && isset($columns['fieldtype'])) {
                    continue;
                }
                if ($type === 'variant' && isset($columns['fieldtype'])) {
                    $price = $price ?: ($base['price'] ?? '');
                    $delta = $read('surcharge', 'priceadjustment');
                    if ($delta !== '' && is_numeric($price) && is_numeric($delta)) {
                        $price = number_format((float) $price + (float) $delta, 2, '.', '');
                    }
                }
                $item = $this->item($title ?: ($base['title'] ?? ''), $option, $price, $category ?: ($base['category'] ?? ''), $description ?: ($base['description'] ?? ''), $image ?: ($base['image'] ?? ''), $sku);
                if (! $item) {
                    $skipped++;

                    continue;
                }
                $variantId = $read('variantid', 'variantidoptional', 'variationid', 'productvariantid');
                $item = self::identify($item, $id, $variantId);
                if (isset($items[$item['key']])) {
                    $skipped++;

                    continue;
                }
                $item['reference'] = self::reference(
                    $read('productid', 'itemid') ?: ($base['productId'] ?? $read('handle', 'urlhandle', 'handleid')),
                    $variantId, $sku,
                    $read('variantinventoryqty', 'variantinventoryquantity', 'inventoryquantity', 'availablequantity', 'quantity', 'stock', 'stockquantity')
                );
                if (! in_array(strtolower($read('variantrequiresshipping', 'requiresshipping')), ['0', 'false', 'no'], true)) {
                    // Shopify's Variant Grams is always grams, even if the display unit says lb.
                    foreach (['g' => ['variantgrams', 'weightg', 'weightgrams'], 'oz' => ['weightoz', 'shippingweightoz', 'weightounces'],
                        'lb' => ['weightlb', 'weightlbs'], 'kg' => ['weightkg'], 'custom' => ['weight', 'variantweight', 'shippingweight']] as $unit => $keys) {
                        $raw = $read(...$keys);
                        if ($raw !== '') {
                            $unit = $unit === 'custom' ? $read('variantweightunit', 'weightunit', 'shippingweightunit') : $unit;
                            $item['weight_oz'] = MakerShippingSetup::ounces($raw, $unit);
                            break;
                        }
                    }
                    foreach (['length', 'width', 'height'] as $axis) {
                        $raw = $read($axis.'in', $axis.'inches', 'shipping'.$axis.'in');
                        if (is_numeric($raw) && $raw > 0 && $raw <= 108) {
                            $item[$axis] = (float) $raw;
                        }
                    }
                }
                $items[$item['key']] = $item;
                if (count($items) > self::LIMIT) {
                    $this->tooMany();
                }
            }
            if (! $items) {
                $this->invalid();
            }

            return ['type' => 'csv', 'label' => 'Product export', 'items' => array_values($items), 'skipped' => $skipped];
        } finally {
            fclose($stream);
        }
    }

    public function item(string $title, string $option, string $price, string $category, string $description, string $image, string $sku): ?array
    {
        $clean = static fn (string $s, int $n) => mb_substr(trim(strip_tags(html_entity_decode(mb_scrub($s), ENT_QUOTES | ENT_HTML5, 'UTF-8'))), 0, $n);
        $title = $clean($title, 160);
        $option = $option === 'Default Title' ? '' : $clean($option, 160);
        $price = preg_replace('/^(?:USD\s*|\$)\s*/i', '', trim($price));
        if ($title === '' || ! preg_match('/^(?:[0-9]{1,5}|[0-9]{1,2},[0-9]{3})(?:\.[0-9]{1,2})?$/D', $price)) {
            return null;
        }
        $price = MarketplaceShopify::cents(str_replace(',', '', $price));
        if ($price < 1) {
            return null;
        }
        $category = $clean($category, 80) ?: 'Locally made';
        $description = $clean($description, 10000);
        $photo = ShopImportWebsite::url($image, true);
        $product = hash('sha256', mb_strtolower($title));
        $key = hash('sha256', $sku !== '' ? 'sku:'.$sku : $product.'|'.mb_strtolower($option));

        return compact('key', 'product', 'title', 'option', 'price', 'category', 'description', 'photo');
    }

    /** Merchants may omit or reuse a SKU. Prefer the original product and variant IDs. */
    public static function identify(array $item, mixed $productId, mixed $variantId): array
    {
        $ref = self::reference($productId, $variantId, null, null);
        if (isset($ref['product_id'])) {
            $item['product'] = hash('sha256', 'product:'.$ref['product_id']);
        }
        $item['previous_key'] = $item['key'];
        $variant = isset($ref['variant_id']) ? 'variant:'.$ref['variant_id'] : 'option:'.$item['option'].'|'.$item['key'];
        $item['key'] = hash('sha256', $item['product'].'|'.$variant);

        return $item;
    }

    /** Keep identifiers as text so leading zeros and long provider IDs survive. */
    public static function reference(mixed $product, mixed $variant, mixed $sku, mixed $quantity): array
    {
        $text = static fn ($value) => is_string($value) || is_int($value)
            ? mb_substr(trim(strip_tags(mb_scrub((string) $value))), 0, 160) : '';
        $count = $text($quantity);

        return array_filter(['product_id' => $text($product), 'variant_id' => $text($variant), 'sku' => $text($sku),
            'quantity' => preg_match('/^-?\d{1,10}$/D', $count) ? (int) $count : null],
            fn ($value) => $value !== null && $value !== '');
    }

    public function tooMany(): never
    {
        throw ValidationException::withMessages(['source' => 'Choose a smaller collection or split the export into files of up to '.self::LIMIT.' options each.']);
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['file' => 'We couldn’t find a retail product and a positive USD price. Try the CSV template below.']);
    }
}
