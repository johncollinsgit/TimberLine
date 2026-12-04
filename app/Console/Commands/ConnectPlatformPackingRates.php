<?php

namespace App\Console\Commands;

use App\Services\Shipping\PlatformRateAccount;
use Illuminate\Console\Command;
use InvalidArgumentException;

final class ConnectPlatformPackingRates extends Command
{
    protected $signature = 'shipping:connect-platform-rates {--stdin : Read the production credential from standard input}';

    protected $description = 'Connect the Evergrove account for platform-wide parcel rate comparisons';

    public function handle(PlatformRateAccount $account): int
    {
        if (! $this->option('stdin') && ! $this->input->isInteractive()) {
            $this->error('Use --stdin or run interactively.');

            return self::INVALID;
        }
        $key = $this->option('stdin') ? trim(stream_get_contents(STDIN, 257)) : (string) $this->secret('EasyPost production API key', false);
        try {
            $account->save($key);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::INVALID;
        }

        $this->info('Evergrove packing rate credential saved.');

        return self::SUCCESS;
    }
}
