<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Market;

/** The private planner and finder must recognize the same persisted date revisions. */
final class MakerPlanStamps
{
    public function __construct(private MarketApplications $applications) {}

    public function date(Market $market): string
    {
        return $this->stamp('date', [$market->id, $market->name, $this->applications->eventVersion($market)]);
    }

    public function stamp(string $purpose, array $data): string
    {
        return hash_hmac('sha256', 'maker-plan:'.$purpose.':'.json_encode($data, JSON_THROW_ON_ERROR), config('app.key'));
    }
}
