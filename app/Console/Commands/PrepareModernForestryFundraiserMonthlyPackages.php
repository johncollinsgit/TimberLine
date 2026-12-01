<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\Shopify\ModernForestryFundraiserInvoicePreparationService;
use App\Services\Shopify\ModernForestryFundraiserQuickBooksService;
use App\Services\Shopify\ModernForestryFundraiserShopifyOrderService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class PrepareModernForestryFundraiserMonthlyPackages extends Command
{
    protected $signature = 'modern-forestry:prepare-fundraiser-monthly-packages {--month= : Month to prepare (YYYY-MM; defaults to the prior calendar month)}';

    protected $description = 'Prepare verified monthly fundraiser orders and create a QuickBooks draft for review.';

    public function handle(
        ModernForestryFundraiserInvoicePreparationService $preparation,
        ModernForestryFundraiserShopifyOrderService $orders,
        ModernForestryFundraiserQuickBooksService $quickBooks
    ): int {
        $month = $this->option('month')
            ? CarbonImmutable::createFromFormat('!Y-m', (string) $this->option('month'))
            : CarbonImmutable::now('America/New_York')->startOfMonth()->subMonth();
        if (! $month) {
            $this->error('The --month value must use YYYY-MM.');

            return self::FAILURE;
        }

        $tenant = Tenant::query()->where('slug', 'modern-forestry')->firstOrFail();
        $orders->discover($tenant);
        $review = $preparation->approveVerifiedShopifyMonth($tenant, $month, 'scheduled_monthly_fundraiser_review');
        if ($review['pending'] > 0) {
            $this->error('fundraiser_orders_pending_review='.$review['pending']);

            return self::FAILURE;
        }
        $packages = $preparation->prepareApprovedMonth($tenant, $month, 'scheduled_monthly_fundraiser_review');
        if (! config('services.quickbooks.fundraiser_writes_enabled')) {
            $this->line('packages_prepared='.count($packages));
            $this->line('quickbooks=draft_creation_disabled');

            return self::SUCCESS;
        }
        foreach ($packages as $package) {
            $quickBooks->createAndMaybeSend($package, false);
        }
        $this->line('packages_prepared='.count($packages));
        $this->line('quickbooks=drafts_created_for_admin_review');

        return self::SUCCESS;
    }
}
