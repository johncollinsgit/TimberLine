<?php

namespace App\Services\Watershed;

use Illuminate\Support\Collection;

class WatershedRosters
{
    private const TRACK_PHOTOS = ['nursery' => 'nursery', 'kinder' => 'montessori-numbers', 'lower' => 'birds-of-a-feather', 'upper' => 'the-art-of-storytelling'];

    public function groups(Collection $applications, object $term, string $view): array
    {
        $courses = $term->term_key === 'spring-2027' && $view === 'class';
        $cards = [];
        foreach ($courses ? config('watershed.spring_courses') : [] as $key => $course) {
            $cards[$key] = $this->card($course['title'], $key, $course['time']);
        }
        if ($view === 'track' || ($view === 'class' && ! $courses)) {
            foreach (WatershedPlacement::CLASSES as $key => $name) {
                $cards[$key] = $this->card($name, self::TRACK_PHOTOS[$key]);
            }
        } elseif ($courses) {
            $cards['nursery'] = $this->card('Nursery', 'nursery');
        }

        $placement = new WatershedPlacement;
        foreach ($applications->whereIn('status', ['accepted', 'registered']) as $app) {
            foreach ($app['data']['children'] as $child) {
                $track = $child['class'];
                $student = ['name' => $child['name'], 'track' => WatershedPlacement::CLASSES[$track], 'status' => $app['status'] === 'registered' ? 'Complete' : 'Awaiting payment'];
                if ($view === 'age') {
                    $assessment = $placement->assess($child['birthday'] ?? null, $term->school_year);
                    $age = $assessment['age'] ?? null;
                    $key = $age ?? PHP_INT_MAX;
                    $cards[$key] ??= $this->card($age === null ? 'Age unconfirmed' : ($age === 0 ? 'Under 1' : 'Age '.$age), self::TRACK_PHOTOS[$assessment['class'] ?? 'kinder']);
                    $cards[$key]['students'][] = $student;
                } elseif (! $courses || $track === 'nursery') {
                    $cards[$track]['students'][] = $student;
                } else {
                    $gender = strtolower(trim($child['medical']['child1Gender'] ?? ''));
                    foreach (config('watershed.spring_courses') as $key => $course) {
                        if (! in_array($track, $course['tracks'], true)) {
                            continue;
                        }
                        if (isset($course['gender']) && ! in_array($gender, $course['gender'], true)) {
                            continue;
                        }
                        $cards[$key]['students'][] = $student;
                    }
                    if (in_array($track, ['lower', 'upper'], true) && ! in_array($gender, [...config('watershed.spring_courses.aerospace.gender'), ...config('watershed.spring_courses.american-sign-language.gender')], true)) {
                        $cards['unassigned'] ??= $this->card('Confirm morning class', 'aerospace', '9:30 · Sign Language or Aerospace');
                        $cards['unassigned']['students'][] = $student;
                    }
                }
            }
        }
        if ($view === 'age') {
            ksort($cards, SORT_NUMERIC);
        }
        foreach ($cards as &$card) {
            usort($card['students'], fn ($a, $b) => strnatcasecmp($a['name'], $b['name']));
        }

        return $cards;
    }

    private function card(string $title, string $photo, string $caption = ''): array
    {
        return ['title' => $title, 'photo' => $photo, 'caption' => $caption, 'students' => []];
    }
}
