<?php

namespace App\Services\Navigation;

use App\Support\Marketing\MarketingSectionRegistry;
use Illuminate\Support\Collection;

/** Present the authorized production menu without changing its URLs or the search index. */
final class ProductionSidebar
{
    public function arrange(Collection $items, array $adminLinks, array $guideLinks): Collection
    {
        $menu = $items->keyBy('key');
        $production = $menu->get('production');
        $production['label'] = 'Make & ship';
        $production['icon'] = 'archive-box';
        $production['children'] = array_map(static function (array $link): array {
            if ($link['key'] === 'events') {
                $link['label'] = 'Market events';
            }

            return $link;
        }, $production['children'] ?? []);
        $menu->put('production', $production);

        if ($marketing = $menu->get('marketing')) {
            $marketing['children'] = $this->marketingLinks($marketing['children'] ?? []);
            $menu->put('marketing', $marketing);
        }
        if (($administration = $menu->get('administration')) && $adminLinks !== []) {
            if ($agreements = $menu->pull('user-agreements')) {
                $adminLinks[] = $agreements;
            }
            $administration['children'] = $adminLinks;
            $menu->put('administration', $administration);
        }

        // Keep single destinations one click away and retain the user's order within each group.
        $this->combine($menu, ['team-work', 'events-central'], 'teams-events', 'Teams & events', 'calendar-days');
        $this->combine($menu, ['analytics', 'trajectory', 'accounting-command-center', 'payments', 'shop-pay'], 'reports-money', 'Reports & money', 'chart-bar');

        if ($help = $menu->pull('account-help')) {
            array_unshift($guideLinks, $help);
        }
        $tools = [$menu->pull('branches'), $menu->pull('administration'), $menu->pull('workspace-settings')];
        if ($guideLinks !== []) {
            $tools[] = ['key' => 'wiki-sections', 'label' => 'Help & guides', 'icon' => 'book-open-text', 'children' => $guideLinks];
        }

        return $menu->values()->concat(array_filter($tools));
    }

    private function combine(Collection $menu, array $keys, string $key, string $label, string $icon): void
    {
        $links = $menu->only($keys);
        if ($links->count() < 2) {
            return;
        }

        // The Shop Pay route also matches the broader Payments route.
        if ($links->get('shop-pay')['current'] ?? false) {
            $links = $links->map(fn (array $item) => $item['key'] === 'payments' ? [...$item, 'current' => false] : $item);
        }
        $positions = $links->keys();
        $menu->put($positions->shift(), compact('key', 'label', 'icon') + ['children' => $links->values()->all()]);
        $menu->forget($positions->all());
    }

    private function marketingLinks(array $links): array
    {
        $sections = MarketingSectionRegistry::sections();
        $groups = [
            'audiences-messaging' => 'Campaigns & lists',
            'loyalty-retention' => 'Loyalty & reviews',
            'data-operations' => 'Data & setup',
        ];
        $reviewActive = collect($links)->contains(fn ($link) => $link['key'] === 'reviews' && $link['current']);
        $primary = $grouped = [];
        foreach ($links as $link) {
            $key = $link['key'];
            if ($key === 'customers') {
                $link['label'] = 'Marketing contacts';
            }
            if ($key === 'candle-cash' && $reviewActive) {
                $link['current'] = false;
            }
            $group = $key === 'birthdays' ? 'loyalty-retention' : ($sections[$key]['group'] ?? null);
            if (isset($groups[$group])) {
                $grouped[$group][] = $link;
            } else {
                $primary[] = $link;
            }
        }
        foreach ($groups as $key => $label) {
            if ($children = $grouped[$key] ?? []) {
                $primary[] = compact('key', 'label', 'children') + ['current' => collect($children)->contains('current', true)];
            }
        }

        return $primary;
    }
}
