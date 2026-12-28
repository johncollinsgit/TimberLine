<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class ShopViews
{
    private const SOURCES = [
        'direct' => 'Direct or unknown',
        'marketplace' => 'Marketplace links',
        'search' => 'Search engines',
        'social' => 'Social media',
        'referral' => 'Other websites',
    ];

    /** Only called after the public shop rendered. Analytics failures must not interrupt shopping. */
    public function record(Maker $maker, Request $request, ?Identity $viewer): void
    {
        if (! config('marketplace_watch.measure') || $maker->status !== 'approved'
            || ! $request->isMethod('GET') || ! $request->hasSession() || $request->expectsJson()
            || $request->hasAny(['visitor', 'preview', 'test', 'fixture']) || $request->attributes->has('studio_maker')
            || $request->header('Sec-GPC') === '1' || $request->header('DNT') === '1'
            || $request->prefetch() || preg_match('/prefetch|preview|prerender/i', $request->header('Sec-Purpose', '').' '.$request->header('Purpose', ''))
            || ! $request->userAgent() || preg_match('/bot|crawl|spider|slurp|headless|preview|lighthouse|facebookexternalhit|curl|monitor|probe|wget|scanner|python-requests/i', $request->userAgent())) {
            return;
        }

        rescue(function () use ($maker, $request, $viewer): void {
            if ($request->user() || ($viewer && ((int) $viewer->id === (int) config('marketplace_watch.member_id')
                || $maker->memberships()->where('identity_id', $viewer->id)->where('active', true)->exists()))) {
                return;
            }

            // No visitor identifiers, addresses or URLs are written to the reporting table.
            $key = hash_hmac('sha256', $maker->id.'/'.$request->session()->getId(), config('app.key'));
            if (! Cache::add('mm:shop-view:'.$key, true, 30)) {
                return;
            }

            DB::table('marketplace_shop_views')->upsert([
                'maker_id' => $maker->id, 'day' => now(config('marketplace.timezone'))->toDateString(),
                'source' => $this->source($request), 'views' => 1,
            ], ['maker_id', 'day', 'source'], ['views' => DB::raw('views + 1')]);
        });
    }

    private function source(Request $request): string
    {
        $host = strtolower((string) parse_url((string) $request->header('Referer'), PHP_URL_HOST));

        return match (true) {
            $host === '' => 'direct',
            $host === strtolower($request->getHost()) => 'marketplace',
            (bool) preg_match('/(^|\.)(google\.(com|ca|co\.uk)|bing\.com|duckduckgo\.com|search\.yahoo\.com)$/D', $host) => 'search',
            (bool) preg_match('/(^|\.)(instagram\.com|facebook\.com|pinterest\.com|tiktok\.com|youtube\.com|x\.com|t\.co|threads\.net)$/D', $host) => 'social',
            default => 'referral',
        };
    }

    /** Blank before this shop's first recorded view. Never infer traffic from ads or video plays. */
    public function traffic(Maker $maker, CarbonImmutable $from, CarbonImmutable $through): array
    {
        $sources = [];
        if (! config('marketplace_watch.measure')) {
            return [null, $sources];
        }
        $query = DB::table('marketplace_shop_views')->where('maker_id', $maker->id);
        $first = (clone $query)->min('day');
        if (! $first) {
            return [null, $sources];
        }
        foreach ($query->whereBetween('day', [$from->toDateString(), $through->toDateString()])->get() as $row) {
            $sources[$row->day][self::SOURCES[$row->source]] = (int) $row->views;
        }

        return [CarbonImmutable::parse($first, $from->timezone), $sources];
    }
}
