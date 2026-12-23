<?php

namespace App\Console\Commands;

use App\Services\Marketplace\OpeningAnnouncement;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

final class MarketplaceAnnouncement extends Command
{
    protected $signature = 'marketplace:announcement {mode=status : status, live or early} {--revision= : Current announcement revision}';

    protected $description = 'Inspect or hide the January announcement. No checkout, payments or email changes.';

    public function handle(OpeningAnnouncement $opening): int
    {
        if (! config('marketplace.enabled')) {
            $this->error('Marketplace disabled.');

            return self::FAILURE;
        }
        $mode = $this->argument('mode');
        if ($mode !== 'status') {
            $revision = $this->option('revision');
            if (! in_array($mode, ['early', 'live'], true) || ! is_string($revision) || ! ctype_digit($revision)) {
                $this->error('Run marketplace:announcement status first. Use live or early with --revision=N.');

                return self::INVALID;
            }
            try {
                $opening->change($mode, (int) $revision, null);
            } catch (ValidationException $exception) {
                $this->error($exception->getMessage());

                return self::FAILURE;
            }
        }
        $this->line(json_encode($opening->status(), JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
