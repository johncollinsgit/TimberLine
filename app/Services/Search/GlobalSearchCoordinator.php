<?php

namespace App\Services\Search;

use App\Services\Search\Providers\ActionsSearchProvider;
use App\Services\Search\Providers\CustomersSearchProvider;
use App\Services\Search\Providers\EventsSearchProvider;
use App\Services\Search\Providers\FieldServiceSearchProvider;
use App\Services\Search\Providers\ImportsSearchProvider;
use App\Services\Search\Providers\ModulesSearchProvider;
use App\Services\Search\Providers\NavigationSearchProvider;
use App\Services\Search\Providers\OrdersSearchProvider;
use App\Services\Search\Providers\WebsiteOrdersSearchProvider;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class GlobalSearchCoordinator
{
    /**
     * @var array<int,GlobalSearchProvider>
     */
    protected array $providers;

    public function __construct(
        CustomersSearchProvider $customers,
        OrdersSearchProvider $orders,
        EventsSearchProvider $events,
        FieldServiceSearchProvider $fieldService,
        ImportsSearchProvider $imports,
        ModulesSearchProvider $modules,
        NavigationSearchProvider $navigation,
        ActionsSearchProvider $actions,
        WebsiteOrdersSearchProvider $websiteOrders
    ) {
        $this->providers = [$customers, $orders, $websiteOrders, $events, $fieldService, $imports, $modules, $navigation, $actions];
    }

    /**
     * @param  array<string,mixed>  $context
     * @return array<string,mixed>
     */
    public function search(string $query, array $context = []): array
    {
        $normalized = trim($query);
        $limit = is_numeric($context['limit'] ?? null) ? max(1, min(20, (int) $context['limit'])) : 10;

        $tenantId = is_numeric($context['tenant_id'] ?? null) ? (int) $context['tenant_id'] : null;
        $navigationOnly = (bool) ($context['navigation_only'] ?? false);
        $soccer = app(\App\Services\Tenancy\TenantExperienceProfileService::class)->workspaceFocusForTenant($tenantId) === 'soccer';
        if ($soccer && ! $navigationOnly) {
            return app(\App\Services\Soccer\SoccerWorkspaceService::class)->search($normalized, $context);
        }
        $websiteSales = app(\App\Services\Tenancy\TenantExperienceProfileService::class)->workspaceFocusForTenant($tenantId) === 'website_sales';
        $navigationOnly = (bool) ($context['navigation_only'] ?? false);
        $extra = $soccer && $navigationOnly
            ? array_values(array_filter(app(\App\Services\Soccer\SoccerWorkspaceService::class)->search($normalized, $context)['results'], fn ($row) => ($row['type'] ?? '') !== 'navigation'))
            : [];

        /** @var Collection<int,array<string,mixed>> $results */
        $results = collect($this->providers)
            ->reject(fn (GlobalSearchProvider $provider): bool => $navigationOnly && $provider instanceof ActionsSearchProvider)
            ->filter(fn (GlobalSearchProvider $provider): bool => ! $soccer || $provider instanceof NavigationSearchProvider)
            ->filter(fn (GlobalSearchProvider $provider): bool => ! $websiteSales || $provider instanceof WebsiteOrdersSearchProvider || $provider instanceof NavigationSearchProvider || $provider instanceof ActionsSearchProvider || $provider instanceof ModulesSearchProvider)
            ->flatMap(function (GlobalSearchProvider $provider) use ($normalized, $context): array {
                try {
                    return $provider->search($normalized, $context);
                } catch (\Throwable $exception) {
                    Log::warning('search.provider_failed_closed', [
                        'provider' => $provider::class,
                        'tenant_id' => is_numeric($context['tenant_id'] ?? null) ? (int) $context['tenant_id'] : null,
                        'surface' => (string) ($context['surface'] ?? 'marketing'),
                        'message' => empty($context['navigation_only']) ? $exception->getMessage() : 'Navigation provider failed.',
                        'exception_type' => $exception::class,
                    ]);

                    return [];
                }
            })
            ->concat($extra)
            ->filter(function (array $row) use ($normalized): bool {
                if ($normalized === '') {
                    return true;
                }

                return (int) ($row['score'] ?? 0) > 0;
            })
            ->filter(fn (array $row): bool => ! $navigationOnly || app(\App\Services\Navigation\NavigationQuery::class)->isDestination($row))
            ->sortByDesc(fn (array $row): int => (int) ($row['score'] ?? 0))
            ->values();
        $navigation = $navigationOnly ? app(\App\Services\Navigation\NavigationQuery::class)->resolution($results->all()) : null;
        $results = $results->take($limit)->values();

        $grouped = $results
            ->groupBy(fn (array $row): string => (string) ($row['type'] ?? 'other'))
            ->map(fn (Collection $rows): array => $rows->values()->all())
            ->all();

        return [
            ...($navigationOnly ? ['navigation' => $navigation] : []),
            'query' => $normalized,
            'total' => $results->count(),
            'results' => $results->all(),
            'groups' => $grouped,
            'empty_state' => $results->isEmpty()
                ? [
                    'title' => 'No exact match yet',
                    'subtitle' => 'Try a customer name, order number, module, workflow, or workspace destination.',
                ]
                : null,
        ];
    }
}
