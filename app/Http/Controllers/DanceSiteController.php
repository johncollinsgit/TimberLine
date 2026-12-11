<?php

namespace App\Http\Controllers;

use App\Services\Dance\DanceCatalog;
use App\Services\Dance\DanceRegistrationService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DanceSiteController extends Controller
{
    private const COLLECTIONS = [
        'private-lessons' => [
            'title' => 'Private lessons', 'label' => 'Small-group dance', 'image' => 'studio-at-the-barre',
            'alt' => 'Two young dancers hold the barre in front of the studio mirror.',
            'description' => 'Minis, beginner ballet technique, and dance for older students with Tina.',
            'group' => 'Private classes',
        ],
        'co-op' => [
            'title' => 'Co-op classes', 'label' => 'Homeschool groups', 'image' => 'coop-class',
            'alt' => 'Young dancers in pink lift their arms beside a studio barre.',
            'description' => 'Watershed co-op registration includes Little Wiggles and elementary and middle school ASL. For Tina’s Monday class, sign up through CHEE.',
            'group' => 'Watershed co-op',
        ],
        'camps' => [
            'title' => 'Dance & sign camps', 'label' => 'Summer & Christmas', 'image' => 'teaching-lift',
            'alt' => 'A teacher supports a student in a lift, her arms outstretched as the other dancers watch.',
            'cardPhoto' => ['image' => 'studio-class-portrait', 'alt' => 'The class and its two instructors pose together in the studio.'],
            'description' => 'Explore dance and sign language in seasonal camp groups for ages 4–9 and 9 and up.',
            'group' => 'Seasonal camps',
        ],
        'the-barclay' => [
            'title' => 'At the Barclay', 'label' => 'Community dance', 'image' => 'community-tap',
            'alt' => 'A tap dancer raises a two-tone shoe, showing its metal taps.',
            'description' => 'Join beginner dancers and Barclay residents for Saturday ballet at Patrick Square.',
            'group' => 'At the Barclay',
        ],
    ];

    public function home(): View
    {
        $programs = collect(DanceCatalog::programs())->keyBy('id');
        $weeklyClasses = array_merge([
            ['day' => 'Monday', 'startTime' => '11:00', 'photo' => 'camp-movement', 'time' => '11:00 AM–noon', 'title' => 'CHEE homeschool group',
                'details' => 'Mt Airy Baptist Church', 'note' => 'Registration and payment through CHEE.'],
        ], $this->weeklyPrograms($programs->all()));

        $now = CarbonImmutable::now(DanceCatalog::TIME_ZONE)->startOfMinute();
        $weeklyClasses = collect($weeklyClasses)->map(function (array $lesson) use ($now) {
            $start = $now->modify($lesson['day'].' this week')->setTimeFromTimeString($lesson['startTime']);

            return $lesson + ['nextStart' => $start < $now ? $start->addWeek() : $start];
        })->sortBy('nextStart')->values();

        return view('dance.home', ['collections' => self::COLLECTIONS, 'weeklyClasses' => $weeklyClasses]);
    }

    private function weeklyPrograms(array $programs): array
    {
        $weekly = [];
        foreach (['coop-early', 'coop-elementary', DanceCatalog::TUESDAY, 'friday-ultra-minis', 'barclay'] as $id) {
            $program = $programs[$id];
            if ($id === DanceCatalog::TUESDAY) {
                foreach (DanceCatalog::sessions() as $slot) {
                    [$name, $schedule] = explode(' · ', $slot['label'], 2);
                    [, $time] = explode(', ', $schedule, 2);
                    $weekly[] = ['day' => 'Tuesday', 'startTime' => $slot['startTime'], 'photo' => $slot['photo'], 'time' => $time, 'title' => $name,
                        'details' => $slot['ages'].' · Tina’s apartment', 'note' => $program['priceLabel'],
                        'href' => '/family?'.http_build_query(['program' => $id, 'session' => $slot['id']])];
                }

                continue;
            }
            [$day, $time] = explode(', ', $program['schedule'], 2);
            $venue = match ($id) {
                'barclay' => 'The Barclay at Patrick Square',
                'friday-ultra-minis' => 'Tina’s apartment',
                default => 'Watershed co-op',
            };
            $weekly[] = ['day' => rtrim($day, 's'), 'startTime' => $program['startTime'], 'photo' => $program['photo'], 'time' => $time, 'title' => $program['title'],
                'details' => $program['ages'].' · '.$venue, 'note' => $program['priceLabel'],
                'linkLabel' => isset($program['registrationUrl']) ? 'Register with Watershed' : 'Family sign-up',
                'href' => $program['registrationUrl'] ?? '/family?'.http_build_query(['program' => $id])];
        }

        return $weekly;
    }

    public function program(Request $request, string $slug, DanceRegistrationService $registrations): View
    {
        $collection = self::COLLECTIONS[$slug] ?? null;
        abort_unless($collection, 404);
        $choices = collect(DanceCatalog::programs())->where('group', $collection['group']);
        $camps = $slug === 'camps'
            ? collect($registrations->availability($request->attributes->get('host_tenant'))['camps'])->keyBy('programId')
            : collect();

        if ($slug === 'camps') {
            $today = CarbonImmutable::today(DanceCatalog::TIME_ZONE)->toDateString();
            $choices = $choices->sortBy(function (array $program) use ($camps, $today) {
                $date = $camps->get($program['id'])['startDate'] ?? null;
                // Show upcoming groups, then interest lists, then past starts.
                $group = $date === null ? 1 : ($date < $today ? 2 : 0);

                return [$group, $date, $program['minimumAge']];
            });
        }

        return view('dance.program', compact('collection', 'choices', 'camps', 'slug'));
    }
}
