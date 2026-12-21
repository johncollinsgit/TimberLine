<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Operation;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class ReturnStudy
{
    public const KIND = 'mm_return_study';

    private const PAGES = [
        'home', 'stories', 'shop', 'shop.good', 'shop.category', 'makers', 'maker', 'product',
        'markets', 'markets.show', 'markets.shop', 'watch', 'watch.clips', 'watch.show', 'community.show',
    ];

    /** Only explicitly invited, consented members of this installation. Empty by default. */
    public function invited(): array
    {
        $values = explode(',', (string) config('marketplace.return_study_members'));

        return array_values(array_unique(array_map('intval', array_filter(array_map('trim', $values),
            fn ($id) => ctype_digit($id) && (int) $id > 0))));
    }

    private function record(int $member): ?Operation
    {
        return Operation::where('kind', self::KIND)->where('subject_id', $member)->first();
    }

    public function choice(Identity $member): ?array
    {
        $record = $this->record($member->id);
        $joined = $record?->status === 'enrolled';
        if (! $joined && ! in_array($member->id, $this->invited(), true)) {
            return null;
        }

        return ['joined' => $joined, 'version' => hash_hmac('sha256', 'study:'.$member->id.':'.($record?->uuid ?? 'first'), config('app.key'))];
    }

    public function choose(Identity $member, bool $join, string $version): void
    {
        DB::transaction(function () use ($member, $join, $version) {
            Identity::whereKey($member->id)->where('active', true)->lockForUpdate()->firstOrFail();
            $current = $this->choice($member);
            abort_unless($current, 403);
            if ($join === $current['joined']) {
                return;
            }
            abort_unless($version === $current['version'], 409, 'Your choice changed. Refresh notifications to try again.');
            $record = $this->record($member->id) ?? new Operation(['subject_id' => $member->id, 'kind' => self::KIND]);
            // Rotate the version even on withdrawal. An old form cannot enroll this member again.
            $record->fill(['uuid' => (string) Str::uuid(), 'status' => $join ? 'enrolled' : 'off',
                'payload' => $join ? ['since' => now('UTC')->toIso8601String()] : []])->save();
        }, 3);
    }

    public function observe(Request $request, Response $response): void
    {
        $members = $this->invited();
        $id = (int) $request->session()->get('marketplace_identity');
        $order = $request->attributes->get('study_support_order');
        $inlineReport = $order && $request->expectsJson() && $response->getStatusCode() === 201;
        if (! in_array($id, $members, true) || $request->headers->get('DNT') === '1' || $request->headers->get('Sec-GPC') === '1'
            || $request->attributes->has('studio_maker') || $request->prefetch() || ($request->expectsJson() && ! $inlineReport)) {
            return;
        }

        $visit = $request->isMethod('GET') && $response->isOk() && str_starts_with((string) $response->headers->get('content-type'), 'text/html')
            && in_array(Str::after((string) $request->route()?->getName(), 'marketplace.public.'), self::PAGES, true);
        if (! $visit && ! $inlineReport && ! ($order && $response->isRedirection())) {
            return;
        }

        if (app(MarketplaceAccess::class)->identity($request)?->id !== $id) {
            return;
        }
        $record = $this->record($id);
        if ($record?->status !== 'enrolled') {
            return;
        }
        DB::transaction(function () use ($request, $record, $visit, $order) {
            $current = Operation::whereKey($record->id)->where('uuid', $record->uuid)->where('kind', self::KIND)
                ->where('status', 'enrolled')->lockForUpdate()->first();
            if (! $current) {
                return;
            }
            $payload = $current->payload;
            $today = CarbonImmutable::now('UTC');
            if ($today->gte(CarbonImmutable::parse($payload['since'])->addDays(90))) {
                return;
            }
            $day = $today->toDateString();
            if ($visit) {
                $payload['visits'][$day] = true;
                if ($answer = $request->attributes->get('study_open_answer')) {
                    $payload['answers'][$answer] = true;
                }
                if ($slots = $request->attributes->get('study_suggestions')) {
                    $payload['suggestions'][$day] ??= $slots;
                }
            } elseif ($order) {
                $payload['issues'][$order] = true;
            }
            if ($current->payload !== $payload) {
                $current->update(['payload' => $payload]);
            }
        }, 2);
    }
}
