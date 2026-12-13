<?php

namespace App\Console\Commands;

use App\Models\Marketplace\BoothInvoice;
use App\Services\Marketplace\BoothInvoices;
use Illuminate\Console\Command;

class ReconcileBoothInvoices extends Command
{
    protected $signature = 'marketplace:booth-reconcile';

    protected $description = 'Check outstanding booth invoices against their original Square account';

    public function handle(BoothInvoices $service): int
    {
        if (! $service->enabled()) {
            return self::SUCCESS;
        }
        BoothInvoice::where('state', 'issuing')->where('updated_at', '<', now()->subMinutes(10))->update(['state' => 'review']);
        $errors = 0;
        $rows = BoothInvoice::whereNotNull('provider_invoice')->where(function ($query) {
            $query->whereIn('state', ['open', 'review'])->orWhere(fn ($q) => $q->whereIn('state', ['paid', 'part_refund'])
                ->where('checked_at', '<', now()->subDay())->where('created_at', '>', now()->subDays(120)));
        })->orderBy('checked_at')->orderBy('id')->limit(30)->get();
        foreach ($rows as $row) {
            try {
                $service->sync($row);
            } catch (\Throwable) {
                $errors++;
                BoothInvoice::whereKey($row->id)->where('updated_at', $row->updated_at)->update(['checked_at' => now(), 'state' => 'review']);
                $this->warn('Review required on invoice '.$row->id);
            }
        }

        return $errors ? self::FAILURE : self::SUCCESS;
    }
}
