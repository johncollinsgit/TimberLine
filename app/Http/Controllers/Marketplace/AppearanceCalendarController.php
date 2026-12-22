<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Market;
use App\Services\Marketplace\EventBooths;
use App\Services\Marketplace\MarketNotices;
use Illuminate\Http\Response;

class AppearanceCalendarController extends Controller
{
    public function __invoke(int $makerId, int $marketId): Response
    {
        $market = Market::query()->join('marketplace_market_makers as attendance', 'attendance.market_id', '=', 'marketplace_markets.id')
            ->join('marketplace_makers as maker', 'maker.id', '=', 'attendance.maker_id')
            ->where('marketplace_markets.id', $marketId)->where('marketplace_markets.status', 'published')
            ->whereNull('marketplace_markets.superseded_by_market_id')->where('marketplace_markets.ends_at', '>', now())
            ->where('maker.id', $makerId)->where('maker.status', 'approved')->where('attendance.status', 'approved')
            ->firstOrFail(['marketplace_markets.id', 'marketplace_markets.name', 'marketplace_markets.slug', 'marketplace_markets.address',
                'marketplace_markets.starts_at', 'marketplace_markets.ends_at', 'maker.name as maker_name', 'maker.slug as maker_slug', 'attendance.booth']);
        app(MarketNotices::class)->attach($market->newCollection([$market]));
        abort_if($market->hasCancellationNotice, 404);

        $url = EventBooths::appearanceLink($market, $market->maker_slug, $market->booth)['url'];
        $label = $market->maker_name.' at '.$market->name;
        $description = $label."\n".$url;
        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Markets and Makers//Market Day//EN', 'CALSCALE:GREGORIAN',
            'BEGIN:VEVENT', 'UID:appearance-'.$makerId.'-'.$marketId.'@marketsandmakers.com',
            'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
            'DTSTART:'.$market->starts_at->utc()->format('Ymd\THis\Z'),
            'DTEND:'.$market->ends_at->utc()->format('Ymd\THis\Z'),
            'SUMMARY:'.$this->text($label), 'LOCATION:'.$this->text($market->address),
            'DESCRIPTION:'.$this->text($description), 'URL:'.$url, 'STATUS:CONFIRMED', 'END:VEVENT', 'END:VCALENDAR',
        ];

        return response(implode("\r\n", array_map($this->fold(...), $lines))."\r\n", 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="market-'.$marketId.'-maker-'.$makerId.'.ics"',
        ]);
    }

    private function text(string $value): string
    {
        return strtr($value, ["\r\n" => '\n', "\r" => '\n', "\n" => '\n', '\\' => '\\\\', ',' => '\,', ';' => '\;']);
    }

    // Calendar lines are limited in bytes, including the space on each continuation.
    private function fold(string $value): string
    {
        $line = '';
        while (strlen($value) > 75) {
            $piece = mb_strcut($value, 0, 75, 'UTF-8');
            $line .= $piece."\r\n";
            $value = ' '.substr($value, strlen($piece));
        }

        return $line.$value;
    }
}
