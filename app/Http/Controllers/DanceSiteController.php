<?php

namespace App\Http\Controllers;

use App\Services\Dance\DanceCatalog;
use App\Services\Dance\DanceRegistrationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DanceSiteController extends Controller
{
    private const COLLECTIONS = [
        'private-lessons' => [
            'title' => 'Private lessons', 'label' => 'Small-group dance', 'image' => 'private-lesson',
            'alt' => 'A teacher and a young ballet student practice at the barre.',
            'description' => 'Minis, beginner ballet technique, and dance for older students with Tina.',
            'group' => 'Private classes',
        ],
        'co-op' => [
            'title' => 'Co-op classes', 'label' => 'Homeschool groups', 'image' => 'coop-class',
            'alt' => 'Young dancers in pink lift their arms beside a studio barre.',
            'description' => 'Find Tina’s CHEE homeschool class, Little Wiggles, and elementary and middle school ASL.',
            'group' => 'Watershed co-op',
        ],
        'camps' => [
            'title' => 'Dance & sign camps', 'label' => 'Summer & Christmas', 'image' => 'camp-movement',
            'alt' => 'Young dancers link hands in a studio pose.',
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
            ['day' => 'Monday', 'time' => '11:00 AM–noon', 'title' => 'CHEE homeschool group',
                'details' => 'Mt Airy Baptist Church', 'note' => 'Registration and payment through CHEE.'],
        ], $this->weeklyPrograms($programs->all()));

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
                    $weekly[] = ['day' => 'Tuesday', 'time' => $time, 'title' => $name,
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
            $weekly[] = ['day' => rtrim($day, 's'), 'time' => $time, 'title' => $program['title'],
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

        return view('dance.program', compact('collection', 'choices', 'camps', 'slug'));
    }
}
