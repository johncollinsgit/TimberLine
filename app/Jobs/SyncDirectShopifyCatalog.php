<?php

namespace App\Jobs;

use App\Services\Marketplace\DirectShopifyCatalog;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncDirectShopifyCatalog implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout = 240;

    public int $uniqueFor = 300;

    public function __construct(public int $installationId) {}

    public function uniqueId(): string
    {
        return (string) $this->installationId;
    }

    public function handle(DirectShopifyCatalog $catalog): void
    {
        $catalog->sync($this->installationId);
    }
}
