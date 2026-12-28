<?php

namespace App\Console\Commands;

use App\Services\Marketplace\ReminderPilot;
use Illuminate\Console\Command;
use LogicException;

final class MarketReminderPilot extends Command
{
    protected $signature = 'marketplace:reminder-pilot {--member=} {--market=} {--kind=} {--send}';

    protected $description = 'Preview one allowlisted owner reminder sample. Use --send for a single delivery.';

    public function handle(ReminderPilot $pilot): int
    {
        try {
            $result = $pilot->run((int) $this->option('member'), (int) $this->option('market'), (string) $this->option('kind'), $this->option('send'));
        } catch (LogicException $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }

        $this->line(json_encode($result, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return in_array($result['state'], ['preview', 'accepted', 'delivered'], true) ? self::SUCCESS : self::FAILURE;
    }
}
