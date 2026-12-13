<?php

namespace App\Jobs;

use App\Services\Marketplace\ShopifySelectedCatalog;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RefreshMarketplaceChannelVariant implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $uniqueFor = 300;

    public int $timeout = 20;

    public function __construct(public int $selectionId) {}

    public function uniqueId(): string
    {
        return (string) $this->selectionId;
    }

    public function backoff(): array
    {
        return [10, 30, 90];
    }

    public function handle(ShopifySelectedCatalog $catalog): void
    {
        $catalog->refresh($this->selectionId);
    }
}
