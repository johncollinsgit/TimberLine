<?php

namespace App\Services\ManagedWebsite;

use App\Models\TenantSite;
use App\Models\WebsiteProduct;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;

final class WebsiteCollectionPicker
{
    private const PAGE = 25;

    public function __construct(private readonly WebsiteCatalogRules $rules) {}

    private function products(TenantSite $site): Builder
    {
        return WebsiteProduct::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id);
    }

    public function selected(TenantSite $site, array $ids): array
    {
        $ids = collect($ids)->filter(fn ($id) => is_int($id) || (is_string($id) && ctype_digit($id)))->unique()->take(500);
        $rows = $this->products($site)->whereKey($ids->values()->all())->get(['id', 'title', 'status'])->keyBy('id');

        return $ids->map(fn ($id) => $rows->get($id)?->only('id', 'title', 'status'))->filter()->values()->all();
    }

    public function page(TenantSite $site, array $input = []): array
    {
        $data = Validator::make($input, [
            'page' => ['integer', 'min:1', 'max:100000'],
            'membership' => ['in:manual,category,vendor,tags'],
            'term' => ['nullable', 'string', 'max:190'],
        ])->validate();
        $page = (int) ($data['page'] ?? 1);
        $field = $data['membership'] ?? 'manual';
        $term = trim($data['term'] ?? '');
        $query = $this->products($site)->orderBy('title')->orderBy('id');
        $items = [];
        $total = 0;
        if ($field === 'manual') {
            if ($term !== '') {
                $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
                $query->where(fn ($q) => $q->whereRaw("title LIKE ? ESCAPE '!'", [$like])
                    ->orWhereHas('variants', fn ($v) => $v->where('tenant_id', $site->tenant_id)->whereRaw("sku LIKE ? ESCAPE '!'", [$like])));
            }
            $total = (clone $query)->count();
            foreach ($query->forPage($page, self::PAGE)->get(['id', 'title', 'status', 'media']) as $item) {
                $items[] = $item->only('id', 'title', 'status') + ['image' => data_get($item->media, '0')];
            }
        } elseif ($term !== '') {
            // Use the same exact tag/field comparison as Save. Keep at most one
            // page of matches in memory, even for a large automatic collection.
            $rule = ['field' => $field, 'value' => $term];
            $start = ($page - 1) * self::PAGE;
            foreach ($query->where('status', '!=', 'archived')->whereNotNull('service_details->'.$field)
                ->select('id', 'title', 'status', 'service_details')->cursor() as $item) {
                if (! $this->rules->matches($item, $rule)) {
                    continue;
                }
                if ($total >= $start && count($items) < self::PAGE) {
                    $items[] = $item->only('id', 'title', 'status');
                }
                $total++;
            }
        }

        return ['tenant' => $site->tenant_id, 'items' => $items, 'page' => $page, 'pages' => (int) ceil($total / self::PAGE), 'total' => $total];
    }
}
