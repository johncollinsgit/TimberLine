<?php

namespace App\Services\Marketplace;

final class MakerPlusCalendar
{
    /** A local import, never an invitation or a confirmation of market attendance. */
    public function render(array $row): string
    {
        $market = $row['market'];
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//'.MarketplaceBrand::spoken().'//Maker Plus//EN', 'CALSCALE:GREGORIAN'];
        $url = route('marketplace.public.markets.show', $market->slug);
        foreach ($row['dates'] as $kind => $date) {
            $at = $date['at'];
            $summary = $this->text(($kind === 'opens' ? 'Applications open' : 'Application deadline').' · '.$market->name);
            $start = $date['allDay'] ? ';VALUE=DATE:'.$at->format('Ymd') : ':'.$at->utc()->format('Ymd\THis\Z');
            array_push($lines, 'BEGIN:VEVENT', 'UID:application-'.$market->id.'-'.$kind.'@'.MarketplaceBrand::profile()['primary'],
                'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'), 'DTSTART'.$start, 'TRANSP:TRANSPARENT', 'CLASS:PRIVATE',
                'SUMMARY:'.$summary, 'DESCRIPTION:'.$this->text('Market date · '.$market->dateLabel()."\n".$url), 'URL:'.$url);
            foreach (['-P7D' => $at->subDays(7), '-PT48H' => $at->subHours(48)] as $trigger => $when) {
                if ($when->isFuture()) {
                    array_push($lines, 'BEGIN:VALARM', 'ACTION:DISPLAY', 'TRIGGER:'.$trigger, 'DESCRIPTION:'.$summary, 'END:VALARM');
                }
            }
            $lines[] = 'END:VEVENT';
        }
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map($this->fold(...), $lines))."\r\n";
    }

    private function text(string $value): string
    {
        return strtr($value, ["\r\n" => '\n', "\r" => '\n', "\n" => '\n', '\\' => '\\\\', ',' => '\,', ';' => '\;']);
    }

    private function fold(string $value): string
    {
        $result = '';
        while (strlen($value) > 75) {
            $piece = mb_strcut($value, 0, 75, 'UTF-8');
            $result .= $piece."\r\n";
            $value = ' '.substr($value, strlen($piece));
        }

        return $result.$value;
    }
}
