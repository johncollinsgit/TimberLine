<?php

namespace App\Services\Marketplace;

use App\Mail\MarketplaceMonthlyAdReport;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

final class MonthlyAdReports
{
    private const OUTBOX = 'monthly_ad_sandbox_report';

    public function snapshot(Operation $period, Operation $campaign, Maker $maker): array
    {
        $data = $period->payload;
        $billing = $period->result ?? [];
        $through = $billing['stopped_on'] ?? $data['through'];
        $placement = $billing['ad_request_id'];
        $visits = DB::table('marketplace_local_ad_days')->where('request_id', $placement)
            ->whereBetween('day', [$data['starts'], $through])
            ->selectRaw('SUM(views) AS views, SUM(clicks) AS clicks')->first();
        $views = isset($visits->views) ? (int) $visits->views : null;
        $clicks = isset($visits->clicks) ? (int) $visits->clicks : null;
        $attribution = DB::table('marketplace_ad_reports')->where('request_id', $placement)
            ->whereBetween('report_date', [$data['starts'], $through])
            ->selectRaw('SUM(attributed_sales_cents) AS sales')->first();

        return [
            'shop' => $maker->name,
            'product' => $campaign->payload['headline'],
            'placement' => MarketplaceAdvertising::LOCAL_DESTINATIONS[$campaign->payload['placement']],
            'starts' => $data['starts'],
            'through' => $through,
            'target' => $data['goal'],
            'metric' => $data['metric'],
            'actual' => $data['metric'] === 'clicks' ? $clicks : $views,
            'views' => $views,
            'clicks' => $clicks,
            'ctr' => MarketplaceAdvertising::clickThroughRate($clicks, $views),
            'charged' => $billing['paid_cents'],
            'credits' => $billing['credit_cents'] ?? null,
            'sales' => isset($attribution->sales) ? (int) $attribution->sales : null,
        ];
    }

    public function deliver(Operation $period): bool
    {
        if (! MonthlyAdPilot::enabled()) {
            return false;
        }

        $message = DB::transaction(function () use ($period): ?Operation {
            $period = Operation::where('kind', MonthlyAdPilot::PERIOD)->lockForUpdate()->findOrFail($period->id);
            if ($period->status !== 'paid' || ($period->result['stopped_on'] ?? $period->payload['through']) >= MonthlyAdPilot::today()
                || empty($period->result['ad_request_id'])) {
                return null;
            }
            $campaign = Operation::where('kind', MonthlyAdPilot::CAMPAIGN)->findOrFail($period->subject_id);
            $maker = Maker::findOrFail($campaign->subject_id);
            $recipient = ($campaign->result['report_email'] ?? true) ? $this->recipient($maker, (int) $campaign->payload['owner_id']) : null;
            $message = Operation::where('kind', self::OUTBOX)->where('subject_id', $period->id)->first();
            if ($message) {
                return null;
            }
            $record = Operation::create([
                'uuid' => (string) Str::uuid(), 'connection_id' => 0, 'kind' => self::OUTBOX,
                'subject_id' => $period->id, 'status' => $recipient ? 'sending' : 'suppressed',
                'payload' => ['maker_id' => $maker->id, 'recipient_id' => $campaign->payload['owner_id'],
                    'report' => $this->snapshot($period, $campaign, $maker)],
            ]);

            return $recipient ? $record : null;
        }, 3);
        if (! $message) {
            return false;
        }

        $data = $message->payload;
        $maker = Maker::findOrFail($data['maker_id']);
        $campaign = Operation::where('kind', MonthlyAdPilot::CAMPAIGN)->findOrFail($period->subject_id);
        $recipient = ($campaign->result['report_email'] ?? true) ? $this->recipient($maker, $data['recipient_id']) : null;
        if (! $recipient) {
            $message->update(['status' => 'suppressed']);

            return false;
        }

        try {
            Mail::mailer(MonthlyAdPilot::sandbox() ? 'array' : config('mail.default'))->to($recipient->email)->send(new MarketplaceMonthlyAdReport(
                $data['report'], route('marketplace.public.maker.monthly-ads.report', [$maker->id, $message->uuid]),
            ));
        } catch (Throwable $error) {
            report($error);
            // A transport error can follow acceptance. Preserve the report and avoid double sends.
            $message->update(['status' => 'review']);

            return false;
        }
        $message->update(['status' => 'sent', 'result' => ['sent_at' => now()->utc()->toIso8601String()]]);

        return true;
    }

    public function forOwner(int $makerId, int $ownerId, string $uuid): array
    {
        $record = Operation::where('kind', self::OUTBOX)->where('uuid', $uuid)->firstOrFail();
        abort_unless((int) $record->payload['maker_id'] === $makerId && (int) $record->payload['recipient_id'] === $ownerId, 404);

        return $record->payload['report'];
    }

    public function history(int $maker, int $owner): array
    {
        $campaigns = Operation::where('kind', MonthlyAdPilot::CAMPAIGN)->where('subject_id', $maker)->select('id');
        $periods = Operation::where('kind', MonthlyAdPilot::PERIOD)->whereIn('subject_id', $campaigns)->select('id');

        return Operation::where('kind', self::OUTBOX)->whereIn('subject_id', $periods)->latest('id')->get()
            ->filter(fn (Operation $row) => (int) $row->payload['recipient_id'] === $owner)->all();
    }

    private function recipient(Maker $maker, int $owner): ?Identity
    {
        return Membership::where('maker_id', $maker->id)->where('identity_id', $owner)->where('role', 'owner')
            ->where('active', true)->exists()
            ? Identity::where('active', true)->find($owner) : null;
    }
}
