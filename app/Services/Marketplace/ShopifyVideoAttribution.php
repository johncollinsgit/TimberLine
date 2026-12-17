<?php

namespace App\Services\Marketplace;

use Illuminate\Http\Request;

final class ShopifyVideoAttribution
{
    private const CONSENT = 'marketplace.shopify_video_consent';

    private const TAGS = 'marketplace.channel_video_tags';

    public static function choose(Request $request, bool $allow): void
    {
        // A new choice must never apply retroactively to an earlier product visit.
        $request->session()->forget([self::TAGS, self::CONSENT]);
        if ($allow && $request->header('Sec-GPC') !== '1') {
            $request->session()->put(self::CONSENT, true);
        }
    }

    public static function allowed(Request $request): bool
    {
        if ($request->header('Sec-GPC') === '1') {
            self::choose($request, false);
        }

        return $request->session()->get(self::CONSENT) === true;
    }

    public static function remember(Request $request, int $selection, int $tag): void
    {
        if (self::allowed($request)) {
            $request->session()->put(self::TAGS.'.'.$selection, ['tag' => $tag, 'expires' => now()->addMinutes(30)->timestamp]);
        }
    }

    public static function tag(Request $request, int $selection): ?int
    {
        if (! self::allowed($request)) {
            return null;
        }
        $record = $request->session()->get(self::TAGS.'.'.$selection);

        return ($record['expires'] ?? 0) > now()->timestamp ? $record['tag'] : null;
    }

    public static function forget(Request $request, int $selection): void
    {
        $request->session()->forget(self::TAGS.'.'.$selection);
    }
}
