<?php

namespace App\Services\Dance;

class DanceCatalog
{
    public const TUESDAY = 'tuesday-family';

    public const WATERSHED = 'https://watershedfellowship.com/register#family-registration';

    public const TIME_ZONE = 'America/New_York';

    public const CAPACITY = 5;

    public static function sessions(): array
    {
        return [
            ['id' => 'tuesday-1230', 'startTime' => '12:30', 'photo' => 'studio-floor-stretches', 'label' => 'Minis · Tuesday, 12:30–1:00 PM', 'ages' => 'Ages 3–6', 'minimumAge' => 3, 'maximumAge' => 6],
            ['id' => 'tuesday-1300', 'startTime' => '13:00', 'photo' => 'private-lesson', 'label' => 'Beginner ballet technique · Tuesday, 1:00–1:30 PM', 'ages' => 'Ages 8+', 'minimumAge' => 8],
        ];
    }

    public static function programs(): array
    {
        $programs = [
            ['id' => self::TUESDAY, 'title' => 'Tuesday family lessons', 'group' => 'Private classes', 'ages' => 'Ages 3–6 or 8+', 'schedule' => 'Tuesdays at 12:30 or 1:00 PM', 'priceLabel' => '$20 per family per week', 'description' => 'Choose a 30-minute Minis or beginner ballet technique class at the apartment. Each class has room for five families.', 'kind' => 'registration'],
            ['id' => 'friday-ultra-minis', 'startTime' => '11:00', 'photo' => 'studio-dance-friends', 'title' => 'Friday Ultra Minis', 'group' => 'Private classes', 'ages' => 'Ages 2–4', 'minimumAge' => 2, 'maximumAge' => 4, 'schedule' => 'Fridays, 11:00–11:30 AM', 'priceLabel' => '$10 per family', 'description' => 'Friday morning movement for little dancers at the apartment.', 'kind' => 'registration'],
            ['id' => 'barclay', 'startTime' => '09:00', 'photo' => 'community-tap', 'title' => 'Barclay Ballet', 'group' => 'At the Barclay', 'ages' => 'Beginners', 'schedule' => 'Saturdays, 9:00–9:45 AM', 'priceLabel' => '$10 per family', 'description' => 'Beginner ballet and tap with residents at the Barclay at Patrick Square.', 'kind' => 'registration'],
            ['id' => 'coop-early', 'startTime' => '09:30', 'photo' => 'coop-class', 'title' => 'Little Wiggles', 'group' => 'Watershed co-op', 'ages' => 'Ages 2–5', 'minimumAge' => 2, 'maximumAge' => 5, 'schedule' => 'Tuesdays, 9:30–10:00 AM', 'priceLabel' => '', 'description' => 'Movement and dance for little ones. Included with Watershed co-op registration.', 'registrationUrl' => self::WATERSHED, 'kind' => 'registration'],
            ['id' => 'coop-elementary', 'startTime' => '10:00', 'photo' => 'camp-movement', 'title' => 'Elementary & middle school ASL', 'group' => 'Watershed co-op', 'ages' => 'Grade 2 and up', 'schedule' => 'Tuesdays, 10:00–10:30 AM', 'priceLabel' => '', 'description' => 'American Sign Language for students in grade two and up. Included with Watershed co-op registration.', 'registrationUrl' => self::WATERSHED, 'kind' => 'registration'],
            ['id' => 'older-girls', 'title' => 'Older girls’ dance', 'group' => 'Private classes', 'ages' => 'Older girls', 'schedule' => 'Dates to be announced', 'priceLabel' => '', 'description' => 'Join the interest list for Tina’s older girls’ dance class.', 'kind' => 'interest'],
            ['id' => 'rad-grade-one', 'title' => 'Grade One RAD ballet', 'group' => 'Private classes', 'ages' => 'Grade One ballet', 'schedule' => 'Dates to be announced', 'priceLabel' => '', 'description' => 'Join the interest list for dancers working at Grade One ballet level.', 'kind' => 'interest'],
        ];
        foreach (['summer' => 'Summer', 'christmas' => 'Christmas'] as $season => $title) {
            foreach ([false, true] as $older) {
                $ages = $older ? 'Ages 9+' : 'Ages 4–9';
                $program = [
                    'id' => 'camp-'.$season.($older ? '-older' : '-younger'), 'title' => $title.' dance & sign language camp · '.$ages,
                    'photo' => $season === 'summer'
                        ? ($older ? 'camp-movement' : 'studio-playground-friends')
                        : ($older ? 'hero-stage' : 'studio-after-the-recital'),
                    'group' => 'Seasonal camps', 'ages' => $ages, 'minimumAge' => $older ? 9 : 4,
                    'schedule' => $season === 'summer' ? 'Summer 2027 dates tentative' : 'December 7–11, 2026', 'priceLabel' => '',
                    'description' => 'Dance and sign language camp. Tina reviews each family’s request.',
                    'kind' => 'interest',
                ];
                if (! $older) {
                    $program['maximumAge'] = 9;
                }
                $programs[] = $program;
            }
        }

        return $programs;
    }

    public static function campIds(): array
    {
        return array_values(array_filter(array_column(self::programs(), 'id'), fn (string $id) => str_starts_with($id, 'camp-')));
    }

    public static function defaultCampDate(string $id): ?string
    {
        return str_starts_with($id, 'camp-christmas-') ? '2026-12-07' : null;
    }
}
